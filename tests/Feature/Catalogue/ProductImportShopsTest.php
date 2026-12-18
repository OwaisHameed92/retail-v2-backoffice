<?php

use App\Domain\Catalogue\Models\ProductImport;
use App\Domain\Catalogue\Support\ProductShops;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Catalogue\CatalogueFixtures;
use Tests\Feature\Tenancy\TenancyTestHelpers;

uses(TenancyTestHelpers::class);

/** Products per shop in the CSV import (owner 2026-12-18): the shops chosen get the import's new products only. */
beforeEach(function () {
    Storage::fake('local');
    $this->company = Company::factory()->create();
    $this->ids = CatalogueFixtures::seed($this->company);
    $this->owner = $this->memberOf($this->company, CompanyRole::Owner);
    $this->main = Branch::factory()->forCompany($this->company)->create(['name' => 'Main shop']);
    $this->upload = function (string $csv) {
        $this->actingAs($this->owner)->post('/app/products/imports', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv)])->assertRedirect();
        $import = ProductImport::query()->withoutGlobalScopes()->latest('created_at')->latest('id')->firstOrFail();
        $this->actingAs($this->owner)->post("/app/products/imports/{$import->id}/preview", ['mapping' => $import->mapping])->assertSessionHasNoErrors();

        return $import;
    };
    $this->csv = "EAN,Code,Product name,Department,Category,VAT,Price,Cost\n"
        ."5000112637922,COKE-330,Coca-Cola 330ml,Drinks,Soft drinks,S,0.99,0.42\n"
        ."5010044000701,BREAD,Toastie White 800g,Bakery,Bread,Z,1.55,0.98\n";
});

test('one shop: no choice offered, and an import without one is for every shop as before', function () {
    $import = ($this->upload)($this->csv);

    $this->get("/app/products/imports/{$import->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('shops', [])->where('import.shopIds', null));
    $this->post("/app/products/imports/{$import->id}/apply")->assertSessionHas('success');

    expect($import->fresh()->created_count)->toBe(2)->and(DB::table('product_shops')->count())->toBe(0);
});

test('two shops: new products go to the shops chosen; products already there keep their shops', function () {
    $second = Branch::factory()->forCompany($this->company)->create(['name' => 'Second shop']);
    $this->actingAs($this->owner)->post('/app/products', CatalogueFixtures::form($this->ids, ['name' => 'Toastie', 'sku' => 'BREAD', 'barcodes' => []]))->assertSessionHasNoErrors();
    $bread = (string) DB::table('products')->where('sku', 'BREAD')->value('id');

    $import = ($this->upload)($this->csv);
    $this->get("/app/products/imports/{$import->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('shops', 2));

    $this->post("/app/products/imports/{$import->id}/apply", ['every' => false, 'shop_ids' => [$second->id]])->assertSessionHas('success');
    $coke = (string) DB::table('products')->where('sku', 'COKE-330')->value('id');

    expect($import->fresh()->shop_ids)->toBe([$second->id])
        ->and([$import->fresh()->created_count, $import->fresh()->updated_count])->toBe([1, 1])
        ->and(ProductShops::of($coke))->toBe([$second->id])
        ->and(ProductShops::of($bread))->toBeNull()
        ->and(DB::table('products')->where('id', $bread)->value('name'))->toBe('Toastie')
        ->and((float) DB::table('branch_prices')->where('product_id', $bread)->where('branch_id', $second->id)->value('price'))->toBe(1.55);

    $this->get("/app/products/imports/{$import->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('import.shopIds', [$second->id]));
});

test('every shop chosen limits nothing; no shop or another business\'s shop starts nothing', function () {
    Branch::factory()->forCompany($this->company)->create(['name' => 'Second shop']);
    $import = ($this->upload)($this->csv);

    $this->post("/app/products/imports/{$import->id}/apply", ['every' => false, 'shop_ids' => []])->assertSessionHasErrors('shop_ids');
    $this->post("/app/products/imports/{$import->id}/apply", ['every' => false, 'shop_ids' => ['01K5T0Q8C40000000000NOSHOP']])
        ->assertSessionHas('error', 'Choose shops of this business.');
    expect($import->fresh()->status->value)->toBe('uploaded')->and(DB::table('products')->count())->toBe(0);

    $this->post("/app/products/imports/{$import->id}/apply", ['every' => true])->assertSessionHas('success');
    expect($import->fresh()->created_count)->toBe(2)->and($import->fresh()->shop_ids)->toBeNull()->and(DB::table('product_shops')->count())->toBe(0);
});

test('an import for one shop adds that shop to the main shop\'s products and never changes them for it', function () {
    $second = Branch::factory()->forCompany($this->company)->create(['name' => '1st STOP']);
    $this->actingAs($this->owner)->post('/app/products', CatalogueFixtures::form($this->ids, ['name' => 'Milk', 'sku' => 'MILK', 'sell_price' => '1.00', 'barcodes' => [], 'shop_ids' => [$this->main->id]]))->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post('/app/products', CatalogueFixtures::form($this->ids, ['name' => 'Tea', 'sku' => 'TEA', 'sell_price' => '2.00', 'barcodes' => [], 'shop_ids' => [$this->main->id]]))->assertSessionHasNoErrors();
    $milk = DB::table('products')->where('sku', 'MILK')->first();
    $tea = (string) DB::table('products')->where('sku', 'TEA')->value('id');

    $import = ($this->upload)("Code,Product name,Department,Category,VAT,Price,Cost,Active\n"
        ."MILK,MILK 2PT,Bakery,Bread,Z,1.35,0.10,no\n"
        ."TEA,TEA BAGS,Drinks,Soft drinks,S,2.00,0.50,yes\n");
    $this->post("/app/products/imports/{$import->id}/apply", ['every' => false, 'shop_ids' => [$second->id]])->assertSessionHas('success');
    $after = DB::table('products')->where('id', $milk->id)->first();

    expect([$import->fresh()->created_count, $import->fresh()->updated_count])->toBe([0, 2])
        ->and([$after->name, $after->department_id, (float) $after->sell_price, (float) $after->cost_price, (bool) $after->is_active])
        ->toBe([$milk->name, $milk->department_id, 1.0, (float) $milk->cost_price, true])
        ->and(ProductShops::of((string) $milk->id))->toEqualCanonicalizing([(string) $this->main->id, (string) $second->id])
        ->and(ProductShops::of($tea))->toEqualCanonicalizing([(string) $this->main->id, (string) $second->id])
        ->and(DB::table('branch_prices')->where('product_id', $milk->id)->where('branch_id', $this->main->id)->exists())->toBeFalse()
        ->and((float) DB::table('branch_prices')->where('product_id', $milk->id)->where('branch_id', $second->id)->value('price'))->toBe(1.35)
        ->and(DB::table('branch_prices')->where('product_id', $tea)->exists())->toBeFalse();

    // The same file again changes nothing.
    $again = ($this->upload)("Code,Product name,Department,Category,VAT,Price,Cost,Active\nMILK,MILK 2PT,Bakery,Bread,Z,1.35,0.10,no\n");
    $this->post("/app/products/imports/{$again->id}/apply", ['every' => false, 'shop_ids' => [$second->id]])->assertSessionHas('success');
    expect($again->fresh()->unchanged_count)->toBe(1)->and(DB::table('branch_prices')->where('product_id', $milk->id)->count())->toBe(1);
});
