<?php

namespace App\Domain\DryCleaning\Reports;

use App\Domain\Cash\Support\CashLookup;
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
 * `drycleaner.claims` (D4, PORTAL-ADMIN §3.10, §3.8): damage, loss and not-done claims (`DryCleanClaim`) opened in the
 * dates, by kind, with what was paid. "Paid" is the amount of a claim settled by refund, compensation or a price cut.
 */
final class ClaimsReport implements ReportBuilder
{
    private const PAID = "c.remedy IN ('refund', 'compensation', 'priceReduction') AND c.status IN ('accepted', 'closed')";

    private const OPEN = "c.status IN ('open', 'offered')";

    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        [$start, $end] = DryCleaningReportShops::window($options);
        $claims = fn (): Builder => $shops->apply(DB::table('dry_clean_claims as c'), 'c')->where('c.opened_at', '>=', $start)->where('c.opened_at', '<', $end);
        $sums = [Units::countIf(self::OPEN, 'still_open'), Units::sumIf(self::PAID, 'coalesce(c.amount, 0)', 2, 'paid'), Units::sum('coalesce(c.declared_value, 0)', 2, 'declared')];

        $totals = $claims()->selectRaw('count(*) as claims')->addSelect($sums)->first();
        $count = (int) ($totals->claims ?? 0);

        $byKind = $claims()->groupBy('c.kind')->select(['c.kind', DB::raw('count(*) as claims'), ...$sums])->orderByDesc('claims')->get()
            ->map(fn (object $r) => [
                'kind' => DryCleaningLabels::of(DryCleaningLabels::CLAIM_KIND, $r->kind), 'claims' => (int) $r->claims,
                'open' => (int) $r->still_open, 'declared' => ReportSql::money($r->declared), 'paid' => ReportSql::money($r->paid),
            ])->all();

        $rows = $claims()->leftJoin('dry_clean_tickets as t', fn (JoinClause $j) => $j->on('t.id', '=', 'c.ticket_id')->on('t.company_id', '=', 'c.company_id'))
            ->orderByDesc('c.opened_at')->orderByDesc('c.id')->offset($options->offset())->limit($options->limit())
            ->get(['c.*', 't.ticket_no', 't.customer_name'])
            ->map(fn (object $c) => [
                'openedAt' => ReportSql::iso($c->opened_at),
                ...($shops->many() ? ['shop' => $shops->name($c->branch_id)] : []),
                'ticketNo' => $c->ticket_no !== null ? (int) $c->ticket_no : null,
                'customer' => ReportSql::customer($c),
                'kind' => DryCleaningLabels::of(DryCleaningLabels::CLAIM_KIND, $c->kind),
                'status' => DryCleaningLabels::of(DryCleaningLabels::CLAIM_STATUS, $c->status),
                'remedy' => $c->remedy !== null && $c->remedy !== '' ? DryCleaningLabels::of(DryCleaningLabels::CLAIM_REMEDY, $c->remedy) : null,
                'declared' => CashLookup::money($c->declared_value),
                'amount' => CashLookup::money($c->amount),
                'closedAt' => ReportSql::iso($c->closed_at),
            ])->all();

        return new ReportResult([
            Figures::of('claims', 'Claims opened', $count, 'count', goodWhen: 'down'),
            Figures::of('open', 'Still open', (int) ($totals->still_open ?? 0), 'count', goodWhen: 'down'),
            Figures::of('paid', 'Paid out', ReportSql::money($totals->paid ?? 0), goodWhen: 'down', hint: 'Refunds, compensation, price cuts'),
            Figures::of('declared', 'Declared value', ReportSql::money($totals->declared ?? 0)),
        ], [
            new ReportTable('kinds', 'By kind', [
                ReportTable::col('kind', 'Kind'),
                ReportTable::col('claims', 'Claims', 'count'),
                ReportTable::col('open', 'Still open', 'count'),
                ReportTable::col('declared', 'Declared value', 'money'),
                ReportTable::col('paid', 'Paid out', 'money'),
            ], $byKind, null, null, 'No claims were opened in this range.'),
            new ReportTable('claims', 'Claims', [
                ReportTable::col('openedAt', 'Opened', 'datetime'),
                ...($shops->many() ? [ReportTable::col('shop', 'Shop')] : []),
                ReportTable::col('ticketNo', 'Ticket', 'count'),
                ReportTable::col('customer', 'Customer'),
                ReportTable::col('kind', 'Kind'),
                ReportTable::col('status', 'Status'),
                ReportTable::col('remedy', 'Remedy'),
                ReportTable::col('declared', 'Declared value', 'money'),
                ReportTable::col('amount', 'Amount', 'money'),
                ReportTable::col('closedAt', 'Closed', 'datetime'),
            ], $rows, null, 'Newest first.', 'No claims were opened in this range.', $options->export ? null : ReportTable::page($count, $options)),
        ]);
    }
}
