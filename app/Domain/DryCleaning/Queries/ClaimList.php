<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Requests\ClaimRequestPayload;
use App\Domain\DryCleaning\Support\DryCleaningRows as Rows;
use App\Domain\Shared\Support\TableQuery;
use App\Domain\TillData\Models\DryCleanClaim;
use App\Domain\TillData\Models\DryCleanCompensationBand;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Claims screen (D2, PORTAL-ADMIN §3.8; D5d its requests): damage, loss and not-done claims as Open · Offered · Closed,
 * with the garment, what the customer wants, the declared value and age, the remedy and amount and the deadline; each
 * claim's history is on its ticket. Money moves only through the till's own refund / paid out. The compensation table
 * (company-wide, hub-owned) is shown here; editing it is D3.
 */
final class ClaimList
{
    /** The screen's three groups of the till's claim statuses. */
    public const GROUPS = [
        'open' => ['open'],
        'offered' => ['offered', 'accepted'],
        'closed' => ['rejected', 'closed'],
    ];

    /**
     * @return array<string, mixed>
     */
    public static function for(DryCleaningRequest $request, DryCleaningFilters $filters): array
    {
        $base = fn () => $filters->scope(DryCleanClaim::query());
        $bands = DryCleanCompensationBand::query()->orderBy('age_from_months')->get();
        $group = $request->choice('group', [...array_keys(self::GROUPS), 'all'], 'open');
        $counts = $base()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $rows = $base()->select('dry_clean_claims.*')
            ->selectSub(self::ticket('ticket_no'), 'ticket_no')
            ->selectSub(self::ticket('customer_name'), 'ticket_customer')
            ->selectSub(DB::table('dry_clean_pieces')->select('description')->whereColumn('dry_clean_pieces.id', 'dry_clean_claims.piece_id')->limit(1), 'piece_description')
            ->selectSub(DB::table('dry_clean_pieces')->select('price')->whereColumn('dry_clean_pieces.id', 'dry_clean_claims.piece_id')->limit(1), 'piece_price')
            ->selectSub(DB::table('customer_orders')->select('customer_orders.goods_total')
                ->join('dry_clean_tickets', 'dry_clean_tickets.customer_order_id', '=', 'customer_orders.id')
                ->whereColumn('dry_clean_tickets.id', 'dry_clean_claims.ticket_id')->limit(1), 'ticket_total')
            ->when($group !== 'all', fn (Builder $q) => $q->whereIn('dry_clean_claims.status', self::GROUPS[$group] ?? []))
            ->when(TableQuery::from($request)->search(), fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('dry_clean_claims.description', 'like', "%{$term}%")
                ->orWhereExists(fn ($t) => $t->selectRaw('1')->from('dry_clean_tickets')
                    ->whereColumn('dry_clean_tickets.id', 'dry_clean_claims.ticket_id')
                    ->where(fn ($m) => $m->where('dry_clean_tickets.ticket_no', 'like', "%{$term}%")->orWhere('dry_clean_tickets.customer_name', 'like', "%{$term}%")))));

        return [
            'claims' => TableQuery::from($request)->sortable(['opened_at', 'deadline_at'])->defaultSort('opened_at', 'desc')->defaultPerPage(25)
                ->paginate($rows, fn (DryCleanClaim $c) => [
                    ...Rows::claim($c),
                    'ticketNo' => $c->getAttribute('ticket_no') !== null ? (int) $c->getAttribute('ticket_no') : null,
                    'customerName' => Rows::text($c->getAttribute('ticket_customer')),
                    'garment' => Rows::text($c->getAttribute('piece_description')),
                    'shop' => $filters->shopName($c->branch_id),
                    // D5d: what the claim request forms need. `charged` is the piece's price (the ticket's total for a
                    // whole-ticket claim), shown as a guide; the till checks an offer against what was really charged.
                    'shopId' => (string) $c->branch_id, 'rowVersion' => (int) $c->row_version,
                    'charged' => CashLookup::money($c->piece_id !== null ? $c->getAttribute('piece_price') : $c->getAttribute('ticket_total')),
                    'tableFigure' => ClaimRequestPayload::tableFigure(CashLookup::money($c->declared_value), $c->item_age_months !== null ? (int) $c->item_age_months : null, $bands),
                ]),
            'counts' => array_map(fn (array $statuses) => (int) collect($statuses)->sum(fn (string $s) => (int) ($counts[$s] ?? 0)), self::GROUPS),
            'group' => $group,
            'bands' => $bands->map(fn (DryCleanCompensationBand $b) => [
                'id' => (string) $b->id, 'from' => (int) $b->age_from_months, 'to' => (int) $b->age_to_months,
                'percent' => rtrim(rtrim((string) $b->percent, '0'), '.'), 'note' => Rows::text($b->note), 'isExample' => (bool) $b->is_example,
            ])->values()->all(),
        ];
    }

    private static function ticket(string $column): \Illuminate\Database\Query\Builder
    {
        return DB::table('dry_clean_tickets')->select($column)
            ->whereColumn('dry_clean_tickets.id', 'dry_clean_claims.ticket_id')
            ->whereColumn('dry_clean_tickets.company_id', 'dry_clean_claims.company_id')
            ->limit(1);
    }
}
