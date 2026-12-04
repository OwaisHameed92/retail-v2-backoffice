<?php

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\TillData\Models\Category;
use App\Domain\TillData\Models\Department;
use App\Domain\TillData\Models\DryCleanItemDetail;
use App\Domain\TillData\Models\DryCleanUpcharge;
use App\Domain\TillData\Models\Product;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\DryCleaning\DryCleaningFixtures as F;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\Tenants\TenantTestHelpers;
use Tests\Support\ContractSchema;

uses(TenantTestHelpers::class);

/*
 * Dry Cleaner D3 (PORTAL-ADMIN §3.1–§3.2): the price list on the portal. An item is a Product plus its
 * DryCleanItemDetail, filed as the till files it; upcharges with one express charge; the UK starter list; archive,
 * never delete. Changes need drycleaning.manage, never a one-shop user's, and reach a dry cleaner's till in its pull.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(F::NOW);
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->sync->push([Rows::switchOn(1)])->assertOk();   // Leeds is a dry cleaner; Bradford a grocery
    DB::table('vat_rates')->insert(['id' => '01KBDA0000000000000000V001', 'company_id' => $this->company->id, 'name' => 'Standard', 'code' => 'A', 'percentage' => '20', 'treatment' => 'apply', 'is_default' => true, 'is_zero_valued' => false, 'effective_from' => '2020-01-01 00:00:00', 'row_version' => 1, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);
    $this->owner = F::member($this->company, CompanyRole::Owner);
    $this->item = ['name' => '2-piece suit', 'service' => 'dryClean', 'piecesPerItem' => 2, 'price' => '16.00', 'expressPrice' => null, 'turnaroundDays' => 2, 'expressTurnaroundDays' => 1, 'pricedBy' => 'piece', 'needsHeatSeal' => false, 'needsPhoto' => true];
    $this->as = fn ($user = null) => $this->flushSession()->actingAs($user ?? $this->owner);
});

test('adding an item files it as the till does and sends it to the dry cleaner, product before detail', function () {
    ($this->as)()->post('/app/dry-cleaning/price-list/items', $this->item)->assertRedirect()->assertSessionHas('success');

    $product = Product::withoutCompanyScope()->where('name', '2-piece suit')->firstOrFail();
    $department = Department::withoutCompanyScope()->findOrFail($product->department_id);
    $detail = DryCleanItemDetail::withoutCompanyScope()->where('product_id', $product->id)->firstOrFail();

    expect([$department->name, (bool) $department->is_visible_on_till, $department->colour_hex])->toBe(['Dry cleaning', false, '#1F7A8C'])
        ->and(Category::withoutCompanyScope()->findOrFail($product->category_id)->name)->toBe('Dry clean')
        ->and([(bool) $product->track_stock, $product->sell_price, $product->vat_rate_id])->toBe([false, '16.00', '01KBDA0000000000000000V001'])
        ->and([$detail->pieces_per_item, $detail->turnaround_days, $detail->express_turnaround_days, (bool) $detail->needs_photo])->toBe([2, 2, 1, true]);

    // A second item reuses the department; a new service gets its own category.
    ($this->as)()->post('/app/dry-cleaning/price-list/items', [...$this->item, 'name' => 'Shirt (laundry)', 'service' => 'laundry', 'piecesPerItem' => 1])->assertRedirect();
    expect(Department::withoutCompanyScope()->where('name', 'Dry cleaning')->count())->toBe(1)
        ->and(Category::withoutCompanyScope()->pluck('name')->sort()->values()->all())->toBe(['Dry clean', 'Laundry']);

    $reply = $this->sync->pull(0)->assertOk();
    expect(ContractSchema::pullErrors($reply->json()))->toBe([]);
    $entities = array_column(Pull::changes($reply), 'entity');
    expect(array_search('Product', $entities, true))->toBeLessThan(array_search('DryCleanItemDetail', $entities, true))
        ->and(array_search('Department', $entities, true))->toBeLessThan(array_search('Category', $entities, true))
        ->and(array_values(array_filter(array_column(Pull::changes($this->sync->pull(0, bradford: true)), 'entity'), fn ($e) => str_starts_with($e, 'DryClean'))))->toBe([]);
});

test('editing moves an item to its new service, raises its versions, and archiving keeps it', function () {
    ($this->as)()->post('/app/dry-cleaning/price-list/items', $this->item);
    $product = Product::withoutCompanyScope()->where('name', '2-piece suit')->firstOrFail();

    ($this->as)()->put("/app/dry-cleaning/price-list/items/{$product->id}", [...$this->item, 'service' => 'wetClean', 'price' => '18.50', 'expressPrice' => '25.00'])->assertRedirect();

    $product->refresh();
    $detail = DryCleanItemDetail::withoutCompanyScope()->where('product_id', $product->id)->firstOrFail();
    expect(Category::withoutCompanyScope()->findOrFail($product->category_id)->name)->toBe('Wet clean')
        ->and([$product->sell_price, $detail->express_price, $detail->row_version])->toBe(['18.50', '25.00', 2]);

    ($this->as)()->post("/app/dry-cleaning/price-list/items/{$product->id}/archive")->assertRedirect();
    expect((bool) $product->refresh()->is_active)->toBeFalse()->and(DryCleanItemDetail::withoutCompanyScope()->count())->toBe(1);
    ($this->as)()->post("/app/dry-cleaning/price-list/items/{$product->id}/restore")->assertRedirect();
    expect((bool) $product->refresh()->is_active)->toBeTrue();

    // An ordinary product is not a price-list item.
    DB::table('products')->insert(['id' => '01KBDA0000000000000000T001', 'company_id' => $this->company->id, 'name' => 'Tea', 'row_version' => 1]);
    ($this->as)()->post('/app/dry-cleaning/price-list/items/01KBDA0000000000000000T001/archive')->assertNotFound();
});

test('the till\'s limits are checked before anything is sent', function () {
    ($this->as)()->post('/app/dry-cleaning/price-list/items', [...$this->item, 'name' => '', 'piecesPerItem' => 21, 'turnaroundDays' => 61, 'expressTurnaroundDays' => 31, 'price' => '-1', 'pricedBy' => 'box'])
        ->assertSessionHasErrors(['name', 'piecesPerItem', 'turnaroundDays', 'expressTurnaroundDays', 'price', 'pricedBy']);
    ($this->as)()->post('/app/dry-cleaning/price-list/upcharges', ['name' => str_repeat('x', 81), 'kind' => 'percent', 'amount' => '1001', 'services' => ['Spa']])
        ->assertSessionHasErrors(['name', 'amount', 'services.0']);

    expect(Product::withoutCompanyScope()->count())->toBe(0)->and(DryCleanUpcharge::withoutCompanyScope()->count())->toBe(0);
});

test('only one upcharge is the express charge: setting a new one clears the old one', function () {
    ($this->as)()->post('/app/dry-cleaning/price-list/upcharges', ['name' => 'Express', 'kind' => 'percent', 'amount' => '50', 'services' => [], 'isExpress' => true, 'isActive' => true]);
    ($this->as)()->post('/app/dry-cleaning/price-list/upcharges', ['name' => 'Same day', 'kind' => 'perTicket', 'amount' => '5', 'services' => ['Laundry', 'DryClean'], 'isExpress' => true, 'isActive' => true]);

    $rows = DryCleanUpcharge::withoutCompanyScope()->orderBy('name')->get();
    expect($rows->map(fn ($u) => [$u->name, (bool) $u->is_express, (string) $u->services, $u->row_version])->all())
        ->toBe([['Express', false, '', 2], ['Same day', true, 'DryClean,Laundry', 1]]);
});

test('the UK starter list adds once, with or without prices, and never takes the shop\'s express charge', function () {
    ($this->as)()->post('/app/dry-cleaning/price-list/upcharges', ['name' => 'Rush', 'kind' => 'percent', 'amount' => '30', 'isExpress' => true, 'isActive' => true]);
    ($this->as)()->post('/app/dry-cleaning/price-list/starter', ['withPrices' => false])->assertRedirect()->assertSessionHas('success');

    $items = DryCleanItemDetail::withoutCompanyScope()->count();
    expect($items)->toBe(66)
        ->and(Product::withoutCompanyScope()->where('sell_price', '>', 0)->count())->toBe(0)
        ->and(DryCleanUpcharge::withoutCompanyScope()->where('is_express', true)->pluck('name')->all())->toBe(['Rush'])
        ->and(DryCleanUpcharge::withoutCompanyScope()->count())->toBe(12);

    ($this->as)()->post('/app/dry-cleaning/price-list/starter', ['withPrices' => true])->assertSessionHas('success', 'Nothing to add: every starter item and upcharge is already on your list.');
    expect(DryCleanItemDetail::withoutCompanyScope()->count())->toBe(66);
});

test('who may change it: managers yes, staff never see it, a one-shop manager may look but not change', function () {
    $manager = F::member($this->company, CompanyRole::Manager);
    ($this->as)($manager)->post('/app/dry-cleaning/price-list/items', $this->item)->assertRedirect()->assertSessionHasNoErrors();

    ($this->as)(F::member($this->company, CompanyRole::Staff))->get('/app/dry-cleaning/price-list')->assertForbidden();
    ($this->as)(F::member($this->company, CompanyRole::Accountant))->post('/app/dry-cleaning/price-list/items', $this->item)->assertForbidden();

    $leedsManager = F::member($this->company, CompanyRole::Manager, $this->sync->leeds);
    ($this->as)($leedsManager)->get('/app/dry-cleaning/price-list')->assertOk()->assertInertia(fn (Assert $p) => $p->component('app/drycleaning/price-list')->where('canEdit', false));
    ($this->as)($leedsManager)->post('/app/dry-cleaning/price-list/items', [...$this->item, 'name' => 'Coat'])->assertForbidden();

    ($this->as)()->get('/app/dry-cleaning/price-list')->assertOk()->assertInertia(fn (Assert $p) => $p->where('canEdit', true)->where('items.meta.total', 1));
});

test('a business without a dry cleaner shop gets 404 on the price list', function () {
    $other = $this->tenant('Corner Shop');
    ($this->as)($this->ownerOf($other))->get('/app/dry-cleaning/price-list')->assertNotFound();
    ($this->as)($this->ownerOf($other))->post('/app/dry-cleaning/price-list/items', $this->item)->assertNotFound();
});
