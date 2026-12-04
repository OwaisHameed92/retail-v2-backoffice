<?php

namespace App\Domain\DryCleaning\Reports;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\Reporting\Support\Units;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Small pieces the Dry cleaning reports share (D4): exact sums (Units, never floats), the ticket's order money, times
 * as ISO instants.
 */
final class ReportSql
{
    /** A Units::sum value back to pounds, 2 dp. */
    public static function money(mixed $units): string
    {
        return Units::decimal(Units::of($units), 2);
    }

    public static function iso(mixed $at): ?string
    {
        return CashLookup::iso($at);
    }

    /** `dry_clean_tickets` with its CustomerOrder (same id, README §4) as `co`. */
    public static function tickets(DryCleaningReportShops $shops): Builder
    {
        return $shops->apply(DB::table('dry_clean_tickets'), 'dry_clean_tickets')
            ->leftJoin('customer_orders as co', fn (JoinClause $j) => $j->on('co.id', '=', 'dry_clean_tickets.customer_order_id')->on('co.company_id', '=', 'dry_clean_tickets.company_id'));
    }

    /** What a ticket still owes: its order's total − paid. */
    public const BALANCE = '(coalesce(co.goods_total, 0) - coalesce(co.paid_total, 0))';

    /** The customer's name and phone as the ticket keeps them. */
    public static function customer(object $row): string
    {
        $name = trim((string) ($row->customer_name ?? ''));

        return $name !== '' ? $name : 'Walk-in';
    }

    public static function text(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
