<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\DryCleaning\Support\DryCleaningRows as Rows;
use App\Domain\DryCleaning\Support\DryCleanRequestActions;
use App\Domain\TillData\Models\DryCleanPiece;
use App\Domain\TillData\Models\DryCleanPortalRequest;
use App\Domain\TillData\Models\DryCleanTicket;
use Illuminate\Support\Collection;

/**
 * The requests about one ticket or its pieces (D5b), newest first, with the till's answer as it sent it: shown on the
 * ticket page so the user sees what is waiting before asking again.
 */
final class TicketRequests
{
    public const LIMIT = 20;

    /**
     * @param  Collection<int, DryCleanPiece>  $pieces
     * @param  array<string, int>  $pieceNo  piece id => number
     * @return list<array<string, mixed>>
     */
    public static function for(DryCleanTicket $ticket, Collection $pieces, array $pieceNo): array
    {
        $targets = [(string) $ticket->id, ...$pieces->pluck('id')->map(fn ($id) => (string) $id)->all()];

        return DryCleanPortalRequest::query()
            ->where('branch_id', $ticket->branch_id)
            ->whereIn('target_id', $targets)
            ->orderByDesc('requested_at')->orderByDesc('reference')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (DryCleanPortalRequest $r) => [
                'id' => (string) $r->id,
                'reference' => (string) $r->reference,
                'action' => $r->action?->value,
                'actionLabel' => DryCleanRequestActions::label($r->action),
                'pieceNo' => $pieceNo[(string) $r->target_id] ?? null,
                'requestedBy' => Rows::text($r->requested_by),
                'requestedAt' => Rows::at($r, 'requested_at'),
                'status' => $r->status?->value,
                'resultCode' => Rows::text($r->result_code),
                'resultMessage' => Rows::text($r->result_message),
                'appliedAt' => Rows::at($r, 'applied_at'),
            ])->values()->all();
    }
}
