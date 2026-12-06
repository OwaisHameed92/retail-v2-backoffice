<?php

namespace App\Domain\DryCleaning\Requests;

use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Domain\TillData\Models\DryCleanAlteration;
use App\Domain\TillData\Models\DryCleanPiece;
use App\Domain\TillData\Models\DryCleanPlant;
use App\Domain\TillData\Models\DryCleanSendOut;
use App\Domain\TillData\Models\DryCleanTailor;
use App\Domain\TillData\Models\DryCleanTicket;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Groups (b) plants and tailors and (f) alterations and the plant send-out (D5c, drycleaner/requests/b-plants-tailors.md
 * and f-alterations-send-out.md): checks a portal form and builds the request's shop, target, `payloadJson` members and
 * `basedOnRowVersion`. Only rows of the dry cleaner shops this user may see (DryCleaningFilters) can be named. The checks
 * are the till's own rules where the portal can see them (names free among a shop's active plants / tailors, lengths,
 * a closed ticket, a fitting still to come, a re-alter note, pieces in the shop and not already out, pieces still out on
 * a send-out); the till still decides.
 *
 * Form members: shop (to add a plant or tailor, or for a send-out), plantId, tailorId, alterationId, sendOutId, name,
 * address, phone, isExternal, archived, step, note, nextFittingAt / fittingAt (UK local `Y-m-d\TH:i`), outcome,
 * printJobSheet, pieceIds, close, rowVersion (the row's version the user was looking at).
 */
final class ShopRequestPayload
{
    public const ACTIONS = [
        DryCleanPortalAction::PlantSave, DryCleanPortalAction::PlantArchive, DryCleanPortalAction::TailorSave,
        DryCleanPortalAction::TailorArchive, DryCleanPortalAction::AlterationStatus, DryCleanPortalAction::AlterationTailor,
        DryCleanPortalAction::AlterationFitting, DryCleanPortalAction::SendOutCreate, DryCleanPortalAction::SendOutReceive,
    ];

    /** `alterationStatus` steps (`sendToTailor` / `bookFitting` have their own actions). */
    public const STEPS = ['backFromTailor', 'fitted', 'reAlter', 'noShow'];

    /** How a fitting went (`alterationFitting`); none = book, move or take off the fitting. */
    public const OUTCOMES = ['fitted', 'reAlter', 'noShow'];

    /** A ticket in one of these is closed: its alterations no longer move. */
    public const CLOSED_TICKET = ['collected', 'cancelled', 'disposed'];

    public const NAME_MAX = 120;

    public const ADDRESS_MAX = 500;

    public const PHONE_MAX = 40;

    public const NOTE_MAX = 500;

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    public static function build(DryCleanPortalAction $action, array $input, DryCleaningFilters $filters, CarbonImmutable $now): array
    {
        return match ($action) {
            DryCleanPortalAction::PlantSave => self::save(DryCleanPlant::class, 'plant', $input, $filters),
            DryCleanPortalAction::TailorSave => self::save(DryCleanTailor::class, 'tailor', $input, $filters),
            DryCleanPortalAction::PlantArchive => self::archive(DryCleanPlant::class, 'plant', $input, $filters),
            DryCleanPortalAction::TailorArchive => self::archive(DryCleanTailor::class, 'tailor', $input, $filters),
            DryCleanPortalAction::AlterationStatus => self::alterationStatus($input, $filters, $now),
            DryCleanPortalAction::AlterationTailor => self::alterationTailor($input, $filters),
            DryCleanPortalAction::AlterationFitting => self::alterationFitting($input, $filters, $now),
            DryCleanPortalAction::SendOutCreate => self::sendOutCreate($input, $filters),
            DryCleanPortalAction::SendOutReceive => self::sendOutReceive($input, $filters),
            default => RequestInput::fail('action', 'That request is not sent from this screen.'),
        };
    }

    /**
     * plantSave / tailorSave: add (no id: the shop picked) or change.
     *
     * @param  class-string<DryCleanPlant|DryCleanTailor>  $model
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function save(string $model, string $kind, array $input, DryCleaningFilters $filters): array
    {
        $row = self::optionalRow($model, $input["{$kind}Id"] ?? null, $filters, "{$kind}Id", "This {$kind} is not one of your shops'.");
        $shop = $row !== null ? (string) $row->branch_id : self::shop($input, $filters);
        $name = RequestInput::text($input, 'name', self::NAME_MAX);

        if ($name === '') {
            RequestInput::fail('name', "Enter the {$kind}'s name.");
        }

        self::nameFree($model, $kind, $shop, $name, $row?->getKey());

        $payload = $kind === 'plant'
            ? ['name' => $name, 'address' => RequestInput::text($input, 'address', self::ADDRESS_MAX), 'phone' => RequestInput::text($input, 'phone', self::PHONE_MAX)]
            : ['name' => $name, 'phone' => RequestInput::text($input, 'phone', self::PHONE_MAX), 'isExternal' => (bool) ($input['isExternal'] ?? false)];

        return ['shop' => $shop, 'target' => (string) ($row?->getKey() ?? ''), 'payload' => $payload, 'basedOn' => $row === null ? null : self::seen($input, $row)];
    }

    /**
     * plantArchive / tailorArchive: archive, or bring back (`archived` false).
     *
     * @param  class-string<DryCleanPlant|DryCleanTailor>  $model
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function archive(string $model, string $kind, array $input, DryCleaningFilters $filters): array
    {
        $row = self::optionalRow($model, $input["{$kind}Id"] ?? null, $filters, "{$kind}Id", "This {$kind} is not one of your shops'.")
            ?? RequestInput::fail("{$kind}Id", "Pick the {$kind}.");
        $archived = (bool) ($input['archived'] ?? true);

        if (! $archived) {
            self::nameFree($model, $kind, (string) $row->branch_id, (string) $row->getAttribute('name'), $row->getKey());
        }

        return ['shop' => (string) $row->branch_id, 'target' => (string) $row->getKey(), 'payload' => ['archived' => $archived], 'basedOn' => self::seen($input, $row)];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function alterationStatus(array $input, DryCleaningFilters $filters, CarbonImmutable $now): array
    {
        $alteration = self::alteration($input, $filters);
        $step = $input['step'] ?? null;

        if (! is_string($step) || ! in_array($step, self::STEPS, true)) {
            RequestInput::fail('step', 'Pick what happened.');
        }

        $note = RequestInput::text($input, 'note', self::NOTE_MAX);

        if ($step === 'reAlter' && $note === '') {
            RequestInput::fail('note', 'Say what to change: the tailor works from this note.');
        }

        $next = $step === 'noShow' ? self::future($input, 'nextFittingAt', $now) : null;

        return self::onAlteration($alteration, $input, ['step' => $step, 'note' => $note, 'nextFittingAt' => RequestInput::iso($next)]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function alterationTailor(array $input, DryCleaningFilters $filters): array
    {
        $alteration = self::alteration($input, $filters);
        $tailor = DryCleanTailor::query()->where('branch_id', $alteration->branch_id)->where('is_active', true)->find((string) ($input['tailorId'] ?? ''));

        if ($tailor === null) {
            RequestInput::fail('tailorId', 'Pick one of this shop\'s tailors.');
        }

        return self::onAlteration($alteration, $input, [
            'tailorId' => (string) $tailor->id,
            'note' => RequestInput::text($input, 'note', self::NOTE_MAX),
            'printJobSheet' => (bool) ($input['printJobSheet'] ?? false),
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function alterationFitting(array $input, DryCleaningFilters $filters, CarbonImmutable $now): array
    {
        $alteration = self::alteration($input, $filters);
        $outcome = $input['outcome'] ?? null;
        $outcome = $outcome === '' ? null : $outcome;

        if ($outcome !== null && (! is_string($outcome) || ! in_array($outcome, self::OUTCOMES, true))) {
            RequestInput::fail('outcome', 'Pick how the fitting went.');
        }

        $note = RequestInput::text($input, 'note', self::NOTE_MAX);

        if ($outcome === 'reAlter' && $note === '') {
            RequestInput::fail('note', 'Say what to change: the tailor works from this note.');
        }

        return self::onAlteration($alteration, $input, [
            'fittingAt' => RequestInput::iso(self::future($input, 'fittingAt', $now)),
            'outcome' => $outcome,
            'note' => $note,
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function sendOutCreate(array $input, DryCleaningFilters $filters): array
    {
        $shop = self::shop($input, $filters);
        $plant = DryCleanPlant::query()->where('branch_id', $shop)->where('is_active', true)->find((string) ($input['plantId'] ?? ''));

        if ($plant === null) {
            RequestInput::fail('plantId', 'Pick one of this shop\'s plants.');
        }

        $ids = RequestInput::ids($input, 'pieceIds');

        if ($ids === []) {
            RequestInput::fail('pieceIds', 'Tick the pieces to send.');
        }

        $sendable = self::sendable($shop)->whereIn('dry_clean_pieces.id', $ids)->pluck('dry_clean_pieces.id')->map(fn ($id) => (string) $id)->all();

        if (count($sendable) !== count($ids)) {
            RequestInput::fail('pieceIds', 'Only pieces of this shop that are in the shop and not already out can be sent.');
        }

        return [
            'shop' => $shop, 'target' => '', 'basedOn' => null,
            'payload' => ['plantId' => (string) $plant->id, 'pieceIds' => $ids, 'codes' => [], 'note' => RequestInput::text($input, 'note', self::NOTE_MAX)],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function sendOutReceive(array $input, DryCleaningFilters $filters): array
    {
        $sendOut = self::optionalRow(DryCleanSendOut::class, $input['sendOutId'] ?? null, $filters, 'sendOutId', 'This send-out is not one of your shops\'.')
            ?? RequestInput::fail('sendOutId', 'Pick the send-out.');
        $ids = RequestInput::ids($input, 'pieceIds');
        $close = (bool) ($input['close'] ?? false);
        $out = self::stillOut((string) $sendOut->id);

        if (array_diff($ids, $out) !== []) {
            RequestInput::fail('pieceIds', 'Only pieces still out on this send-out can come back.');
        }

        if ($ids === [] && ! $close) {
            RequestInput::fail('pieceIds', 'Tick the pieces that came back, or close the send-out.');
        }

        if ($ids === [] && $sendOut->getRawOriginal('received_at') !== null) {
            RequestInput::fail('close', 'This send-out is already closed.');
        }

        return [
            'shop' => (string) $sendOut->branch_id, 'target' => (string) $sendOut->id, 'basedOn' => self::seen($input, $sendOut),
            'payload' => ['pieceIds' => $ids, 'codes' => [], 'close' => $close],
        ];
    }

    /**
     * Pieces of a shop (or of every shop, given null) that may go to the plant: in the shop (not collected, not disposed of) and not out on a send-out.
     *
     * @return Builder<DryCleanPiece>
     */
    public static function sendable(?string $shop): Builder
    {
        return DryCleanPiece::query()->when($shop !== null, fn (Builder $q) => $q->where('dry_clean_pieces.branch_id', $shop))
            ->whereNull('dry_clean_pieces.collected_at')->whereNull('dry_clean_pieces.disposed_at')
            ->where('dry_clean_pieces.stage', '<>', 'collected')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('dry_clean_send_out_lines')
                ->whereColumn('dry_clean_send_out_lines.piece_id', 'dry_clean_pieces.id')
                ->whereColumn('dry_clean_send_out_lines.company_id', 'dry_clean_pieces.company_id')
                ->whereNull('dry_clean_send_out_lines.received_at')->whereNull('dry_clean_send_out_lines.deleted_at'));
    }

    /**
     * The pieces of a send-out not back yet.
     *
     * @return list<string>
     */
    public static function stillOut(string $sendOutId): array
    {
        return DB::table('dry_clean_send_out_lines')->where('send_out_id', $sendOutId)->whereNull('received_at')->whereNull('deleted_at')
            ->pluck('piece_id')->map(fn ($id) => (string) $id)->values()->all();
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $payload
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function onAlteration(DryCleanAlteration $alteration, array $input, array $payload): array
    {
        return ['shop' => (string) $alteration->branch_id, 'target' => (string) $alteration->id, 'payload' => $payload, 'basedOn' => self::seen($input, $alteration)];
    }

    /** @param array<string, mixed> $input */
    private static function alteration(array $input, DryCleaningFilters $filters): DryCleanAlteration
    {
        $alteration = self::optionalRow(DryCleanAlteration::class, $input['alterationId'] ?? null, $filters, 'alterationId', 'This alteration is not one of your shops\'.')
            ?? RequestInput::fail('alterationId', 'Pick the alteration.');
        $status = DryCleanTicket::query()->whereKey($alteration->ticket_id)->value('status');

        if (in_array($status instanceof \BackedEnum ? $status->value : $status, self::CLOSED_TICKET, true)) {
            RequestInput::fail('action', 'The ticket of this alteration is closed.');
        }

        return $alteration;
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @return T|null
     */
    private static function optionalRow(string $model, mixed $id, DryCleaningFilters $filters, string $field, string $message): ?Model
    {
        if ($id === null || $id === '') {
            return null;
        }

        return $filters->scope($model::query())->find((string) $id) ?? RequestInput::fail($field, $message);
    }

    /** @param array<string, mixed> $input */
    private static function shop(array $input, DryCleaningFilters $filters): string
    {
        $shop = (string) ($input['shop'] ?? $filters->shop ?? (count($filters->shops) === 1 ? array_key_first($filters->shops) : ''));

        return isset($filters->shops[$shop]) ? $shop : RequestInput::fail('shop', 'Pick the shop.');
    }

    /**
     * Two active plants (or tailors) of one shop never share a name, spaces and capitals ignored (b-plants-tailors.md).
     *
     * @param  class-string<DryCleanPlant|DryCleanTailor>  $model
     */
    private static function nameFree(string $model, string $kind, string $shop, string $name, mixed $except): void
    {
        $key = self::nameKey($name);
        $taken = $model::query()->where('branch_id', $shop)->where('is_active', true)
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))
            ->pluck('name')->contains(fn ($other) => self::nameKey((string) $other) === $key);

        if ($taken) {
            RequestInput::fail('name', "This shop already has an active {$kind} called {$name}.");
        }
    }

    private static function nameKey(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', '', $name));
    }

    /**
     * A time from the form that must still be to come; null when left empty.
     *
     * @param  array<string, mixed>  $input
     */
    private static function future(array $input, string $key, CarbonImmutable $now): ?CarbonImmutable
    {
        $time = RequestInput::ukTime($input, $key, 'Pick the date and time.');

        if ($time !== null && $time->lessThanOrEqualTo($now)) {
            RequestInput::fail($key, 'The fitting must be in the future.');
        }

        return $time;
    }

    /** @param array<string, mixed> $input */
    private static function seen(array $input, Model $row): int
    {
        return RequestInput::version($input['rowVersion'] ?? null) ?? (int) $row->getAttribute('row_version');
    }
}
