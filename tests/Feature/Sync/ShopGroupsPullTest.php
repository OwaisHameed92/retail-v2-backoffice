<?php

use App\Domain\Catalogue\Actions\SetProductShops;
use App\Domain\TillData\Models\Product;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;

/*
 * Departments and categories per shop (owner 2026-12-18, ShopGroups): a shop's till gets a department or category only
 * when it sells a product in it, or when no product uses it yet. A business that never limits a product is not affected.
 */
beforeEach(function () {
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->travelTo('2026-12-18 10:00:00');
    $this->deptA = '01K5T0Q8C40000000000SG0DA1';
    $this->deptB = '01K5T0Q8C40000000000SG0DB1';
    $this->empty = '01K5T0Q8C40000000000SG0DE1';
    $this->catA = '01K5T0Q8C40000000000SG0CA1';
    foreach ([[$this->deptA, 'Halal meat'], [$this->deptB, 'Drinks'], [$this->empty, 'New dept']] as [$id, $name]) {
        Pull::portalCreate($this->company, 'Department', [...TillFixtures::sample('entities/Department.json'), 'id' => $id, 'name' => $name]);
    }
    Pull::portalCreate($this->company, 'Category', [...TillFixtures::sample('entities/Category.json'), 'id' => $this->catA, 'departmentId' => $this->deptA, 'name' => 'Lamb']);
    Pull::portalCreate($this->company, 'Category', [...TillFixtures::sample('entities/Category.json'), 'id' => '01K5T0Q8C40000000000SG0CB1', 'departmentId' => $this->deptB, 'name' => 'Soft drinks']);
    $this->lamb = '01K5T0Q8C40000000000SG0P01';
    Pull::portalCreate($this->company, 'Product', [...TillFixtures::sample('entities/Product.json'), 'id' => $this->lamb, 'name' => 'Lamb chops', 'sku' => 'LAMB1', 'departmentId' => $this->deptA, 'categoryId' => $this->catA, 'subCategoryId' => null]);
    Pull::portalCreate($this->company, 'Product', [...TillFixtures::sample('entities/Product.json'), 'id' => '01K5T0Q8C40000000000SG0P02', 'name' => 'Coke', 'sku' => 'COKE1', 'departmentId' => $this->deptB, 'categoryId' => '01K5T0Q8C40000000000SG0CB1', 'subCategoryId' => null]);
    $this->groups = fn ($reply) => collect(Pull::changes($reply))->filter(fn (array $c) => in_array($c['entity'], ['Department', 'Category'], true)
        && in_array($c['entityId'], [$this->deptA, $this->deptB, $this->empty, $this->catA], true))
        ->map(fn (array $c) => [$c['entity'], $c['op'] === 'D' ? 'D' : 'send', $c['entityId']])->sortBy(fn ($c) => $c[2].$c[1])->values()->all();
    $this->limit = fn (?array $shops) => app(SetProductShops::class)->handle(Product::withoutCompanyScope()->findOrFail($this->lamb), $shops);
});

test('nothing limited: every shop gets every department and category, as before', function () {
    expect(($this->groups)($this->sync->pull(0, bradford: true)))->toHaveCount(4)
        ->and(($this->groups)($this->sync->pull(0)))->toHaveCount(4);
});

test('a shop that sells nothing in a department never gets it; empty ones still go everywhere', function () {
    ($this->limit)([$this->sync->leeds->id]);

    $bradford = collect(($this->groups)($this->sync->pull(0, bradford: true)));

    expect($bradford->where(1, 'send')->pluck(2)->sort()->values()->all())->toBe(collect([$this->deptB, $this->empty])->sort()->values()->all())
        ->and(($this->groups)($this->sync->pull(0)))->toHaveCount(4);
});

test('a till that had them gets a D when its shop stops selling there, and gets them back when it sells there again', function () {
    $since = (int) $this->sync->pull(0, bradford: true)->json('highestVersion');
    $leedsSince = (int) $this->sync->pull(0)->json('highestVersion');
    $this->travel(1)->minutes();

    ($this->limit)([$this->sync->leeds->id]);
    $bradford = $this->sync->pull($since, bradford: true)->assertOk();

    expect(($this->groups)($bradford))->toEqualCanonicalizing([['Category', 'D', $this->catA], ['Department', 'D', $this->deptA]])
        ->and(collect(Pull::changes($bradford))->whereIn('entity', ['Department', 'Category'])->pluck('branchId')->unique()->all())->toBe([TillFixtures::BRADFORD])
        ->and(($this->groups)($this->sync->pull($leedsSince)))->toBe([]);

    $since = (int) $bradford->json('highestVersion');
    $this->travel(1)->minutes();
    ($this->limit)(null);

    expect(($this->groups)($this->sync->pull($since, bradford: true)))->toEqualCanonicalizing([['Category', 'send', $this->catA], ['Department', 'send', $this->deptA]])
        ->and(DB::table('sync_branch_departures')->whereIn('entity', ['Department', 'Category'])->exists())->toBeFalse();
});

test('tenant:refresh-shop-groups counts, then sends, what tills of a business already limited should drop', function () {
    $since = (int) $this->sync->pull(0, bradford: true)->json('highestVersion');
    DB::table('product_shops')->insert(['company_id' => $this->company->id, 'product_id' => $this->lamb, 'branch_id' => $this->sync->leeds->id]);
    $this->travel(1)->minutes();

    $this->artisan('tenant:refresh-shop-groups', ['company' => $this->company->id])->expectsOutputToContain('Dry run')->assertSuccessful();
    expect(DB::table('sync_branch_departures')->whereIn('entity', ['Department', 'Category'])->exists())->toBeFalse();

    $this->artisan('tenant:refresh-shop-groups', ['company' => $this->company->id, '--yes' => true])->expectsOutputToContain('Done')->assertSuccessful();

    expect(collect(($this->groups)($this->sync->pull($since, bradford: true)))->where(1, 'D')->pluck(2)->sort()->values()->all())
        ->toBe(collect([$this->catA, $this->deptA])->sort()->values()->all());
});
