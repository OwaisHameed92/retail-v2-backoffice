<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Support\DryCleaningRows as Rows;
use App\Domain\DryCleaning\Support\DryCleanRequestActions;
use App\Domain\DryCleaning\Support\DryCleanRequestRights;
use App\Domain\Shared\Support\TableQuery;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\TillData\Enums\DryCleanPortalRequestStatus;
use App\Domain\TillData\Models\DryCleanPortalRequest;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Requests screen (D5a, REQUESTS.md): what the portal asked the dry cleaner shops' tills to do, newest first, as
 * Waiting · Answered · Cancelled, with the till's answer as it sent it (`resultMessage` shown as it is, its code beside
 * it). A waiting request may be cancelled by someone who may send it (DryCleanRequestRights).
 */
final class RequestList
{
    /** The screen's groups of request statuses. */
    public const GROUPS = [
        'waiting' => ['pending'],
        'answered' => ['applied', 'refused'],
        'cancelled' => ['cancelled'],
    ];

    /**
     * @return array<string, mixed>
     */
    public static function for(DryCleaningRequest $request, DryCleaningFilters $filters, CurrentCompany $tenancy): array
    {
        $base = fn () => $filters->scope(DryCleanPortalRequest::query());
        $group = $request->choice('group', [...array_keys(self::GROUPS), 'all'], 'all');
        $counts = $base()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        $rows = $base()->select('dry_clean_portal_requests.*')
            ->selectSub(self::ticketNo(), 'ticket_no')
            ->when($group !== 'all', fn (Builder $q) => $q->whereIn('dry_clean_portal_requests.status', self::GROUPS[$group] ?? []))
            ->when(TableQuery::from($request)->search(), fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('dry_clean_portal_requests.reference', 'like', "%{$term}%")
                ->orWhere('dry_clean_portal_requests.requested_by', 'like', "%{$term}%")
                ->orWhere('dry_clean_portal_requests.result_message', 'like', "%{$term}%")));

        return [
            'requests' => TableQuery::from($request)->sortable(['requested_at', 'reference'])->defaultSort('requested_at', 'desc')->defaultPerPage(25)
                ->paginate($rows, fn (DryCleanPortalRequest $r) => [
                    'id' => (string) $r->id,
                    'reference' => (string) $r->reference,
                    'shop' => $filters->shopName($r->branch_id),
                    'action' => $r->action?->value,
                    'actionLabel' => DryCleanRequestActions::label($r->action),
                    'group' => DryCleanRequestActions::group($r->action),
                    'ticketId' => $r->getAttribute('ticket_no') !== null ? (string) $r->target_id : null,
                    'ticketNo' => $r->getAttribute('ticket_no') !== null ? (int) $r->getAttribute('ticket_no') : null,
                    'requestedBy' => Rows::text($r->requested_by),
                    'requestedAt' => Rows::at($r, 'requested_at'),
                    'status' => $r->status?->value,
                    'statusLabel' => DryCleanRequestActions::statusLabel($r->status),
                    'resultCode' => Rows::text($r->result_code),
                    'resultMessage' => Rows::text($r->result_message),
                    'appliedAt' => Rows::at($r, 'applied_at'),
                    'canCancel' => $r->status === DryCleanPortalRequestStatus::Pending
                        && DryCleanRequestRights::may($tenancy, (string) $r->branch_id, $r->action),
                ]),
            'counts' => array_map(fn (array $statuses) => (int) collect($statuses)->sum(fn (string $s) => (int) ($counts[$s] ?? 0)), self::GROUPS),
            'group' => $group,
        ];
    }

    /** The ticket number when the request is about a ticket (group a), else null. */
    private static function ticketNo(): \Illuminate\Database\Query\Builder
    {
        return DB::table('dry_clean_tickets')->select('ticket_no')
            ->whereColumn('dry_clean_tickets.id', 'dry_clean_portal_requests.target_id')
            ->whereColumn('dry_clean_tickets.company_id', 'dry_clean_portal_requests.company_id')
            ->limit(1);
    }
}
