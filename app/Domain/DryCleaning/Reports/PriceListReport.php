<?php

namespace App\Domain\DryCleaning\Reports;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\Reporting\Reports\Figures;
use App\Domain\Reporting\Reports\ReportBuilder;
use App\Domain\Reporting\Reports\ReportOptions;
use App\Domain\Reporting\Reports\ReportResult;
use App\Domain\Reporting\Reports\ReportTable;
use App\Domain\Shared\Support\Money;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * `drycleaner.price_list` (D4, PORTAL-ADMIN §3.10, §3.1–§3.2): the price list as the till prints it (price list and
 * counter card) — the live items by service with price, express price, ready in and how they are priced, and the
 * active upcharges. Company-wide rows: the same for every shop. Prices are the list prices (`Product.sellPrice`).
 */
final class PriceListReport implements ReportBuilder
{
    public const DMCC = 'Every price and extra charge here prints on the price list and shows in the live total on the till, so customers see the full price up front (DMCC Act 2024).';

    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        $order = array_flip(array_keys(DryCleaningLabels::SERVICE));
        $items = DB::table('dry_clean_item_details as d')
            ->join('products as p', fn (JoinClause $j) => $j->on('p.id', '=', 'd.product_id')->on('p.company_id', '=', 'd.company_id'))
            ->where('d.company_id', $shops->companyId)->whereNull('d.deleted_at')->whereNull('p.deleted_at')->where('p.is_active', true)
            ->orderBy('d.sort_order')->orderBy('p.name')
            ->get(['d.*', 'p.name', 'p.sell_price'])
            ->sortBy(fn (object $r) => $order[(string) $r->service] ?? 99, SORT_REGULAR)
            ->map(fn (object $r) => [
                'service' => DryCleaningLabels::service($r->service),
                'item' => (string) $r->name,
                'pieces' => (int) ($r->pieces_per_item ?? 1),
                'price' => CashLookup::money($r->sell_price) ?? '0.00',
                'pricedBy' => DryCleaningLabels::of(DryCleaningLabels::PRICED_BY, $r->priced_by, 'Piece'),
                'expressPrice' => CashLookup::money($r->express_price),
                'readyIn' => self::days($r->turnaround_days),
                'expressReadyIn' => $r->express_turnaround_days !== null ? self::days($r->express_turnaround_days) : null,
                'notPriced' => Money::isZero($r->sell_price ?? '0'),
            ])->values()->all();

        $upcharges = DB::table('dry_clean_upcharges as u')->where('u.company_id', $shops->companyId)->whereNull('u.deleted_at')->where('u.is_active', true)
            ->orderBy('u.sort_order')->orderBy('u.name')->get()
            ->map(fn (object $u) => [
                'name' => (string) $u->name,
                'kind' => DryCleaningLabels::of(DryCleaningLabels::UPCHARGE_KIND, $u->kind),
                'amount' => $u->kind === 'percent' ? rtrim(rtrim(Money::normalise($u->amount ?? '0'), '0'), '.').'%' : '£'.(CashLookup::money($u->amount) ?? '0.00'),
                'services' => self::services($u->services),
                'express' => (bool) $u->is_express,
            ])->all();

        $notPriced = count(array_filter($items, fn (array $i) => $i['notPriced']));

        return new ReportResult([
            Figures::of('items', 'Items', count($items), 'count'),
            Figures::of('notPriced', 'Not priced yet', $notPriced, 'count', goodWhen: 'down', hint: 'Price £0.00'),
            Figures::of('upcharges', 'Upcharges', count($upcharges), 'count'),
        ], [
            new ReportTable('items', 'Items', [
                ReportTable::col('service', 'Service'),
                ReportTable::col('item', 'Item'),
                ReportTable::col('pieces', 'Pieces', 'count'),
                ReportTable::col('price', 'Price', 'money'),
                ReportTable::col('pricedBy', 'Priced by'),
                ReportTable::col('expressPrice', 'Express price', 'money'),
                ReportTable::col('readyIn', 'Ready in'),
                ReportTable::col('expressReadyIn', 'Express ready in'),
                ReportTable::col('notPriced', 'Not priced yet', 'flag'),
            ], $items, null, 'Prices inc VAT. An empty express price means the express upcharge applies.', 'The price list is empty.'),
            new ReportTable('upcharges', 'Upcharges', [
                ReportTable::col('name', 'Upcharge'),
                ReportTable::col('kind', 'Charged'),
                ReportTable::col('amount', 'Amount'),
                ReportTable::col('services', 'Applies to'),
                ReportTable::col('express', 'Express charge', 'flag'),
            ], $upcharges, null, null, 'No upcharges.'),
        ], null, [self::DMCC]);
    }

    private static function days(mixed $days): string
    {
        $n = (int) $days;

        return $n === 0 ? 'Same day' : ($n === 1 ? '1 day' : "{$n} days");
    }

    /** Stored as comma-separated service names (`DryClean,Laundry`); empty = every service. */
    private static function services(mixed $stored): string
    {
        $names = array_values(array_filter(array_map('trim', explode(',', (string) $stored)), fn (string $s) => $s !== ''));

        return $names === [] ? 'Every service' : implode(', ', array_map(fn (string $s) => DryCleaningLabels::service($s), $names));
    }
}
