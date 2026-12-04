<?php

namespace App\Domain\DryCleaning\Reports;

use App\Domain\DryCleaning\Support\TicketSql;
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
 * `drycleaner.pieces_in_store` (D4, PORTAL-ADMIN §3.10): the pieces of open tickets (in progress or ready) still in the
 * shop, neither collected nor disposed of, by stage, by service and by shop, as it stands now.
 */
final class PiecesInStoreReport implements ReportBuilder
{
    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        $totals = $this->pieces($shops)->selectRaw('count(*) as pieces, count(distinct p.ticket_id) as tickets')
            ->addSelect([Units::countIf('p.is_express = 1', 'express'), Units::sum('coalesce(p.price, 0)', 2, 'value')])->first();

        $byStage = $this->pieces($shops)->groupBy('p.stage')
            ->select(['p.stage', DB::raw('count(*) as pieces'), DB::raw('count(distinct p.ticket_id) as tickets'), Units::countIf('p.is_express = 1', 'express'), Units::sum('coalesce(p.price, 0)', 2, 'value')])
            ->get()->sortBy(fn (object $r) => array_flip(array_keys(DryCleaningLabels::STAGE))[(string) $r->stage] ?? 99)
            ->map(fn (object $r) => [
                'stage' => DryCleaningLabels::of(DryCleaningLabels::STAGE, $r->stage),
                'pieces' => (int) $r->pieces, 'tickets' => (int) $r->tickets, 'express' => (int) $r->express, 'value' => ReportSql::money($r->value),
            ])->values()->all();

        $byService = $this->pieces($shops)->groupBy('p.service')
            ->select(['p.service', DB::raw('count(*) as pieces'), Units::sum('coalesce(p.price, 0)', 2, 'value')])
            ->orderByDesc('pieces')->get()
            ->map(fn (object $r) => ['service' => DryCleaningLabels::service($r->service), 'pieces' => (int) $r->pieces, 'value' => ReportSql::money($r->value)])->all();

        $tables = [
            new ReportTable('stages', 'By stage', [
                ReportTable::col('stage', 'Stage'),
                ReportTable::col('pieces', 'Pieces', 'count'),
                ReportTable::col('tickets', 'Tickets', 'count'),
                ReportTable::col('express', 'Express pieces', 'count'),
                ReportTable::col('value', 'Value', 'money'),
            ], $byStage, null, 'Where each piece is now, from the last stage the till recorded.', 'No pieces in the shop.'),
            new ReportTable('services', 'By service', [
                ReportTable::col('service', 'Service'),
                ReportTable::col('pieces', 'Pieces', 'count'),
                ReportTable::col('value', 'Value', 'money'),
            ], $byService, null, null, 'No pieces in the shop.'),
        ];

        if ($shops->many()) {
            $tables[] = new ReportTable('shops', 'By shop', [
                ReportTable::col('shop', 'Shop'),
                ReportTable::col('pieces', 'Pieces', 'count'),
                ReportTable::col('tickets', 'Tickets', 'count'),
            ], $this->pieces($shops)->groupBy('p.branch_id')->select(['p.branch_id', DB::raw('count(*) as pieces'), DB::raw('count(distinct p.ticket_id) as tickets')])
                ->orderByDesc('pieces')->get()
                ->map(fn (object $r) => ['shop' => $shops->name($r->branch_id), 'pieces' => (int) $r->pieces, 'tickets' => (int) $r->tickets])->all(), null, null, 'No pieces in the shop.');
        }

        return new ReportResult([
            Figures::of('pieces', 'Pieces in store', (int) ($totals->pieces ?? 0), 'count'),
            Figures::of('tickets', 'Open tickets', (int) ($totals->tickets ?? 0), 'count'),
            Figures::of('express', 'Express pieces', (int) ($totals->express ?? 0), 'count'),
            Figures::of('value', 'Value of the work', ReportSql::money($totals->value ?? 0), hint: 'At the ticket prices'),
        ], $tables, null, ['As the tills last sent it. A piece counts until it is collected or disposed of.']);
    }

    /** Pieces of open tickets still in the shop. */
    private function pieces(DryCleaningReportShops $shops): Builder
    {
        return $shops->apply(DB::table('dry_clean_pieces as p'), 'p')
            ->join('dry_clean_tickets as t', fn (JoinClause $j) => $j->on('t.id', '=', 'p.ticket_id')->on('t.company_id', '=', 'p.company_id'))
            ->whereNull('t.deleted_at')->whereIn('t.status', TicketSql::OPEN)
            ->whereNull('p.collected_at')->whereNull('p.disposed_at')
            ->where(fn (Builder $q) => $q->whereNull('p.is_collected')->orWhere('p.is_collected', 0));
    }
}
