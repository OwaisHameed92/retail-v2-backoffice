<?php

use App\Domain\Catalogue\Support\ProductShops;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Catalogue\CatalogueFixtures;
use Tests\Feature\Tenancy\TenancyTestHelpers;

uses(TenancyTestHelpers::class);

/*
 * Products per shop on the portal (owner 2026-12-18): the product form's "Shops", the list's shop filter and its
 * "Shops for these products" action, and where a product a till adds goes. A business with one shop sees none of it.
 */
beforeEach(function () {
    $this->company = Company::factory()->create(['name' => 'Asian Supermarket']);
    $this->ids = CatalogueFixtures::seed($this->company);
    $this->owner = $this->memberOf($this->company, CompanyRole::Owner);
    $this->main = Branch::factory()->forCompany($this->company)->create(['name' => 'Main shop']);
    $this->actingAs($this->owner)->post('/app/products', CatalogueFixtures::form($this->ids))->assertSessionHasNoErrors();
    $this->productId = (string) DB::table('products')->value('id');
});

test('one shop: no shop choices, and a save leaves the product\'s shops alone', function () {
    $this->get('/app/products')->assertInertia(fn (AssertableInertia $p) => $p->where('shops', [])->where('products.data.0.shops', null));
    $this->get("/app/products/{$this->productId}")->assertInertia(fn (AssertableInertia $p) => $p->where('shops', [])->where('values.shop_ids', null));

    DB::table('product_shops')->insert(['company_id' => $this->company->id, 'product_id' => $this->productId, 'branch_id' => $this->main->id]);
    $this->put("/app/products/{$this->productId}", CatalogueFixtures::form($this->ids, ['sell_price' => '1.50']))->assertSessionHasNoErrors();

    expect(ProductShops::of($this->productId))->toBe([$this->main->id]);
});

test('two shops: the form offers the shops; a product can be limited to one and back to every shop', function () {
    $new = Branch::factory()->forCompany($this->company)->create(['name' => 'New branch']);

    $this->get("/app/products/{$this->productId}")->assertInertia(fn (AssertableInertia $p) => $p->has('shops', 2)->where('values.shop_ids', null));

    $this->put("/app/products/{$this->productId}", CatalogueFixtures::form($this->ids, ['shop_ids' => [$new->id]]))
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'Product saved. Your tills get the change at their next sync.');
    expect(ProductShops::of($this->productId))->toBe([$new->id]);

    $this->get('/app/products')->assertInertia(fn (AssertableInertia $p) => $p->where('products.data.0.shops', ['New branch']));

    $this->put("/app/products/{$this->productId}", CatalogueFixtures::form($this->ids, ['shop_ids' => null]))->assertSessionHasNoErrors();
    expect(ProductShops::of($this->productId))->toBeNull();

    $this->put("/app/products/{$this->productId}", CatalogueFixtures::form($this->ids, ['shop_ids' => []]))->assertSessionHasErrors('shop_ids');
    $this->put("/app/products/{$this->productId}", CatalogueFixtures::form($this->ids, ['shop_ids' => ['01K5T0Q8C40000000000NOSHOP']]))->assertSessionHasErrors('shop_ids');
    expect(ProductShops::of($this->productId))->toBeNull();
});

test('a new product can be added for one shop only; a bad shop adds nothing', function () {
    $new = Branch::factory()->forCompany($this->company)->create(['name' => 'New branch']);

    $this->post('/app/products', CatalogueFixtures::form($this->ids, ['name' => 'Halal lamb', 'sku' => 'LAMB', 'barcodes' => [], 'shop_ids' => [$new->id]]))->assertSessionHasNoErrors();
    $lamb = (string) DB::table('products')->where('sku', 'LAMB')->value('id');
    expect(ProductShops::of($lamb))->toBe([$new->id]);

    $this->post('/app/products', CatalogueFixtures::form($this->ids, ['name' => 'Goat', 'sku' => 'GOAT', 'barcodes' => [], 'shop_ids' => ['01K5T0Q8C40000000000NOSHOP']]))->assertSessionHasErrors('shop_ids');
    expect(DB::table('products')->where('sku', 'GOAT')->exists())->toBeFalse();
});

test('the shop filter, and "Shops for these products" on every product the filters show', function () {
    $new = Branch::factory()->forCompany($this->company)->create(['name' => 'New branch']);
    $this->post('/app/products', CatalogueFixtures::form($this->ids, ['name' => 'Halal lamb', 'sku' => 'LAMB', 'barcodes' => []]))->assertSessionHasNoErrors();
    $lamb = (string) DB::table('products')->where('sku', 'LAMB')->value('id');

    // Everything in the search "lamb" goes to the new branch only.
    $this->post('/app/products/shops?search=lamb', ['every' => false, 'shop_ids' => [$new->id]])
        ->assertSessionHas('success', '1 product is now sold in one shop. Tills get the change at their next sync.');

    expect(ProductShops::of($lamb))->toBe([$new->id])->and(ProductShops::of($this->productId))->toBeNull();

    $this->get("/app/products?shop={$this->main->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('products.data', 1)->where('products.data.0.id', $this->productId)->where('filters.shop', $this->main->id));
    $this->get("/app/products?shop={$new->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('products.data', 2));

    // Again: nothing to change. Then every product back to every shop.
    $this->post('/app/products/shops?search=lamb', ['every' => false, 'shop_ids' => [$new->id]])->assertSessionHas('success', 'Nothing to change: those products were already sold there.');
    $this->post('/app/products/shops', ['every' => true])->assertSessionHas('success');
    expect(DB::table('product_shops')->count())->toBe(0);

    $this->post('/app/products/shops', ['every' => false, 'shop_ids' => []])->assertSessionHasErrors('shop_ids');
});

test('where a product a till adds goes; one-shop managers and staff may not change shops', function () {
    Branch::factory()->forCompany($this->company)->create(['name' => 'New branch']);

    $this->get('/app/products')->assertInertia(fn (AssertableInertia $p) => $p->where('newProductsScope', 'all'));
    $this->put('/app/products/new-products-scope', ['scope' => 'shop'])->assertSessionHas('success', 'New products added on a till now stay in that shop.');
    expect(ProductShops::scope($this->company->id))->toBe('shop');
    $this->put('/app/products/new-products-scope', ['scope' => 'nowhere'])->assertSessionHasErrors('scope');

    $manager = $this->memberOf($this->company, CompanyRole::Manager);
    DB::table('company_user')->where('user_id', $manager->id)->update(['branch_id' => $this->main->id]);
    $staff = $this->memberOf($this->company, CompanyRole::Staff);

    foreach ([$manager, $staff] as $user) {
        $this->actingAs($user)->post('/app/products/shops', ['every' => false, 'shop_ids' => [$this->main->id]])->assertForbidden();
        $this->actingAs($user)->put('/app/products/new-products-scope', ['scope' => 'all'])->assertForbidden();
    }

    expect(ProductShops::scope($this->company->id))->toBe('shop')->and(DB::table('product_shops')->count())->toBe(0);
});
