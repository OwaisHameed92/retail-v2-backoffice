<?php

use App\Domain\Catalogue\Models\ProductImport;
use App\Domain\Catalogue\Support\ProductShops;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Catalogue\CatalogueFixtures;
use Tests\Feature\Tenancy\TenancyTestHelpers;

uses(TenancyTestHelpers::class);

/**
 * Asian Supermarket, 2026-12-18: a CSV import for the second shop also changed the products the main shop already had.
 * tenant:repair-shop-import puts them back from a copy taken before, and shares them with the second shop at its price.
 */
test('the repair puts the main shop\'s products back and shares the active ones with the import\'s shop', function () {
    Storage::fake('local');
    $company = Company::factory()->create(['name' => 'Asian Supermarket']);
    $ids = CatalogueFixtures::seed($company);
    $owner = $this->memberOf($company, CompanyRole::Owner);
    $main = Branch::factory()->forCompany($company)->create(['name' => 'Asian Supermarket']);
    $second = Branch::factory()->forCompany($company)->create(['name' => '1st STOP']);

    $this->actingAs($owner)->post('/app/products', CatalogueFixtures::form($ids, ['name' => 'Milk', 'sku' => 'MILK', 'sell_price' => '1.00', 'barcodes' => [], 'shop_ids' => [$main->id]]))->assertSessionHasNoErrors();
    $this->actingAs($owner)->post('/app/products', CatalogueFixtures::form($ids, ['name' => 'Bread', 'sku' => 'BREAD', 'sell_price' => '1.20', 'barcodes' => [], 'shop_ids' => [$main->id]]))->assertSessionHasNoErrors();
    $milk = (string) DB::table('products')->where('sku', 'MILK')->value('id');
    $bread = (string) DB::table('products')->where('sku', 'BREAD')->value('id');
    DB::statement('CREATE TABLE products_before_import AS SELECT * FROM products');

    $this->travel(5)->minutes();
    $csv = "Code,Product name,Department,Category,VAT,Price,Cost,Active\n"
        ."MILK,MILK 2PT,Drinks,Soft drinks,S,1.35,0.50,yes\n"
        ."BREAD,BREAD WHITE,Drinks,Soft drinks,S,1.50,0.50,no\n"
        ."NEW-1,Crisps,Drinks,Soft drinks,S,0.80,0.30,no\n";
    $this->post('/app/products/imports', ['file' => UploadedFile::fake()->createWithContent('shop2.csv', $csv)])->assertRedirect();
    $import = ProductImport::query()->withoutGlobalScopes()->latest('created_at')->firstOrFail();
    $this->post("/app/products/imports/{$import->id}/preview", ['mapping' => $import->mapping])->assertSessionHasNoErrors();
    $this->post("/app/products/imports/{$import->id}/apply", ['every' => false, 'shop_ids' => [$second->id]])->assertSessionHas('success');

    expect(DB::table('products')->where('id', $milk)->value('name'))->toBe('MILK 2PT')
        ->and((bool) DB::table('products')->where('id', $bread)->value('is_active'))->toBeFalse();

    $this->travel(5)->minutes();
    $this->artisan('tenant:repair-shop-import', ['import' => $import->id, '--activate-new' => true])
        ->expectsOutputToContain('Dry run: nothing changed.')->assertSuccessful();
    expect(DB::table('products')->where('id', $milk)->value('name'))->toBe('MILK 2PT');

    $this->artisan('tenant:repair-shop-import', ['import' => $import->id, '--activate-new' => true, '--yes' => true])
        ->expectsQuestion("The tills get these changes at their next sync. Type the business's exact name to go on", 'Asian Supermarket')
        ->expectsOutputToContain('Done: 2 products put back, 1 now sold in the import\'s shops too, 1 shop prices set, 1 new products made active.')
        ->assertSuccessful();

    $milkRow = DB::table('products')->where('id', $milk)->first();
    $breadRow = DB::table('products')->where('id', $bread)->first();
    $crisps = DB::table('products')->where('sku', 'NEW-1')->first();
    $shopPrice = DB::table('branch_prices')->where('product_id', $milk)->first();

    expect([$milkRow->name, (float) $milkRow->sell_price, (bool) $milkRow->is_active])->toBe(['Milk', 1.0, true])
        ->and([$breadRow->name, (float) $breadRow->sell_price, (bool) $breadRow->is_active])->toBe(['Bread', 1.2, true])
        ->and(ProductShops::of($milk) ?? [$main->id, $second->id])->toEqualCanonicalizing([$main->id, $second->id])
        ->and(ProductShops::of($bread))->toBe([$main->id])
        ->and([(string) $shopPrice->branch_id, (float) $shopPrice->price])->toBe([(string) $second->id, 1.35])
        ->and((bool) $crisps->is_active)->toBeTrue()
        ->and(ProductShops::of((string) $crisps->id))->toBe([(string) $second->id])
        ->and(DB::table('audit_logs')->where('action', 'product_import.repaired')->count())->toBe(1);
});
