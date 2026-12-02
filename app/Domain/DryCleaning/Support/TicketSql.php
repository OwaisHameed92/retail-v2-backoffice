<?php

namespace App\Domain\DryCleaning\Support;

use App\Domain\TillData\Models\DryCleanTicket;
use Illuminate\Database\Eloquent\Builder;

/**
 * SQL pieces the Dry cleaning screens share (D2). A ticket's money is its CustomerOrder's (same id, README §4): total
 * `goods_total`, paid `paid_total`, owed = total − paid (the till's `balanceDue`, which it works out and never sends).
 * A ticket is open while `inProgress` or `ready`; `disposed` is closed even though its order still shows a balance
 * (decision Z4). Overdue = `inProgress` with the promised `ready_at` passed: a ticket on the rail is never overdue.
 */
final class TicketSql
{
    public const OPEN = ['inProgress', 'ready'];

    /** A balance under half a penny is paid. */
    public const OWED_OVER = '0.005';

    /** The ticket's order column, as a correlated subquery on `dry_clean_tickets`. */
    public static function order(string $expression): string
    {
        return "(select {$expression} from customer_orders co where co.id = dry_clean_tickets.customer_order_id and co.company_id = dry_clean_tickets.company_id)";
    }

    public static function balance(): string
    {
        return self::order('coalesce(co.goods_total, 0) - coalesce(co.paid_total, 0)');
    }

    /**
     * @param  Builder<DryCleanTicket>  $query
     * @return Builder<DryCleanTicket>
     */
    public static function withMoney(Builder $query): Builder
    {
        return $query->selectRaw(self::order('co.goods_total').' as order_total')
            ->selectRaw(self::order('co.paid_total').' as order_paid')
            ->selectRaw(self::balance().' as order_balance');
    }

    /**
     * @param  Builder<DryCleanTicket>  $query
     * @return Builder<DryCleanTicket>
     */
    public static function owed(Builder $query): Builder
    {
        // A number literal, not a bound string: SQLite compares a number with text as always smaller.
        return $query->whereRaw(self::balance().' > '.self::OWED_OVER);
    }

    /**
     * @param  Builder<DryCleanTicket>  $query
     * @return Builder<DryCleanTicket>
     */
    public static function open(Builder $query): Builder
    {
        return $query->whereIn('dry_clean_tickets.status', self::OPEN);
    }

    /**
     * @param  Builder<DryCleanTicket>  $query
     * @return Builder<DryCleanTicket>
     */
    public static function overdue(Builder $query, string $nowUtc): Builder
    {
        return $query->where('dry_clean_tickets.status', 'inProgress')->where('dry_clean_tickets.ready_at', '<', $nowUtc);
    }
}
