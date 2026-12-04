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

/**
 * `drycleaner.tickets_by_staff` (D4, PORTAL-ADMIN §3.10): tickets and pieces taken in during the dates (`droppedAt`), by
 * the staff member who wrote the ticket (`createdByUserId`), with their value at the ticket prices. The till's cashier
 * filter is the table itself: one row a staff member (and shop, across shops). Cancelled tickets are counted apart and
 * left out of the value.
 */
final class TicketsByStaffReport implements ReportBuilder
{
    private const LIVE = "dry_clean_tickets.status <> 'cancelled'";

    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        [$start, $end] = DryCleaningReportShops::window($options);
        $tickets = fn (): Builder => ReportSql::tickets($shops)->where('dry_clean_tickets.dropped_at', '>=', $start)->where('dry_clean_tickets.dropped_at', '<', $end);
        $sums = [
            Units::countIf(self::LIVE, 'tickets'),
            Units::sumIf(self::LIVE, 'coalesce(dry_clean_tickets.pieces_count, 0)', 0, 'pieces'),
            Units::countIf(self::LIVE.' AND dry_clean_tickets.is_express = 1', 'express'),
            Units::countIf(self::LIVE.' AND dry_clean_tickets.is_on_account = 1', 'account'),
            Units::countIf("dry_clean_tickets.status = 'cancelled'", 'cancelled'),
            Units::sumIf(self::LIVE, 'coalesce(co.goods_total, 0)', 2, 'value'),
        ];

        $totals = $tickets()->select($sums)->first();
        $group = $shops->many() ? ['dry_clean_tickets.branch_id', 'dry_clean_tickets.created_by_user_id'] : ['dry_clean_tickets.created_by_user_id'];
        $staff = $tickets()->groupBy($group)->select([...$group, ...$sums])->orderByDesc('tickets')->get();
        $names = CashLookup::staff($staff->pluck('created_by_user_id'));

        $rows = $staff->map(fn (object $r) => [
            'staff' => $names[(string) $r->created_by_user_id] ?? ($r->created_by_user_id === null ? 'Not recorded' : 'Unknown'),
            ...($shops->many() ? ['shop' => $shops->name($r->branch_id)] : []),
            'tickets' => (int) $r->tickets,
            'pieces' => (int) $r->pieces,
            'express' => (int) $r->express,
            'account' => (int) $r->account,
            'value' => ReportSql::money($r->value),
            'average' => Figures::average(ReportSql::money($r->value), (int) $r->tickets),
            'cancelled' => (int) $r->cancelled,
        ])->all();

        $count = (int) ($totals->tickets ?? 0);
        $value = ReportSql::money($totals->value ?? 0);

        return new ReportResult([
            Figures::of('tickets', 'Tickets taken in', $count, 'count'),
            Figures::of('pieces', 'Pieces taken in', (int) ($totals->pieces ?? 0), 'count'),
            Figures::of('value', 'Value', $value, hint: 'At the ticket prices'),
            Figures::of('average', 'Average ticket', Figures::average($value, $count)),
        ], [new ReportTable('staff', 'By staff member', [
            ReportTable::col('staff', 'Staff member'),
            ...($shops->many() ? [ReportTable::col('shop', 'Shop')] : []),
            ReportTable::col('tickets', 'Tickets', 'count'),
            ReportTable::col('pieces', 'Pieces', 'count'),
            ReportTable::col('express', 'Express', 'count'),
            ReportTable::col('account', 'On account', 'count'),
            ReportTable::col('value', 'Value', 'money'),
            ReportTable::col('average', 'Average ticket', 'money'),
            ReportTable::col('cancelled', 'Cancelled', 'count'),
        ], $rows, [
            'staff' => 'Total', 'tickets' => $count, 'pieces' => (int) ($totals->pieces ?? 0), 'express' => (int) ($totals->express ?? 0),
            'account' => (int) ($totals->account ?? 0), 'value' => $value, 'average' => Figures::average($value, $count), 'cancelled' => (int) ($totals->cancelled ?? 0),
        ], 'Who wrote each ticket at the counter. Cancelled tickets are counted apart and left out of the value.', 'No tickets were taken in during this range.')]);
    }
}
