<?php

namespace App\Domain\DryCleaning\Requests;

use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Domain\TillData\Models\DryCleanPiece;
use App\Domain\TillData\Models\DryCleanTicket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Group (a) requests, a ticket (D5b, drycleaner/requests/a-tickets.md): checks a portal form and builds the request's
 * target, `payloadJson` members and `basedOnRowVersion`. The checks are the till's own rules where the portal can see
 * them (a time later than promised and in the future, a ticket in progress / on the rail, note and slot lengths, a
 * dispute note), so the user hears at once; the till still decides and may refuse with its own code.
 *
 * Form members: readyAt (UK local `Y-m-d\TH:i`, sent as UTC `…Z`), reason, notify, note, pieceId, rackSlot,
 * overrideReason, stage, pieceIds, isDisputed, and rowVersion (the version of the ticket, or for a piece note the piece,
 * the user was looking at; the till refuses `stale` when the shop changed it since).
 */
final class TicketRequestPayload
{
    /** The group's actions, in the order the ticket page offers them. */
    public const ACTIONS = [
        DryCleanPortalAction::TicketCollectionDate, DryCleanPortalAction::TicketNote, DryCleanPortalAction::PieceNote,
        DryCleanPortalAction::TicketReady, DryCleanPortalAction::PieceStage, DryCleanPortalAction::TicketRackSlot,
        DryCleanPortalAction::TicketResendReady, DryCleanPortalAction::TicketDispute,
    ];

    /** Stages a piece may be moved to (`received` … `qualityCheck`, `ready`); collected is the counter's. */
    public const STAGES = ['received', 'atPlant', 'backFromPlant', 'cleaning', 'qualityCheck', 'ready'];

    public const TICKET_NOTE_MAX = 1000;

    public const PIECE_NOTE_MAX = 500;

    public const RACK_SLOT_MAX = 20;

    public const REASON_MAX = 500;

    /**
     * @param  array<string, mixed>  $input
     * @param  Collection<int, DryCleanPiece>  $pieces  the ticket's pieces
     * @return array{target: string, payload: array<string, mixed>, basedOn: int}
     *
     * @throws ValidationException
     */
    public static function build(DryCleanPortalAction $action, array $input, DryCleanTicket $ticket, Collection $pieces, CarbonImmutable $now): array
    {
        $status = (string) $ticket->getRawOriginal('status');
        $seen = self::version($input['rowVersion'] ?? null) ?? (int) $ticket->row_version;
        $ticketTarget = fn (array $payload) => ['target' => (string) $ticket->id, 'payload' => $payload, 'basedOn' => $seen];

        return match ($action) {
            DryCleanPortalAction::TicketCollectionDate => $ticketTarget(self::collectionDate($input, $ticket, $status, $now)),
            DryCleanPortalAction::TicketNote => $ticketTarget(['note' => self::text($input, 'note', self::TICKET_NOTE_MAX)]),
            DryCleanPortalAction::PieceNote => self::pieceNote($input, $pieces),
            DryCleanPortalAction::TicketReady => $ticketTarget(self::ready($input, $ticket, $status)),
            DryCleanPortalAction::PieceStage => $ticketTarget(self::stage($input, $pieces)),
            DryCleanPortalAction::TicketRackSlot => $ticketTarget(self::rackSlot($input, $status)),
            DryCleanPortalAction::TicketResendReady => $ticketTarget(self::resend($status)),
            DryCleanPortalAction::TicketDispute => $ticketTarget(self::dispute($input)),
            default => throw ValidationException::withMessages(['action' => 'That is not a ticket request.']),
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function collectionDate(array $input, DryCleanTicket $ticket, string $status, CarbonImmutable $now): array
    {
        if ($status !== 'inProgress') {
            self::fail('action', 'Only a ticket still being worked on can be delayed.');
        }

        $value = is_string($input['readyAt'] ?? null) ? trim($input['readyAt']) : '';

        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) !== 1) {
            self::fail('readyAt', 'Pick the new collection date and time.');
        }

        $readyAt = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $value, 'Europe/London');

        if ($readyAt === null || $readyAt->format('Y-m-d\TH:i') !== $value) {
            self::fail('readyAt', 'Pick the new collection date and time.');
        }

        $readyAt = $readyAt->utc();
        $promised = $ticket->getRawOriginal('ready_at');

        if ($readyAt->lessThanOrEqualTo($now)) {
            self::fail('readyAt', 'The new ready time must be in the future.');
        }

        if (is_string($promised) && $promised !== '' && $readyAt->format('Y-m-d H:i:s') <= substr($promised, 0, 19)) {
            self::fail('readyAt', 'The new ready time must be later than the one promised.');
        }

        return [
            'readyAt' => $readyAt->format('Y-m-d\TH:i:s\Z'),
            'reason' => self::text($input, 'reason', self::REASON_MAX),
            'notify' => (bool) ($input['notify'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  Collection<int, DryCleanPiece>  $pieces
     * @return array{target: string, payload: array<string, mixed>, basedOn: int}
     */
    private static function pieceNote(array $input, Collection $pieces): array
    {
        $piece = $pieces->firstWhere('id', (string) ($input['pieceId'] ?? ''));

        if (! $piece instanceof DryCleanPiece) {
            self::fail('pieceId', 'Pick a piece of this ticket.');
        }

        return [
            'target' => (string) $piece->id,
            'payload' => ['note' => self::text($input, 'note', self::PIECE_NOTE_MAX)],
            'basedOn' => self::version($input['rowVersion'] ?? null) ?? (int) $piece->row_version,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function ready(array $input, DryCleanTicket $ticket, string $status): array
    {
        if ($status !== 'inProgress') {
            self::fail('action', 'Only a ticket still being worked on can be marked ready.');
        }

        if ((bool) $ticket->is_quick_drop) {
            self::fail('action', 'List the pieces of this quick drop first (on the till).');
        }

        return [
            'rackSlot' => self::text($input, 'rackSlot', self::RACK_SLOT_MAX),
            'overrideReason' => self::text($input, 'overrideReason', self::REASON_MAX),
            'notify' => (bool) ($input['notify'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  Collection<int, DryCleanPiece>  $pieces
     * @return array<string, mixed>
     */
    private static function stage(array $input, Collection $pieces): array
    {
        $stage = $input['stage'] ?? null;

        if (! is_string($stage) || ! in_array($stage, self::STAGES, true)) {
            self::fail('stage', 'Pick the stage to move them to.');
        }

        $ids = array_values(array_unique(array_filter(array_map('strval', is_array($input['pieceIds'] ?? null) ? $input['pieceIds'] : []))));
        $still = $pieces->filter(fn (DryCleanPiece $p) => $p->getRawOriginal('stage') !== 'collected' && $p->getRawOriginal('collected_at') === null && $p->getRawOriginal('disposed_at') === null)
            ->pluck('id')->map(fn ($id) => (string) $id)->all();

        if (array_diff($ids, $still) !== []) {
            self::fail('pieceIds', 'Only pieces of this ticket still in the shop can be moved.');
        }

        if ($still === []) {
            self::fail('pieceIds', 'Every piece of this ticket has been collected.');
        }

        return ['stage' => $stage, 'pieceIds' => $ids];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function rackSlot(array $input, string $status): array
    {
        if ($status !== 'ready') {
            self::fail('action', 'Only a ticket on the rail has a slot. Mark it ready first.');
        }

        $slot = self::text($input, 'rackSlot', self::RACK_SLOT_MAX);

        if ($slot === '') {
            self::fail('rackSlot', 'Enter the rail slot.');
        }

        return ['rackSlot' => $slot];
    }

    /**
     * @return array<string, mixed>
     */
    private static function resend(string $status): array
    {
        if ($status !== 'ready') {
            self::fail('action', 'Only a ticket waiting on the rail gets the ready message.');
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function dispute(array $input): array
    {
        $disputed = (bool) ($input['isDisputed'] ?? false);
        $note = self::text($input, 'note', self::REASON_MAX);

        if ($disputed && $note === '') {
            self::fail('note', 'Say what the customer disputes: no letters, sale or reminders go while it is set.');
        }

        return ['isDisputed' => $disputed, 'note' => $note];
    }

    /** @param array<string, mixed> $input */
    private static function text(array $input, string $key, int $max): string
    {
        $value = $input[$key] ?? '';

        if (! is_string($value) && ! is_numeric($value)) {
            self::fail($key, 'This must be text.');
        }

        $value = trim((string) $value);

        if (mb_strlen($value) > $max) {
            self::fail($key, "At most {$max} characters.");
        }

        return $value;
    }

    private static function version(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }

    private static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
