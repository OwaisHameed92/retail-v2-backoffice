<?php

use App\Domain\Catalogue\Import\ImportColumns;
use App\Domain\Catalogue\Models\ProductImport;
use App\Domain\Shared\Models\AuditLog;
use App\Domain\Shared\Support\Ulid;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Catalogue\CatalogueFixtures;
use Tests\Feature\Tenancy\TenancyTestHelpers;

uses(TenancyTestHelpers::class);

/*
 * Products › Export CSV: every product in the import template's columns, so the file imports back, into the same
 * business or another one (e.g. a new business of the same owner).
 */
beforeEach(function () {
    Storage::fake('local');
    $this->withoutVite();
});

/** Upload a CSV as `$owner`, preview it with the guessed mapping and apply it. */
function importProducts(User $owner, string $csv): ProductImport
{
    test()->actingAs($owner)->post('/app/products/imports', ['file' => UploadedFile::fake()->createWithContent('products.csv', $csv)])->assertRedirect();
    $import = ProductImport::query()->withoutGlobalScopes()->latest('created_at')->latest('id')->firstOrFail();
    test()->actingAs($owner)->post("/app/products/imports/{$import->id}/preview", ['mapping' => $import->mapping])->assertSessionHasNoErrors();
    test()->actingAs($owner)->post("/app/products/imports/{$import->id}/apply")->assertSessionHas('success');

    return $import->fresh();
}

/**
 * Each product of the business by name, with what the export carries.
 *
 * @return array<string, array<string, mixed>>
 */
function productSummary(Company $company): array
{
    return DB::table('products')->where('products.company_id', $company->id)->whereNull('products.deleted_at')
        ->join('departments', 'departments.id', '=', 'products.department_id')
        ->join('categories', 'categories.id', '=', 'products.category_id')
        ->join('vat_rates', 'vat_rates.id', '=', 'products.vat_rate_id')
        ->orderBy('products.name')
        ->get(['products.*', 'departments.name as department', 'categories.name as category', 'vat_rates.percentage as vat'])
        ->mapWithKeys(fn ($p) => [$p->name => [
            'barcode' => DB::table('product_barcodes')->where('product_id', $p->id)->whereNull('deleted_at')->orderByDesc('is_primary')->value('barcode'),
            'sku' => $p->sku, 'short_name' => $p->short_name, 'brand' => $p->brand, 'description' => $p->description,
            'department' => $p->department, 'category' => $p->category, 'vat' => (float) $p->vat,
            'sell_price' => (float) $p->sell_price, 'cost_price' => (float) $p->cost_price, 'unit_code' => $p->unit_code,
            'age_rule' => $p->age_rule, 'track_stock' => (bool) $p->track_stock, 'min_stock_qty' => $p->min_stock_qty === null ? null : (float) $p->min_stock_qty,
            'reorder_qty' => $p->reorder_qty === null ? null : (float) $p->reorder_qty, 'active' => (bool) $p->is_active && $p->archived_at === null,
        ]])->all();
}

test('the export is the import template\'s columns, one row per product, and imports into a new business as the same catalogue', function () {
    $source = Company::factory()->create(['name' => 'Wah Wah Mithai']);
    CatalogueFixtures::seed($source);
    $owner = $this->memberOf($source, CompanyRole::Owner);
    $header = implode(',', array_map(fn (array $f) => $f['label'], ImportColumns::fields()));
    importProducts($owner, $header."\n"
        ."5000112637922,COKE-330,Coca-Cola 330ml,Coke 330,Coca-Cola,\"Can, chilled\",Drinks,Soft drinks,20,0.99,0.4200,PCS,none,yes,12,48,yes\n"
        ."5010044000701,,Barfi 1kg,,,,Mithai,Boxes,0,12.50,7.1250,PCS,none,no,,,yes\n"
        .",GULAB-10,=Gulab jamun 10,,,,Mithai,Boxes,0,4.00,2.0000,PCS,none,yes,2.5,,yes\n"
        ."5410316952705,VOD-70,Smirnoff 70cl,,,,Drinks,Spirits,20,17.50,12.1000,PCS,18,yes,,,no\n");
    // A case barcode added first and made primary must not be the one exported: the import reads one unit.
    $coke = DB::table('products')->where('company_id', $source->id)->where('sku', 'COKE-330')->value('id');
    DB::table('product_barcodes')->where('product_id', $coke)->update(['is_primary' => false]);
    DB::table('product_barcodes')->insert(['id' => Ulid::new(), 'company_id' => $source->id, 'product_id' => $coke, 'barcode' => '5000112637946', 'pack_qty' => 24, 'is_primary' => true, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay()]);

    $response = $this->actingAs($owner)->get('/app/products/export')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    $csv = $response->streamedContent();
    $lines = array_map(fn (string $line) => str_getcsv($line, ',', '"', ''), explode("\n", trim($csv)));

    expect($response->headers->get('Content-Disposition'))->toContain('products-'.now()->format('Y-m-d').'.csv')
        ->and(implode(',', $lines[0]))->toBe($header)
        ->and(count($lines))->toBe(5)
        ->and(collect($lines)->firstWhere(2, 'Coca-Cola 330ml'))->toBe(['5000112637922', 'COKE-330', 'Coca-Cola 330ml', 'Coke 330', 'Coca-Cola', 'Can, chilled', 'Drinks', 'Soft drinks', '20', '0.99', '0.4200', 'PCS', 'none', 'yes', '12', '48', 'yes'])
        ->and(collect($lines)->firstWhere(1, 'GULAB-10')[2])->toBe("'=Gulab jamun 10")
        ->and(collect($lines)->firstWhere(1, 'VOD-70')[12])->toBe('over18')
        ->and(collect($lines)->firstWhere(1, 'VOD-70')[16])->toBe('no')
        ->and(AuditLog::query()->where('action', 'catalogue.products_exported')->where('company_id', $source->id)->count())->toBe(1);

    // A new business (its VAT codes need not match: the export carries percentages) imports the file as it is.
    $target = Company::factory()->create(['name' => 'New mithai shop']);
    CatalogueFixtures::seed($target);
    $newOwner = $this->memberOf($target, CompanyRole::Owner);
    $import = importProducts($newOwner, $csv);
    $copied = productSummary($target);
    $original = productSummary($source);
    $original['Coca-Cola 330ml']['barcode'] = '5000112637922';

    expect([$import->created_count, $import->failed_count])->toBe([4, 0])
        ->and($copied)->toBe($original)
        ->and(array_key_exists('=Gulab jamun 10', $copied))->toBeTrue();

    // Importing the same file into the business it came from changes nothing.
    $again = importProducts($owner, $csv);
    expect([$again->created_count, $again->updated_count, $again->failed_count])->toBe([0, 0, 0]);
});

test('the export holds only this business\'s products', function () {
    $mine = Company::factory()->create();
    CatalogueFixtures::seed($mine);
    $owner = $this->memberOf($mine, CompanyRole::Owner);
    $other = Company::factory()->create();
    CatalogueFixtures::seed($other);
    $header = implode(',', array_map(fn (array $f) => $f['label'], ImportColumns::fields()));
    importProducts($this->memberOf($other, CompanyRole::Owner), $header."\n5000112637922,THEIRS,Their product,,,,Drinks,Soft drinks,20,1.00,0.5000,PCS,none,yes,,,yes\n");
    importProducts($owner, $header."\n5010044000701,MINE,My product,,,,Drinks,Soft drinks,20,1.00,0.5000,PCS,none,yes,,,yes\n");

    $csv = $this->actingAs($owner)->get('/app/products/export')->assertOk()->streamedContent();

    expect($csv)->toContain('My product')->not->toContain('Their product')->not->toContain('THEIRS');
});
