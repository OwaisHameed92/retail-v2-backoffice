<?php

use App\Domain\TillData\EntityRegistry;
use App\Domain\TillData\Enums\DryCleanStage;
use App\Domain\TillData\Enums\DryCleanTicketStatus;
use App\Domain\TillData\Enums\DryCleanUpchargeKind;
use App\Domain\TillData\Models\DryCleanPiece;
use App\Domain\TillData\Models\DryCleanTicket;
use App\Domain\TillData\Models\DryCleanUpcharge;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;
use Tests\Support\ContractSchema;

/*
 * Dry cleaner pack 2026-12-02 (D1; docs/contracts/drycleaner-2026-12-02, README §3, §9 item 1): a dry cleaner's till
 * pushes rows of 28 new DryClean* tables through the ordinary `POST sync/push`; every one is stored, never refused,
 * never parked. Each envelope is first checked against the pack's schemas.
 */

beforeEach(function () {
    $this->sync = new SyncApiFixtures($this);
    $this->travelTo('2026-12-02 10:00:00');
    $this->push = function (array $changes) {
        foreach ($changes as $i => $change) {
            expect(ContractSchema::changeErrors($change, "changes[{$i}]"))->toBe([]);
        }

        $reply = $this->sync->push($changes)->assertOk();
        expect(SyncApiFixtures::schemaErrors($reply, 'push-reply.schema.json'))->toBe([])
            ->and($reply->json('accepted'))->toBe(count($changes))
            ->and($reply->json('acknowledgedSeq'))->toBe(max(array_column($changes, 'seq')));

        return $reply;
    };
});

it('stores a row of every one of the 29 DryClean* tables, schema-valid, with the till\'s ids as sent', function () {
    $entities = Rows::entities();
    expect($entities)->toHaveCount(29);   // the pack's 28, and DryCleanPortalRequest (D5a)

    $changes = array_map(fn (string $entity, int $i) => Rows::envelope($entity, Rows::id($entity), $i + 1), $entities, array_keys($entities));
    ($this->push)($changes);

    foreach ($entities as $entity) {
        $def = EntityRegistry::get($entity);
        $row = (array) DB::table($def->table)->where('id', Rows::id($entity))->first();

        expect($row['company_id'] ?? null)->toBe($this->sync->company->id, $entity)
            ->and(str_starts_with($def->table, 'dry_clean_'))->toBeTrue($entity);

        if ($def->hasScopeColumn('branch_id')) {
            expect($row['branch_id'])->toBe($this->sync->leeds->id, $entity);
        }
    }

    $hub = array_values(array_filter($entities, fn (string $e) => EntityRegistry::get($e)->ownership === 'hub'));
    sort($hub);
    expect(DB::table('till_unknown_rows')->count())->toBe(0)
        ->and($hub)->toBe(['DryCleanAccount', 'DryCleanAccountPrice', 'DryCleanAccountPriceList', 'DryCleanCompensationBand', 'DryCleanCustomerPrefs', 'DryCleanItemDetail', 'DryCleanPortalRequest', 'DryCleanUpcharge'])
        ->and(EntityRegistry::get('DryCleanPortalRequest')->scope)->toBe('branch')
        ->and(EntityRegistry::get('DryCleanUpcharge')->scope)->toBe('company')
        ->and(EntityRegistry::get('DryCleanTicket')->scope)->toBe('branch')
        ->and(EntityRegistry::get('DryCleanTicket')->ownership)->toBe('branch');
});

it('stores the pack\'s sample row of every table', function () {
    $files = glob(base_path(TillFixtures::DRYCLEANER.'/drycleaner/samples/entities/*.json')) ?: [];
    expect($files)->toHaveCount(29);

    $changes = array_map(fn (string $file, int $i) => TillFixtures::envelope(basename($file, '.json'), Rows::sample('entities/'.basename($file)), $i + 1), $files, array_keys($files));
    ($this->push)($changes);

    foreach ($changes as $change) {
        expect(DB::table(EntityRegistry::get($change['entity'])->table)->where('id', $change['entityId'])->exists())->toBeTrue($change['entity']);
    }

    $upcharge = DryCleanUpcharge::withoutCompanyScope()->findOrFail('01KBDCCH000000000000000001');
    expect([$upcharge->name, $upcharge->kind, $upcharge->amount, $upcharge->is_express])->toBe(['Express', DryCleanUpchargeKind::Percent, '50.00', true]);
});

it('replays the pack\'s drop-off: the customer order, its ticket, three pieces and the shop\'s ticket counter', function () {
    $dropOff = Rows::sample('push-request.drop-off.json');
    ($this->push)($dropOff);

    $ticket = DryCleanTicket::withoutCompanyScope()->findOrFail('01KBDCTK000000000000001042');
    $pieces = DryCleanPiece::withoutCompanyScope()->where('ticket_id', $ticket->id)->orderBy('piece_no')->get();

    expect($ticket->status)->toBe(DryCleanTicketStatus::InProgress)
        ->and($ticket->customer_order_id)->toBe($ticket->id)
        ->and($ticket->branch_id)->toBe($this->sync->leeds->id)
        ->and(DB::table('customer_orders')->where('id', $ticket->id)->value('reference'))->toBe($ticket->barcode)
        ->and($pieces)->toHaveCount(3)
        ->and($pieces->every(fn (DryCleanPiece $p) => $p->stage === DryCleanStage::Received))->toBeTrue()
        // A garment line's price rides on its first piece; the others are 0 (README §2 "Money once").
        ->and($pieces->pluck('price')->map(fn ($p) => (string) $p)->all())->toBe(collect($dropOff)->where('entity', 'DryCleanPiece')->sortBy('payload.pieceNo')
        ->map(fn (array $c) => number_format((float) $c['payload']['price'], 2, '.', ''))->values()->all())
        ->and(DB::table('dry_clean_ticket_counters')->where('branch_id', $this->sync->leeds->id)->exists())->toBeTrue();
});

it('keeps a piece\'s stage history as first written: a later change is recorded as a conflict', function () {
    $event = Rows::id('DryCleanPieceEvent');
    ($this->push)([Rows::envelope('DryCleanPieceEvent', $event, 1, ['fromStage' => 'received', 'toStage' => 'cleaning', 'note' => 'Into the machine'])]);
    $this->sync->push([Rows::envelope('DryCleanPieceEvent', $event, 2, ['fromStage' => 'received', 'toStage' => 'ready', 'note' => 'Changed', 'rowVersion' => 2])])->assertOk();

    expect(DB::table('dry_clean_piece_events')->where('id', $event)->value('to_stage'))->toBe('cleaning')
        ->and(DB::table('sync_conflicts')->where('entity', 'DryCleanPieceEvent')->value('kind'))->toBe('immutableChange');
});

it('stores every dry cleaning setting of the pack, and the nine rights', function () {
    $settings = Rows::sample('settings.json');
    expect($settings)->toHaveCount(24);

    $changes = array_map(fn (array $s, int $i) => Rows::setting($s['key'], (string) $s['default'], $i + 1), $settings, array_keys($settings));
    $rights = array_map(fn (array $r, int $i) => Rows::right('01K5T0Q8C4000000000000G001', $r['key'], 100 + $i), Rows::sample('rights.json'), array_keys(Rows::sample('rights.json')));
    $this->sync->push([...$changes, ...$rights])->assertOk()->assertJson(['accepted' => count($changes) + count($rights)]);

    expect(DB::table('till_settings')->orderBy('setting_key')->pluck('setting_key')->all())->toEqualCanonicalizing(array_column($settings, 'key'))
        ->and(DB::table('till_role_permissions')->pluck('permission_key')->all())->toEqualCanonicalizing(array_column(Rows::sample('rights.json'), 'key'));
});

it('stores a garment line\'s money at 2 dp and a kg or measure at 4 dp', function () {
    ($this->push)([Rows::envelope('DryCleanPiece', Rows::id('DryCleanPiece'), 1, ['price' => 12.5, 'basePrice' => 12.5, 'measure' => 2.375])]);

    $piece = DryCleanPiece::withoutCompanyScope()->findOrFail(Rows::id('DryCleanPiece'));
    expect([$piece->price, $piece->base_price, $piece->measure])->toBe(['12.50', '12.50', '2.3750']);
});
