<?php

namespace App\Domain\DryCleaning\Reports;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\Reporting\Reports\Figures;
use App\Domain\Reporting\Reports\ReportBuilder;
use App\Domain\Reporting\Reports\ReportOptions;
use App\Domain\Reporting\Reports\ReportResult;
use App\Domain\Reporting\Reports\ReportTable;
use App\Domain\Reporting\Support\Units;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * `drycleaner.account_invoices` (D4, PORTAL-ADMIN §3.10, §3.6): hotel, business and agent account invoices
 * (`DryCleanAccountInvoice`) issued in the dates (a draft by the day it was made), with their totals, agent commission
 * and status. Void invoices are listed and left out of the totals. Issuing, sending and marking paid are done on the
 * till.
 */
final class AccountInvoicesReport implements ReportBuilder
{
    private const COUNTED = "i.status <> 'void'";

    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        [$start, $end] = DryCleaningReportShops::window($options);
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
        $invoices = fn (): Builder => $shops->apply(DB::table('dry_clean_account_invoices as i'), 'i')
            ->whereRaw('coalesce(i.issued_at, i.created_at) >= ?', [$start])->whereRaw('coalesce(i.issued_at, i.created_at) < ?', [$end]);

        $totals = $invoices()->select([
            Units::countIf(self::COUNTED, 'invoices'),
            Units::sumIf(self::COUNTED, 'coalesce(i.net, 0)', 2, 'net'),
            Units::sumIf(self::COUNTED, 'coalesce(i.vat, 0)', 2, 'vat'),
            Units::sumIf(self::COUNTED, 'coalesce(i.gross, 0)', 2, 'gross'),
            Units::sumIf(self::COUNTED, 'coalesce(i.agent_commission, 0)', 2, 'commission'),
            Units::sumIf("i.status = 'issued'", 'coalesce(i.gross, 0)', 2, 'unpaid'),
            Units::countIf("i.status = 'issued' AND i.due_at < '{$now}'", 'overdue'),
            DB::raw('count(*) as listed'),
        ])->first();

        $rows = $invoices()->leftJoin('customers as cu', fn (JoinClause $j) => $j->on('cu.id', '=', 'i.customer_id')->on('cu.company_id', '=', 'i.company_id'))
            ->orderByRaw('coalesce(i.issued_at, i.created_at) desc')->orderByDesc('i.id')->offset($options->offset())->limit($options->limit())
            ->get(['i.*', 'cu.name as customer'])
            ->map(fn (object $i) => [
                'number' => ReportSql::text($i->number) ?? 'Draft',
                ...($shops->many() ? ['shop' => $shops->name($i->branch_id)] : []),
                'customer' => ReportSql::text($i->customer) ?? 'Unknown customer',
                'period' => self::period($i->period_from, $i->period_to),
                'issuedAt' => ReportSql::iso($i->issued_at),
                'dueAt' => ReportSql::iso($i->due_at),
                'net' => CashLookup::money($i->net),
                'vat' => CashLookup::money($i->vat),
                'gross' => CashLookup::money($i->gross),
                'commission' => CashLookup::money($i->agent_commission),
                'status' => DryCleaningLabels::of(DryCleaningLabels::INVOICE_STATUS, $i->status),
                'overdue' => $i->status === 'issued' && $i->due_at !== null && (string) $i->due_at < $now,
                'paidAt' => ReportSql::iso($i->paid_at),
            ])->all();

        return new ReportResult([
            Figures::of('invoices', 'Invoices', (int) ($totals->invoices ?? 0), 'count', hint: 'Void ones left out'),
            Figures::of('gross', 'Invoiced', ReportSql::money($totals->gross ?? 0), hint: 'Inc VAT'),
            Figures::of('unpaid', 'Issued, not paid', ReportSql::money($totals->unpaid ?? 0), goodWhen: 'down', hint: ((int) ($totals->overdue ?? 0)).' past their due date'),
            Figures::of('commission', 'Agent commission', ReportSql::money($totals->commission ?? 0)),
        ], [new ReportTable('invoices', 'Account invoices', [
            ReportTable::col('number', 'Invoice'),
            ...($shops->many() ? [ReportTable::col('shop', 'Shop')] : []),
            ReportTable::col('customer', 'Account'),
            ReportTable::col('period', 'Period'),
            ReportTable::col('issuedAt', 'Issued', 'datetime'),
            ReportTable::col('dueAt', 'Due', 'datetime'),
            ReportTable::col('net', 'Net', 'money'),
            ReportTable::col('vat', 'VAT', 'money'),
            ReportTable::col('gross', 'Total', 'money'),
            ReportTable::col('commission', 'Commission', 'money'),
            ReportTable::col('status', 'Status'),
            ReportTable::col('overdue', 'Overdue', 'flag'),
            ReportTable::col('paidAt', 'Paid', 'datetime'),
        ], $rows, [
            'number' => 'Total', 'net' => ReportSql::money($totals->net ?? 0), 'vat' => ReportSql::money($totals->vat ?? 0),
            'gross' => ReportSql::money($totals->gross ?? 0), 'commission' => ReportSql::money($totals->commission ?? 0),
        ], 'Newest first. Totals leave void invoices out. A payment is the account\'s ledger payment with the invoice number.',
            'No account invoices in this range.', $options->export ? null : ReportTable::page((int) ($totals->listed ?? 0), $options))]);
    }

    private static function period(mixed $from, mixed $to): ?string
    {
        $day = fn (mixed $v): ?string => is_string($v) && $v !== '' ? CarbonImmutable::parse(substr($v, 0, 10), 'UTC')->format('j M Y') : null;
        $a = $day($from);
        $b = $day($to);

        return $a !== null && $b !== null ? "{$a} – {$b}" : ($a ?? $b);
    }
}
