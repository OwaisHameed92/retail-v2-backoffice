<?php

use App\Domain\DryCleaning\Support\DryCleanerRights;
use App\Domain\ShopSettings\Queries\ShopSettingsPage;
use App\Domain\Staff\Support\TillPermissionCatalogue;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\TillData\Sync\SettingSyncPolicy;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;

/*
 * Dry cleaner pack 2026-12-02 (D1): the shop-type switch shown read-only, words for the nine dry cleaning rights (when a
 * till sent them) and the 38 audit actions, the dry cleaning lists exactly as the pack names them, and every dry
 * cleaning setting a shared key the portal may change (only the switch is the till's).
 */

beforeEach(function () {
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->readme = (string) file_get_contents(base_path(TillFixtures::DRYCLEANER.'/drycleaner/README.md'));
});

it('shows the dry cleaner switch read-only under Shop type', function () {
    $this->sync->push([Rows::switchOn(1)])->assertOk();

    $page = app(CurrentCompany::class)->runAs($this->company, fn () => ShopSettingsPage::for($this->company->refresh(), $this->sync->leeds, null));
    $shopType = collect($page['sections'])->firstWhere('id', 'shopType');

    expect(collect($shopType['settings'])->firstWhere('key', 'vertical.drycleaner'))->toMatchArray(['label' => 'Dry cleaning features', 'readOnly' => true])
        ->and((array) $page['values'])->toMatchArray(['vertical.drycleaner' => 'true']);
});

it('treats every dry cleaning setting as shared and the portal\'s to change, except the switch', function () {
    foreach (Rows::sample('settings.json') as $setting) {
        $tillOnly = $setting['writtenBy'] === 'till';

        expect(SettingSyncPolicy::isLocalOnly('branch', $setting['key']))->toBeFalse($setting['key'])
            ->and(SettingSyncPolicy::tillWritesOnly($setting['key']))->toBe($tillOnly, $setting['key'])
            ->and($setting['scope'])->toBe('branch');
    }

    expect(collect(Rows::sample('settings.json'))->where('writtenBy', 'till')->pluck('key')->all())->toBe(['vertical.drycleaner']);
});

it('gives the nine dry cleaning rights words when a dry cleaner\'s till sends them, and offers them to no other business', function () {
    $groups = fn () => app(CurrentCompany::class)->runAs($this->company, fn () => collect(app(TillPermissionCatalogue::class)->groups())->pluck('permissions', 'label'));
    preg_match('/\*\*RolePermission keys\*\*([^\n]+\n[^\n]+\n[^\n]+)/', $this->readme, $m);
    preg_match_all('/`(drycleaner\.[a-z_]+)`/', $m[1] ?? '', $keys);

    expect($keys[1])->toHaveCount(9)
        ->and(array_keys(DryCleanerRights::WORDS))->toEqualCanonicalizing($keys[1])
        ->and(array_keys(DryCleanerRights::WORDS))->toEqualCanonicalizing(array_column(Rows::sample('rights.json'), 'key'))
        ->and($groups()->keys())->not->toContain('Dry cleaning');

    $this->sync->push([Rows::right('01K5T0Q8C4000000000000G002', 'drycleaner.dispose', 1), Rows::right('01K5T0Q8C4000000000000G002', 'drycleaner.counter', 2)])->assertOk();

    expect(collect($groups()['Dry cleaning'])->pluck('label', 'key')->all())->toBe(['drycleaner.counter' => 'Take garments in', 'drycleaner.dispose' => 'Dispose of uncollected goods']);
});

it('has words for every dry cleaning audit action', function () {
    preg_match('/\*\*AuditLog actions\*\*(.+?)\*\*Error codes/s', $this->readme, $m);
    preg_match_all('/`(DryClean[A-Za-z]+)`/', $m[1], $names);
    $entities = array_map(fn (string $f) => basename($f, '.schema.json'), glob(base_path(TillFixtures::DRYCLEANER.'/schemas/entities/*.schema.json')) ?: []);
    $actions = array_values(array_unique(array_diff($names[1], $entities)));

    // D5a: the request pack names four more in UPCOMING-CHANGES.md (the README's list is not updated for them).
    $upcoming = (string) file_get_contents(base_path(TillFixtures::DRYCLEANER.'/UPCOMING-CHANGES.md'));
    $added = ['DryCleanPortalRequestApplied', 'DryCleanPortalRequestRefused', 'DryCleanNoteChanged', 'DryCleanRackSlotChanged'];
    foreach ($added as $action) {
        expect($upcoming)->toContain("`{$action}`");
    }
    $actions = [...$actions, ...$added];
    $words = (string) file_get_contents(resource_path('js/components/app/sales/drycleaner-words.ts'));
    preg_match_all("/^\s+'?([A-Za-z.]+)'?: '/m", $words, $labelled);

    expect($actions)->toHaveCount(42)
        ->and($labelled[1])->toEqualCanonicalizing($actions)
        ->and((string) file_get_contents(resource_path('js/components/app/sales/format.tsx')))->toContain('...DRYCLEANER_AUDIT_ACTIONS');
});

it('generates every dry cleaning list exactly as the pack names it', function () {
    $lists = Rows::sample('enums.json');
    expect($lists)->toHaveCount(27);   // D5a: DryCleanPortalAction, DryCleanPortalRequestStatus

    foreach ($lists as $name => $values) {
        $class = "App\\Domain\\TillData\\Enums\\{$name}";

        expect(enum_exists($class))->toBeTrue($name)
            ->and(array_map(fn (BackedEnum $case) => $case->value, $class::cases()))->toBe($values);
    }
});
