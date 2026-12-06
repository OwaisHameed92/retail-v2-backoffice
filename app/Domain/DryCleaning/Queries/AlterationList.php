<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Support\DryCleaningRows as Rows;
use App\Domain\Shared\Support\TableQuery;
use App\Domain\TillData\Models\DryCleanAlteration;
use App\Domain\TillData\Models\DryCleanTailor;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Alterations screen (D2, PORTAL-ADMIN §3.5), read only: alterations by status (pinned → with the tailor → ready for
 * fitting → fitted / done; re-alter goes back to the tailor), kind, measurement, tailor, fitting day and the last
 * fitting's outcome, and the shop's tailors. Branch-owned: the portal changes them only through requests the till does
 * (D5c, groups b and f).
 */
final class AlterationList
{
    public const STATUSES = ['pinned', 'withTailor', 'readyForFitting', 'fitted', 'reAlter', 'done'];

    /** Not finished yet: the default view. */
    public const OPEN = ['pinned', 'withTailor', 'readyForFitting', 'reAlter'];

    /**
     * @return array<string, mixed>
     */
    public static function for(DryCleaningRequest $request, DryCleaningFilters $filters): array
    {
        $base = fn () => $filters->scope(DryCleanAlteration::query());
        $status = $request->choice('status', [...self::STATUSES, 'open', 'every'], 'open');
        $tailors = $filters->scope(DryCleanTailor::query())->orderBy('name')->get();
        $names = $tailors->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        $counts = $base()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $rows = $base()->select('dry_clean_alterations.*')
            ->selectSub(self::ticket('ticket_no'), 'ticket_no')
            ->selectSub(self::ticket('customer_name'), 'ticket_customer')
            ->selectSub(DB::table('dry_clean_fittings')->select('outcome')->whereColumn('dry_clean_fittings.alteration_id', 'dry_clean_alterations.id')
                ->whereNull('dry_clean_fittings.deleted_at')->orderByDesc('at')->limit(1), 'last_outcome')
            ->when($status === 'open', fn (Builder $q) => $q->whereIn('dry_clean_alterations.status', self::OPEN))
            ->when(in_array($status, self::STATUSES, true), fn (Builder $q) => $q->where('dry_clean_alterations.status', $status))
            ->when(TableQuery::from($request)->search(), fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('dry_clean_alterations.detail', 'like', "%{$term}%")
                ->orWhereExists(fn ($t) => $t->selectRaw('1')->from('dry_clean_tickets')
                    ->whereColumn('dry_clean_tickets.id', 'dry_clean_alterations.ticket_id')
                    ->where(fn ($m) => $m->where('dry_clean_tickets.ticket_no', 'like', "%{$term}%")->orWhere('dry_clean_tickets.customer_name', 'like', "%{$term}%")))));

        return [
            'alterations' => TableQuery::from($request)->sortable(['fitting_at', 'created_at'])->defaultSort('fitting_at', 'asc')->defaultPerPage(25)
                ->paginate($rows, fn (DryCleanAlteration $a) => [
                    ...Rows::alteration($a, $names),
                    'shopId' => (string) $a->branch_id, 'tailorId' => Rows::text($a->tailor_id), 'rowVersion' => (int) $a->row_version,
                    'ticketNo' => $a->getAttribute('ticket_no') !== null ? (int) $a->getAttribute('ticket_no') : null,
                    'customerName' => Rows::text($a->getAttribute('ticket_customer')),
                    'lastOutcome' => Rows::text($a->getAttribute('last_outcome')),
                    'shop' => $filters->shopName($a->branch_id),
                ]),
            'counts' => array_map(fn (string $s) => ['status' => $s, 'count' => (int) ($counts[$s] ?? 0)], self::STATUSES),
            'status' => $status,
            'tailors' => $tailors->map(fn (DryCleanTailor $t) => [
                'id' => (string) $t->id, 'name' => (string) $t->name, 'phone' => Rows::text($t->phone),
                'shopId' => (string) $t->branch_id, 'rowVersion' => (int) $t->row_version,
                'isExternal' => (bool) $t->is_external, 'isActive' => (bool) $t->is_active, 'shop' => $filters->shopName($t->branch_id),
            ])->values()->all(),
        ];
    }

    private static function ticket(string $column): \Illuminate\Database\Query\Builder
    {
        return DB::table('dry_clean_tickets')->select($column)
            ->whereColumn('dry_clean_tickets.id', 'dry_clean_alterations.ticket_id')
            ->whereColumn('dry_clean_tickets.company_id', 'dry_clean_alterations.company_id')
            ->limit(1);
    }
}
