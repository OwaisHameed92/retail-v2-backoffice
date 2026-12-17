<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Clears one business's trading data for good and keeps the business itself (`tenant:reset-data`): for a shop that
 * starts again from scratch, its tills cleared by the till team at the same time. Unlike PurgeCompany, the company,
 * its logins and staff, shops, tills and licences, subscription and billing, VAT rates and settings stay (KEEP); every
 * other table with a `company_id` (sales, products, categories, departments, customers, stock, suppliers, reports,
 * sync bookkeeping…) is emptied for this business. A new table is cleared unless it is added to KEEP.
 *
 * Each cleared table is first copied to `reset-backups/{company_id}/{stamp}/{table}.jsonl.gz` on the local disk (one
 * JSON row per line), then everything goes in one transaction. Other businesses are never touched: every delete is
 * filtered on this company's id. Files (pictures, imports, exports) are left alone.
 */
final class ResetCompanyData
{
    /** Tables kept for the business, grouped by what they are. */
    public const KEEP = [
        // The account, its logins and staff (portal, till and PDA).
        'company_user', 'company_invitations', 'company_privacy_settings', 'till_users', 'till_user_branches',
        'till_roles', 'till_role_permissions', 'wage_rates', 'training_records', 'handheld_users', 'handheld_tokens',
        'leads', 'partner_tenant_requests', 'data_requests',
        // Shops, tills and licences.
        'branches', 'registers', 'licences', 'licence_devices', 'licence_alerts', 'local_licence_keys',
        'retired_licence_keys', 'till_licences', 'till_licence_add_on_trials', 'sync_keys', 'sync_hub_counters',
        'shop_opening_hours', 'branch_hours_overrides', 'hardware_checks', 'printer_profiles', 'update_runs',
        'backup_runs', 'cloud_uploads',
        // Subscription and billing (the portal's invoices to the business).
        'billing_accounts', 'invoices', 'invoice_lines', 'payments', 'payment_allocations', 'credit_notes', 'gocardless_events',
        'gocardless_payments', 'ai_usage', 'ai_conversations', 'ai_pending_actions',
        // VAT rates and settings.
        'vat_rates', 'tax_rules', 'till_settings', 'payment_types', 'reasons', 'units', 'exchange_rates',
        'layout_profiles', 'label_templates', 'import_column_maps', 'temperature_units', 'diary_check_definitions',
        'compliance_licences', 'parcel_carriers', 'accounting_export_mappings', 'ledger_accounts', 'financial_years',
        'financial_periods', 'fixed_asset_categories', 'alert_preferences', 'alert_subscriptions',
        'event_subscriptions', 'online_stores', 'online_store_shops', 'online_store_banners',
        'online_store_closures', 'online_store_mail_settings', 'online_store_old_slugs',
        // Records about the business itself.
        'audit_logs', 'email_logs', 'held_emails', 'agreements',
    ];

    /**
     * `--sales` (owner 2026-12-17): only the business's sales and the day-end records built from them. Stock, products,
     * customers, settings and everything else stay; stock movements made by those sales stay too, so stock levels do
     * not change.
     */
    public const SALES = [
        'sales', 'sale_lines', 'sale_payments', 'sale_vats', 'payment_attempts', 'promotion_redemptions',
        'coupon_redemptions', 'offline_card_reconciliations', 'e_receipt_logs', 'sales_exports',
        // Day end: shifts, cash-ups, Z reports and the daily totals.
        'shifts', 'shift_tenders', 'cash_counts', 'cash_movements', 'z_reports', 'sales_daily', 'tender_daily',
        'rpt_sales_daily', 'rpt_tender_daily', 'rpt_vat_daily', 'rpt_product_daily', 'rpt_staff_daily',
    ];

    /** Columns outside SALES that point at a sale, sale line or shift: a row there stops `--sales`. */
    private const SALE_POINTERS = '/^(sale_id|shift_id|sale_line_id|[a-z_]+_sale_id)$/';

    public function __construct(private readonly RecordAudit $audit) {}

    /**
     * Rows that would be cleared and rows kept, per table (only tables with rows). With $salesOnly, `linked` lists the
     * rows outside SALES that point at a sale or shift (customer account entries, vouchers…): those stop the clear.
     *
     * @return array{clear: array<string, int>, keep: array<string, int>, linked: array<string, int>}
     */
    public function plan(Company $company, bool $salesOnly = false): array
    {
        $plan = ['clear' => [], 'keep' => [], 'linked' => []];

        foreach ($this->companyTables() as $table) {
            $count = DB::table($table)->where('company_id', $company->id)->count();

            if ($count === 0) {
                continue;
            }

            $clear = $salesOnly ? in_array($table, self::SALES, true) : ! in_array($table, self::KEEP, true);
            $plan[$clear ? 'clear' : 'keep'][$table] = $count;

            if ($salesOnly && ! $clear) {
                foreach (Schema::getColumnListing($table) as $column) {
                    if (preg_match(self::SALE_POINTERS, $column)) {
                        $linked = DB::table($table)->where('company_id', $company->id)->whereNotNull($column)->count();

                        if ($linked > 0) {
                            $plan['linked']["{$table}.{$column}"] = $linked;
                        }
                    }
                }
            }
        }

        return $plan;
    }

    /**
     * Backs up and clears the business's data.
     *
     * @return array{removed: array<string, int>, backup: string} rows removed per table, and the backup folder
     */
    public function handle(Company $company, bool $salesOnly = false): array
    {
        $plan = $this->plan($company, $salesOnly);

        if ($plan['linked'] !== []) {
            throw new RuntimeException('Other records point at these sales ('.implode(', ', array_keys($plan['linked'])).'). Nothing was cleared.');
        }

        $tables = array_keys($plan['clear']);
        $backup = 'reset-backups/'.$company->id.'/'.now('UTC')->format('Ymd-His').($salesOnly ? '-sales' : '');

        foreach ($tables as $table) {
            $this->backUp($company, $table, $backup);
        }

        $removed = DB::transaction(function () use ($company, $tables) {
            $removed = [];
            $pending = array_flip($tables);

            // Child rows first: retry what a foreign key refused until every table is empty (or nothing moves).
            for ($pass = 0; $pending !== [] && $pass <= count($tables) + 1; $pass++) {
                foreach (array_keys($pending) as $table) {
                    try {
                        $removed[$table] = DB::table($table)->where('company_id', $company->id)->delete();
                        unset($pending[$table]);
                    } catch (QueryException) {
                        // A row elsewhere still points at it: try again after the others.
                    }
                }
            }

            if ($pending !== []) {
                throw new RuntimeException('Could not clear: '.implode(', ', array_keys($pending)));
            }

            return array_filter($removed);
        });

        $this->audit->handle($salesOnly ? 'company.sales_cleared' : 'company.data_reset', $company, null, null, [
            'name' => $company->name,
            'rows' => array_sum($removed),
            'tables' => count($removed),
            'backup' => $backup,
        ]);

        return ['removed' => $removed, 'backup' => $backup];
    }

    /** One table's rows for this business, one JSON object per line, gzipped. */
    private function backUp(Company $company, string $table, string $folder): void
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory($folder);
        $path = $disk->path("{$folder}/{$table}.jsonl.gz");
        $file = gzopen($path, 'wb6');

        if ($file === false) {
            throw new RuntimeException("Could not write the backup of {$table} to {$path}. Nothing was cleared.");
        }

        $query = DB::table($table)->where('company_id', $company->id);
        $rows = Schema::hasColumn($table, 'id') ? $query->lazyById(2000) : $query->get();

        foreach ($rows as $row) {
            gzwrite($file, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
        }

        gzclose($file);
    }

    /**
     * Every table with a company_id column (but `companies` itself), children before the usual parents.
     *
     * @return list<string>
     */
    private function companyTables(): array
    {
        $tables = array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name');
        $tables = array_values(array_filter($tables, fn (string $table) => $table !== 'companies' && Schema::hasColumn($table, 'company_id')));
        $parents = ['products', 'customers', 'sales', 'suppliers', 'purchase_orders', 'categories', 'departments'];
        usort($tables, fn (string $a, string $b) => [(int) in_array($a, $parents, true), $a] <=> [(int) in_array($b, $parents, true), $b]);

        return $tables;
    }
}
