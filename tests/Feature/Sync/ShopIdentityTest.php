<?php

use App\Domain\ShopSettings\Support\ShopIdentity;
use App\Domain\TillData\Actions\SaveTillSetting;
use App\Domain\TillData\Enums\SettingScope;
use App\Domain\TillData\Models\Product;
use App\Domain\TillData\Sync\SyncRowIds;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;

/*
 * Asian Supermarket 2026-12-21: a new shop's till set the business-wide `shop.name` to its own, and every till of the
 * business printed it. Each shop of a business with two or more shops now has its own shop-scope name and address.
 */
beforeEach(function () {
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->travelTo('2026-12-22 10:00:00');
    $this->sync->leeds->forceFill(['address' => '12 Kirkgate, Leeds, LS1 6BR', 'town' => 'Leeds', 'postcode' => 'LS1 6BR', 'phone' => '0113 000 0000'])->save();
    $this->sync->bradford->forceFill(['address' => '1 Ivegate/Bradford/BD1 1SQ', 'town' => 'Bradford', 'postcode' => 'BD1 1SQ', 'phone' => ''])->save();
    app(SaveTillSetting::class)->handle($this->company, SettingScope::Company, null, 'shop.name', 'Vape Hub');
    $this->value = fn ($branch, string $key) => DB::table('till_settings')->where('id', SyncRowIds::setting('branch', $branch->id, $key))->whereNull('deleted_at')->value('value');
});

test('tenant:shop-names lists, then gives each shop its own name and address; each till pulls only its own', function () {
    $this->artisan('tenant:shop-names', ['company' => $this->company->id])->expectsOutputToContain('Dry run')->assertSuccessful();
    expect(($this->value)($this->sync->bradford, 'shop.name'))->toBeNull();

    $since = (int) $this->sync->pull(0, bradford: true)->json('highestVersion');
    $this->travel(1)->minutes();
    $this->artisan('tenant:shop-names', ['company' => $this->company->id, '--yes' => true])->assertSuccessful();

    expect(($this->value)($this->sync->leeds, 'shop.name'))->toBe('Leeds Kirkgate')
        ->and(($this->value)($this->sync->leeds, 'shop.address'))->toBe('12 Kirkgate')
        ->and(($this->value)($this->sync->leeds, 'shop.phone'))->toBe('0113 000 0000')
        ->and(($this->value)($this->sync->bradford, 'shop.name'))->toBe('Bradford')
        ->and(($this->value)($this->sync->bradford, 'shop.address'))->toBe('1 Ivegate')
        ->and(($this->value)($this->sync->bradford, 'shop.postcode'))->toBe('BD1 1SQ')
        ->and(($this->value)($this->sync->bradford, 'shop.phone'))->toBeNull(); // blank: the business-wide phone still applies

    $pulled = collect(Pull::changes($this->sync->pull($since, bradford: true)))->where('entity', 'Setting')
        ->map(fn (array $c) => [$c['payload']['scope'], $c['payload']['scopeId'], $c['payload']['key'], $c['payload']['value']])->sortBy(2)->values()->all();
    expect($pulled)->toBe([
        ['branch', TillFixtures::BRADFORD, 'shop.address', '1 Ivegate'],
        ['branch', TillFixtures::BRADFORD, 'shop.city', 'Bradford'],
        ['branch', TillFixtures::BRADFORD, 'shop.name', 'Bradford'],
        ['branch', TillFixtures::BRADFORD, 'shop.postcode', 'BD1 1SQ'],
    ]);

    $this->artisan('tenant:shop-names', ['company' => $this->company->id])->expectsOutputToContain('Nothing to do')->assertSuccessful();
});

test("a shop's own name set on its till is kept; a Shops page edit rewrites it; a one-shop business is left alone", function () {
    app(SaveTillSetting::class)->handle($this->company, SettingScope::Branch, $this->sync->leeds, 'shop.name', 'Kirkgate Express');
    app(ShopIdentity::class)->sync($this->company);

    expect(($this->value)($this->sync->leeds, 'shop.name'))->toBe('Kirkgate Express')
        ->and(($this->value)($this->sync->bradford, 'shop.name'))->toBe('Bradford');

    app(ShopIdentity::class)->sync($this->company, $this->sync->leeds, overwrite: true);
    expect(($this->value)($this->sync->leeds, 'shop.name'))->toBe('Leeds Kirkgate');

    $this->sync->bradford->forceFill(['is_active' => false])->save();
    DB::table('till_settings')->where('scope', 'branch')->delete();

    expect(app(ShopIdentity::class)->sync($this->company))->toBe([]);
});

test('tenant:keep-products-in-shop puts every-shop products back in the shop that added them', function () {
    $make = function (string $id, ?string $origin) {
        Pull::portalCreate($this->company, 'Product', [...TillFixtures::sample('entities/Product.json'), 'id' => $id, 'name' => "P{$id}", 'sku' => $id]);
        DB::table('products')->where('id', $id)->update(['origin_branch_id' => $origin]);
    };
    $make('01K5T0Q8C40000000000KP0P01', $this->sync->leeds->id);
    $make('01K5T0Q8C40000000000KP0P02', $this->sync->bradford->id);
    $make('01K5T0Q8C40000000000KP0P03', null);
    $shopsOf = fn (string $id) => DB::table('product_shops')->where('product_id', $id)->pluck('branch_id')->all();

    $this->artisan('tenant:keep-products-in-shop', ['company' => $this->company->id])->expectsOutputToContain('Dry run')->assertSuccessful();
    expect(DB::table('product_shops')->count())->toBe(0);

    $this->artisan('tenant:keep-products-in-shop', ['company' => $this->company->id, '--portal-to' => $this->sync->leeds->id, '--shop-scope' => true, '--yes' => true])->assertSuccessful();

    expect($shopsOf('01K5T0Q8C40000000000KP0P01'))->toBe([$this->sync->leeds->id])
        ->and($shopsOf('01K5T0Q8C40000000000KP0P02'))->toBe([$this->sync->bradford->id])
        ->and($shopsOf('01K5T0Q8C40000000000KP0P03'))->toBe([$this->sync->leeds->id])
        ->and($this->company->fresh()->new_products_scope)->toBe('shop')
        ->and(Product::withoutCompanyScope()->count())->toBe(3);
});
