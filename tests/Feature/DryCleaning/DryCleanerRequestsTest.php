<?php

use App\Domain\DryCleaning\Actions\CancelDryCleanRequest;
use App\Domain\DryCleaning\Actions\SendDryCleanRequest;
use App\Domain\DryCleaning\Exceptions\DryCleanRequestRefused;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Domain\TillData\Enums\DryCleanPortalRequestStatus;
use App\Domain\TillData\Models\DryCleanPortalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\DryCleaning\DryCleaningFixtures as F;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;
use Tests\Support\ContractSchema;

/*
 * Dry cleaner requests (D5a, pack 2026-12-03, drycleaner/REQUESTS.md): the portal asks one dry cleaner shop's till to do
 * something (a hub-owned DryCleanPortalRequest, in that shop's pull only); the till does it with its own rules and
 * answers on the same row, applied or refused, and its answer always wins. A waiting request may be cancelled; an
 * answered one never changes again. The Requests page lists them with the till's answer as it sent it.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-02 10:00:00');
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    // Both shops are dry cleaners: a request still goes only to the shop it names.
    $this->sync->push([Rows::switchOn(1)])->assertOk();
    $this->sync->push([Rows::switchOn(1, TillFixtures::BRADFORD)], bradford: true)->assertOk();
    $this->ticket = F::ticket($this->company, $this->sync->leeds, 1042);

    $this->send = fn (DryCleanPortalAction $action = DryCleanPortalAction::TicketReady, array $payload = ['rackSlot' => 'B12', 'overrideReason' => '', 'notify' => true], ?string $shop = null, ?string $target = null) => app(SendDryCleanRequest::class)
        ->handle($this->company, $shop ?? $this->sync->leeds->id, $action, $target ?? $this->ticket, $payload, 1, 'Ann Owner');
    $this->requests = function (bool $bradford = false, int $since = 0): array {
        $reply = $this->sync->pull($since, bradford: $bradford)->assertOk();
        expect(ContractSchema::pullErrors($reply->json()))->toBe([]);

        return array_values(array_filter(Pull::changes($reply), fn (array $c) => $c['entity'] === 'DryCleanPortalRequest'));
    };
    // The till's answer: the pulled row pushed back as a U with a higher rowVersion (REQUESTS.md §2).
    $this->answer = fn (array $pulled, array $answer, int $seq = 5, ?int $base = null) => TillFixtures::envelope('DryCleanPortalRequest', [
        ...$pulled, 'rowVersion' => 2, 'updatedAt' => '2026-12-02T10:00:25Z', ...$answer,
    ], $seq, ['op' => 'U', ...($base === null ? [] : ['baseVersion' => $base])]);
    $this->applied = ['status' => 'applied', 'resultCode' => '', 'resultMessage' => 'Ticket 1042: Marked ready; the ready message is queued.', 'appliedAt' => '2026-12-02T10:00:25Z'];
    $this->row = fn (string $id) => DryCleanPortalRequest::withoutCompanyScope()->findOrFail($id);
});

it('sends a request in the pull of the shop it names only, numbered PR-000001 on', function () {
    $first = ($this->send)();
    $second = ($this->send)(DryCleanPortalAction::TicketNote, ['note' => 'Customer rang']);

    $leeds = ($this->requests)();
    expect([$first->reference, $second->reference])->toBe(['PR-000001', 'PR-000002'])
        ->and($leeds)->toHaveCount(2)
        ->and($leeds[0])->toMatchArray(['op' => 'I', 'entityId' => $first->id, 'branchId' => TillFixtures::LEEDS])
        ->and($leeds[0]['payload'])->toMatchArray([
            'reference' => 'PR-000001', 'action' => 'ticketReady', 'targetId' => $this->ticket, 'basedOnRowVersion' => 1,
            'payloadJson' => '{"rackSlot":"B12","overrideReason":"","notify":true}', 'requestedBy' => 'Ann Owner', 'requestedByUserId' => null,
            'requestedAt' => '2026-12-02T10:00:00Z', 'status' => 'pending', 'resultCode' => '', 'resultMessage' => '', 'resultId' => null,
            'appliedAt' => null, 'branchId' => TillFixtures::LEEDS, 'rowVersion' => 1,
        ])
        ->and(($this->requests)(true))->toBe([])
        ->and(DB::table('audit_logs')->where('action', 'drycleaning.request_sent')->count())->toBe(2);
});

it('never sends a request to a shop that is not a dry cleaner, nor one too long for the till', function () {
    $this->sync->push([Rows::setting('vertical.drycleaner', 'false', 2, branch: TillFixtures::BRADFORD)], bradford: true)->assertOk();

    expect(fn () => ($this->send)(shop: $this->sync->bradford->id))->toThrow(ValidationException::class, 'Requests go to dry cleaner shops only.')
        ->and(fn () => ($this->send)(DryCleanPortalAction::TicketNote, ['note' => str_repeat('x', 4000)]))->toThrow(ValidationException::class)
        ->and(DB::table('dry_clean_portal_requests')->count())->toBe(0);
});

it('takes the till\'s answer, with the rows it changed, and never sends it back', function () {
    $request = ($this->send)();
    $pulled = ($this->requests)()[0];

    $this->travelTo('2026-12-02 10:00:30');
    $this->sync->push([
        ($this->answer)($pulled['payload'], $this->applied, base: $pulled['version']),
        Rows::envelope('DryCleanTicket', $this->ticket, 6, ['ticketNo' => 1042, 'status' => 'ready', 'rackSlot' => 'B12', 'rowVersion' => 2], ['op' => 'U']),
    ])->assertOk()->assertJson(['accepted' => 2]);

    $row = ($this->row)($request->id);
    expect($row->status)->toBe(DryCleanPortalRequestStatus::Applied)
        ->and([$row->result_message, $row->applied_at?->toIso8601ZuluString(), $row->row_version, $row->origin_branch_id])
        ->toBe(['Ticket 1042: Marked ready; the ready message is queued.', '2026-12-02T10:00:25Z', 2, $this->sync->leeds->id])
        ->and(DB::table('dry_clean_tickets')->where('id', $this->ticket)->value('status'))->toBe('ready')
        ->and(($this->requests)(false, $pulled['version']))->toBe([])
        ->and(DB::table('sync_conflicts')->count())->toBe(0);

    // A retry of the same answer changes nothing.
    $this->sync->push([($this->answer)($pulled['payload'], $this->applied, seq: 7, base: $pulled['version'])])->assertOk();
    expect(DB::table('sync_conflicts')->count())->toBe(0)->and(($this->row)($request->id)->status)->toBe(DryCleanPortalRequestStatus::Applied);
});

it('lets the till\'s answer win over a cancel sent after the till read the request', function () {
    $request = ($this->send)();
    $pulled = ($this->requests)()[0];

    $this->travelTo('2026-12-02 10:00:20');
    app(CancelDryCleanRequest::class)->handle($this->company, $request->id);
    expect(($this->row)($request->id)->status)->toBe(DryCleanPortalRequestStatus::Cancelled);

    $this->travelTo('2026-12-02 10:00:30');
    $refused = ['status' => 'refused', 'resultCode' => 'drycleaner.request.stale', 'resultMessage' => 'The ticket changed in the shop after you looked.'];
    $this->sync->push([($this->answer)($pulled['payload'], $refused, base: $pulled['version'])])->assertOk();

    expect(DB::table('dry_clean_portal_requests')->where('id', $request->id)->first())
        ->toMatchArray(['status' => 'refused', 'result_code' => 'drycleaner.request.stale', 'result_message' => 'The ticket changed in the shop after you looked.'])
        ->and(DB::table('sync_conflicts')->count())->toBe(0);
});

it('keeps the portal\'s cancel when the till pushes the request back unanswered', function () {
    $request = ($this->send)();
    $pulled = ($this->requests)()[0];
    $this->travelTo('2026-12-02 10:00:20');
    app(CancelDryCleanRequest::class)->handle($this->company, $request->id);

    $this->sync->push([TillFixtures::envelope('DryCleanPortalRequest', [...$pulled['payload'], 'requestedBy' => 'Changed', 'updatedAt' => '2026-12-02T10:00:10Z'], 5, ['op' => 'U', 'at' => '2026-12-02T10:00:10Z', 'baseVersion' => $pulled['version']])])->assertOk();

    expect(($this->row)($request->id)->status)->toBe(DryCleanPortalRequestStatus::Cancelled)
        ->and(DB::table('sync_conflicts')->where('entity', 'DryCleanPortalRequest')->value('kind'))->toBe('hubVersionNewer');
});

it('cancels only a waiting request, as the next version of the same row', function () {
    $request = ($this->send)();
    $version = ($this->requests)()[0]['version'];

    app(CancelDryCleanRequest::class)->handle($this->company, $request->id);
    $cancelled = ($this->requests)(false, $version);
    expect($cancelled)->toHaveCount(1)
        ->and($cancelled[0]['payload'])->toMatchArray(['status' => 'cancelled', 'rowVersion' => 2, 'reference' => 'PR-000001'])
        ->and(fn () => app(CancelDryCleanRequest::class)->handle($this->company, $request->id))->toThrow(ValidationException::class, 'PR-000001 is already cancelled.');

    $answered = ($this->send)();
    $pulled = collect(($this->requests)())->firstWhere('entityId', $answered->id);
    $this->sync->push([($this->answer)($pulled['payload'], $this->applied)])->assertOk();
    expect(fn () => app(CancelDryCleanRequest::class)->handle($this->company, $answered->id))
        ->toThrow(ValidationException::class, 'The shop has already answered PR-000002; it can no longer be cancelled.');
});

it('refuses a portal write of the till\'s answer, a change to a sent request, a move and a delete', function () {
    $request = ($this->send)();

    foreach ([['status' => 'applied'], ['result_message' => 'Done'], ['result_code' => 'x'], ['payload_json' => '{}'], ['branch_id' => $this->sync->bradford->id]] as $change) {
        expect(fn () => Pull::portalUpdate($this->company, 'DryCleanPortalRequest', $request->id, $change))->toThrow(DryCleanRequestRefused::class);
    }

    expect(fn () => ($this->row)($request->id)->delete())->toThrow(DryCleanRequestRefused::class);

    $pulled = ($this->requests)()[0];
    $this->sync->push([($this->answer)($pulled['payload'], $this->applied)])->assertOk();
    expect(fn () => Pull::portalUpdate($this->company, 'DryCleanPortalRequest', $request->id, ['status' => 'cancelled']))
        ->toThrow(DryCleanRequestRefused::class, 'The shop has already answered this request');
});

it('lists the requests with the till\'s answer and lets the right people cancel a waiting one', function () {
    $waiting = ($this->send)();
    $dispose = ($this->send)(DryCleanPortalAction::UncollectedDispose, ['kind' => 'charity', 'proceeds' => 0, 'costs' => 0, 'note' => '']);
    $bradford = ($this->send)(DryCleanPortalAction::PlantSave, ['name' => 'Northern Cleaners'], $this->sync->bradford->id, '');
    $done = ($this->send)();
    $pulled = collect(($this->requests)())->firstWhere('entityId', $done->id);
    $this->sync->push([($this->answer)($pulled['payload'], $this->applied)])->assertOk();

    $owner = F::member($this->company, CompanyRole::Owner);
    $this->actingAs($owner)->get('/app/dry-cleaning/requests')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('app/drycleaning/requests')
        ->where('counts', ['waiting' => 3, 'answered' => 1, 'cancelled' => 0])
        ->where('requests.data.0.reference', 'PR-000004')
        ->where('requests.data.0.status', 'applied')
        ->where('requests.data.0.resultMessage', 'Ticket 1042: Marked ready; the ready message is queued.')
        ->where('requests.data.0.ticketNo', 1042)
        ->where('requests.data.0.canCancel', false)
        ->where('requests.data', fn ($rows) => collect($rows)->where('canCancel', true)->count() === 3));

    // A manager of every shop: not the disposal (owner only).
    $manager = F::member($this->company, CompanyRole::Manager);
    $this->flushSession()->actingAs($manager)->post("/app/dry-cleaning/requests/{$dispose->id}/cancel")->assertForbidden();
    $this->flushSession()->actingAs($manager)->post("/app/dry-cleaning/requests/{$waiting->id}/cancel")
        ->assertRedirect()->assertSessionHas('success', "PR-000001 cancelled. The shop's till gets it at its next sync.");

    // A one-shop manager of Leeds never sees or cancels Bradford's.
    $leedsManager = F::member($this->company, CompanyRole::Manager, $this->sync->leeds);
    $this->flushSession()->actingAs($leedsManager)->post("/app/dry-cleaning/requests/{$bradford->id}/cancel")->assertNotFound();
    $this->flushSession()->actingAs($leedsManager)->get('/app/dry-cleaning/requests')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('requests.data', fn ($rows) => collect($rows)->pluck('shop')->unique()->values()->all() === [$this->sync->leeds->name]));

    // Accountants and staff cannot cancel; the owner can, even a disposal.
    $this->flushSession()->actingAs(F::member($this->company, CompanyRole::Accountant))->post("/app/dry-cleaning/requests/{$dispose->id}/cancel")->assertForbidden();
    $this->flushSession()->actingAs($owner)->post("/app/dry-cleaning/requests/{$dispose->id}/cancel")->assertRedirect();
    expect(DryCleanPortalRequest::withoutCompanyScope()->where('status', 'cancelled')->pluck('reference')->sort()->values()->all())->toBe(['PR-000001', 'PR-000002']);
});
