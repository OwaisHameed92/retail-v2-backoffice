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
 * Dry cleaner D5e (drycleaner/requests/e-uncollected.md): from the Uncollected screen and the ticket page the portal
 * asks a shop's till to log a contact, make a letter, record it as handed over or posted, e-mail a copy, and (the owner
 * only) dispose of the goods. Each step is a person's request, never a timer's; the portal checks the law's order where
 * it can see it, and the till keeps it. Nothing here moves money.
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

    // Ready since August: the notice to collect given, the intention to sell given (sale date passed), a reminder made.
    $this->ticket = F::ticket($c, $l, 1042, ['status' => 'ready', 'ready_stamped_at' => '2026-07-01 12:00:00', 'row_version' => 7]);
    F::piece($c, $l, $this->ticket, 1, ['stage' => 'ready']);
    $notice = fn (string $kind, array $more) => F::row('dry_clean_notices', $c, $l, ['ticket_id' => $this->ticket, 'kind' => $kind, ...$more]);
    $this->collect = $notice('noticeToCollect', ['sent_at' => '2026-08-01 10:00:00', 'method' => 'post', 'created_at' => '2026-08-01 09:00:00']);
    $this->intention = $notice('noticeOfIntentionToSell', ['sent_at' => '2026-08-20 10:00:00', 'method' => 'signedFor', 'tracking_no' => 'AB1GB', 'sale_date' => '2026-12-01',
        'created_at' => '2026-08-20 09:00:00']);
    $this->draft = $notice('reminder', ['body_snapshot' => 'Dear customer, your garments are waiting.']);   // made 30 Nov, not given
    $other = F::ticket($c, $l, 1043, ['status' => 'ready']);
    $this->otherNotice = F::row('dry_clean_notices', $c, $l, ['ticket_id' => $other, 'kind' => 'reminder']);

    $this->ask = function (array $data, $user = null) {
        $names = ['TICKET' => $this->ticket, 'COLLECT' => $this->collect, 'INTENTION' => $this->intention, 'DRAFT' => $this->draft, 'OTHER_NOTICE' => $this->otherNotice];

        return $this->flushSession()->actingAs($user ?? $this->owner)->from('/app/dry-cleaning/uncollected')
            ->post('/app/dry-cleaning/requests', json_decode(strtr(json_encode(['ticketId' => 'TICKET', ...$data]), collect($names)->mapWithKeys(fn ($id, $k) => ["\"{$k}\"" => json_encode($id)])->all()), true));
    };
    $this->last = fn () => DryCleanPortalRequest::withoutCompanyScope()->orderByDesc('reference')->first();
});

it('sends each uncollected-goods step with the pack\'s payload, aimed at the ticket, in that shop\'s pull only', function (array $form, array $payload, ?int $basedOn) {
    ($this->ask)($form)->assertRedirect('/app/dry-cleaning/uncollected')
        ->assertSessionHas('success', 'PR-000001 sent to '.$this->sync->leeds->name.". The shop's till does it at its next sync; its answer shows under Requests.");

    $request = ($this->last)();
    $payload = json_decode(strtr(json_encode($payload), ['"DRAFT"' => json_encode($this->draft), '"COLLECT"' => json_encode($this->collect)]), true);
    expect($request->action->value)->toBe($form['action'])
        ->and((string) $request->target_id)->toBe($this->ticket)
        ->and(json_decode($request->payload_json, true))->toBe($payload)
        ->and($request->based_on_row_version)->toBe($basedOn)
        ->and([$request->requested_by, $request->branch_id, $request->status->value])->toBe([$this->owner->name, $this->sync->leeds->id, 'pending']);

    $reply = $this->sync->pull(0)->assertOk();
    expect(ContractSchema::pullErrors($reply->json()))->toBe([])
        ->and(collect(Pull::changes($reply))->where('entity', 'DryCleanPortalRequest')->pluck('entityId')->all())->toBe([$request->id])
        ->and(collect(Pull::changes($this->sync->pull(0, bradford: true)))->where('entity', 'DryCleanPortalRequest')->all())->toBe([]);
})->with([
    'a call logged' => [['action' => 'uncollectedContact', 'kind' => 'call', 'note' => ' No answer, left a voicemail '], ['kind' => 'call', 'note' => 'No answer, left a voicemail'], null],
    'a visit logged' => [['action' => 'uncollectedContact', 'kind' => 'visit', 'note' => 'Came in, will pay Friday'], ['kind' => 'visit', 'note' => 'Came in, will pay Friday'], null],
    'make a notice to collect' => [['action' => 'uncollectedNotice', 'step' => 'prepare', 'kind' => 'noticeToCollect'], ['step' => 'prepare', 'kind' => 'noticeToCollect'], null],
    'make a notice of intention to sell, sale date set' => [
        ['action' => 'uncollectedNotice', 'step' => 'prepare', 'kind' => 'noticeOfIntentionToSell', 'saleDate' => '2027-03-09'],
        ['step' => 'prepare', 'kind' => 'noticeOfIntentionToSell', 'saleDate' => '2027-03-09'], null,
    ],
    'make a notice of intention to sell, the till\'s sale date' => [
        ['action' => 'uncollectedNotice', 'step' => 'prepare', 'kind' => 'noticeOfIntentionToSell', 'saleDate' => ''],
        ['step' => 'prepare', 'kind' => 'noticeOfIntentionToSell', 'saleDate' => ''], null,
    ],
    'record a letter as posted, signed for' => [
        ['action' => 'uncollectedNotice', 'step' => 'posted', 'noticeId' => 'DRAFT', 'method' => 'signedFor', 'trackingNo' => 'AB123456789GB', 'postedOn' => '2026-12-02', 'tellCustomer' => true],
        ['step' => 'posted', 'noticeId' => 'DRAFT', 'method' => 'signedFor', 'trackingNo' => 'AB123456789GB', 'postedOn' => '2026-12-02', 'tellCustomer' => true], null,
    ],
    'record a letter handed over today' => [
        ['action' => 'uncollectedNotice', 'step' => 'posted', 'noticeId' => 'DRAFT', 'method' => 'hand', 'trackingNo' => 'ignored', 'postedOn' => '', 'tellCustomer' => false],
        ['step' => 'posted', 'noticeId' => 'DRAFT', 'method' => 'hand', 'trackingNo' => '', 'postedOn' => '', 'tellCustomer' => false], null,
    ],
    'e-mail a copy' => [['action' => 'uncollectedNotice', 'step' => 'email', 'noticeId' => 'COLLECT'], ['step' => 'email', 'noticeId' => 'COLLECT'], null],
    'goods sold' => [
        ['action' => 'uncollectedDispose', 'rowVersion' => 7, 'kind' => 'sold', 'proceeds' => '100', 'costs' => '10.00', 'note' => 'Sold to a second-hand dealer'],
        ['kind' => 'sold', 'proceeds' => 100.0, 'costs' => 10.0, 'note' => 'Sold to a second-hand dealer'], 7,
    ],
    'goods given to charity' => [['action' => 'uncollectedDispose', 'kind' => 'donated'], ['kind' => 'donated', 'proceeds' => 0.0, 'costs' => 0.0, 'note' => ''], 7],
]);

it('refuses what the till would refuse, keeping the law\'s order, before sending anything', function (array $form, string $field, string $message, ?Closure $before = null) {
    $before?->call($this);
    ($this->ask)($form)->assertSessionHasErrors([$field => $message]);
    expect(DB::table('dry_clean_portal_requests')->count())->toBe(0);
})->with([
    'unknown ticket' => [['action' => 'uncollectedContact', 'ticketId' => '01KBDA0000000000000000NONE', 'note' => 'x'], 'ticketId', "This ticket is not one of your shops'."],
    'contact without a note' => [['action' => 'uncollectedContact', 'kind' => 'call', 'note' => ''], 'note', 'Say what happened.'],
    'contact of no kind' => [['action' => 'uncollectedContact', 'kind' => 'pigeon', 'note' => 'x'], 'kind', 'Pick how the customer was contacted.'],
    'unknown letter step' => [['action' => 'uncollectedNotice', 'step' => 'print'], 'step', 'Pick what to do with the letter.'],
    'unknown letter' => [['action' => 'uncollectedNotice', 'step' => 'prepare', 'kind' => 'finalDemand'], 'kind', 'Pick the letter.'],
    'work not finished' => [['action' => 'uncollectedNotice', 'step' => 'prepare', 'kind' => 'noticeToCollect'], 'action', 'The work on this ticket is not finished yet: a notice can only follow finished work.',
        fn () => DB::table('dry_clean_tickets')->where('id', $this->ticket)->update(['status' => 'inProgress'])],
    'ticket collected' => [['action' => 'uncollectedNotice', 'step' => 'prepare', 'kind' => 'noticeToCollect'], 'action', 'This ticket is collected, cancelled or its goods have gone already.',
        fn () => DB::table('dry_clean_tickets')->where('id', $this->ticket)->update(['status' => 'collected'])],
    'disputed' => [['action' => 'uncollectedNotice', 'step' => 'prepare', 'kind' => 'reminder'], 'action', 'The bill or the work is disputed: no letter and no sale until the dispute is cleared.',
        fn () => DB::table('dry_clean_tickets')->where('id', $this->ticket)->update(['disputed_at' => '2026-11-01 10:00:00'])],
    'open claim' => [['action' => 'uncollectedNotice', 'step' => 'prepare', 'kind' => 'reminder'], 'action', 'This ticket has an open claim. Settle the claim first.',
        fn () => F::row('dry_clean_claims', $this->company, $this->sync->leeds, ['ticket_id' => $this->ticket, 'kind' => 'damage', 'status' => 'offered'])],
    'intention before the notice to collect is given' => [['action' => 'uncollectedNotice', 'step' => 'prepare', 'kind' => 'noticeOfIntentionToSell'], 'action',
        'Send the notice to collect first, and record it as handed over or posted.', fn () => DB::table('dry_clean_notices')->where('id', $this->collect)->update(['sent_at' => null])],
    'sale date not after today' => [['action' => 'uncollectedNotice', 'step' => 'prepare', 'kind' => 'noticeOfIntentionToSell', 'saleDate' => '2026-12-02'], 'saleDate', 'The sale date must be after today.'],
    'a letter of another ticket' => [['action' => 'uncollectedNotice', 'step' => 'posted', 'noticeId' => 'OTHER_NOTICE', 'method' => 'hand'], 'noticeId', "That letter is not one of this ticket's."],
    'a letter already given' => [['action' => 'uncollectedNotice', 'step' => 'posted', 'noticeId' => 'COLLECT', 'method' => 'hand'], 'noticeId', 'This letter is already recorded as given. Make a new one to send it again.'],
    'intention to sell by hand' => [['action' => 'uncollectedNotice', 'step' => 'posted', 'noticeId' => 'DRAFT', 'method' => 'hand'], 'method',
        'The notice of intention to sell must go by Royal Mail Signed For or Special Delivery, and the notice to collect by hand or by post.',
        fn () => DB::table('dry_clean_notices')->where('id', $this->draft)->update(['kind' => 'noticeOfIntentionToSell'])],
    'signed for without tracking' => [['action' => 'uncollectedNotice', 'step' => 'posted', 'noticeId' => 'DRAFT', 'method' => 'signedFor', 'trackingNo' => ' '], 'trackingNo',
        'Type the tracking number from the Signed For or Special Delivery receipt.'],
    'posted tomorrow' => [['action' => 'uncollectedNotice', 'step' => 'posted', 'noticeId' => 'DRAFT', 'method' => 'post', 'postedOn' => '2026-12-03'], 'postedOn', 'The posted date cannot be in the future or before the letter was made.'],
    'posted before it was made' => [['action' => 'uncollectedNotice', 'step' => 'posted', 'noticeId' => 'DRAFT', 'method' => 'post', 'postedOn' => '2026-11-29'], 'postedOn', 'The posted date cannot be in the future or before the letter was made.'],
    'dispose of no kind' => [['action' => 'uncollectedDispose', 'kind' => 'lost'], 'kind', 'Pick what happened to the goods.'],
    'dispose before the intention is given' => [['action' => 'uncollectedDispose', 'kind' => 'destroyed'], 'action', 'Record the notice of intention to sell as posted first.',
        fn () => DB::table('dry_clean_notices')->where('id', $this->intention)->update(['sent_at' => null])],
    'dispose before the sale date' => [['action' => 'uncollectedDispose', 'kind' => 'sold', 'proceeds' => '50'], 'action', 'The sale date on the notice of intention to sell has not come yet.',
        fn () => DB::table('dry_clean_notices')->where('id', $this->intention)->update(['sale_date' => '2026-12-20'])],
    'proceeds without a sale' => [['action' => 'uncollectedDispose', 'kind' => 'donated', 'proceeds' => '5'], 'proceeds', 'Only a sale raises money: give £0.00 for goods donated, destroyed or handed back.'],
    'proceeds unreadable' => [['action' => 'uncollectedDispose', 'kind' => 'sold', 'proceeds' => 'lots'], 'proceeds', 'Enter the money raised in pounds, e.g. 100.00.'],
    'dispose of a disputed ticket' => [['action' => 'uncollectedDispose', 'kind' => 'sold'], 'action', 'The bill or the work is disputed: no letter and no sale until the dispute is cleared.',
        fn () => DB::table('dry_clean_tickets')->where('id', $this->ticket)->update(['disputed_at' => '2026-11-01 10:00:00'])],
]);

it('lets owners and managers ask, a one-shop manager only for their shop, and only the owner dispose of goods', function () {
    $bradford = F::ticket($this->company, $this->sync->bradford, 7, ['status' => 'ready']);
    $leedsManager = F::member($this->company, CompanyRole::Manager, $this->sync->leeds);
    $contact = ['action' => 'uncollectedContact', 'note' => 'No answer'];

    ($this->ask)($contact, F::member($this->company, CompanyRole::Accountant))->assertForbidden();
    ($this->ask)($contact, F::member($this->company, CompanyRole::Staff))->assertForbidden();
    ($this->ask)([...$contact, 'ticketId' => $bradford], $leedsManager)->assertSessionHasErrors(['ticketId' => "This ticket is not one of your shops'."]);
    ($this->ask)(['action' => 'uncollectedDispose', 'kind' => 'destroyed'], F::member($this->company, CompanyRole::Manager))->assertForbidden();
    ($this->ask)($contact, $leedsManager)->assertSessionHasNoErrors();
    ($this->ask)(['action' => 'uncollectedDispose', 'kind' => 'destroyed'])->assertSessionHasNoErrors();

    expect(DryCleanPortalRequest::withoutCompanyScope()->orderBy('reference')->get()->map(fn ($r) => [$r->action->value, $r->requested_by])->all())
        ->toBe([['uncollectedContact', $leedsManager->name], ['uncollectedDispose', $this->owner->name]]);
});

it('never sends a disposal without a person\'s name: the till refuses one, and "Head office" is no person', function () {
    $this->owner->forceFill(['name' => '  '])->save();

    ($this->ask)(['action' => 'uncollectedDispose', 'kind' => 'destroyed'])
        ->assertSessionHasErrors(['action' => "Disposing of goods needs a person's name: add your name to your profile, then ask again."]);
    expect(DB::table('dry_clean_portal_requests')->count())->toBe(0);

    ($this->ask)(['action' => 'uncollectedContact', 'note' => 'No answer'])->assertSessionHasNoErrors();   // other steps still go
    expect(($this->last)()->requested_by)->toBe('Head office');
});

it('gives the Uncollected screen and the ticket page what the forms need, disposal to the owner only', function () {
    $manager = F::member($this->company, CompanyRole::Manager);

    $this->actingAs($this->owner)->get('/app/dry-cleaning/uncollected')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('canRequest', true)->where('canDispose', true)
        ->where('tickets.data', fn ($rows) => collect($rows)->firstWhere('id', $this->ticket)['rowVersion'] === 7
            && collect($rows)->firstWhere('id', $this->ticket)['notices'] === 2));   // the draft reminder is not "sent"
    $this->flushSession()->actingAs($manager)->get('/app/dry-cleaning/uncollected')->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('canRequest', true)->where('canDispose', false));

    $this->flushSession()->actingAs($this->owner)->get("/app/dry-cleaning/tickets/{$this->ticket}")->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('canDispose', true)
        ->where('notices', fn ($rows) => collect($rows)->map(fn ($n) => [$n['id'], $n['sentAt'] !== null, $n['createdAt']])->all() === [
            [$this->collect, true, '2026-08-01T09:00:00Z'],
            [$this->intention, true, '2026-08-20T09:00:00Z'],
            [$this->draft, false, '2026-11-30T09:00:00Z'],
        ]));
    $this->flushSession()->actingAs($manager)->get("/app/dry-cleaning/tickets/{$this->ticket}")->assertOk()
        ->assertInertia(fn (Assert $p) => $p->where('canRequest', true)->where('canDispose', false));
});
