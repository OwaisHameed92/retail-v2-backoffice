<?php

namespace App\Domain\DryCleaning\Requests;

use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Domain\TillData\Models\DryCleanClaim;
use App\Domain\TillData\Models\DryCleanCompensationBand;
use App\Domain\TillData\Models\DryCleanPiece;
use App\Domain\TillData\Models\DryCleanTicket;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Group (d) a claim (D5d, drycleaner/requests/d-claims.md): `claimOpen` from the ticket page, the steps, the offer and
 * closing from the Claims screen. Builds the request's shop, target, `payloadJson` members and `basedOnRowVersion`;
 * only tickets and claims of the dry cleaner shops this user may see can be named. Steps and remedies go by name. The
 * checks are the till's own where the portal can see them (lengths and ranges, a piece of the ticket, an offer waiting
 * for accepted / declined, a closed claim, the reason a step needs, compensation only for damage / loss / wrong item,
 * work not done needs the re-clean first or why not, a figure other than the compensation table's needs a reason).
 * Whether an amount is over the price charged, and the whole price for a refund, the till answers. Nothing here moves
 * money: the till's own refund pays an offer at the counter, and a re-clean is a new ticket taken in there.
 *
 * Form members: ticketId, pieceId, kind, description, customerWants, declaredValue, itemAgeMonths, deadlineAt (UK
 * local `Y-m-d\TH:i`) to open; claimId, step, reason, remedy, amount, includePriceBack, whyNoReclean; rowVersion.
 */
final class ClaimRequestPayload
{
    public const ACTIONS = [
        DryCleanPortalAction::ClaimOpen, DryCleanPortalAction::ClaimStep, DryCleanPortalAction::ClaimOffer, DryCleanPortalAction::ClaimClose,
    ];

    public const KINDS = ['damage', 'loss', 'notDone', 'wrongItem', 'other'];

    /** `claimStep` steps the portal may send (paying and re-cleaning are the counter's). */
    public const STEPS = ['accepted', 'declined', 'reject', 'close', 'reopen', 'note'];

    /** `claimOffer` remedies (`reclean` is the counter's; reject is a step). */
    public const REMEDIES = ['priceReduction', 'refund', 'compensation'];

    /** Compensation is for an item damaged, lost or given to someone else. */
    public const COMPENSATION_KINDS = ['damage', 'loss', 'wrongItem'];

    public const DESCRIPTION_MAX = 2000;

    public const WANTS_MAX = 500;

    public const REASON_MAX = 500;

    public const AGE_MAX = 600;

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    public static function build(DryCleanPortalAction $action, array $input, DryCleaningFilters $filters, CarbonImmutable $now): array
    {
        if ($action === DryCleanPortalAction::ClaimOpen) {
            return self::open($input, $filters, $now);
        }

        $claim = $filters->scope(DryCleanClaim::query())->find((string) ($input['claimId'] ?? ''))
            ?? RequestInput::fail('claimId', 'This claim is not one of your shops\'.');
        $status = RequestInput::status($claim, 'status');
        $on = fn (array $payload) => [
            'shop' => (string) $claim->branch_id, 'target' => (string) $claim->id, 'payload' => $payload,
            'basedOn' => RequestInput::version($input['rowVersion'] ?? null) ?? (int) $claim->row_version,
        ];

        return match ($action) {
            DryCleanPortalAction::ClaimStep => $on(self::step($input, $status)),
            DryCleanPortalAction::ClaimOffer => $on(self::offer($input, $claim, $status)),
            default => $on(['reason' => self::closing($input, $status)]),
        };
    }

    /**
     * The figure the compensation table gives for a claim: the declared value × the percent of the band its item age
     * falls in, to the penny; null when it has no declared value or age, or no band covers it.
     *
     * @param  Collection<int, DryCleanCompensationBand>|null  $bands  the table, when the caller has it already
     */
    public static function tableFigure(?string $declaredValue, ?int $ageMonths, ?Collection $bands = null): ?string
    {
        if ($declaredValue === null || $ageMonths === null) {
            return null;
        }

        $band = ($bands ?? DryCleanCompensationBand::query()->get())
            ->first(fn (DryCleanCompensationBand $b) => (int) $b->age_from_months <= $ageMonths && (int) $b->age_to_months >= $ageMonths);

        return $band === null ? null : number_format(round((float) $declaredValue * (float) $band->percent / 100, 2, PHP_ROUND_HALF_UP), 2, '.', '');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function open(array $input, DryCleaningFilters $filters, CarbonImmutable $now): array
    {
        $ticket = $filters->scope(DryCleanTicket::query())->find((string) ($input['ticketId'] ?? ''))
            ?? RequestInput::fail('ticketId', 'This ticket is not one of your shops\'.');
        $piece = (string) ($input['pieceId'] ?? '');

        if ($piece !== '' && ! DryCleanPiece::query()->where('ticket_id', $ticket->id)->whereKey($piece)->exists()) {
            RequestInput::fail('pieceId', 'That piece is not on this ticket.');
        }

        $kind = $input['kind'] ?? null;

        if (! is_string($kind) || ! in_array($kind, self::KINDS, true)) {
            RequestInput::fail('kind', 'Pick what the claim is about.');
        }

        $description = RequestInput::text($input, 'description', self::DESCRIPTION_MAX);

        if ($description === '') {
            RequestInput::fail('description', 'Describe what went wrong.');
        }

        $age = $input['itemAgeMonths'] ?? null;
        $age = $age === null || $age === '' ? null : $age;

        if ($age !== null && (! (is_int($age) || (is_string($age) && ctype_digit($age))) || (int) $age > self::AGE_MAX)) {
            RequestInput::fail('itemAgeMonths', 'The item\'s age is 0 to 600 months.');
        }

        $deadline = RequestInput::ukTime($input, 'deadlineAt', 'Pick the date and time.');

        if ($deadline !== null && $deadline->lessThanOrEqualTo($now)) {
            RequestInput::fail('deadlineAt', 'The deadline must be in the future.');
        }

        return [
            'shop' => (string) $ticket->branch_id, 'target' => (string) $ticket->id,
            'basedOn' => RequestInput::version($input['rowVersion'] ?? null) ?? (int) $ticket->row_version,
            'payload' => [
                'pieceId' => $piece === '' ? null : $piece,
                'kind' => $kind,
                'description' => $description,
                'customerWants' => RequestInput::text($input, 'customerWants', self::WANTS_MAX),
                'declaredValue' => RequestInput::money($input, 'declaredValue', 'Enter the value in pounds, e.g. 120.00.'),
                'itemAgeMonths' => $age === null ? null : (int) $age,
                'deadlineAt' => RequestInput::iso($deadline),   // null: the till's 14 days
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function step(array $input, ?string $status): array
    {
        $step = $input['step'] ?? null;

        if (! is_string($step) || ! in_array($step, self::STEPS, true)) {
            RequestInput::fail('step', 'Pick what happened.');
        }

        if ($step === 'reopen' && ! in_array($status, ['closed', 'rejected'], true)) {
            RequestInput::fail('action', 'Only a closed or rejected claim can be reopened.');
        }

        if ($step !== 'reopen' && $status === 'closed') {
            RequestInput::fail('action', 'This claim is closed. Reopen it first.');
        }

        if (in_array($step, ['accepted', 'declined'], true) && $status !== 'offered') {
            RequestInput::fail('action', 'There is no offer waiting for the customer\'s answer.');
        }

        $reason = RequestInput::text($input, 'reason', self::REASON_MAX);

        if ($reason === '' && $step !== 'accepted' && ! ($step === 'close' && $status === 'accepted')) {
            RequestInput::fail('reason', 'Say why.');
        }

        return ['step' => $step, 'reason' => $reason];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function offer(array $input, DryCleanClaim $claim, ?string $status): array
    {
        if ($status === 'closed') {
            RequestInput::fail('action', 'This claim is closed. Reopen it first.');
        }

        $remedy = $input['remedy'] ?? null;

        if (! is_string($remedy) || ! in_array($remedy, self::REMEDIES, true)) {
            RequestInput::fail('remedy', 'Offer a price reduction, a refund or compensation.');
        }

        $kind = RequestInput::status($claim, 'kind');

        if ($remedy === 'compensation' && ! in_array($kind, self::COMPENSATION_KINDS, true)) {
            RequestInput::fail('remedy', 'Compensation is for an item damaged, lost or given to someone else. For work not done, re-clean or reduce the price.');
        }

        $amount = RequestInput::money($input, 'amount', 'Enter the amount in pounds, e.g. 2.00.');

        if ($amount === null || $amount <= 0) {
            RequestInput::fail('amount', 'Enter the amount, more than £0.00.');
        }

        $reason = RequestInput::text($input, 'reason', self::REASON_MAX);
        $whyNoReclean = RequestInput::text($input, 'whyNoReclean', self::REASON_MAX);

        if ($kind === 'notDone' && $remedy !== 'compensation' && $claim->reclean_ticket_id === null && $whyNoReclean === '') {
            RequestInput::fail('whyNoReclean', 'Offer the free re-clean first (at the counter), or say why it is not possible.');
        }

        if ($remedy === 'compensation' && $reason === '') {
            $figure = self::tableFigure($claim->declared_value !== null ? (string) $claim->declared_value : null, $claim->item_age_months !== null ? (int) $claim->item_age_months : null);

            if ($figure !== null && number_format($amount, 2, '.', '') !== $figure) {
                RequestInput::fail('reason', "That is not the figure from your compensation table (£{$figure}): say why.");
            }
        }

        return [
            'remedy' => $remedy,
            'amount' => $amount,
            'includePriceBack' => $remedy === 'compensation' && (bool) ($input['includePriceBack'] ?? false),
            'reason' => $reason,
            'whyNoReclean' => $whyNoReclean,
        ];
    }

    /** @param array<string, mixed> $input */
    private static function closing(array $input, ?string $status): string
    {
        if ($status === 'closed') {
            RequestInput::fail('action', 'This claim is closed. Reopen it first.');
        }

        $reason = RequestInput::text($input, 'reason', self::REASON_MAX);

        if ($reason === '' && $status !== 'accepted') {
            RequestInput::fail('reason', 'Say why.');
        }

        return $reason;
    }
}
