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
 * `drycleaner.disposals` (D4, PORTAL-ADMIN §3.10, §3.7): uncollected goods sold, given away, destroyed or returned late
 * (`DryCleanDisposal`) in the dates, with what the sale raised, the costs, and what is owed back to the customer and
 * whether it was paid out. Disposal is always a person's step on the till.
 */
final class DisposalsReport implements ReportBuilder
{
    private const UNPAID = 'd.owed_to_customer > 0.005 AND d.paid_out_at IS NULL';

    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        [$start, $end] = DryCleaningReportShops::window($options);
        $disposals = fn (): Builder => $shops->apply(DB::table('dry_clean_disposals as d'), 'd')->where('d.at', '>=', $start)->where('d.at', '<', $end);
        $sums = [
            Units::sum('coalesce(d.proceeds, 0)', 2, 'proceeds'), Units::sum('coalesce(d.costs, 0)', 2, 'costs'),
            Units::sum('coalesce(d.amount_owed_by_customer, 0)', 2, 'owed_by'), Units::sum('coalesce(d.owed_to_customer, 0)', 2, 'owed_to'),
        ];

        $totals = $disposals()->selectRaw('count(*) as disposals')->addSelect([...$sums, Units::sumIf(self::UNPAID, 'd.owed_to_customer', 2, 'unpaid')])->first();
        $count = (int) ($totals->disposals ?? 0);

        $rows = $disposals()->leftJoin('dry_clean_tickets as t', fn (JoinClause $j) => $j->on('t.id', '=', 'd.ticket_id')->on('t.company_id', '=', 'd.company_id'))
            ->orderByDesc('d.at')->orderByDesc('d.id')->offset($options->offset())->limit($options->limit())
            ->get(['d.*', 't.ticket_no', 't.customer_name'])
            ->map(fn (object $d) => [
                'at' => ReportSql::iso($d->at),
                ...($shops->many() ? ['shop' => $shops->name($d->branch_id)] : []),
                'ticketNo' => $d->ticket_no !== null ? (int) $d->ticket_no : null,
                'customer' => ReportSql::customer($d),
                'kind' => DryCleaningLabels::of(DryCleaningLabels::DISPOSAL_KIND, $d->kind),
                'pieces' => count(array_filter(explode(',', (string) $d->piece_ids), fn (string $id) => trim($id) !== '')),
                'proceeds' => CashLookup::money($d->proceeds) ?? '0.00',
                'costs' => CashLookup::money($d->costs) ?? '0.00',
                'owedBy' => CashLookup::money($d->amount_owed_by_customer) ?? '0.00',
                'owedTo' => CashLookup::money($d->owed_to_customer) ?? '0.00',
                'paidOutAt' => ReportSql::iso($d->paid_out_at),
            ])->all();

        $byKind = $disposals()->groupBy('d.kind')->select(['d.kind', DB::raw('count(*) as disposals'), ...$sums])->orderByDesc('disposals')->get()
            ->map(fn (object $r) => [
                'kind' => DryCleaningLabels::of(DryCleaningLabels::DISPOSAL_KIND, $r->kind), 'disposals' => (int) $r->disposals,
                'proceeds' => ReportSql::money($r->proceeds), 'costs' => ReportSql::money($r->costs), 'owedTo' => ReportSql::money($r->owed_to),
            ])->all();

        return new ReportResult([
            Figures::of('disposals', 'Disposals', $count, 'count'),
            Figures::of('proceeds', 'Raised by sales', ReportSql::money($totals->proceeds ?? 0)),
            Figures::of('owedTo', 'Owed back to customers', ReportSql::money($totals->owed_to ?? 0)),
            Figures::of('unpaid', 'Owed back, not paid out yet', ReportSql::money($totals->unpaid ?? 0), goodWhen: 'down'),
        ], [
            new ReportTable('kinds', 'By kind', [
                ReportTable::col('kind', 'Kind'),
                ReportTable::col('disposals', 'Disposals', 'count'),
                ReportTable::col('proceeds', 'Raised', 'money'),
                ReportTable::col('costs', 'Costs', 'money'),
                ReportTable::col('owedTo', 'Owed back', 'money'),
            ], $byKind, null, null, 'Nothing was disposed of in this range.'),
            new ReportTable('disposals', 'Disposals', [
                ReportTable::col('at', 'When', 'datetime'),
                ...($shops->many() ? [ReportTable::col('shop', 'Shop')] : []),
                ReportTable::col('ticketNo', 'Ticket', 'count'),
                ReportTable::col('customer', 'Customer'),
                ReportTable::col('kind', 'Kind'),
                ReportTable::col('pieces', 'Pieces', 'count'),
                ReportTable::col('proceeds', 'Raised', 'money'),
                ReportTable::col('costs', 'Costs', 'money'),
                ReportTable::col('owedBy', 'Customer owed', 'money'),
                ReportTable::col('owedTo', 'Owed back', 'money'),
                ReportTable::col('paidOutAt', 'Paid out', 'datetime'),
            ], $rows, [
                'customer' => 'Total', 'proceeds' => ReportSql::money($totals->proceeds ?? 0), 'costs' => ReportSql::money($totals->costs ?? 0),
                'owedBy' => ReportSql::money($totals->owed_by ?? 0), 'owedTo' => ReportSql::money($totals->owed_to ?? 0),
            ], 'Newest first. "Customer owed" is what the ticket still owed; "Owed back" is what the sale raised over that and the costs.',
                'Nothing was disposed of in this range.', $options->export ? null : ReportTable::page($count, $options)),
        ]);
    }
}
