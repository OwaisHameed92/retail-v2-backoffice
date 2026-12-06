<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Support\DryCleaningRows as Rows;
use App\Domain\DryCleaning\Support\TicketSql;
use App\Domain\Reporting\Support\TradingDay;
use App\Domain\Shared\Support\Money;
use App\Domain\Shared\Support\TableQuery;
use App\Domain\TillData\Models\DryCleanDisposal;
use App\Domain\TillData\Models\DryCleanTicket;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Uncollected screen (D2, PORTAL-ADMIN §3.7, README §2), read only: ready tickets nobody has collected, aged from the
 * day the work was finished (`readyStampedAt`, never the promised `readyAt`) in 14+ / 30+ / 60+ / 90+ days, with what
 * each still owes, the letters sent, the last contact and disputes; and the disposals. The portal never sends a letter,
 * expires, closes or disposes of a ticket by itself: each step is a person's request to the till (D5e, group e).
 */
final class UncollectedList
{
    public const AGES = [14, 30, 60, 90];

    /**
     * @return array<string, mixed>
     */
    public static function for(DryCleaningRequest $request, DryCleaningFilters $filters): array
    {
        $now = CarbonImmutable::now('UTC');
        $today = TradingDay::today();
        $ready = fn () => $filters->scope(DryCleanTicket::query())->where('dry_clean_tickets.status', 'ready');
        $cutoff = fn (int $days) => $now->subDays($days)->format('Y-m-d H:i:s');
        $age = (int) $request->choice('age', array_map('strval', self::AGES), '0');

        $rows = TicketSql::withMoney($ready()->select('dry_clean_tickets.*'))
            ->selectSub(self::notices('count(sent_at)'), 'notices')   // given letters only: one made but not yet given is not sent
            ->selectSub(self::notices('max(sent_at)'), 'last_notice_at')
            ->selectSub(DB::table('dry_clean_trace_entries')->selectRaw('max(at)')->whereColumn('dry_clean_trace_entries.ticket_id', 'dry_clean_tickets.id')
                ->whereNull('dry_clean_trace_entries.deleted_at'), 'last_contact_at')
            ->when($age > 0, fn (Builder $q) => $q->where('dry_clean_tickets.ready_stamped_at', '<', $cutoff($age)))
            ->when(TableQuery::from($request)->search(), fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('dry_clean_tickets.ticket_no', 'like', "%{$term}%")->orWhere('dry_clean_tickets.customer_name', 'like', "%{$term}%")
                ->orWhere('dry_clean_tickets.customer_phone', 'like', "%{$term}%")->orWhere('dry_clean_tickets.barcode', 'like', "%{$term}%")));

        $buckets = [];

        foreach (self::AGES as $days) {
            $older = $ready()->where('ready_stamped_at', '<', $cutoff($days));
            $buckets[] = [
                'days' => $days,
                'tickets' => (clone $older)->count(),
                'owed' => Money::normalise((clone $older)->toBase()->selectRaw('coalesce(sum('.TicketSql::balance().'), 0) as owed')->value('owed') ?? '0'),
            ];
        }

        return [
            'tickets' => TableQuery::from($request)->sortable(['ready_stamped_at', 'ticket_no'])->defaultSort('ready_stamped_at', 'asc')->defaultPerPage(25)
                ->paginate($rows, fn (DryCleanTicket $t) => [
                    ...TicketList::row($t, $filters, $now),
                    'days' => ($stamped = $t->getRawOriginal('ready_stamped_at')) !== null
                        ? (int) TradingDay::today(CarbonImmutable::parse((string) $stamped, 'UTC'))->diffInDays($today) : null,
                    'notices' => (int) $t->getAttribute('notices'),
                    'lastNoticeAt' => CashLookup::iso($t->getAttribute('last_notice_at')),
                    'lastContactAt' => CashLookup::iso($t->getAttribute('last_contact_at')),
                    'lastReminderAt' => Rows::at($t, 'last_reminder_at'),
                    'rowVersion' => (int) $t->row_version,   // D5e: the version a disposal is based on
                ]),
            'waiting' => $ready()->count(),
            'buckets' => $buckets,
            'age' => $age > 0 ? $age : null,
            'disposals' => $filters->scope(DryCleanDisposal::query())->select('dry_clean_disposals.*')
                ->selectSub(DB::table('dry_clean_tickets')->select('ticket_no')->whereColumn('dry_clean_tickets.id', 'dry_clean_disposals.ticket_id')->limit(1), 'ticket_no')
                ->orderByDesc('at')->limit(25)->get()
                ->map(fn (DryCleanDisposal $d) => [
                    ...Rows::disposal($d),
                    'ticketNo' => $d->getAttribute('ticket_no') !== null ? (int) $d->getAttribute('ticket_no') : null,
                    'shop' => $filters->shopName($d->branch_id),
                ])->values()->all(),
        ];
    }

    private static function notices(string $aggregate): \Illuminate\Database\Query\Builder
    {
        return DB::table('dry_clean_notices')->selectRaw($aggregate)
            ->whereColumn('dry_clean_notices.ticket_id', 'dry_clean_tickets.id')
            ->whereNull('dry_clean_notices.deleted_at');
    }
}
