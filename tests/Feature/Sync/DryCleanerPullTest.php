<?php

use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\Tenancy\Enums\BusinessType;
use App\Domain\TillData\Actions\SaveTillSetting;
use App\Domain\TillData\Actions\SetRolePermission;
use App\Domain\TillData\Enums\SettingScope;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;
use Tests\Support\ContractSchema;

/*
 * Dry cleaner pack 2026-12-02 (D1; README §2, §9 items 2–4, PORTAL-ADMIN §1 and §4): the hub-owned dry cleaning rows
 * are pulled like Product, but only by Dry Cleaner shops; a shop of any other type never gets a DryClean* row, a
 * `drycleaner.*` setting or right (its till refuses them and logs it), and a business with no dry cleaner pulls exactly
 * what it pulled before. A shop is a dry cleaner only when its till switched `vertical.drycleaner` on for it.
 */

beforeEach(function () {
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->travelTo('2026-12-02 10:00:00');
    $this->pulled = function (bool $bradford, int $since = 0): array {
        $reply = $this->sync->pull($since, bradford: $bradford)->assertOk();
        expect(ContractSchema::pullErrors($reply->json()))->toBe([]);

        return Pull::changes($reply);
    };
    $this->dryCleaning = fn (array $changes) => array_values(array_filter(array_column($changes, 'entity'), fn (string $e) => str_starts_with($e, 'DryClean')));
    // Leeds is a dry cleaner (its till's wizard switched it on); Bradford is a grocery.
    $this->sync->push([Rows::switchOn(1), Rows::setting('setup.business_type', 'DryCleaner', 2)])->assertOk();
});

it('knows a dry cleaner only by its shop\'s switch, never by the shop type or the business type alone', function () {
    expect(DryCleanerShops::isDryCleanerBranch($this->company->id, $this->sync->leeds->id))->toBeTrue()
        ->and(DryCleanerShops::isDryCleanerBranch($this->company->id, $this->sync->bradford->id))->toBeFalse()
        ->and(DryCleanerShops::anyDryCleaner($this->company->id))->toBeTrue()
        ->and(DryCleanerShops::branchIds($this->company->id))->toBe([$this->sync->leeds->id]);

    // Set up as a dry cleaner before the switch existed, not turned on yet (README §2): not one. Nor is the business type.
    $this->sync->push([Rows::setting('setup.business_type', 'DryCleaner', 3, branch: TillFixtures::BRADFORD)], bradford: true)->assertOk();
    $this->company->forceFill(['business_type' => BusinessType::DryCleaner])->save();
    expect(DryCleanerShops::isDryCleanerBranch($this->company->id, $this->sync->bradford->id))->toBeFalse();

    // Turned off on the till: no longer one.
    $this->sync->push([Rows::setting('vertical.drycleaner', 'false', 4)])->assertOk();
    expect(DryCleanerShops::isDryCleanerBranch($this->company->id, $this->sync->leeds->id))->toBeFalse()
        ->and(DryCleanerShops::anyDryCleaner($this->company->id))->toBeFalse();
});

it('pulls the company-wide dry cleaning rows to dry cleaner shops only, never a shop\'s own rows, never to a grocery', function () {
    $this->sync->push([
        Rows::envelope('DryCleanUpcharge', Rows::id('DryCleanUpcharge'), 3, ['name' => 'Stain removal', 'kind' => 'perPiece', 'amount' => 2]),
        Rows::envelope('DryCleanCompensationBand', Rows::id('DryCleanCompensationBand'), 4, ['ageFromMonths' => 0, 'ageToMonths' => 12, 'percent' => 80]),
        Rows::envelope('DryCleanTicket', Rows::id('DryCleanTicket'), 5, ['ticketNo' => 1001, 'status' => 'inProgress']),
        Rows::envelope('DryCleanTailor', Rows::id('DryCleanTailor'), 6, ['name' => 'Mr Patel']),
    ])->assertOk();
    Pull::portalCreate($this->company, 'DryCleanItemDetail', Rows::payload('DryCleanItemDetail', Rows::id('DryCleanItemDetail'), ['productId' => '01K5T0Q8C4000000000000P001', 'service' => 'dryClean', 'piecesPerItem' => 2]));

    // Leeds pushed the upcharge and band itself: it gets only the portal's item detail. Bradford (a grocery): nothing.
    expect(($this->dryCleaning)(($this->pulled)(false)))->toBe(['DryCleanItemDetail'])
        ->and(($this->dryCleaning)(($this->pulled)(true)))->toBe([]);

    // Bradford is switched on: the company-wide rows reach it in version order; Leeds's ticket and tailor never do.
    $this->sync->push([Rows::switchOn(1, TillFixtures::BRADFORD)], bradford: true)->assertOk();

    $changes = ($this->pulled)(true);
    expect(($this->dryCleaning)($changes))->toBe(['DryCleanItemDetail', 'DryCleanUpcharge', 'DryCleanCompensationBand'])
        ->and(collect($changes)->firstWhere('entity', 'DryCleanUpcharge')['payload'])->toMatchArray(['name' => 'Stain removal', 'kind' => 'perPiece']);
});

it('never sends a dry cleaning setting, right or role right to a shop that is not a dry cleaner', function () {
    $role = '01K5T0Q8C4000000000000G002';
    Pull::portalCreate($this->company, 'Role', Pull::payload('Role', $role, ['name' => 'Manager', 'isSystem' => false]), ['permissions' => [
        ['roleId' => $role, 'permissionKey' => 'sale.refund', 'role' => null], ['roleId' => $role, 'permissionKey' => 'drycleaner.claims', 'role' => null],
    ]]);
    // PORTAL-ADMIN §3.11: the portal grants Dispose to a Manager.
    app(SetRolePermission::class)->handle($this->company, $role, 'drycleaner.dispose', true);
    app(SetRolePermission::class)->handle($this->company, $role, 'sale.no_sale', true);
    // A dry cleaning key at company scope from the portal, and one for Leeds only.
    app(SaveTillSetting::class)->handle($this->company, SettingScope::Company, null, 'drycleaner.tag_copies', '2');
    app(SaveTillSetting::class)->handle($this->company, SettingScope::Branch, $this->sync->leeds, 'drycleaner.ready_time', '17:30');

    $grocery = ($this->pulled)(true);
    $keys = fn (array $changes, string $entity, string $member) => array_map(fn ($c) => $c['payload'][$member], array_values(array_filter($changes, fn ($c) => $c['entity'] === $entity)));

    expect($keys($grocery, 'Setting', 'key'))->toBe([])
        ->and($keys($grocery, 'RolePermission', 'permissionKey'))->toBe(['sale.no_sale'])
        ->and(collect($grocery)->firstWhere('entity', 'Role')['payload']['permissions'])->toEqual([['roleId' => $role, 'permissionKey' => 'sale.refund', 'role' => null]]);

    // The dry cleaner (Leeds) gets the portal's right, both settings and the role as stored; never its own switch back.
    $dryCleaner = ($this->pulled)(false);
    expect($keys($dryCleaner, 'RolePermission', 'permissionKey'))->toBe(['drycleaner.dispose', 'sale.no_sale'])
        ->and(count(collect($dryCleaner)->firstWhere('entity', 'Role')['payload']['permissions']))->toBe(2)
        ->and($keys($dryCleaner, 'Setting', 'key'))->toEqualCanonicalizing(['drycleaner.tag_copies', 'drycleaner.ready_time']);
});

it('lets the portal change a dry cleaning setting, never the shop type', function () {
    expect(app(SaveTillSetting::class)->handle($this->company, SettingScope::Branch, $this->sync->leeds, 'drycleaner.uncollected_days', '90')?->value)->toBe('90')
        ->and(fn () => app(SaveTillSetting::class)->handle($this->company, SettingScope::Branch, $this->sync->leeds, 'vertical.drycleaner', 'false'))->toThrow(ValidationException::class);
});

it('gives a grocery a byte-identical pull whatever the dry cleaner next door sends', function () {
    $rows = array_values(array_filter(TillFixtures::sample('pull-reply.json')['changes'], fn ($c) => $c['entity'] !== 'WebOrder'));
    $push = array_map(fn (array $row, int $n) => TillFixtures::envelope($row['entity'], $row['payload'], $n + 10, ['version' => 1]), array_reverse($rows), array_keys($rows));
    $this->sync->push($push)->assertOk();
    $role = '01K5T0Q8C4000000000000G003';
    Pull::portalCreate($this->company, 'Role', Pull::payload('Role', $role, ['name' => 'Counter staff', 'isSystem' => false]), ['permissions' => []]);

    $before = $this->sync->pull(0, bradford: true)->assertOk()->getContent();
    expect(count(json_decode((string) $before, true)['changes']))->toBe(count($rows) + 1);

    // The dry cleaner pushes every hub-owned dry cleaning table, its own settings (one at company scope) and rights;
    // the portal writes a dry cleaning row and grants a dry cleaning right.
    $hub = ['DryCleanItemDetail', 'DryCleanUpcharge', 'DryCleanCustomerPrefs', 'DryCleanCompensationBand', 'DryCleanAccountPriceList', 'DryCleanAccountPrice', 'DryCleanAccount'];
    $this->sync->push([
        ...array_map(fn (string $e, int $i) => Rows::envelope($e, Rows::id($e, 2), 100 + $i), $hub, array_keys($hub)),
        Rows::setting('drycleaner.closed_days', 'Sun', 200, 'company'),
        Rows::setting('drycleaner.same_day', 'true', 201),
        Rows::right($role, 'drycleaner.settings', 202),
    ])->assertOk();
    Pull::portalCreate($this->company, 'DryCleanUpcharge', Rows::payload('DryCleanUpcharge', Rows::id('DryCleanUpcharge', 3), ['name' => 'Same day', 'kind' => 'perTicket']));
    app(SetRolePermission::class)->handle($this->company, $role, 'drycleaner.dispose', true);

    expect($this->sync->pull(0, bradford: true)->assertOk()->getContent())->toBe($before);
});

it('has a valid price-list pull sample: the shape the portal sends a dry cleaner', function () {
    expect(ContractSchema::pullErrors(Rows::sample('pull-reply.price-list.json')))->toBe([]);
});
