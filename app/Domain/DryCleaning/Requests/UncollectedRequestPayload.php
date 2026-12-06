<?php

namespace App\Domain\DryCleaning\Requests;

use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Domain\TillData\Models\DryCleanClaim;
use App\Domain\TillData\Models\DryCleanNotice;
use App\Domain\TillData\Models\DryCleanTicket;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Group (e) uncollected goods (D5e, drycleaner/requests/e-uncollected.md), from the Uncollected screen and the ticket
 * page: log a contact, make a letter (notice to collect, notice of intention to sell, reminder), record a letter as
 * handed over or posted, e-mail a copy, and dispose of the goods (owner only, DryCleanRequestActions::OWNER_ONLY).
 * Builds the request's shop, target (always the ticket), `payloadJson` members and `basedOnRowVersion`.
 *
 * **Never automate the law** (Torts (Interference with Goods) Act 1977 Sch.1): only a person's click sends one of
 * these, one step each. The checks are the till's own where the portal can see them (a closed ticket, work not
 * finished, a dispute, an open claim, the notice to collect given before the intention to sell, the letter's method
 * and tracking number, a posted date not to come nor before the letter was made, the intention to sell given and its
 * sale date come before disposing, proceeds only for a sale); the rest (the uncollected period, an address, goods
 * that may not be the customer's, a sale date too soon, contact after the notice) the till answers. Nothing here moves
 * money: what a sale leaves owed to the customer is paid out at the till.
 *
 * Form members: ticketId, kind, note, step (prepare / posted / email), noticeId, saleDate / postedOn (`Y-m-d`), method,
 * trackingNo, tellCustomer, proceeds, costs, rowVersion.
 */
final class UncollectedRequestPayload
{
    public const ACTIONS = [DryCleanPortalAction::UncollectedContact, DryCleanPortalAction::UncollectedNotice, DryCleanPortalAction::UncollectedDispose];

    public const CONTACT_KINDS = ['call', 'text', 'email', 'letter', 'visit', 'other'];

    public const NOTICE_KINDS = ['noticeToCollect', 'noticeOfIntentionToSell', 'reminder'];

    /** How a letter may be given: the notice to collect by hand or post, the intention to sell Signed For or Special Delivery. */
    public const METHODS = [
        'noticeToCollect' => ['hand', 'post'],
        'noticeOfIntentionToSell' => ['signedFor', 'specialDelivery'],
        'reminder' => ['hand', 'post', 'signedFor', 'specialDelivery'],
    ];

    public const DISPOSAL_KINDS = ['sold', 'donated', 'destroyed', 'returnedLate'];

    /** Claim statuses still open (a closed or rejected claim no longer holds the letters back). */
    public const OPEN_CLAIM = ['open', 'offered', 'accepted'];

    public const NOTE_MAX = 500;

    public const TRACKING_MAX = 40;

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    public static function build(DryCleanPortalAction $action, array $input, DryCleaningFilters $filters, CarbonImmutable $now): array
    {
        $ticket = $filters->scope(DryCleanTicket::query())->find((string) ($input['ticketId'] ?? ''))
            ?? RequestInput::fail('ticketId', 'This ticket is not one of your shops\'.');
        $today = $now->setTimezone('Europe/London')->startOfDay();
        $on = fn (array $payload, bool $versioned = false) => [
            'shop' => (string) $ticket->branch_id, 'target' => (string) $ticket->id, 'payload' => $payload,
            'basedOn' => $versioned ? (RequestInput::version($input['rowVersion'] ?? null) ?? (int) $ticket->row_version) : null,
        ];

        return match ($action) {
            DryCleanPortalAction::UncollectedContact => $on(self::contact($input)),
            DryCleanPortalAction::UncollectedNotice => $on(self::notice($input, $ticket, $today)),
            default => $on(self::dispose($input, $ticket, $today), true),
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function contact(array $input): array
    {
        $kind = $input['kind'] ?? 'call';

        if (! is_string($kind) || ! in_array($kind, self::CONTACT_KINDS, true)) {
            RequestInput::fail('kind', 'Pick how the customer was contacted.');
        }

        $note = RequestInput::text($input, 'note', self::NOTE_MAX);

        if ($note === '') {
            RequestInput::fail('note', 'Say what happened.');
        }

        return ['kind' => $kind, 'note' => $note];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function notice(array $input, DryCleanTicket $ticket, CarbonImmutable $today): array
    {
        $step = $input['step'] ?? null;

        if ($step === 'prepare') {
            return self::prepare($input, $ticket, $today);
        }

        if (! in_array($step, ['posted', 'email'], true)) {
            RequestInput::fail('step', 'Pick what to do with the letter.');
        }

        $notice = DryCleanNotice::query()->where('ticket_id', $ticket->id)->find((string) ($input['noticeId'] ?? ''))
            ?? RequestInput::fail('noticeId', 'That letter is not one of this ticket\'s.');

        if ($step === 'email') {
            return ['step' => 'email', 'noticeId' => (string) $notice->id];
        }

        self::open($ticket);

        if ($notice->getRawOriginal('sent_at') !== null) {
            RequestInput::fail('noticeId', 'This letter is already recorded as given. Make a new one to send it again.');
        }

        $kind = RequestInput::status($notice, 'kind') ?? 'noticeToCollect';
        $method = $input['method'] ?? null;

        if (! is_string($method) || ! in_array($method, self::METHODS[$kind] ?? [], true)) {
            RequestInput::fail('method', 'The notice of intention to sell must go by Royal Mail Signed For or Special Delivery, and the notice to collect by hand or by post.');
        }

        $tracking = RequestInput::text($input, 'trackingNo', self::TRACKING_MAX);

        if (in_array($method, ['signedFor', 'specialDelivery'], true) && $tracking === '') {
            RequestInput::fail('trackingNo', 'Type the tracking number from the Signed For or Special Delivery receipt.');
        }

        $posted = RequestInput::date($input, 'postedOn', 'Pick the day it was handed over or posted.');
        $made = $notice->getRawOriginal('created_at');

        if ($posted !== null && ($posted->format('Y-m-d') > $today->format('Y-m-d')
            || ($made !== null && $posted->format('Y-m-d') < CarbonImmutable::parse((string) $made, 'UTC')->setTimezone('Europe/London')->format('Y-m-d')))) {
            RequestInput::fail('postedOn', 'The posted date cannot be in the future or before the letter was made.');
        }

        return [
            'step' => 'posted', 'noticeId' => (string) $notice->id, 'method' => $method,
            'trackingNo' => in_array($method, ['signedFor', 'specialDelivery'], true) ? $tracking : '',
            'postedOn' => $posted?->format('Y-m-d') ?? '',   // empty: today
            'tellCustomer' => (bool) ($input['tellCustomer'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function prepare(array $input, DryCleanTicket $ticket, CarbonImmutable $today): array
    {
        $kind = $input['kind'] ?? 'noticeToCollect';

        if (! is_string($kind) || ! in_array($kind, self::NOTICE_KINDS, true)) {
            RequestInput::fail('kind', 'Pick the letter.');
        }

        self::holdable($ticket);

        if ($kind === 'noticeOfIntentionToSell' && ! self::given($ticket, 'noticeToCollect')->exists()) {
            RequestInput::fail('action', 'Send the notice to collect first, and record it as handed over or posted.');
        }

        $payload = ['step' => 'prepare', 'kind' => $kind];

        if ($kind === 'noticeOfIntentionToSell') {
            $sale = RequestInput::date($input, 'saleDate', 'Pick the sale date.');

            if ($sale !== null && $sale->format('Y-m-d') <= $today->format('Y-m-d')) {
                RequestInput::fail('saleDate', 'The sale date must be after today.');
            }

            $payload['saleDate'] = $sale?->format('Y-m-d') ?? '';   // empty: 3 months and 7 days on
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function dispose(array $input, DryCleanTicket $ticket, CarbonImmutable $today): array
    {
        $kind = $input['kind'] ?? null;

        if (! is_string($kind) || ! in_array($kind, self::DISPOSAL_KINDS, true)) {
            RequestInput::fail('kind', 'Pick what happened to the goods.');
        }

        self::holdable($ticket);
        $notice = self::given($ticket, 'noticeOfIntentionToSell')->orderByDesc('sent_at')->first()
            ?? RequestInput::fail('action', 'Record the notice of intention to sell as posted first.');
        $sale = substr((string) $notice->getRawOriginal('sale_date'), 0, 10);

        if ($sale !== '' && $sale > $today->format('Y-m-d')) {
            RequestInput::fail('action', 'The sale date on the notice of intention to sell has not come yet.');
        }

        $proceeds = RequestInput::money($input, 'proceeds', 'Enter the money raised in pounds, e.g. 100.00.') ?? 0.0;
        $costs = RequestInput::money($input, 'costs', 'Enter the costs in pounds, e.g. 10.00.') ?? 0.0;

        if ($kind !== 'sold' && $proceeds > 0) {
            RequestInput::fail('proceeds', 'Only a sale raises money: give £0.00 for goods donated, destroyed or handed back.');
        }

        return ['kind' => $kind, 'proceeds' => $proceeds, 'costs' => $costs, 'note' => RequestInput::text($input, 'note', self::NOTE_MAX)];
    }

    /** A letter or a disposal needs finished work, no dispute and no open claim, on a ticket still held. */
    private static function holdable(DryCleanTicket $ticket): void
    {
        self::open($ticket);

        if (RequestInput::status($ticket, 'status') !== 'ready') {
            RequestInput::fail('action', 'The work on this ticket is not finished yet: a notice can only follow finished work.');
        }

        if ($ticket->getRawOriginal('disputed_at') !== null) {
            RequestInput::fail('action', 'The bill or the work is disputed: no letter and no sale until the dispute is cleared.');
        }

        if (DryCleanClaim::query()->where('ticket_id', $ticket->id)->whereIn('status', self::OPEN_CLAIM)->exists()) {
            RequestInput::fail('action', 'This ticket has an open claim. Settle the claim first.');
        }
    }

    private static function open(DryCleanTicket $ticket): void
    {
        if (in_array(RequestInput::status($ticket, 'status'), ['collected', 'cancelled', 'disposed'], true)) {
            RequestInput::fail('action', 'This ticket is collected, cancelled or its goods have gone already.');
        }
    }

    /** @return Builder<DryCleanNotice> */
    private static function given(DryCleanTicket $ticket, string $kind): Builder
    {
        return DryCleanNotice::query()->where('ticket_id', $ticket->id)->where('kind', $kind)->whereNotNull('sent_at');
    }
}
