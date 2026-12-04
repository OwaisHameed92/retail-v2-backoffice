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
use Illuminate\Support\Facades\DB;

/**
 * `drycleaner.production` (D4, PORTAL-ADMIN §3.10): the pieces' stage moves (`DryCleanPieceEvent`) in the dates, by the
 * stage moved to, by staff member and by shop.
 */
final class ProductionReport implements ReportBuilder
{
    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        [$start, $end] = DryCleaningReportShops::window($options);
        $moves = fn (): Builder => $shops->apply(DB::table('dry_clean_piece_events as e'), 'e')->where('e.at', '>=', $start)->where('e.at', '<', $end);

        $totals = $moves()->selectRaw('count(*) as moves, count(distinct e.piece_id) as pieces')
            ->addSelect([Units::countIf("e.to_stage = 'ready'", 'ready'), Units::countIf("e.to_stage = 'atPlant'", 'plant'), Units::countIf("e.to_stage = 'collected'", 'collected')])->first();

        $order = array_flip(array_keys(DryCleaningLabels::STAGE));
        $byStage = $moves()->groupBy('e.to_stage')->select(['e.to_stage', DB::raw('count(*) as moves'), DB::raw('count(distinct e.piece_id) as pieces')])->get()
            ->sortBy(fn (object $r) => $order[(string) $r->to_stage] ?? 99)
            ->map(fn (object $r) => ['stage' => DryCleaningLabels::of(DryCleaningLabels::STAGE, $r->to_stage), 'moves' => (int) $r->moves, 'pieces' => (int) $r->pieces])->values()->all();

        $staff = $moves()->groupBy('e.user_id')
            ->select(['e.user_id', DB::raw('max(e.user_name) as user_name'), DB::raw('count(*) as moves'), DB::raw('count(distinct e.piece_id) as pieces'), Units::countIf("e.to_stage = 'ready'", 'ready')])
            ->orderByDesc('moves')->get();
        $names = CashLookup::staff($staff->pluck('user_id'));
        $byStaff = $staff->map(fn (object $r) => [
            'staff' => ReportSql::text($r->user_name) ?? $names[(string) $r->user_id] ?? 'Unknown',
            'moves' => (int) $r->moves, 'pieces' => (int) $r->pieces, 'ready' => (int) $r->ready,
        ])->all();

        $tables = [
            new ReportTable('stages', 'By stage moved to', [
                ReportTable::col('stage', 'Moved to'),
                ReportTable::col('moves', 'Moves', 'count'),
                ReportTable::col('pieces', 'Pieces', 'count'),
            ], $byStage, null, null, 'No pieces moved in this range.'),
            new ReportTable('staff', 'By staff member', [
                ReportTable::col('staff', 'Staff member'),
                ReportTable::col('moves', 'Moves', 'count'),
                ReportTable::col('pieces', 'Pieces', 'count'),
                ReportTable::col('ready', 'Made ready', 'count'),
            ], $byStaff, null, 'Who moved each piece, as the till recorded it.', 'No pieces moved in this range.'),
        ];

        if ($shops->many()) {
            $tables[] = new ReportTable('shops', 'By shop', [
                ReportTable::col('shop', 'Shop'),
                ReportTable::col('moves', 'Moves', 'count'),
                ReportTable::col('ready', 'Made ready', 'count'),
            ], $moves()->groupBy('e.branch_id')->select(['e.branch_id', DB::raw('count(*) as moves'), Units::countIf("e.to_stage = 'ready'", 'ready')])->orderByDesc('moves')->get()
                ->map(fn (object $r) => ['shop' => $shops->name($r->branch_id), 'moves' => (int) $r->moves, 'ready' => (int) $r->ready])->all(), null, null, 'No pieces moved in this range.');
        }

        return new ReportResult([
            Figures::of('moves', 'Stage moves', (int) ($totals->moves ?? 0), 'count'),
            Figures::of('pieces', 'Pieces moved', (int) ($totals->pieces ?? 0), 'count'),
            Figures::of('ready', 'Made ready', (int) ($totals->ready ?? 0), 'count'),
            Figures::of('plant', 'Sent to a plant', (int) ($totals->plant ?? 0), 'count'),
            Figures::of('collected', 'Collected', (int) ($totals->collected ?? 0), 'count'),
        ], $tables);
    }
}
