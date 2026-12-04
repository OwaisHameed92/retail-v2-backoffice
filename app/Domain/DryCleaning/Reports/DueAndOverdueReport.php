<?php

namespace App\Domain\DryCleaning\Reports;

use App\Domain\Reporting\Reports\Figures;
use App\Domain\Reporting\Reports\ReportBuilder;
use App\Domain\Reporting\Reports\ReportOptions;
use App\Domain\Reporting\Reports\ReportResult;
use App\Domain\Reporting\Reports\ReportTable;
use App\Domain\Reporting\Support\TradingDay;
use App\Domain\Reporting\Support\Units;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * `drycleaner.due_and_overdue` (D4, PORTAL-ADMIN §3.10, §3.4): tickets still in progress whose promised collection time
 * (`readyAt`) has passed (overdue) or falls later today (due today), oldest promise first, as it stands now. A ticket
 * already on the rail (ready) is never overdue.
 */
final class DueAndOverdueReport implements ReportBuilder
{
    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');
        $endOfToday = TradingDay::window(TradingDay::today()->toDateString())[1]->format('Y-m-d H:i:s');
        $due = fn (): Builder => ReportSql::tickets($shops)->where('dry_clean_tickets.status', 'inProgress')
            ->whereNotNull('dry_clean_tickets.ready_at')->where('dry_clean_tickets.ready_at', '<', $endOfToday);

        $totals = $due()->select([
            Units::countIf("dry_clean_tickets.ready_at < '{$now}'", 'overdue'),
            Units::countIf("dry_clean_tickets.ready_at >= '{$now}'", 'today'),
            Units::sum('coalesce(dry_clean_tickets.pieces_count, 0)', 0, 'pieces'),
            Units::sum(ReportSql::BALANCE, 2, 'owed'),
        ])->first();
        $total = (int) ($totals->overdue ?? 0) + (int) ($totals->today ?? 0);

        $rows = $due()->orderBy('dry_clean_tickets.ready_at')->orderBy('dry_clean_tickets.ticket_no')
            ->offset($options->offset())->limit($options->limit())
            ->get(['dry_clean_tickets.*', DB::raw('ROUND('.ReportSql::BALANCE.' * 100) as balance')])
            ->map(fn (object $t) => [
                'ticketNo' => (int) $t->ticket_no,
                ...($shops->many() ? ['shop' => $shops->name($t->branch_id)] : []),
                'customer' => ReportSql::customer($t),
                'phone' => ReportSql::text($t->customer_phone),
                'droppedAt' => ReportSql::iso($t->dropped_at),
                'readyAt' => ReportSql::iso($t->ready_at),
                'pieces' => (int) $t->pieces_count,
                'express' => (bool) $t->is_express,
                'balance' => ReportSql::money($t->balance),
                'overdue' => (string) $t->ready_at < $now,
            ])->all();

        return new ReportResult([
            Figures::of('overdue', 'Overdue', (int) ($totals->overdue ?? 0), 'count', goodWhen: 'down', hint: 'Promised time passed, not ready yet'),
            Figures::of('today', 'Due later today', (int) ($totals->today ?? 0), 'count'),
            Figures::of('pieces', 'Pieces on these tickets', (int) ($totals->pieces ?? 0), 'count'),
            Figures::of('owed', 'Still to pay on them', ReportSql::money($totals->owed ?? 0)),
        ], [new ReportTable('tickets', 'Tickets due', [
            ReportTable::col('ticketNo', 'Ticket', 'count'),
            ...($shops->many() ? [ReportTable::col('shop', 'Shop')] : []),
            ReportTable::col('customer', 'Customer'),
            ReportTable::col('phone', 'Phone'),
            ReportTable::col('droppedAt', 'Dropped off', 'datetime'),
            ReportTable::col('readyAt', 'Promised for', 'datetime'),
            ReportTable::col('pieces', 'Pieces', 'count'),
            ReportTable::col('express', 'Express', 'flag'),
            ReportTable::col('balance', 'Still to pay', 'money'),
            ReportTable::col('overdue', 'Overdue', 'flag'),
        ], $rows, null, 'Tickets in progress promised for today or earlier, oldest promise first.', 'Nothing is due today or overdue.', $options->export ? null : ReportTable::page($total, $options))]);
    }
}
