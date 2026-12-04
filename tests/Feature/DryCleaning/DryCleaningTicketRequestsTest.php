<?php

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\TillData\Models\DryCleanPortalRequest;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\DryCleaning\DryCleaningFixtures as F;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;
use Tests\Support\ContractSchema;

/*
 * Dry cleaner D5b (drycleaner/requests/a-tickets.md): from a ticket's page the portal asks its shop's till to move the
 * collection date, save a ticket or garment note, mark it ready, move pieces to a stage, change the rail slot, resend
 * the ready message or set / clear a dispute. Each is a DryCleanPortalRequest with the pack's payload, checked first
 * against the till's rules the portal can see; the till does it and answers.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(F::NOW);   // 2026-12-02 10:00 UTC
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->sync->push([Rows::switchOn(1)])->assertOk();   // Leeds is a dry cleaner
    $this->sync->push([Rows::switchOn(1, TillFixtures::BRADFORD)], bradford: true)->assertOk();
    $this->owner = F::member($this->company, CompanyRole::Owner);
    $this->ticket = F::ticket($this->company, $this->sync->leeds, 1042, ['row_version' => 3]);   // in progress, promised 3 Dec 17:00
    $this->piece = F::piece($this->company, $this->sync->leeds, $this->ticket, 1, ['row_version' => 2, 'stage' => 'received']);
    $this->collected = F::piece($this->company, $this->sync->leeds, $this->ticket, 2, ['stage' => 'collected', 'collected_at' => '2026-12-01 12:00:00']);
    // Datasets name the test pieces as PIECE / COLLECTED (their ids are made here).
    $this->ask = fn (array $data, $user = null, ?string $ticket = null) => $this->flushSession()->actingAs($user ?? $this->owner)
        ->from("/app/dry-cleaning/tickets/{$this->ticket}")
        ->post('/app/dry-cleaning/tickets/'.($ticket ?? $this->ticket).'/requests', json_decode(strtr(json_encode($data), ['"PIECE"' => json_encode($this->piece), '"COLLECTED"' => json_encode($this->collected)]), true));
    $this->last = fn () => DryCleanPortalRequest::withoutCompanyScope()->orderByDesc('reference')->first();
    $this->ready = fn () => DB::table('dry_clean_tickets')->where('id', $this->ticket)->update(['status' => 'ready', 'rack_slot' => 'B12', 'ready_stamped_at' => '2026-12-02 09:00:00']);
});

it('sends each ticket action with the pack\'s payload, aimed at the ticket or the piece, in that shop\'s pull', function (array $form, string $target, array $payload, int $basedOn, ?Closure $before = null) {
    $before?->call($this);
    ($this->ask)($form)->assertRedirect("/app/dry-cleaning/tickets/{$this->ticket}")
        ->assertSessionHas('success', 'PR-000001 sent to '.$this->sync->leeds->name.". The shop's till does it at its next sync and answers below.");

    $request = ($this->last)();
    expect($request->action->value)->toBe($form['action'])
        ->and($request->target_id)->toBe($target === 'piece' ? $this->piece : $this->ticket)
        ->and(json_decode($request->payload_json, true))->toBe($payload)
        ->and($request->based_on_row_version)->toBe($basedOn)
        ->and([$request->requested_by, $request->branch_id, $request->status->value])->toBe([$this->owner->name, $this->sync->leeds->id, 'pending']);

    $reply = $this->sync->pull(0)->assertOk();
    expect(ContractSchema::pullErrors($reply->json()))->toBe([])
        ->and(collect(Pull::changes($reply))->where('entity', 'DryCleanPortalRequest')->pluck('entityId')->all())->toBe([$request->id])
        ->and(collect(Pull::changes($this->sync->pull(0, bradford: true)))->where('entity', 'DryCleanPortalRequest')->all())->toBe([]);
})->with([
    'collection date (UK time to UTC)' => [
        ['action' => 'ticketCollectionDate', 'rowVersion' => 3, 'readyAt' => '2026-12-05T16:00', 'reason' => 'Waiting for a button', 'notify' => true],
        'ticket', ['readyAt' => '2026-12-05T16:00:00Z', 'reason' => 'Waiting for a button', 'notify' => true], 3,
    ],
    'collection date in summer time' => [
        ['action' => 'ticketCollectionDate', 'rowVersion' => 3, 'readyAt' => '2027-06-01T10:00', 'notify' => false],
        'ticket', ['readyAt' => '2027-06-01T09:00:00Z', 'reason' => '', 'notify' => false], 3,
    ],
    'ticket note' => [['action' => 'ticketNote', 'rowVersion' => 3, 'note' => ' Customer will collect Saturday '], 'ticket', ['note' => 'Customer will collect Saturday'], 3],
    'ticket note cleared' => [['action' => 'ticketNote', 'rowVersion' => 3, 'note' => ''], 'ticket', ['note' => ''], 3],
    'garment note, on the piece\'s version' => [['action' => 'pieceNote', 'rowVersion' => 2, 'pieceId' => 'PIECE', 'note' => 'Loose button on the cuff'], 'piece', ['note' => 'Loose button on the cuff'], 2],
    'mark ready' => [['action' => 'ticketReady', 'rowVersion' => 3, 'rackSlot' => 'B12', 'overrideReason' => '', 'notify' => true], 'ticket', ['rackSlot' => 'B12', 'overrideReason' => '', 'notify' => true], 3],
    'pieces to a stage (none ticked = every piece in)' => [['action' => 'pieceStage', 'rowVersion' => 3, 'stage' => 'cleaning', 'pieceIds' => []], 'ticket', ['stage' => 'cleaning', 'pieceIds' => []], 3],
    'rail slot' => [['action' => 'ticketRackSlot', 'rowVersion' => 3, 'rackSlot' => 'D4'], 'ticket', ['rackSlot' => 'D4'], 3, fn () => ($this->ready)()],
    'resend ready message' => [['action' => 'ticketResendReady', 'rowVersion' => 3], 'ticket', [], 3, fn () => ($this->ready)()],
    'dispute' => [['action' => 'ticketDispute', 'rowVersion' => 3, 'isDisputed' => true, 'note' => 'Says the stain was not there before'], 'ticket', ['isDisputed' => true, 'note' => 'Says the stain was not there before'], 3],
    'dispute cleared' => [['action' => 'ticketDispute', 'rowVersion' => 3, 'isDisputed' => false, 'note' => ''], 'ticket', ['isDisputed' => false, 'note' => ''], 3],
]);

it('sends the ticked pieces only, and the piece the note is for', function () {
    ($this->ask)(['action' => 'pieceStage', 'stage' => 'qualityCheck', 'pieceIds' => [$this->piece]])->assertSessionHasNoErrors();
    expect(json_decode(($this->last)()->payload_json, true))->toBe(['stage' => 'qualityCheck', 'pieceIds' => [$this->piece]]);

    ($this->ask)(['action' => 'pieceNote', 'pieceId' => $this->piece, 'note' => 'Loose button'])->assertSessionHasNoErrors();
    expect(($this->last)()->target_id)->toBe($this->piece)->and(($this->last)()->based_on_row_version)->toBe(2);
});

it('refuses what the till would refuse, before sending anything', function (array $form, string $field, string $message, ?Closure $before = null) {
    $before?->call($this);
    ($this->ask)($form)->assertSessionHasErrors([$field => $message]);
    expect(DB::table('dry_clean_portal_requests')->count())->toBe(0);
})->with([
    'date in the past' => [['action' => 'ticketCollectionDate', 'readyAt' => '2026-12-01T16:00'], 'readyAt', 'The new ready time must be in the future.'],
    'date not later' => [['action' => 'ticketCollectionDate', 'readyAt' => '2026-12-03T17:00'], 'readyAt', 'The new ready time must be later than the one promised.'],
    'date unreadable' => [['action' => 'ticketCollectionDate', 'readyAt' => 'Saturday'], 'readyAt', 'Pick the new collection date and time.'],
    'delay a ready ticket' => [['action' => 'ticketCollectionDate', 'readyAt' => '2026-12-09T16:00'], 'action', 'Only a ticket still being worked on can be delayed.', fn () => ($this->ready)()],
    'ready again' => [['action' => 'ticketReady'], 'action', 'Only a ticket still being worked on can be marked ready.', fn () => ($this->ready)()],
    'quick drop not listed' => [['action' => 'ticketReady'], 'action', 'List the pieces of this quick drop first (on the till).', fn () => DB::table('dry_clean_tickets')->where('id', $this->ticket)->update(['is_quick_drop' => true])],
    'slot off the rail' => [['action' => 'ticketRackSlot', 'rackSlot' => 'D4'], 'action', 'Only a ticket on the rail has a slot. Mark it ready first.'],
    'empty slot' => [['action' => 'ticketRackSlot', 'rackSlot' => ' '], 'rackSlot', 'Enter the rail slot.', fn () => ($this->ready)()],
    'slot too long' => [['action' => 'ticketReady', 'rackSlot' => str_repeat('A', 21)], 'rackSlot', 'At most 20 characters.'],
    'resend while in progress' => [['action' => 'ticketResendReady'], 'action', 'Only a ticket waiting on the rail gets the ready message.'],
    'ticket note too long' => [['action' => 'ticketNote', 'note' => str_repeat('n', 1001)], 'note', 'At most 1000 characters.'],
    'garment note of no piece of the ticket' => [['action' => 'pieceNote', 'pieceId' => 'x', 'note' => 'n'], 'pieceId', 'Pick a piece of this ticket.'],
    'garment note too long' => [['action' => 'pieceNote', 'pieceId' => 'PIECE', 'note' => str_repeat('n', 501)], 'note', 'At most 500 characters.'],
    'unknown stage' => [['action' => 'pieceStage', 'stage' => 'collected'], 'stage', 'Pick the stage to move them to.'],
    'collected piece' => [['action' => 'pieceStage', 'stage' => 'ready', 'pieceIds' => ['COLLECTED']], 'pieceIds', 'Only pieces of this ticket still in the shop can be moved.'],
    'dispute without a note' => [['action' => 'ticketDispute', 'isDisputed' => true, 'note' => ''], 'note', 'Say what the customer disputes: no letters, sale or reminders go while it is set.'],
    'not a ticket action' => [['action' => 'uncollectedDispose'], 'action', 'That is not a ticket request.'],
]);

it('lets only owners and managers ask, a one-shop manager only for their shop\'s tickets', function () {
    $bradford = F::ticket($this->company, $this->sync->bradford, 7);
    $note = ['action' => 'ticketNote', 'note' => 'Hello'];

    ($this->ask)($note, F::member($this->company, CompanyRole::Accountant))->assertForbidden();
    ($this->ask)($note, F::member($this->company, CompanyRole::Staff))->assertForbidden();
    ($this->ask)($note, F::member($this->company, CompanyRole::Manager, $this->sync->leeds), $bradford)->assertNotFound();
    ($this->ask)($note, F::member($this->company, CompanyRole::Manager, $this->sync->leeds))->assertSessionHasNoErrors();
    ($this->ask)($note, F::member($this->company, CompanyRole::Manager), $bradford)->assertSessionHasNoErrors();
    ($this->ask)($note, null, '01KBDA0000000000000000NONE')->assertNotFound();

    expect(DryCleanPortalRequest::withoutCompanyScope()->pluck('branch_id')->sort()->values()->all())->toEqualCanonicalizing([$this->sync->leeds->id, $this->sync->bradford->id]);
});

it('shows the ticket\'s requests with the till\'s answer, and the ask buttons to those who may', function () {
    ($this->ask)(['action' => 'ticketNote', 'note' => 'Hello'])->assertSessionHasNoErrors();
    ($this->ask)(['action' => 'pieceNote', 'pieceId' => $this->piece, 'note' => 'Button'])->assertSessionHasNoErrors();
    DB::table('dry_clean_portal_requests')->where('reference', 'PR-000001')->update(['status' => 'applied', 'result_message' => 'Ticket 1042: Ticket note saved.', 'applied_at' => '2026-12-02 10:00:25']);
    F::ticket($this->company, $this->sync->leeds, 1043);   // another ticket's request never shows here
    $page = fn ($user) => $this->flushSession()->actingAs($user)->get("/app/dry-cleaning/tickets/{$this->ticket}")->assertOk();

    $page($this->owner)->assertInertia(fn (Assert $p) => $p
        ->where('canRequest', true)
        ->where('ticket.rowVersion', 3)
        ->where('pieces.0.rowVersion', 2)
        ->where('requests', fn ($rows) => collect($rows)->map(fn ($r) => [$r['reference'], $r['actionLabel'], $r['pieceNo'], $r['status'], $r['resultMessage']])->all() === [
            ['PR-000002', 'Garment note', 1, 'pending', null],
            ['PR-000001', 'Ticket note', null, 'applied', 'Ticket 1042: Ticket note saved.'],
        ]));

    // A manager of Leeds only may ask about a Leeds ticket.
    $page(F::member($this->company, CompanyRole::Manager, $this->sync->leeds))->assertInertia(fn (Assert $p) => $p->where('canRequest', true));
});
