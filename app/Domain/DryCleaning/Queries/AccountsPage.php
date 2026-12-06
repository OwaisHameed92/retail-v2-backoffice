<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Support\DryCleaningRows as Rows;
use App\Domain\Shared\Support\Money;
use App\Domain\Shared\Support\TableQuery;
use App\Domain\TillData\Models\Customer;
use App\Domain\TillData\Models\DryCleanAccount;
use App\Domain\TillData\Models\DryCleanAccountInvoice;
use App\Domain\TillData\Models\DryCleanAccountPrice;
use App\Domain\TillData\Models\DryCleanAccountPriceList;
use App\Domain\TillData\Models\DryCleanItemDetail;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Accounts screen (D3, PORTAL-ADMIN §3.6): business accounts and their price lists (company-wide, editable) and the
 * account invoices (each shop's, read only). An invoice's paid amount is read from the customer ledger: the
 * `payment` rows whose note is the invoice number (README §4); making, issuing, sending, voiding and marking paid (D5d)
 * stay on the till.
 */
final class AccountsPage
{
    public const INVOICE_STATUSES = ['draft', 'issued', 'paid', 'void'];

    /**
     * @return array<string, mixed>
     */
    public static function for(DryCleaningRequest $request, DryCleaningFilters $filters): array
    {
        $lists = DryCleanAccountPriceList::query()->orderBy('name')->get();
        $names = $lists->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        $accounts = DryCleanAccount::query()->get();
        $customers = Customer::query()->whereKey($accounts->pluck('customer_id')->all())->get(['id', 'name', 'phone', 'credit_limit'])->keyBy('id');
        $prices = DryCleanAccountPrice::query()->get()->groupBy('price_list_id');

        return [
            'accounts' => $accounts->map(fn (DryCleanAccount $a) => [
                'id' => (string) $a->id, 'customerId' => (string) $a->customer_id,
                'customerName' => (string) ($customers[$a->customer_id]->name ?? 'Unknown customer'),
                'creditLimit' => CashLookup::money($customers[$a->customer_id]->credit_limit ?? null),
                'kind' => Rows::value($a, 'kind'), 'priceListId' => Rows::text($a->price_list_id), 'priceList' => $names[(string) $a->price_list_id] ?? null,
                'invoiceDayOfMonth' => (int) $a->getRawOriginal('invoice_day_of_month'), 'paymentTermsDays' => (int) $a->getRawOriginal('payment_terms_days'),
                'agentCommissionPercent' => rtrim(rtrim((string) ($a->agent_commission_percent ?? '0'), '0'), '.') ?: '0',
                'poRequired' => (bool) $a->po_required, 'contactName' => Rows::text($a->contact_name), 'invoiceEmail' => Rows::text($a->invoice_email),
                'isActive' => (bool) $a->is_active,
            ])->sortBy('customerName', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'priceLists' => $lists->map(fn (DryCleanAccountPriceList $l) => [
                'id' => (string) $l->id, 'name' => (string) $l->name, 'notes' => Rows::text($l->notes), 'isActive' => (bool) $l->is_active,
                'accounts' => $accounts->where('price_list_id', $l->id)->count(),
                'prices' => ($prices[$l->id] ?? collect())->map(fn (DryCleanAccountPrice $p) => [
                    'productId' => (string) $p->product_id, 'price' => CashLookup::money($p->price) ?? '0.00', 'expressPrice' => CashLookup::money($p->getRawOriginal('express_price')),
                ])->values()->all(),
            ])->values()->all(),
            'items' => DryCleanItemDetail::query()->join('products', 'products.id', '=', 'dry_clean_item_details.product_id')->whereNull('products.deleted_at')
                ->orderBy('products.name')->get(['dry_clean_item_details.product_id', 'products.name', 'products.sell_price', 'products.is_active'])
                ->map(fn (DryCleanItemDetail $i) => ['productId' => (string) $i->product_id, 'name' => (string) $i->getAttribute('name'), 'price' => CashLookup::money($i->getAttribute('sell_price')) ?? '0.00', 'isActive' => (bool) $i->getAttribute('is_active')])
                ->values()->all(),
            'invoices' => self::invoices($request, $filters),
            'invoiceStatus' => $request->choice('invoiceStatus', self::INVOICE_STATUSES),
            'candidates' => self::candidates((string) $request->query('find', '')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function invoices(DryCleaningRequest $request, DryCleaningFilters $filters): array
    {
        $status = $request->choice('invoiceStatus', self::INVOICE_STATUSES);
        $rows = $filters->scope(DryCleanAccountInvoice::query())->select('dry_clean_account_invoices.*')
            ->selectSub(DB::table('customers')->select('name')->whereColumn('customers.id', 'dry_clean_account_invoices.customer_id')->limit(1), 'customer_name')
            ->selectSub(DB::table('customer_transactions')->selectRaw('coalesce(sum(abs(amount)), 0)')->where('type', 'payment')->whereNull('deleted_at')
                ->whereColumn('customer_transactions.company_id', 'dry_clean_account_invoices.company_id')
                ->whereColumn('customer_transactions.customer_id', 'dry_clean_account_invoices.customer_id')
                ->whereColumn('customer_transactions.note', 'dry_clean_account_invoices.number'), 'paid_amount')
            ->selectSub(DB::table('dry_clean_account_invoice_lines')->selectRaw('count(*)')->whereNull('deleted_at')
                ->whereColumn('dry_clean_account_invoice_lines.invoice_id', 'dry_clean_account_invoices.id'), 'lines_count')
            ->selectSub(DB::table('dry_clean_accounts')->select('invoice_email')->whereNull('deleted_at')
                ->whereColumn('dry_clean_accounts.company_id', 'dry_clean_account_invoices.company_id')
                ->whereColumn('dry_clean_accounts.customer_id', 'dry_clean_account_invoices.customer_id')->limit(1), 'account_email')
            ->when($status !== null, fn (Builder $q) => $q->where('dry_clean_account_invoices.status', $status));

        return TableQuery::from($request)->sortable(['issued_at', 'due_at'])->defaultSort('issued_at', 'desc')->defaultPerPage(25)
            ->paginate($rows, fn (DryCleanAccountInvoice $i) => [
                'id' => (string) $i->id, 'number' => (string) $i->number, 'customerName' => Rows::text($i->getAttribute('customer_name')),
                'shop' => $filters->shopName($i->branch_id), 'periodFrom' => substr((string) $i->getRawOriginal('period_from'), 0, 10) ?: null,
                'periodTo' => substr((string) $i->getRawOriginal('period_to'), 0, 10) ?: null, 'issuedAt' => Rows::at($i, 'issued_at'),
                'dueAt' => Rows::at($i, 'due_at'), 'net' => CashLookup::money($i->net) ?? '0.00', 'vat' => CashLookup::money($i->vat) ?? '0.00',
                'gross' => CashLookup::money($i->gross) ?? '0.00', 'agentCommission' => CashLookup::money($i->agent_commission),
                'status' => Rows::value($i, 'status'), 'sentAt' => Rows::at($i, 'sent_at'),
                'paid' => Money::normalise($i->getAttribute('paid_amount') ?? '0'),
                // D5d: what the invoice request forms need.
                'shopId' => (string) $i->branch_id, 'rowVersion' => (int) $i->row_version, 'note' => Rows::text($i->note),
                'lines' => (int) $i->getAttribute('lines_count'), 'accountEmail' => Rows::text($i->getAttribute('account_email')),
            ]);
    }

    /**
     * Customers to open an account for (typed in the account dialog): not anonymised, not already holding one.
     *
     * @return list<array{id: string, name: string, phone: string|null}>
     */
    private static function candidates(string $find): array
    {
        $find = trim($find);

        if (mb_strlen($find) < 2) {
            return [];
        }

        return Customer::query()->whereNull('anonymised_at')
            ->whereNotIn('id', DryCleanAccount::query()->select('customer_id'))
            ->where(fn (Builder $q) => $q->where('name', 'like', "%{$find}%")->orWhere('phone', 'like', "%{$find}%")->orWhere('card_no', 'like', "%{$find}%"))
            ->orderBy('name')->limit(20)->get(['id', 'name', 'phone'])
            ->map(fn (Customer $c) => ['id' => (string) $c->id, 'name' => (string) $c->name, 'phone' => Rows::text($c->phone)])->values()->all();
    }
}
