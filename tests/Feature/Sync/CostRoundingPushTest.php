<?php

use Illuminate\Support\Facades\DB;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;

/*
 * Owner 2026-12-23: a cost with more than 4 decimals (tills up to 0.1.106) stopped Asian Supermarket's whole push
 * for days. A cost is now rounded to 4 dp and stored; prices and totals with too many decimals are still refused.
 */
beforeEach(function () {
    $this->sync = new SyncApiFixtures($this);
    $this->product = fn (array $values) => [...TillFixtures::sample('entities/Product.json'), 'id' => '01K5T0Q8C40000000000CR0P01', 'sku' => 'CR1', ...$values];
});

test('a cost with more than 4 decimals is rounded and stored', function () {
    $this->sync->push([TillFixtures::envelope('Product', ($this->product)(['costPrice' => 0.123456789]), 1)])->assertOk()->assertJsonPath('accepted', 1);

    expect((string) DB::table('products')->where('id', '01K5T0Q8C40000000000CR0P01')->value('cost_price'))->toStartWith('0.1235');
});

test('a price with more than 2 decimals is still refused', function () {
    $this->sync->push([TillFixtures::envelope('Product', ($this->product)(['sellPrice' => 1.455]), 1)])->assertStatus(422)->assertJsonPath('code', 'row.invalid');

    expect(DB::table('products')->where('id', '01K5T0Q8C40000000000CR0P01')->exists())->toBeFalse();
});
