<?php

namespace App\Domain\DryCleaning\Reports;

use App\Domain\Reporting\Reports\Figures;
use App\Domain\Reporting\Reports\ReportBuilder;
use App\Domain\Reporting\Reports\ReportOptions;
use App\Domain\Reporting\Reports\ReportResult;
use App\Domain\Reporting\Reports\ReportTable;
use App\Domain\Reporting\Support\Units;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * `drycleaner.takings_by_service` (D4, PORTAL-ADMIN §3.10, README §4): what the collections took, by service and by
 * garment. A collection is an ordinary completed sale of the pieces' lines (a piece's `collectedSaleId`), so its lines
 * are grouped by their price-list item's service (`DryCleanItemDetail`); a line with no item (a ticket charge) is "Other
 * charges". Gross = line `goodsTotal`, net = gross − `vatAmount` (DASHBOARD.md). Deposits taken in the dates are shown
 * apart, never as sales: they become sales when the ticket is collected.
 */
final class TakingsByServiceReport implements ReportBuilder
{
    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        [$start, $end] = DryCleaningReportShops::window($options);
        $collections = DB::table('dry_clean_pieces')->select('collected_sale_id')->where('company_id', $shops->companyId)
            ->whereNotNull('collected_sale_id')->whereNull('deleted_at');
        $lines = fn (): Builder => DB::table('sale_lines as l')
            ->join('sales as s', fn (JoinClause $j) => $j->on('s.id', '=', 'l.sale_id')->on('s.company_id', '=', 'l.company_id'))
            ->leftJoin('dry_clean_item_details as d', fn (JoinClause $j) => $j->on('d.product_id', '=', 'l.product_id')->on('d.company_id', '=', 'l.company_id')->whereNull('d.deleted_at'))
            ->where('s.company_id', $shops->companyId)->whereIn('s.branch_id', array_keys($shops->shops))
            ->whereNull('s.deleted_at')->whereNull('l.deleted_at')
            ->where('s.status', 'completed')->where('s.completed_at', '>=', $start)->where('s.completed_at', '<', $end)
            ->whereIn('s.id', $collections);
        $sums = [Units::sum('coalesce(l.base_qty, l.qty, 0)', 4, 'qty'), Units::sum('coalesce(l.goods_total, 0)', 2, 'gross'), Units::sum('coalesce(l.vat_amount, 0)', 2, 'vat')];

        $totals = $lines()->selectRaw('count(distinct s.id) as sales')->addSelect($sums)->first();
        $gross = ReportSql::money($totals->gross ?? 0);
        $net = Units::decimal(Units::sub(Units::of($totals->gross ?? 0), Units::of($totals->vat ?? 0)), 2);
        $row = fn (object $r): array => [
            'qty' => Units::decimal(Units::of($r->qty), 4),
            'net' => Units::decimal(Units::sub(Units::of($r->gross), Units::of($r->vat)), 2),
            'vat' => ReportSql::money($r->vat),
            'gross' => ReportSql::money($r->gross),
            'share' => Figures::percent(ReportSql::money($r->gross), $gross),
        ];

        $byService = $lines()->groupBy('d.service')->select(['d.service', ...$sums])->orderByDesc('gross')->get()
            ->map(fn (object $r) => ['service' => DryCleaningLabels::service($r->service, 'Other charges'), ...$row($r)])->all();
        $byItem = $lines()->groupBy('d.service', 'l.name')->select(['d.service', 'l.name', ...$sums])->orderByDesc('gross')->limit($options->export ? 20000 : 200)->get()
            ->map(fn (object $r) => ['service' => DryCleaningLabels::service($r->service, 'Other charges'), 'item' => ReportSql::text($r->name) ?? 'Unnamed', ...$row($r)])->all();

        $deposits = $shops->apply(DB::table('customer_order_payments as cop'), 'cop')
            ->whereIn('cop.kind', ['deposit', 'partPayment'])->where('cop.at', '>=', $start)->where('cop.at', '<', $end)
            ->whereIn('cop.order_id', DB::table('dry_clean_tickets')->select('customer_order_id')->where('company_id', $shops->companyId)->whereNull('deleted_at'))
            ->selectRaw('count(*) as payments')->addSelect([Units::sum('cop.amount', 2, 'amount')])->first();

        $money = [
            ReportTable::col('qty', 'Items', 'qty'),
            ReportTable::col('net', 'Net', 'money'),
            ReportTable::col('vat', 'VAT', 'money'),
            ReportTable::col('gross', 'Takings', 'money'),
            ReportTable::col('share', 'Share', 'percent'),
        ];

        return new ReportResult([
            Figures::of('gross', 'Takings from collections', $gross, hint: 'Inc VAT'),
            Figures::of('net', 'Net of VAT', $net),
            Figures::of('sales', 'Collections', (int) ($totals->sales ?? 0), 'count'),
            Figures::of('deposits', 'Deposits taken', ReportSql::money($deposits->amount ?? 0), hint: ((int) ($deposits->payments ?? 0)).' payments, not sales'),
        ], [
            new ReportTable('services', 'By service', [ReportTable::col('service', 'Service'), ...$money], $byService, [
                'service' => 'Total', 'qty' => Units::decimal(Units::of($totals->qty ?? 0), 4), 'net' => $net, 'vat' => ReportSql::money($totals->vat ?? 0), 'gross' => $gross, 'share' => null,
            ], null, 'Nothing was collected in this range.'),
            new ReportTable('items', 'By garment', [ReportTable::col('service', 'Service'), ReportTable::col('item', 'Garment'), ...$money], $byItem, null,
                $options->export ? null : 'The 200 best-selling garments; the CSV has them all.', 'Nothing was collected in this range.'),
        ], null, ['A ticket is a sale when it is collected, at the ticket price. Deposits and part payments are money held for the customer, shown apart.']);
    }
}
