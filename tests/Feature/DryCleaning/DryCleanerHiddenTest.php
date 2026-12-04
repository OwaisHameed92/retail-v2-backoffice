<?php

use App\Domain\DryCleaning\Support\DryCleanerHidden;
use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\Shared\Support\Ulid;
use App\Domain\ShopSettings\Queries\ShopSettingsPage;
use App\Domain\Staff\Actions\SaveRolePermissions;
use App\Domain\Staff\Support\TillPermissionCatalogue;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\TillData\Sync\SyncRowIds;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\DryCleaning\DryCleaningFixtures as F;

/*
 * Dry Cleaner D3 (PORTAL-ADMIN §2): what a dry cleaner keeps out of sight, from the pack's hidden list. A dry cleaner
 * shop's till settings hide the retail-only keys; the company-wide screens (product options, role editor, Newspapers and
 * Parcels in the menu) only when every shop is a dry cleaner. Hidden is never switched off.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(F::NOW);
    [$this->company, $this->leeds, $this->york, $this->bradford] = F::business();   // two dry cleaners and a grocery
    $this->owner = F::member($this->company, CompanyRole::Owner);
    $this->as = fn ($user = null) => $this->flushSession()->actingAs($user ?? $this->owner);
    $this->keys = fn ($shop) => app(CurrentCompany::class)->runAs($this->company, fn () => collect(ShopSettingsPage::for($this->company->refresh(), $shop, null)['sections'])
        ->flatMap(fn ($s) => array_column($s['settings'], 'key'))->all());
});

test('a mixed business keeps every option; one of dry cleaners only hides them', function () {
    expect(DryCleanerShops::allDryCleaners($this->company->id))->toBeFalse();
    ($this->as)()->get('/app')->assertInertia(fn (Assert $p) => $p->where('shopType.dryCleanerOnly', false)
        ->where('abilities', fn ($a) => collect($a)->contains('news.view')));

    $this->bradford->delete();

    expect(DryCleanerShops::allDryCleaners($this->company->id))->toBeTrue();
    ($this->as)()->get('/app')->assertInertia(fn (Assert $p) => $p->where('shopType.dryCleanerOnly', true)
        ->where('abilities', fn ($a) => ! collect($a)->contains('news.view') && ! collect($a)->contains('parcels.view')));
    ($this->as)()->get('/app/parcels')->assertNotFound();
});

test('a dry cleaner shop\'s till settings hide the retail-only keys; the grocery\'s show them', function () {
    $hidden = DryCleanerHidden::settingKeys();
    $grocery = ($this->keys)($this->bradford);
    $dryCleaner = ($this->keys)($this->leeds);

    expect(array_intersect($hidden, $grocery))->not->toBe([])
        ->and(array_intersect($hidden, $dryCleaner))->toBe([])
        ->and(count($dryCleaner))->toBe(count($grocery) - count(array_intersect($hidden, $grocery)));
});

test('the role editor hides a dry cleaner\'s unused rights, and a role keeps one it already holds', function () {
    $role = Ulid::new();
    DB::table('till_roles')->insert(['id' => $role, 'company_id' => $this->company->id, 'name' => 'Manager', 'row_version' => 1]);
    foreach (['parcel.manage', 'sale.refund'] as $key) {
        DB::table('till_role_permissions')->insert(['id' => SyncRowIds::rolePermission($role, $key), 'company_id' => $this->company->id, 'role_id' => $role, 'permission_key' => $key, 'row_version' => 1]);
    }
    $offered = fn () => app(CurrentCompany::class)->runAs($this->company, fn () => collect(app(TillPermissionCatalogue::class)->groups())->flatMap(fn ($g) => array_column($g['permissions'], 'key'))->all());

    expect($offered())->toContain('parcel.manage');
    $this->bradford->delete();
    expect($offered())->not->toContain('parcel.manage')->toContain('sale.refund');

    // The editor sends what it shows: the hidden right stays on the role.
    app(CurrentCompany::class)->runAs($this->company, fn () => app(SaveRolePermissions::class)->handle($this->company, $role, ['sale.refund', 'sale.no_sale']));
    expect(DB::table('till_role_permissions')->where('role_id', $role)->whereNull('deleted_at')->pluck('permission_key')->sort()->values()->all())
        ->toBe(['parcel.manage', 'sale.no_sale', 'sale.refund']);
});
