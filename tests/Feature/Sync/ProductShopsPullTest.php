<?php

use App\Domain\Catalogue\Actions\SetProductShops;
use App\Domain\Catalogue\Support\ProductShops;
use App\Domain\Shared\Models\AuditLog;
use App\Domain\TillData\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;

/*
 * Products per shop (owner 2026-12-18, ProductShops): a product with no shops set goes to every shop as before; one
 * limited to some shops goes, with its barcodes and every row about it, only to those. A shop that stops selling it
 * gets a `D` (children first); a shop that starts gets it again. In a `shop` business a product a till adds stays in
 * that till's shop.
 */
beforeEach(function () {
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->travelTo('2026-12-18 10:00:00');
    $this->valid = fn ($reply) => expect(SyncApiFixtures::schemaErrors($reply, 'pull-reply.schema.json'))->toBe([]);
    $this->product = '01K5T0Q8C40000000000PS0001';
    $this->barcode = '01K5T0Q8C40000000000PS0B01';
    $this->other = '01K5T0Q8C40000000000PS0002';
    Pull::portalCreate($this->company, 'Product', [...TillFixtures::sample('entities/Product.json'), 'id' => $this->product, 'name' => 'Halal lamb chops', 'sku' => 'LAMB1']);
    Pull::portalCreate($this->company, 'ProductBarcode', [...TillFixtures::sample('entities/ProductBarcode.json'), 'id' => $this->barcode, 'productId' => $this->product, 'barcode' => '2000000000011']);
    Pull::portalCreate($this->company, 'Product', [...TillFixtures::sample('entities/Product.json'), 'id' => $this->other, 'name' => 'Coca-Cola 330ml', 'sku' => 'COKE1']);
    $this->ids = fn ($reply) => collect(Pull::changes($reply))->filter(fn (array $c) => in_array($c['entityId'], [$this->product, $this->barcode, $this->other], true))
        ->map(fn (array $c) => [$c['entity'], $c['op'] === 'D' ? 'D' : 'send', $c['entityId']])->values()->all();
    $this->shops = fn (?array $shops) => app(SetProductShops::class)->handle(Product::withoutCompanyScope()->findOrFail($this->product), $shops);
});

test('with no shops set every shop gets every product, as before', function () {
    expect(($this->ids)($this->sync->pull(0)))->toHaveCount(3)
        ->and(($this->ids)($this->sync->pull(0, bradford: true)))->toHaveCount(3)
        ->and(ProductShops::of($this->product))->toBeNull();
});

test('a product limited to one shop goes, with its barcode, only to that shop', function () {
    ($this->shops)([$this->sync->leeds->id]);

    $leeds = $this->sync->pull(0)->assertOk();
    $bradford = $this->sync->pull(0, bradford: true)->assertOk();
    ($this->valid)($bradford);

    // Bradford gets nothing of it but a delete (harmless when it never had it), and the other product.
    expect(($this->ids)($leeds))->toEqualCanonicalizing([['Product', 'send', $this->product], ['Product', 'send', $this->other], ['ProductBarcode', 'send', $this->barcode]])
        ->and(($this->ids)($bradford))->toBe([['Product', 'send', $this->other], ['ProductBarcode', 'D', $this->barcode], ['Product', 'D', $this->product]]);
});

test('a shop that stops selling it gets a D for its barcode then the product; it comes back when ticked again', function () {
    $leedsSince = (int) $this->sync->pull(0)->json('highestVersion');
    $since = (int) $this->sync->pull(0, bradford: true)->json('highestVersion');
    $this->travel(1)->minutes();

    expect(($this->shops)([$this->sync->leeds->id]))->toBeTrue();

    $bradford = $this->sync->pull($since, bradford: true)->assertOk();
    ($this->valid)($bradford);
    $deletes = collect(Pull::changes($bradford));

    expect(($this->ids)($bradford))->toBe([['ProductBarcode', 'D', $this->barcode], ['Product', 'D', $this->product]])
        ->and($deletes->pluck('branchId')->unique()->all())->toBe([TillFixtures::BRADFORD])
        ->and($deletes->pluck('payload')->unique()->all())->toBe([null])
        // Leeds still sells it: nothing new for Leeds.
        ->and(($this->ids)($this->sync->pull($leedsSince)))->toBe([])
        // The same again: no change, nothing sent.
        ->and(($this->shops)([$this->sync->leeds->id]))->toBeFalse();

    $since = (int) $bradford->json('highestVersion');
    $this->travel(1)->minutes();
    ($this->shops)(null);   // every shop again

    expect(($this->ids)($this->sync->pull($since, bradford: true)))->toBe([['Product', 'send', $this->product], ['ProductBarcode', 'send', $this->barcode]])
        ->and(DB::table('sync_branch_departures')->where('entity_id', $this->product)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'product.shops_changed')->count())->toBe(2);
});

test('a product a till added comes back to that till when it is ticked for its shop again', function () {
    $pushed = '01K5T0Q8C40000000000PS0003';
    $this->sync->push([TillFixtures::envelope('Product', [...TillFixtures::sample('entities/Product.json'), 'id' => $pushed, 'name' => 'Leeds own', 'sku' => 'LEEDS1'], 1)])->assertOk();
    $since = (int) $this->sync->pull(0)->json('highestVersion');
    $product = Product::withoutCompanyScope()->findOrFail($pushed);

    app(SetProductShops::class)->handle($product, [$this->sync->bradford->id]);
    $leeds = $this->sync->pull($since);
    expect(collect(Pull::changes($leeds))->where('entityId', $pushed)->pluck('op')->all())->toBe(['D']);

    $this->travel(1)->minutes();
    app(SetProductShops::class)->handle($product, null);

    expect(collect(Pull::changes($this->sync->pull($leeds->json('highestVersion'))))->where('entityId', $pushed)->pluck('op')->all())->toBe(['I']);
});

test('a new product from a till: every shop in an "all" business, only its own shop in a "shop" business', function () {
    $push = fn (string $id, bool $bradford, int $seq = 1) => $this->sync->push([TillFixtures::envelope('Product', [...TillFixtures::sample('entities/Product.json'), 'id' => $id, 'name' => 'New '.$id, 'sku' => substr($id, -6)], $seq)], bradford: $bradford)->assertOk();
    $seen = fn ($reply, string $id) => collect(Pull::changes($reply))->where('entityId', $id)->isNotEmpty();

    $push('01K5T0Q8C40000000000PS0A01', true, 1);
    expect($seen($this->sync->pull(0), '01K5T0Q8C40000000000PS0A01'))->toBeTrue()
        ->and(ProductShops::of('01K5T0Q8C40000000000PS0A01'))->toBeNull();

    $this->company->forceFill(['new_products_scope' => 'shop'])->save();
    $push('01K5T0Q8C40000000000PS0A02', true, 2);

    expect($seen($this->sync->pull(0), '01K5T0Q8C40000000000PS0A02'))->toBeFalse()
        ->and(ProductShops::of('01K5T0Q8C40000000000PS0A02'))->toBe([$this->sync->bradford->id]);

    // A product already on the portal keeps its shops when a till edits it.
    $this->travel(1)->minutes();
    $this->sync->push([TillFixtures::envelope('Product', [...TillFixtures::sample('entities/Product.json'), 'id' => $this->other, 'name' => 'Coke edited', 'sku' => 'COKE1', 'rowVersion' => 2], 3, ['op' => 'U'])], bradford: true)->assertOk();
    expect(ProductShops::of($this->other))->toBeNull();
});

test('only this business\'s shops, and at least one', function () {
    expect(fn () => ($this->shops)([]))->toThrow(ValidationException::class)
        ->and(fn () => ($this->shops)(['01K5T0Q8C40000000000NOSHOP']))->toThrow(ValidationException::class)
        ->and(DB::table('product_shops')->count())->toBe(0);
});
