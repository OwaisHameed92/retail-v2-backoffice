<?php

use App\Domain\Catalogue\Actions\SetProductShops;
use App\Domain\Catalogue\Support\ProductShops;
use App\Domain\Handheld\Models\HandheldUser;
use App\Domain\Shared\Models\AuditLog;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\TillData\Models\Product;
use App\Domain\TillData\Models\ProductBarcode;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Handheld\HandheldFixtures as H;
use Tests\Feature\PortalUsers\PortalUsersHelpers as P;
use Tests\Feature\Purchasing\PurchasingFixtures as F;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;

/*
 * Handheld product add / edit / archive (owner 2026-12-16, docs/pda-api.md §2.4): the product form's own path
 * (SaveProduct, ArchiveProduct, RestoreProduct) for handheld users with `can_manage_products`, the form's pick lists
 * and one product with what the form edits.
 */

const PDA_DEPARTMENT = '01K5T0Q8C4000000000000D001';
const PDA_CATEGORY = '01K5T0Q8C4000000000000E001';

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo('2026-12-16 09:00:00');
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    H::monthlyPlan($this->company);
    F::catalogue($this->company);
    H::catalogueGroups($this->company);
    H::barcode($this->company, F::COLA, '5449000000996');
    H::barcode($this->company, F::COLA, '5449000000910', packQty: 24, primary: false, unitCode: 'CS');
    $this->since = $this->sync->pull(0)->json('highestVersion');
    $this->manager = H::user($this->company, $this->sync->leeds, ['can_manage_products' => true, 'email' => 'products@kirkgate.test']);
    $this->headers = H::headers(H::token($this, $this->manager));
    $this->newProduct = ['product_name' => 'Walkers Ready Salted 32.5g', 'department_id' => PDA_DEPARTMENT, 'category_id' => PDA_CATEGORY,
        'retail' => '0.95', 'barcodes' => ['5000328000012', 'WRS-325']];
});

test('without can_manage_products every write is 403 PRODUCT_CHANGE_NOT_ALLOWED; looking up still works', function () {
    $headers = H::headers(H::token($this, H::user($this->company, $this->sync->leeds, ['can_change_prices' => true, 'can_change_cost' => true])));

    $this->postJson('/api/pda/products', $this->newProduct, $headers)->assertForbidden()->assertJsonPath('code', 'PRODUCT_CHANGE_NOT_ALLOWED');
    $this->putJson('/api/pda/products/'.F::COLA, ['product_name' => 'Coke'], $headers)->assertForbidden()->assertJsonPath('code', 'PRODUCT_CHANGE_NOT_ALLOWED');
    $this->postJson('/api/pda/products/'.F::COLA.'/archive', [], $headers)->assertForbidden()->assertJsonPath('code', 'PRODUCT_CHANGE_NOT_ALLOWED');
    $this->postJson('/api/pda/products/'.F::COLA.'/restore', [], $headers)->assertForbidden()->assertJsonPath('code', 'PRODUCT_CHANGE_NOT_ALLOWED');

    expect(Product::withoutCompanyScope()->count())->toBe(2)->and(Product::withoutCompanyScope()->findOrFail(F::COLA)->name)->toBe('Coca-Cola 500ml')
        ->and(Pull::changes($this->sync->pull($this->since)))->toBe([]);

    $this->getJson('/api/pda/products/'.F::COLA, $headers)->assertOk()->assertJsonPath('data.product_name', 'Coca-Cola 500ml');
    $this->getJson('/api/pda/catalogue-options', $headers)->assertOk()->assertJsonPath('data.departments.0.name', 'Bakery');
});

test('a product is added through the product form\'s path with the portal\'s defaults; every till pulls it', function () {
    $reply = $this->postJson('/api/pda/products', $this->newProduct, $this->headers)->assertCreated()->assertJson([
        'success' => true, 'type' => 'product_created', 'data' => [
            'product_name' => 'Walkers Ready Salted 32.5g', 'barcode' => '5000328000012', 'retail' => '0.95', 'business_retail' => '0.95', 'cost' => '0.0000',
            'department_id' => PDA_DEPARTMENT, 'department_name' => 'Bakery', 'category_id' => PDA_CATEGORY, 'category_name' => 'Bread',
            'vat_rate_id' => F::VAT_STD, 'unit_type' => 'pcs', 'unit_code' => 'PCS', 'is_weighed' => false, 'age_rule' => 'none', 'track_stock' => true,
            'is_active' => true, 'changed' => true, 'is_synced' => false,
            'barcodes' => [['barcode' => '5000328000012', 'pack_qty' => 1, 'is_primary' => true], ['barcode' => 'WRS-325', 'pack_qty' => 1, 'is_primary' => false]],
        ],
    ]);

    $id = $reply->json('data.id');
    $changes = collect(Pull::changes($this->sync->pull($this->since)));
    expect($changes->where('entity', 'Product')->pluck('entityId')->all())->toBe([$id])
        ->and($changes->where('entity', 'ProductBarcode')->count())->toBe(2);

    $audit = AuditLog::query()->where('action', 'product.created')->sole();
    expect($audit->actor_type)->toBe((new HandheldUser)->getMorphClass())->and($audit->actor_id)->toBe($this->manager->id);

    $this->postJson('/api/pda/products', [...$this->newProduct, 'product_name' => 'Loose apples', 'barcodes' => [], 'unit_type' => 'kg', 'cost' => 1.2, 'retail' => 2,
        'vat_rate_id' => F::VAT_ZERO, 'track_stock' => false], $this->headers)->assertCreated()->assertJson(['data' => [
            'unit_type' => 'kg', 'unit_code' => 'KG', 'is_weighed' => true, 'retail' => '2.00', 'cost' => '1.2000', 'vat_rate_id' => F::VAT_ZERO, 'track_stock' => false, 'barcodes' => [],
        ]]);
});

test('adding checks what the product form checks, keyed as the request names it', function () {
    $this->postJson('/api/pda/products', [], $this->headers)->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['errors' => ['product_name', 'department_id', 'category_id', 'retail']]);

    $taken = $this->postJson('/api/pda/products', [...$this->newProduct, 'barcodes' => ['5449000000996']], $this->headers)->assertStatus(422);
    expect($taken->json('errors')['barcodes.0'])->toBe(['Barcode 5449000000996 is already on Coca-Cola 500ml.']);
    $this->postJson('/api/pda/products', [...$this->newProduct, 'product_code' => 'COLA-500'], $this->headers)->assertStatus(422)
        ->assertJsonPath('errors.product_code.0', 'Another product already has the code COLA-500.');
    $this->postJson('/api/pda/products', [...$this->newProduct, 'retail' => '1.234', 'barcodes' => ['ok', 'bad code!', 'ok']], $this->headers)->assertStatus(422)
        ->assertJsonStructure(['errors' => ['retail', 'barcodes.1', 'barcodes.2']]);

    $other = H::otherBusiness();
    $this->postJson('/api/pda/products', [...$this->newProduct, 'department_id' => $other['product'], 'vat_rate_id' => $other['product']], $this->headers)->assertStatus(422)
        ->assertJsonStructure(['errors' => ['department_id', 'vat_rate_id']]);

    expect(Product::withoutCompanyScope()->where('company_id', $this->company->id)->count())->toBe(2);
});

test('editing changes only what is sent; barcodes are added and removed one by one, keeping case barcodes', function () {
    $edit = fn (array $body) => $this->putJson('/api/pda/products/'.F::COLA, $body, $this->headers);

    $edit(['product_name' => 'Coke 500ml', 'add_barcodes' => ['5449000000033'], 'remove_barcodes' => ['5449000000996']])->assertOk()->assertJson([
        'type' => 'product_updated', 'data' => ['product_name' => 'Coke 500ml', 'retail' => '1.45', 'changed' => true],
    ]);

    $barcodes = ProductBarcode::withoutCompanyScope()->where('product_id', F::COLA)->orderBy('barcode')->get();
    expect($barcodes->map(fn ($b) => [$b->barcode, $b->pack_qty, $b->is_primary, $b->unit_code])->all())->toBe([
        ['5449000000033', 1, true, null],    // the main barcode was removed: the single-item barcode takes over, not the case
        ['5449000000910', 24, false, 'CS'],
    ]);

    $changes = collect(Pull::changes($this->sync->pull($this->since)));
    expect($changes->where('entity', 'Product')->first()['payload']['name'])->toBe('Coke 500ml');

    $edit(['product_name' => 'Coke 500ml', 'add_barcodes' => ['5449000000033']])->assertOk()->assertJsonPath('data.changed', false);
    $edit(['unit_type' => 'kg'])->assertOk()->assertJson(['data' => ['unit_type' => 'kg', 'unit_code' => 'KG', 'is_weighed' => true]]);

    $edit(['retail' => '2.00', 'cost' => '1', 'barcodes' => ['1']])->assertStatus(422)->assertJsonStructure(['errors' => ['retail', 'cost', 'barcodes']]);
    expect($edit(['remove_barcodes' => ['999']])->assertStatus(422)->json('errors')['remove_barcodes.0'])->toBe(['Barcode 999 is not on this product.']);
    $edit(['add_barcodes' => ['5000328000099', '5000000000999']])->assertStatus(200);   // another business's barcode is not ours to clash with
    $edit(['category_id' => F::COLA])->assertStatus(422)->assertJsonStructure(['errors' => ['category_id']]);

    $this->putJson('/api/pda/products/'.H::otherBusiness()['product'], ['product_name' => 'Mine'], $this->headers)->assertNotFound();
    DB::table('products')->where('id', F::WATER)->update(['is_active' => false]);
    $this->putJson('/api/pda/products/'.F::WATER, ['product_name' => 'Bread'], $this->headers)->assertStatus(422)->assertJsonPath('code', 'PRODUCT_ARCHIVED');
});

test('"delete" archives: the tills stop offering it, the archived list shows it, and it can be restored', function () {
    $archive = fn () => $this->postJson('/api/pda/products/'.F::COLA.'/archive', [], $this->headers);

    $archive()->assertOk()->assertJson(['type' => 'product_archived', 'data' => ['is_active' => false, 'changed' => true]]);
    $archive()->assertOk()->assertJsonPath('data.changed', false);
    expect(Product::withoutCompanyScope()->find(F::COLA))->not->toBeNull()
        ->and(collect(Pull::changes($this->sync->pull($this->since)))->where('entity', 'Product')->first()['payload']['isActive'])->toBeFalse();

    $this->getJson('/api/pda/products', $this->headers)->assertOk()->assertJsonPath('data.total', 1);
    $this->getJson('/api/pda/products?archived=1', $this->headers)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.id', F::COLA);

    $this->postJson('/api/pda/products/'.F::COLA.'/restore', [], $this->headers)->assertOk()->assertJson(['type' => 'product_restored', 'data' => ['is_active' => true, 'changed' => true]]);
    expect(AuditLog::query()->whereIn('action', ['product.archived', 'product.restored'])->where('actor_id', $this->manager->id)->count())->toBe(2);
});

test('the pick lists and one product with every barcode', function () {
    $this->getJson('/api/pda/catalogue-options', $this->headers)->assertOk()->assertJson(['data' => [
        'departments' => [['id' => PDA_DEPARTMENT, 'name' => 'Bakery']],
        'categories' => [['id' => PDA_CATEGORY, 'name' => 'Bread', 'department_id' => PDA_DEPARTMENT, 'parent_id' => null, 'age_rule_default' => 'none']],
        'age_rules' => [['value' => 'none', 'label' => 'No age check']],
    ]]);
    expect(collect($this->getJson('/api/pda/catalogue-options', $this->headers)->json('data.vat_rates'))->pluck('id')->sort()->values()->all())->toBe([F::VAT_STD, F::VAT_ZERO]);

    $this->getJson('/api/pda/products/'.F::COLA, $this->headers)->assertOk()->assertJson(['data' => [
        'id' => F::COLA, 'product_code' => 'COLA-500', 'barcodes' => [
            ['barcode' => '5449000000996', 'pack_qty' => 1, 'is_primary' => true, 'unit_code' => null],
            ['barcode' => '5449000000910', 'pack_qty' => 24, 'is_primary' => false, 'unit_code' => 'CS'],
        ],
    ]]);
    $this->getJson('/api/pda/products/'.H::otherBusiness()['product'], $this->headers)->assertNotFound();
});

test('login, me and the portal screen carry can_manage_products, off by default', function () {
    H::login($this, ['email' => $this->manager->email, 'password' => H::PASSWORD])->assertOk()->assertJsonPath('user.can_manage_products', true);

    $owner = P::member($this->company, CompanyRole::Owner);
    $body = ['name' => 'Stock room 2', 'email' => 'stock2@kirkgate.test', 'branch_id' => $this->sync->leeds->id,
        'password' => 'a-long-enough-password', 'password_confirmation' => 'a-long-enough-password'];

    $this->actingAs($owner)->post('/app/handheld-users', $body)->assertSessionHasNoErrors();
    $added = HandheldUser::withoutCompanyScope()->where('email', 'stock2@kirkgate.test')->sole();
    expect($added->can_manage_products)->toBeFalse();

    $this->actingAs($owner)->put("/app/handheld-users/{$added->id}", [...$body, 'can_manage_products' => true])->assertSessionHas('success');
    expect($added->fresh()->can_manage_products)->toBeTrue()
        ->and(AuditLog::query()->where('action', 'handheld_user.updated')->sole()->after)->toBe(['can_manage_products' => true]);

    $this->actingAs($owner)->get('/app/handheld-users')->assertOk()->assertInertia(fn (Assert $page) => $page->where('users.1.canManageProducts', true));
});

/* Products per shop (owner 2026-12-18): the PDA sees only its shop's products; in a "shop" business a product added
   on the PDA stays in its shop. */

test('a product limited to another shop is not in this shop\'s list or barcode lookup; one limited to this shop is', function () {
    $sell = fn (string $shop) => app(SetProductShops::class)->handle(Product::withoutCompanyScope()->findOrFail(F::COLA), [$shop]);
    $listed = fn () => collect($this->getJson('/api/pda/products?per_page=50', $this->headers)->assertOk()->json('data.data'))->pluck('id')->all();

    $sell($this->sync->bradford->id);
    expect($listed())->not->toContain(F::COLA)->toContain(F::WATER);
    $this->getJson('/api/pda/resolve-barcode?barcode=5449000000996', $this->headers)->assertOk()->assertJsonPath('matches', []);

    $sell($this->sync->leeds->id);
    expect($listed())->toContain(F::COLA);
    expect($this->getJson('/api/pda/resolve-barcode?barcode=5449000000996', $this->headers)->assertOk()->json('matches'))->not->toBe([]);
});

test('in a "shop" business a product added on the PDA is sold only in the PDA\'s shop; otherwise in every shop', function () {
    $this->postJson('/api/pda/products', $this->newProduct, $this->headers)->assertCreated();
    $first = (string) Product::withoutCompanyScope()->where('name', 'Walkers Ready Salted 32.5g')->value('id');
    expect(ProductShops::of($first))->toBeNull();

    $this->company->forceFill(['new_products_scope' => 'shop'])->save();
    $this->postJson('/api/pda/products', [...$this->newProduct, 'product_name' => 'Halal lamb chops', 'barcodes' => ['2000000000011']], $this->headers)->assertCreated();
    $lamb = (string) Product::withoutCompanyScope()->where('name', 'Halal lamb chops')->value('id');

    expect(ProductShops::of($lamb))->toBe([$this->sync->leeds->id])
        ->and(collect(Pull::changes($this->sync->pull($this->since, bradford: true)))->pluck('entityId')->all())->not->toContain($lamb)
        ->and(collect(Pull::changes($this->sync->pull($this->since)))->pluck('entityId')->all())->toContain($lamb);
});
