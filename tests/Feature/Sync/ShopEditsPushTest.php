<?php

use App\Domain\Catalogue\Actions\SetProductShops;
use App\Domain\TillData\Models\Product;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;

/*
 * Asian Supermarket 2026-12-22: Vape Hub's till archived three of Asian's categories it still showed, and the push
 * archived them for the whole business. A till may now change only the products, departments and categories its own
 * shop sees (ShopEdits); any other change is a sync conflict and the row leaves that till again.
 */
beforeEach(function () {
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->travelTo('2026-12-22 10:00:00');
    $this->dept = '01K5T0Q8C40000000000SE0DA1';
    $this->cat = '01K5T0Q8C40000000000SE0CA1';
    $this->veg = '01K5T0Q8C40000000000SE0P01';
    Pull::portalCreate($this->company, 'Department', [...TillFixtures::sample('entities/Department.json'), 'id' => $this->dept, 'name' => 'Fresh']);
    Pull::portalCreate($this->company, 'Category', [...TillFixtures::sample('entities/Category.json'), 'id' => $this->cat, 'departmentId' => $this->dept, 'name' => 'VEGETABLE']);
    Pull::portalCreate($this->company, 'Product', [...TillFixtures::sample('entities/Product.json'), 'id' => $this->veg, 'name' => 'Okra', 'sku' => 'OKRA1', 'departmentId' => $this->dept, 'categoryId' => $this->cat, 'subCategoryId' => null]);
    $this->travel(1)->hours();

    $this->archive = function (string $entity, string $id, array $row, bool $bradford, int $seq) {
        $payload = [...TillFixtures::sample("entities/{$entity}.json"), ...$row, 'id' => $id, 'isActive' => false, 'rowVersion' => 5, 'updatedAt' => '2026-12-22T11:00:00Z'];

        return $this->sync->push([TillFixtures::envelope($entity, $payload, $seq, ['op' => 'U', 'branchId' => $bradford ? TillFixtures::BRADFORD : TillFixtures::LEEDS])], bradford: $bradford)->assertOk();
    };
    $this->active = fn (string $table, string $id) => (bool) DB::table($table)->where('id', $id)->value('is_active');
    $this->conflicts = fn () => DB::table('sync_conflicts')->where('kind', 'notThisShop')->pluck('entity')->sort()->values()->all();
});

test("a shop that doesn't sell it cannot archive another shop's category or product; its till gets a D again", function () {
    app(SetProductShops::class)->handle(Product::withoutCompanyScope()->findOrFail($this->veg), [$this->sync->leeds->id]);

    ($this->archive)('Category', $this->cat, ['departmentId' => $this->dept, 'name' => 'VEGETABLE'], true, 1);
    ($this->archive)('Product', $this->veg, ['name' => 'Okra', 'sku' => 'OKRA1', 'departmentId' => $this->dept, 'categoryId' => $this->cat, 'subCategoryId' => null], true, 2);

    expect(($this->active)('categories', $this->cat))->toBeTrue()
        ->and(($this->active)('products', $this->veg))->toBeTrue()
        ->and(($this->conflicts)())->toBe(['Category', 'Product'])
        ->and(DB::table('sync_branch_departures')->where('branch_id', $this->sync->bradford->id)->whereNull('hub_version')->whereIn('entity_id', [$this->cat, $this->veg])->count())->toBe(2);

    $pulled = collect(Pull::changes($this->sync->pull(0, bradford: true)))->whereIn('entityId', [$this->cat, $this->veg]);
    expect($pulled->pluck('op')->unique()->values()->all())->toBe(['D']);
});

test('the shop that sells it can still change it', function () {
    app(SetProductShops::class)->handle(Product::withoutCompanyScope()->findOrFail($this->veg), [$this->sync->leeds->id]);
    ($this->archive)('Category', $this->cat, ['departmentId' => $this->dept, 'name' => 'VEGETABLE'], false, 1);

    expect(($this->active)('categories', $this->cat))->toBeFalse()->and(($this->conflicts)())->toBe([]);
});

test('a business that never limits a product is not affected', function () {
    ($this->archive)('Category', $this->cat, ['departmentId' => $this->dept, 'name' => 'VEGETABLE'], true, 1);

    expect(($this->active)('categories', $this->cat))->toBeFalse()->and(($this->conflicts)())->toBe([]);
});

/*
 * Asian Supermarket 2026-12-24: 1st STOP sells one product of Asian's VEGETABLE (A1 CURRY LEAF), so its till sees the
 * category; it archived it and the push archived it for Asian again. A department or category other shops still sell
 * products in is not archived or deleted by one shop's till (ShopEdits::usedByOtherShops).
 */
test("a shop's till cannot archive or delete a category or department other shops still sell products in", function () {
    $leaf = '01K5T0Q8C40000000000SE0P02';
    Pull::portalCreate($this->company, 'Product', [...TillFixtures::sample('entities/Product.json'), 'id' => $leaf, 'name' => 'Curry leaf', 'sku' => 'LEAF1', 'departmentId' => $this->dept, 'categoryId' => $this->cat, 'subCategoryId' => null]);
    app(SetProductShops::class)->handle(Product::withoutCompanyScope()->findOrFail($this->veg), [$this->sync->leeds->id]);
    app(SetProductShops::class)->handle(Product::withoutCompanyScope()->findOrFail($leaf), [$this->sync->leeds->id, $this->sync->bradford->id]);

    ($this->archive)('Category', $this->cat, ['departmentId' => $this->dept, 'name' => 'VEGETABLE'], true, 1);
    ($this->archive)('Department', $this->dept, ['name' => 'Fresh'], true, 2);
    $gone = [...TillFixtures::sample('entities/Category.json'), 'id' => $this->cat, 'departmentId' => $this->dept, 'name' => 'VEGETABLE', 'rowVersion' => 6, 'updatedAt' => '2026-12-22T11:05:00Z'];
    $this->sync->push([TillFixtures::envelope('Category', $gone, 3, ['op' => 'D', 'payload' => null, 'branchId' => TillFixtures::BRADFORD])], bradford: true)->assertOk();

    expect(($this->active)('categories', $this->cat))->toBeTrue()
        ->and(DB::table('categories')->where('id', $this->cat)->value('deleted_at'))->toBeNull()
        ->and(($this->active)('departments', $this->dept))->toBeTrue()
        ->and(DB::table('sync_conflicts')->where('kind', 'usedByOtherShops')->pluck('entity')->sort()->values()->all())->toBe(['Category', 'Category', 'Department'])
        ->and(DB::table('sync_branch_departures')->where('branch_id', $this->sync->bradford->id)->whereIn('entity_id', [$this->cat, $this->dept])->count())->toBe(0);

    // The shop that sells most of it cannot archive it for the other shop either; the portal can.
    ($this->archive)('Category', $this->cat, ['departmentId' => $this->dept, 'name' => 'VEGETABLE'], false, 1);
    expect(($this->active)('categories', $this->cat))->toBeTrue();
});

test('a category with a product sold in every shop is not archived by one shop; its other changes still apply', function () {
    $rice = '01K5T0Q8C40000000000SE0P03';
    Pull::portalCreate($this->company, 'Category', [...TillFixtures::sample('entities/Category.json'), 'id' => '01K5T0Q8C40000000000SE0CA3', 'departmentId' => $this->dept, 'name' => 'RICE']);
    Pull::portalCreate($this->company, 'Product', [...TillFixtures::sample('entities/Product.json'), 'id' => $rice, 'name' => 'Rice', 'sku' => 'RICE1', 'departmentId' => $this->dept, 'categoryId' => '01K5T0Q8C40000000000SE0CA3', 'subCategoryId' => null]);
    app(SetProductShops::class)->handle(Product::withoutCompanyScope()->findOrFail($rice), [$this->sync->leeds->id]);   // the business limits products; Okra stays in every shop

    ($this->archive)('Category', $this->cat, ['departmentId' => $this->dept, 'name' => 'VEGETABLE'], true, 1);
    expect(($this->active)('categories', $this->cat))->toBeTrue();

    $renamed = [...TillFixtures::sample('entities/Category.json'), 'id' => $this->cat, 'departmentId' => $this->dept, 'name' => 'VEG & HERBS', 'isActive' => true, 'rowVersion' => 6, 'updatedAt' => '2026-12-22T11:10:00Z'];
    $this->sync->push([TillFixtures::envelope('Category', $renamed, 2, ['op' => 'U', 'branchId' => TillFixtures::BRADFORD])], bradford: true)->assertOk();

    expect(DB::table('categories')->where('id', $this->cat)->value('name'))->toBe('VEG & HERBS')
        ->and(($this->active)('categories', $this->cat))->toBeTrue();
});

test('a category with no products, or only this shop\'s, can still be archived by its till', function () {
    $empty = '01K5T0Q8C40000000000SE0CA2';
    Pull::portalCreate($this->company, 'Category', [...TillFixtures::sample('entities/Category.json'), 'id' => $empty, 'departmentId' => $this->dept, 'name' => 'ALL WEIGHT VEG']);
    app(SetProductShops::class)->handle(Product::withoutCompanyScope()->findOrFail($this->veg), [$this->sync->bradford->id]);
    $this->travel(1)->hours();

    ($this->archive)('Category', $empty, ['departmentId' => $this->dept, 'name' => 'ALL WEIGHT VEG'], true, 1);
    ($this->archive)('Category', $this->cat, ['departmentId' => $this->dept, 'name' => 'VEGETABLE'], true, 2);

    expect(($this->active)('categories', $empty))->toBeFalse()
        ->and(($this->active)('categories', $this->cat))->toBeFalse()
        ->and(DB::table('sync_conflicts')->count())->toBe(0);
});
