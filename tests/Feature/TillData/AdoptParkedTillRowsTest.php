<?php

use App\Domain\Shared\Support\Redactor;
use App\Domain\Sync\Support\IdTranslator;
use App\Domain\TillData\Actions\AdoptParkedTillRows;
use App\Domain\TillData\Models\DryCleanTicket;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;

/*
 * D1: dry cleaner tills (0.1.89+) pushed DryClean* rows before the portal knew those tables; UnknownEntityRows kept
 * them raw in `till_unknown_rows`. AdoptParkedTillRows (`php artisan till:unknown:adopt`) stores them as the shop's
 * push, now that the tables exist.
 */

beforeEach(function () {
    $this->sync = new SyncApiFixtures($this);
    $this->travelTo('2026-12-02 10:00:00');
    // A parked row exactly as UnknownEntityRows writes it: the till's ids turned into ours (IdTranslator, as the push
    // does before parking), `at` UTC without a zone.
    $this->park = function (array $change, ?array $payload = null): void {
        $change = IdTranslator::forCompany($this->sync->company->id)->change([...$change, 'payload' => $payload ?? $change['payload']]);
        DB::table('till_unknown_rows')->insert([
            'company_id' => $this->sync->company->id, 'branch_id' => $change['branchId'] ?: $this->sync->leeds->id,
            'register_id' => ($change['registerId'] ?? '') !== '' ? $change['registerId'] : null,
            'entity' => $change['entity'], 'entity_id' => $change['entityId'], 'op' => $change['op'], 'version' => $change['version'],
            'seq' => $change['seq'], 'at' => str_replace(['T', 'Z'], [' ', ''], $change['at']),
            'payload' => json_encode($change['payload'], JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
            'received_at' => '2026-12-01 09:15:01',
        ]);
    };
});

it('stores a shop\'s parked dry cleaning rows as its push, once, and leaves other unknown rows parked', function () {
    $dropOff = Rows::sample('push-request.drop-off.json');
    $this->sync->push([$dropOff[0]])->assertOk();   // the CustomerOrder was always known and stored
    foreach (array_slice($dropOff, 1) as $change) {
        ($this->park)($change);
    }
    ($this->park)(Rows::envelope('DryCleanUpcharge', Rows::id('DryCleanUpcharge'), 52200, ['name' => 'Same day', 'kind' => 'perTicket', 'amount' => 5]));
    ($this->park)(['entity' => 'SalonCampaign', 'entityId' => '01KBDA0000000000000000SC01', 'op' => 'I', 'version' => 1, 'seq' => 52300, 'at' => '2026-12-01T09:00:00Z',
        'branchId' => TillFixtures::LEEDS, 'payload' => ['id' => '01KBDA0000000000000000SC01', 'name' => 'Spring offer']]);

    // Dry run: counts, writes nothing.
    $this->artisan('till:unknown:adopt', ['--entity' => ['DryClean%']])->expectsOutputToContain('Would adopt 6 row(s) from 1 shop(s)')->assertSuccessful();
    expect(DB::table('dry_clean_tickets')->count())->toBe(0);

    $this->artisan('till:unknown:adopt', ['--entity' => ['DryClean%'], '--run' => true])->expectsOutputToContain('Adopted 6 row(s)')->assertSuccessful();

    $ticket = DryCleanTicket::withoutCompanyScope()->findOrFail('01KBDCTK000000000000001042');
    expect($ticket->branch_id)->toBe($this->sync->leeds->id)
        ->and(DB::table('dry_clean_pieces')->where('ticket_id', $ticket->id)->count())->toBe(3)
        ->and(DB::table('dry_clean_ticket_counters')->count())->toBe(1)
        ->and(DB::table('dry_clean_upcharges')->where('id', Rows::id('DryCleanUpcharge'))->value('name'))->toBe('Same day')
        // The Leeds till's own upcharge: never sent back to Leeds.
        ->and(DB::table('dry_clean_upcharges')->where('id', Rows::id('DryCleanUpcharge'))->value('origin_branch_id'))->toBe($this->sync->leeds->id)
        ->and(DB::table('till_unknown_rows')->pluck('entity')->all())->toBe(['SalonCampaign']);

    // Again: nothing left to adopt, nothing changes.
    expect(app(AdoptParkedTillRows::class)->handle(entities: ['DryCleanTicket']))->toBe(['adopted' => 0, 'rejected' => 0, 'redacted' => 0, 'shops' => 0]);
});

it('keeps a newer stored row, and leaves parked a redacted or refused row', function () {
    $ticket = Rows::id('DryCleanTicket');
    // The till already sent version 3 through the store; the parked copy is version 2.
    $this->sync->push([Rows::envelope('DryCleanTicket', $ticket, 10, ['ticketNo' => 1001, 'status' => 'ready', 'rowVersion' => 3])])->assertOk();
    ($this->park)(Rows::envelope('DryCleanTicket', $ticket, 9, ['ticketNo' => 1001, 'status' => 'inProgress', 'rowVersion' => 2]));

    $redacted = Rows::envelope('DryCleanMessage', Rows::id('DryCleanMessage'), 11);
    ($this->park)($redacted, [...$redacted['payload'], 'idempotencyKey' => Redactor::REDACTED]);
    ($this->park)([...Rows::envelope('DryCleanTailor', Rows::id('DryCleanTailor'), 12), 'op' => 'X']);

    $result = app(AdoptParkedTillRows::class)->handle(entities: ['DryCleanTicket', 'DryCleanMessage', 'DryCleanTailor']);

    expect($result)->toBe(['adopted' => 1, 'rejected' => 1, 'redacted' => 1, 'shops' => 1])
        ->and(DB::table('dry_clean_tickets')->where('id', $ticket)->value('status'))->toBe('ready')
        ->and(DB::table('dry_clean_messages')->count())->toBe(0)
        ->and(DB::table('dry_clean_tailors')->count())->toBe(0)
        ->and(DB::table('till_unknown_rows')->orderBy('entity')->pluck('entity')->all())->toBe(['DryCleanMessage', 'DryCleanTailor']);
});
