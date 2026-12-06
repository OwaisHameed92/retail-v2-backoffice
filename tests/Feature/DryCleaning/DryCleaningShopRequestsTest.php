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
 * Dry cleaner D5c (drycleaner/requests/b-plants-tailors.md and f-alterations-send-out.md): from the Production and
 * Alterations screens the portal asks a shop's till to add, change or archive a plant or tailor, send pieces to a plant
 * or take them back, and move an alteration on (tailor, back, fitting, fitted, re-alter, no-show). Each is a
 * DryCleanPortalRequest with the pack's payload, checked first against the till's rules the portal can see.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(F::NOW);   // 2026-12-02 10:00 UTC
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->sync->push([Rows::switchOn(1)])->assertOk();   // Leeds is a dry cleaner
    $this->sync->push([Rows::switchOn(1, TillFixtures::BRADFORD)], bradford: true)->assertOk();
    $this->owner = F::member($this->company, CompanyRole::Owner);
    [$c, $l] = [$this->company, $this->sync->leeds];

    $this->ticket = F::ticket($c, $l, 1042);
    $this->piece = F::piece($c, $l, $this->ticket, 1);
    $this->out = F::piece($c, $l, $this->ticket, 2, ['stage' => 'atPlant']);
    $this->collected = F::piece($c, $l, $this->ticket, 3, ['stage' => 'collected', 'collected_at' => '2026-12-01 12:00:00']);
    $this->plant = F::row('dry_clean_plants', $c, $l, ['name' => 'Clean Co', 'phone' => '0113 111', 'is_active' => true, 'row_version' => 4]);
    $this->oldPlant = F::row('dry_clean_plants', $c, $l, ['name' => 'Wash House', 'is_active' => false]);
    $this->tailor = F::row('dry_clean_tailors', $c, $l, ['name' => 'Mr Patel', 'is_external' => true, 'is_active' => true, 'row_version' => 2]);
    $this->tailor2 = F::row('dry_clean_tailors', $c, $l, ['name' => 'Mrs Khan', 'is_external' => false, 'is_active' => true]);
    $this->sendOut = F::row('dry_clean_send_outs', $c, $l, ['number' => 'SO-00001', 'plant_id' => $this->plant, 'sent_at' => '2026-12-01 09:00:00', 'row_version' => 5]);
    F::row('dry_clean_send_out_lines', $c, $l, ['send_out_id' => $this->sendOut, 'piece_id' => $this->out]);
    $this->alteration = F::row('dry_clean_alterations', $c, $l, ['ticket_id' => $this->ticket, 'piece_id' => $this->piece, 'kind' => 'hem', 'tailor_id' => $this->tailor, 'status' => 'withTailor', 'row_version' => 6]);

    // Datasets name the rows made here in capitals (PLANT, ALTERATION…).
    $this->ask = function (array $data, $user = null) {
        $names = ['PLANT' => $this->plant, 'OLD_PLANT' => $this->oldPlant, 'TAILOR2' => $this->tailor2, 'TAILOR' => $this->tailor, 'SEND_OUT' => $this->sendOut,
            'ALTERATION' => $this->alteration, 'PIECE' => $this->piece, 'OUT' => $this->out, 'COLLECTED' => $this->collected, 'LEEDS' => $this->sync->leeds->id, 'BRADFORD' => $this->sync->bradford->id];

        return $this->flushSession()->actingAs($user ?? $this->owner)->from('/app/dry-cleaning/production')
            ->post('/app/dry-cleaning/requests', json_decode(strtr(json_encode($data), collect($names)->mapWithKeys(fn ($id, $k) => ["\"{$k}\"" => json_encode($id)])->all()), true));
    };
    $this->last = fn () => DryCleanPortalRequest::withoutCompanyScope()->orderByDesc('reference')->first();
    $this->id = fn (string $name) => ['PLANT' => $this->plant, 'TAILOR' => $this->tailor, 'SEND_OUT' => $this->sendOut, 'ALTERATION' => $this->alteration][$name] ?? '';
});

it('sends each plant, tailor, send-out and alteration action with the pack\'s payload, in that shop\'s pull only', function (array $form, string $target, array $payload, ?int $basedOn) {
    ($this->ask)($form)->assertRedirect('/app/dry-cleaning/production')
        ->assertSessionHas('success', 'PR-000001 sent to '.$this->sync->leeds->name.". The shop's till does it at its next sync; its answer shows under Requests.");

    $request = ($this->last)();
    $payload = json_decode(strtr(json_encode($payload), ['"TAILOR"' => json_encode($this->tailor2), '"PLANT"' => json_encode($this->plant), '"PIECE"' => json_encode($this->piece), '"OUT"' => json_encode($this->out)]), true);
    expect($request->action->value)->toBe($form['action'])
        ->and((string) $request->target_id)->toBe(($this->id)($target))
        ->and(json_decode($request->payload_json, true))->toBe($payload)
        ->and($request->based_on_row_version)->toBe($basedOn)
        ->and([$request->requested_by, $request->branch_id, $request->status->value])->toBe([$this->owner->name, $this->sync->leeds->id, 'pending']);

    $reply = $this->sync->pull(0)->assertOk();
    expect(ContractSchema::pullErrors($reply->json()))->toBe([])
        ->and(collect(Pull::changes($reply))->where('entity', 'DryCleanPortalRequest')->pluck('entityId')->all())->toBe([$request->id])
        ->and(collect(Pull::changes($this->sync->pull(0, bradford: true)))->where('entity', 'DryCleanPortalRequest')->all())->toBe([]);
})->with([
    'add a plant (the only dry cleaner shop picked)' => [
        ['action' => 'plantSave', 'shop' => 'LEEDS', 'name' => ' Bright Clean ', 'address' => '1 Mill Lane, Leeds', 'phone' => '0113 222'],
        '', ['name' => 'Bright Clean', 'address' => '1 Mill Lane, Leeds', 'phone' => '0113 222'], null,
    ],
    'change a plant, on the version seen' => [
        ['action' => 'plantSave', 'plantId' => 'PLANT', 'rowVersion' => 4, 'name' => 'Clean Co Ltd', 'address' => '', 'phone' => '0113 111'],
        'PLANT', ['name' => 'Clean Co Ltd', 'address' => '', 'phone' => '0113 111'], 4,
    ],
    'archive a plant' => [['action' => 'plantArchive', 'plantId' => 'PLANT', 'rowVersion' => 4, 'archived' => true], 'PLANT', ['archived' => true], 4],
    'add a tailor' => [['action' => 'tailorSave', 'shop' => 'LEEDS', 'name' => 'Ali', 'phone' => '', 'isExternal' => false], '', ['name' => 'Ali', 'phone' => '', 'isExternal' => false], null],
    'change a tailor' => [['action' => 'tailorSave', 'tailorId' => 'TAILOR', 'rowVersion' => 2, 'name' => 'Mr Patel', 'phone' => '07700', 'isExternal' => true], 'TAILOR', ['name' => 'Mr Patel', 'phone' => '07700', 'isExternal' => true], 2],
    'archive a tailor' => [['action' => 'tailorArchive', 'tailorId' => 'TAILOR', 'rowVersion' => 2, 'archived' => true], 'TAILOR', ['archived' => true], 2],
    'send to the plant' => [
        ['action' => 'sendOutCreate', 'shop' => 'LEEDS', 'plantId' => 'PLANT', 'pieceIds' => ['PIECE'], 'note' => 'Van at 2'],
        '', ['plantId' => 'PLANT', 'pieceIds' => ['PIECE'], 'codes' => [], 'note' => 'Van at 2'], null,
    ],
    'back from the plant' => [['action' => 'sendOutReceive', 'sendOutId' => 'SEND_OUT', 'rowVersion' => 5, 'pieceIds' => ['OUT'], 'close' => false], 'SEND_OUT', ['pieceIds' => ['OUT'], 'codes' => [], 'close' => false], 5],
    'close a send-out with pieces still out' => [['action' => 'sendOutReceive', 'sendOutId' => 'SEND_OUT', 'pieceIds' => [], 'close' => true], 'SEND_OUT', ['pieceIds' => [], 'codes' => [], 'close' => true], 5],
    'hand to another tailor' => [
        ['action' => 'alterationTailor', 'alterationId' => 'ALTERATION', 'rowVersion' => 6, 'tailorId' => 'TAILOR2', 'note' => 'Urgent', 'printJobSheet' => true],
        'ALTERATION', ['tailorId' => 'TAILOR', 'note' => 'Urgent', 'printJobSheet' => true], 6,
    ],
    'back from the tailor' => [['action' => 'alterationStatus', 'alterationId' => 'ALTERATION', 'rowVersion' => 6, 'step' => 'backFromTailor'], 'ALTERATION', ['step' => 'backFromTailor', 'note' => '', 'nextFittingAt' => null], 6],
    're-alter with what to change' => [['action' => 'alterationStatus', 'alterationId' => 'ALTERATION', 'step' => 'reAlter', 'note' => 'Take in 1cm more'], 'ALTERATION', ['step' => 'reAlter', 'note' => 'Take in 1cm more', 'nextFittingAt' => null], 6],
    'no-show, next fitting UK time to UTC' => [
        ['action' => 'alterationStatus', 'alterationId' => 'ALTERATION', 'step' => 'noShow', 'nextFittingAt' => '2027-06-01T10:00'],
        'ALTERATION', ['step' => 'noShow', 'note' => '', 'nextFittingAt' => '2027-06-01T09:00:00Z'], 6,
    ],
    'book a fitting' => [['action' => 'alterationFitting', 'alterationId' => 'ALTERATION', 'fittingAt' => '2026-12-08T11:00', 'outcome' => ''], 'ALTERATION', ['fittingAt' => '2026-12-08T11:00:00Z', 'outcome' => null, 'note' => ''], 6],
    'take the fitting off' => [['action' => 'alterationFitting', 'alterationId' => 'ALTERATION', 'fittingAt' => '', 'outcome' => null], 'ALTERATION', ['fittingAt' => null, 'outcome' => null, 'note' => ''], 6],
    'record a fitting' => [['action' => 'alterationFitting', 'alterationId' => 'ALTERATION', 'outcome' => 'fitted', 'note' => 'Perfect'], 'ALTERATION', ['fittingAt' => null, 'outcome' => 'fitted', 'note' => 'Perfect'], 6],
]);

it('refuses what the till would refuse, before sending anything', function (array $form, string $field, string $message, ?Closure $before = null) {
    $before?->call($this);
    ($this->ask)($form)->assertSessionHasErrors([$field => $message]);
    expect(DB::table('dry_clean_portal_requests')->count())->toBe(0);
})->with([
    'not from this screen' => [['action' => 'ticketNote'], 'action', 'That request is not sent from this screen.'],
    'plant with no name' => [['action' => 'plantSave', 'shop' => 'LEEDS', 'name' => ' '], 'name', "Enter the plant's name."],
    'plant name taken (spaces and capitals ignored)' => [['action' => 'plantSave', 'shop' => 'LEEDS', 'name' => 'clean  co'], 'name', 'This shop already has an active plant called clean  co.'],
    'archived plant\'s name is free' => [['action' => 'plantSave', 'shop' => 'LEEDS', 'name' => 'Wash House', 'phone' => str_repeat('1', 41)], 'phone', 'At most 40 characters.'],
    'bring back a plant whose name is taken' => [['action' => 'plantArchive', 'plantId' => 'OLD_PLANT', 'archived' => false], 'name', 'This shop already has an active plant called Wash House.',
        fn () => F::row('dry_clean_plants', $this->company, $this->sync->leeds, ['name' => 'WASH HOUSE', 'is_active' => true])],
    'shop not picked' => [['action' => 'tailorSave', 'shop' => 'nowhere', 'name' => 'Ali'], 'shop', 'Pick the shop.'],
    'tailor name too long' => [['action' => 'tailorSave', 'shop' => 'LEEDS', 'name' => str_repeat('a', 121)], 'name', 'At most 120 characters.'],
    'archive no plant' => [['action' => 'plantArchive'], 'plantId', 'Pick the plant.'],
    'unknown plant' => [['action' => 'plantArchive', 'plantId' => '01KBDA0000000000000000NONE'], 'plantId', "This plant is not one of your shops'."],
    'send to an archived plant' => [['action' => 'sendOutCreate', 'shop' => 'LEEDS', 'plantId' => 'OLD_PLANT', 'pieceIds' => ['PIECE']], 'plantId', "Pick one of this shop's plants."],
    'send nothing' => [['action' => 'sendOutCreate', 'shop' => 'LEEDS', 'plantId' => 'PLANT', 'pieceIds' => []], 'pieceIds', 'Tick the pieces to send.'],
    'send a piece already out' => [['action' => 'sendOutCreate', 'shop' => 'LEEDS', 'plantId' => 'PLANT', 'pieceIds' => ['PIECE', 'OUT']], 'pieceIds', 'Only pieces of this shop that are in the shop and not already out can be sent.'],
    'send a collected piece' => [['action' => 'sendOutCreate', 'shop' => 'LEEDS', 'plantId' => 'PLANT', 'pieceIds' => ['COLLECTED']], 'pieceIds', 'Only pieces of this shop that are in the shop and not already out can be sent.'],
    'receive a piece not out on it' => [['action' => 'sendOutReceive', 'sendOutId' => 'SEND_OUT', 'pieceIds' => ['PIECE']], 'pieceIds', 'Only pieces still out on this send-out can come back.'],
    'receive nothing' => [['action' => 'sendOutReceive', 'sendOutId' => 'SEND_OUT', 'pieceIds' => [], 'close' => false], 'pieceIds', 'Tick the pieces that came back, or close the send-out.'],
    'close a closed send-out' => [['action' => 'sendOutReceive', 'sendOutId' => 'SEND_OUT', 'close' => true], 'close', 'This send-out is already closed.',
        fn () => DB::table('dry_clean_send_outs')->where('id', $this->sendOut)->update(['received_at' => '2026-12-02 08:00:00'])],
    'unknown step' => [['action' => 'alterationStatus', 'alterationId' => 'ALTERATION', 'step' => 'sendToTailor'], 'step', 'Pick what happened.'],
    're-alter without a note' => [['action' => 'alterationStatus', 'alterationId' => 'ALTERATION', 'step' => 'reAlter'], 'note', 'Say what to change: the tailor works from this note.'],
    'fitting re-alter without a note' => [['action' => 'alterationFitting', 'alterationId' => 'ALTERATION', 'outcome' => 'reAlter'], 'note', 'Say what to change: the tailor works from this note.'],
    'unknown outcome' => [['action' => 'alterationFitting', 'alterationId' => 'ALTERATION', 'outcome' => 'ok'], 'outcome', 'Pick how the fitting went.'],
    'fitting in the past' => [['action' => 'alterationFitting', 'alterationId' => 'ALTERATION', 'fittingAt' => '2026-12-01T11:00'], 'fittingAt', 'The fitting must be in the future.'],
    'fitting unreadable' => [['action' => 'alterationFitting', 'alterationId' => 'ALTERATION', 'fittingAt' => 'Tuesday'], 'fittingAt', 'Pick the date and time.'],
    'archived tailor' => [['action' => 'alterationTailor', 'alterationId' => 'ALTERATION', 'tailorId' => 'TAILOR2'], 'tailorId', "Pick one of this shop's tailors.",
        fn () => DB::table('dry_clean_tailors')->where('id', $this->tailor2)->update(['is_active' => false])],
    'closed ticket' => [['action' => 'alterationStatus', 'alterationId' => 'ALTERATION', 'step' => 'backFromTailor'], 'action', 'The ticket of this alteration is closed.',
        fn () => DB::table('dry_clean_tickets')->where('id', $this->ticket)->update(['status' => 'collected'])],
    'no alteration' => [['action' => 'alterationFitting'], 'alterationId', 'Pick the alteration.'],
]);

it('lets only owners and managers ask, a one-shop manager only for their shop', function () {
    $bradfordPlant = F::row('dry_clean_plants', $this->company, $this->sync->bradford, ['name' => 'North Plant', 'is_active' => true]);
    $leedsManager = F::member($this->company, CompanyRole::Manager, $this->sync->leeds);
    $add = ['action' => 'tailorSave', 'shop' => 'LEEDS', 'name' => 'Ali'];

    ($this->ask)($add, F::member($this->company, CompanyRole::Accountant))->assertForbidden();
    ($this->ask)($add, F::member($this->company, CompanyRole::Staff))->assertForbidden();
    ($this->ask)(['action' => 'plantArchive', 'plantId' => $bradfordPlant], $leedsManager)->assertSessionHasErrors(['plantId' => "This plant is not one of your shops'."]);
    ($this->ask)([...$add, 'shop' => 'BRADFORD'], $leedsManager)->assertSessionHasErrors(['shop' => 'Pick the shop.']);
    ($this->ask)($add, $leedsManager)->assertSessionHasNoErrors();
    ($this->ask)(['action' => 'plantArchive', 'plantId' => $bradfordPlant], F::member($this->company, CompanyRole::Manager))->assertSessionHasNoErrors();

    expect(DryCleanPortalRequest::withoutCompanyScope()->pluck('branch_id')->all())->toEqualCanonicalizing([$this->sync->leeds->id, $this->sync->bradford->id]);
});

it('gives the Production and Alterations screens what the request forms need', function () {
    $this->actingAs($this->owner)->get('/app/dry-cleaning/production')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('canRequest', true)
        ->where('sendable', fn ($rows) => collect($rows)->pluck('id')->all() === [$this->piece])
        ->where('sendOuts.0.rowVersion', 5)
        ->where('sendOuts.0.shopId', $this->sync->leeds->id)
        ->where('sendOuts.0.out', fn ($rows) => collect($rows)->map(fn ($r) => [$r['id'], $r['ticketNo'], $r['pieceNo'], $r['stage']])->all() === [[$this->out, 1042, 2, 'atPlant']])
        ->where('plants', fn ($rows) => collect($rows)->map(fn ($r) => [$r['name'], $r['rowVersion'], $r['shopId']])->all() === [['Clean Co', 4, $this->sync->leeds->id], ['Wash House', 1, $this->sync->leeds->id]]));

    $this->actingAs($this->owner)->get('/app/dry-cleaning/alterations')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('canRequest', true)
        ->where('alterations.data.0.rowVersion', 6)
        ->where('alterations.data.0.tailorId', $this->tailor)
        ->where('alterations.data.0.shopId', $this->sync->leeds->id)
        ->where('tailors.0.rowVersion', 2));
});
