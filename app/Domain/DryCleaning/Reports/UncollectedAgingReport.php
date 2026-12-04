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
 * `drycleaner.uncollected_aging` (D4, PORTAL-ADMIN §3.10 "as §3.7"): ready tickets nobody has collected, aged from the
 * day the work was finished (`readyStampedAt`, never the promised `readyAt`): under 14, 14+, 30+, 60+ and 90+ days, with
 * what they still owe; and the tickets waiting 14 days or more, oldest first, with the letters sent. The portal never
 * sends a letter or disposes of a ticket: each is a person's step on the till.
 */
final class UncollectedAgingReport implements ReportBuilder
{
    /** [from days, to days (exclusive) or null, label]. */
    private const BANDS = [[0, 14, 'Under 14 days'], [14, 30, '14 to 29 days'], [30, 60, '30 to 59 days'], [60, 90, '60 to 89 days'], [90, null, '90 days or more']];

    public function build(ReportOptions $options): ReportResult
    {
        $shops = DryCleaningReportShops::for($options);

        if ($none = $shops->unavailable()) {
            return $none;
        }

        $now = CarbonImmutable::now('UTC');
        $cut = fn (int $days): string => $now->subDays($days)->format('Y-m-d H:i:s');
        $ready = fn (): Builder => ReportSql::tickets($shops)->where('dry_clean_tickets.status', 'ready');

        $bands = [];

        foreach (self::BANDS as [$from, $to, $label]) {
            $q = $ready()->where('dry_clean_tickets.ready_stamped_at', '<=', $cut($from));

            if ($to !== null) {
                $q->where('dry_clean_tickets.ready_stamped_at', '>', $cut($to));
            }

            $row = $q->selectRaw('count(*) as tickets')->addSelect([Units::sum('coalesce(dry_clean_tickets.pieces_count, 0)', 0, 'pieces'), Units::sum(ReportSql::BALANCE, 2, 'owed')])->first();
            $bands[] = ['age' => $label, 'tickets' => (int) ($row->tickets ?? 0), 'pieces' => (int) ($row->pieces ?? 0), 'owed' => ReportSql::money($row->owed ?? 0)];
        }

        $unstamped = $ready()->whereNull('dry_clean_tickets.ready_stamped_at')->count();

        if ($unstamped > 0) {
            $bands[] = ['age' => 'No ready date sent', 'tickets' => $unstamped, 'pieces' => null, 'owed' => null];
        }

        $waiting = fn (): Builder => $ready()->where('dry_clean_tickets.ready_stamped_at', '<=', $cut(14));
        $long = $waiting()->count();
        $today = TradingDay::today();
        $rows = $waiting()->orderBy('dry_clean_tickets.ready_stamped_at')->orderBy('dry_clean_tickets.ticket_no')
            ->offset($options->offset())->limit($options->limit())
            ->addSelect(['dry_clean_tickets.*', DB::raw('ROUND('.ReportSql::BALANCE.' * 100) as balance')])
            ->selectSub(DB::table('dry_clean_notices')->selectRaw('count(*)')->whereColumn('dry_clean_notices.ticket_id', 'dry_clean_tickets.id')->whereNull('dry_clean_notices.deleted_at'), 'notices')
            ->get()
            ->map(fn (object $t) => [
                'ticketNo' => (int) $t->ticket_no,
                ...($shops->many() ? ['shop' => $shops->name($t->branch_id)] : []),
                'customer' => ReportSql::customer($t),
                'phone' => ReportSql::text($t->customer_phone),
                'readySince' => ReportSql::iso($t->ready_stamped_at),
                'days' => (int) TradingDay::today(CarbonImmutable::parse((string) $t->ready_stamped_at, 'UTC'))->diffInDays($today),
                'pieces' => (int) $t->pieces_count,
                'balance' => ReportSql::money($t->balance),
                'letters' => (int) $t->notices,
                'disputed' => $t->disputed_at !== null,
            ])->all();

        $totals = $ready()->selectRaw('count(*) as tickets')->addSelect([Units::sum(ReportSql::BALANCE, 2, 'owed')])->first();

        return new ReportResult([
            Figures::of('waiting', 'Ready, not collected', (int) ($totals->tickets ?? 0), 'count'),
            Figures::of('over14', '14 days or more', $long, 'count', goodWhen: 'down'),
            Figures::of('over90', '90 days or more', $bands[4]['tickets'], 'count', goodWhen: 'down'),
            Figures::of('owed', 'Still to pay on them', ReportSql::money($totals->owed ?? 0)),
        ], [
            new ReportTable('ages', 'By age', [
                ReportTable::col('age', 'Ready for'),
                ReportTable::col('tickets', 'Tickets', 'count'),
                ReportTable::col('pieces', 'Pieces', 'count'),
                ReportTable::col('owed', 'Still to pay', 'money'),
            ], $bands, null, 'Days since the work was finished (the till\'s ready stamp), not since the promised date.', 'Nothing is waiting.'),
            new ReportTable('tickets', 'Waiting 14 days or more', [
                ReportTable::col('ticketNo', 'Ticket', 'count'),
                ...($shops->many() ? [ReportTable::col('shop', 'Shop')] : []),
                ReportTable::col('customer', 'Customer'),
                ReportTable::col('phone', 'Phone'),
                ReportTable::col('readySince', 'Ready since', 'datetime'),
                ReportTable::col('days', 'Days', 'count'),
                ReportTable::col('pieces', 'Pieces', 'count'),
                ReportTable::col('balance', 'Still to pay', 'money'),
                ReportTable::col('letters', 'Letters sent', 'count'),
                ReportTable::col('disputed', 'Disputed', 'flag'),
            ], $rows, null, 'Oldest first. Letters, reminders and disposal are done on the till.', 'No ticket has waited 14 days.', $options->export ? null : ReportTable::page($long, $options)),
        ]);
    }
}
