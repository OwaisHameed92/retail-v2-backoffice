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
use Illuminate\Support\Facades\DB;

/**
 * `drycleaner.deposits_held` (D4, PORTAL-ADMIN §3.10, README §4): money taken up front on tickets still open — their
 * CustomerOrderPayment deposits and part payments, less any refunded — as it stands now. Money held for the customer:
 * not a sale and not VAT until the ticket is collected.
 */
final class DepositsHeldReport implements ReportBuilder
{
    private const HELD = "SUM(CASE WHEN cop.kind IN ('deposit', 'partPayment') THEN ROUND(cop.amount * 100) WHEN cop.kind = 'refund' THEN -ROUND(ABS(cop.amount) * 100) ELSE 0 END)";

    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        $held = DB::table('customer_order_payments as cop')->where('cop.company_id', $shops->companyId)->whereNull('cop.deleted_at')
            ->groupBy('cop.order_id')->havingRaw(self::HELD.' > 0')->select(['cop.order_id', DB::raw(self::HELD.' as held')]);
        $tickets = fn (): Builder => ReportSql::tickets($shops)->whereIn('dry_clean_tickets.status', TicketSql::OPEN)
            ->joinSub($held, 'h', 'h.order_id', '=', 'dry_clean_tickets.customer_order_id');

        $totals = $tickets()->selectRaw('count(*) as tickets, sum(h.held) as held')
            ->addSelect([Units::sum('coalesce(co.goods_total, 0)', 2, 'value'), Units::sum(ReportSql::BALANCE, 2, 'owed')])->first();
        $count = (int) ($totals->tickets ?? 0);

        $rows = $tickets()->orderBy('dry_clean_tickets.dropped_at')->orderBy('dry_clean_tickets.ticket_no')
            ->offset($options->offset())->limit($options->limit())
            ->get(['dry_clean_tickets.*', 'h.held', DB::raw('ROUND(coalesce(co.goods_total, 0) * 100) as total'), DB::raw('ROUND('.ReportSql::BALANCE.' * 100) as balance')])
            ->map(fn (object $t) => [
                'ticketNo' => (int) $t->ticket_no,
                ...($shops->many() ? ['shop' => $shops->name($t->branch_id)] : []),
                'customer' => ReportSql::customer($t),
                'droppedAt' => ReportSql::iso($t->dropped_at),
                'status' => DryCleaningLabels::of(DryCleaningLabels::TICKET_STATUS, $t->status),
                'total' => ReportSql::money($t->total),
                'held' => ReportSql::money($t->held),
                'balance' => ReportSql::money($t->balance),
            ])->all();

        return new ReportResult([
            Figures::of('held', 'Deposits held', ReportSql::money($totals->held ?? 0), hint: 'Not sales until collected'),
            Figures::of('tickets', 'Tickets with a deposit', $count, 'count'),
            Figures::of('value', 'Value of these tickets', ReportSql::money($totals->value ?? 0)),
            Figures::of('owed', 'Still to pay on them', ReportSql::money($totals->owed ?? 0)),
        ], [new ReportTable('tickets', 'Open tickets with money paid up front', [
            ReportTable::col('ticketNo', 'Ticket', 'count'),
            ...($shops->many() ? [ReportTable::col('shop', 'Shop')] : []),
            ReportTable::col('customer', 'Customer'),
            ReportTable::col('droppedAt', 'Dropped off', 'datetime'),
            ReportTable::col('status', 'Status'),
            ReportTable::col('total', 'Ticket total', 'money'),
            ReportTable::col('held', 'Deposit held', 'money'),
            ReportTable::col('balance', 'Still to pay', 'money'),
        ], $rows, null, 'Oldest first.', 'No deposits are held on open tickets.', $options->export ? null : ReportTable::page($count, $options))],
            null, ['Deposits are money held for the customer: they are not sales and carry no VAT until the ticket is collected, as on the till\'s X and Z.']);
    }
}
