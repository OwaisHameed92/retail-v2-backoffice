<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Support\DryCleaningRows;
use App\Domain\DryCleaning\Support\TicketSql;
use App\Domain\Reporting\Support\TradingDay;
use App\Domain\Shared\Support\TableQuery;
use App\Domain\TillData\Models\DryCleanTicket;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Tickets screen (D2, PORTAL-ADMIN §3.4), read only: DryCleanTicket is branch-owned (the shop's main till writes
 * it), its money is its CustomerOrder's. Count tiles (open, in progress, promised for today, overdue, not paid), search
 * (ticket number, customer, phone, ticket barcode, a piece's tag), a status and a "still owes" filter, and the promised
 * day From / To. Mark ready, collect, payment, messages and every other ticket action stay on the till.
 */
final class TicketList
{
    /** `every` (not `all`: the filter's own "all" item is the default view, open tickets). */
    public const STATUSES = ['open', 'inProgress', 'ready', 'overdue', 'dueToday', 'collected', 'disposed', 'every'];

    /**
     * @return array<string, mixed>
     */
    public static function for(DryCleaningRequest $request, DryCleaningFilters $filters): array
    {
        $now = CarbonImmutable::now('UTC');
        [$todayStart, $todayEnd] = array_map(fn (CarbonImmutable $t) => $t->format('Y-m-d H:i:s'), TradingDay::window(TradingDay::today()->format('Y-m-d')));
        $base = fn () => $filters->scope(DryCleanTicket::query());
        $status = $request->choice('status', self::STATUSES, 'open');
        $owes = $request->query('owes') === '1';
        [$from, $to] = $request->window();

        $rows = TicketSql::withMoney($base()->select('dry_clean_tickets.*'))
            ->selectSub(self::pieces("stage = 'ready'"), 'pieces_ready')
            ->selectSub(self::pieces("stage = 'collected' or collected_at is not null"), 'pieces_collected');
        self::status($rows, (string) $status, $now->format('Y-m-d H:i:s'), $todayStart, $todayEnd);
        $rows->when($owes, fn (Builder $q) => TicketSql::owed($q))
            ->when($from !== null, fn (Builder $q) => $q->where('dry_clean_tickets.ready_at', '>=', $from))
            ->when($to !== null, fn (Builder $q) => $q->where('dry_clean_tickets.ready_at', '<', $to))
            ->when(TableQuery::from($request)->search(), fn (Builder $q, string $term) => self::search($q, $term));

        $table = TableQuery::from($request)->sortable(['ticket_no', 'dropped_at', 'ready_at'])
            ->defaultSort('ready_at', in_array($status, ['collected', 'disposed', 'every'], true) ? 'desc' : 'asc')->defaultPerPage(25);

        return [
            'tickets' => $table->paginate($rows, fn (DryCleanTicket $t) => self::row($t, $filters, $now)),
            'counts' => [
                'open' => TicketSql::open($base())->count(),
                'inProgress' => $base()->where('status', 'inProgress')->count(),
                'dueToday' => TicketSql::open($base())->where('ready_at', '>=', $todayStart)->where('ready_at', '<', $todayEnd)->count(),
                'overdue' => TicketSql::overdue($base(), $now->format('Y-m-d H:i:s'))->count(),
                'notPaid' => TicketSql::owed(TicketSql::open($base()))->count(),
            ],
            'status' => $status,
            'owes' => $owes,
            'from' => $request->day('from'),
            'to' => $request->day('to'),
        ];
    }

    /**
     * @param  Builder<DryCleanTicket>  $query
     */
    private static function status(Builder $query, string $status, string $now, string $todayStart, string $todayEnd): void
    {
        match ($status) {
            'open' => TicketSql::open($query),
            'inProgress', 'ready', 'collected', 'disposed' => $query->where('dry_clean_tickets.status', $status),
            'overdue' => TicketSql::overdue($query, $now),
            'dueToday' => TicketSql::open($query)->where('dry_clean_tickets.ready_at', '>=', $todayStart)->where('dry_clean_tickets.ready_at', '<', $todayEnd),
            default => $query,
        };
    }

    /**
     * @param  Builder<DryCleanTicket>  $query
     */
    private static function search(Builder $query, string $term): void
    {
        $like = '%'.$term.'%';

        $query->where(fn (Builder $q) => $q->where('dry_clean_tickets.ticket_no', 'like', $like)
            ->orWhere('dry_clean_tickets.barcode', 'like', $like)
            ->orWhere('dry_clean_tickets.customer_name', 'like', $like)
            ->orWhere('dry_clean_tickets.customer_phone', 'like', $like)
            ->orWhereExists(fn ($p) => $p->selectRaw('1')->from('dry_clean_pieces')
                ->whereColumn('dry_clean_pieces.ticket_id', 'dry_clean_tickets.id')
                ->whereColumn('dry_clean_pieces.company_id', 'dry_clean_tickets.company_id')
                ->whereNull('dry_clean_pieces.deleted_at')
                ->where('dry_clean_pieces.tag_barcode', 'like', $like)));
    }

    private static function pieces(string $where): \Illuminate\Database\Query\Builder
    {
        return DB::table('dry_clean_pieces')->selectRaw('count(*)')
            ->whereColumn('dry_clean_pieces.ticket_id', 'dry_clean_tickets.id')
            ->whereColumn('dry_clean_pieces.company_id', 'dry_clean_tickets.company_id')
            ->whereNull('dry_clean_pieces.deleted_at')
            ->whereRaw("({$where})");
    }

    /**
     * @return array<string, mixed>
     */
    public static function row(DryCleanTicket $t, DryCleaningFilters $filters, CarbonImmutable $now): array
    {
        $status = DryCleaningRows::value($t, 'status');
        $readyAt = $t->getRawOriginal('ready_at');

        return [
            'id' => (string) $t->id,
            'ticketNo' => (int) $t->ticket_no,
            'barcode' => (string) $t->barcode,
            'shop' => $filters->shopName($t->branch_id),
            'customerId' => (string) $t->customer_id !== '' ? (string) $t->customer_id : null,
            'customerName' => (string) $t->customer_name,
            'customerPhone' => (string) $t->customer_phone,
            'droppedAt' => CashLookup::iso($t->getRawOriginal('dropped_at')),
            'readyAt' => CashLookup::iso($readyAt),
            'readyStampedAt' => CashLookup::iso($t->getRawOriginal('ready_stamped_at')),
            'collectedAt' => CashLookup::iso($t->getRawOriginal('collected_at')),
            'status' => $status,
            'overdue' => $status === 'inProgress' && is_string($readyAt) && $readyAt !== '' && $readyAt < $now->format('Y-m-d H:i:s'),
            'piecesCount' => (int) $t->pieces_count,
            'piecesReady' => (int) $t->getAttribute('pieces_ready'),
            'piecesCollected' => (int) $t->getAttribute('pieces_collected'),
            'rackSlot' => (string) $t->rack_slot !== '' ? (string) $t->rack_slot : null,
            'total' => CashLookup::money($t->getAttribute('order_total')),
            'paid' => CashLookup::money($t->getAttribute('order_paid')),
            'balance' => CashLookup::money($t->getAttribute('order_balance')),
            'isExpress' => (bool) $t->is_express,
            'isQuickDrop' => (bool) $t->is_quick_drop,
            'isOnAccount' => (bool) $t->is_on_account,
            'disputed' => $t->getRawOriginal('disputed_at') !== null,
        ];
    }
}
