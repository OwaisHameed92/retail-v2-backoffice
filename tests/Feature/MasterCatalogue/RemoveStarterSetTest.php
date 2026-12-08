<?php

use App\Domain\MasterCatalogue\Actions\LoadStarterSet;
use App\Domain\MasterCatalogue\Enums\ContributionStatus;
use App\Domain\MasterCatalogue\Enums\MasterSource;
use App\Domain\MasterCatalogue\Models\CatalogueContribution;
use App\Domain\MasterCatalogue\Models\MasterProduct;
use App\Domain\Shared\Models\AuditLog;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\TillData\Models\Product;
use Tests\Feature\Catalogue\CatalogueFixtures;
use Tests\Feature\MasterCatalogue\MasterFixtures;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\Tenancy\TenancyTestHelpers;

uses(TenancyTestHelpers::class);

/*
 * catalogue:remove-starter: takes the starter set's demo lines out of the master catalogue, for a live instance
 * waiting for a licensed file. Only rows still marked starter, never one something points to, never a business's own
 * products.
 */

test('--dry-run counts the starter rows and changes nothing; the real run removes them and keeps every other row', function () {
    app(LoadStarterSet::class)->handle();
    $starter = MasterProduct::query()->where('source', MasterSource::Starter)->count();
    $edited = MasterProduct::query()->where('source', MasterSource::Starter)->firstOrFail();
    $edited->forceFill(['source' => MasterSource::Admin, 'name' => 'Checked by an admin'])->save();
    $own = MasterFixtures::product(['barcode' => '5000000000017', 'name' => 'Imported line'], MasterSource::Import);

    $this->artisan('catalogue:remove-starter --dry-run')
        ->expectsOutputToContain('Would remove '.($starter - 1).' starter set rows')
        ->expectsOutputToContain('Nothing was changed')
        ->assertSuccessful();

    expect(MasterProduct::query()->count())->toBe($starter + 1)
        ->and(AuditLog::query()->where('action', 'master_catalogue.starter_removed')->exists())->toBeFalse();

    $this->artisan('catalogue:remove-starter')->expectsOutputToContain('Removed '.($starter - 1).' starter set rows')->assertSuccessful();

    expect(MasterProduct::query()->orderBy('name')->pluck('name')->all())->toBe(['Checked by an admin', 'Imported line'])
        ->and($own->fresh())->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'master_catalogue.starter_removed')->sole()->after)->toEqual(['removed' => $starter - 1, 'kept' => 0]); // MySQL JSON reorders keys

    $this->artisan('catalogue:remove-starter')->expectsOutputToContain('no starter set rows')->assertSuccessful();
});

test('a starter row another product was merged into, or a review decision names, stays; a starter alias goes', function () {
    $target = MasterFixtures::product(['barcode' => '5000000000024', 'name' => 'Merge target'], MasterSource::Starter);
    MasterFixtures::product(['barcode' => '5000000000031', 'name' => 'Admin duplicate', 'merged_into_id' => $target->id]);
    $named = MasterFixtures::product(['barcode' => '5000000000048', 'name' => 'Named by the queue'], MasterSource::Starter);
    CatalogueContribution::query()->create(['barcode' => '5000000000048', 'name' => 'Named', 'status' => ContributionStatus::Approved, 'seen_count' => 3, 'master_product_id' => $named->id]);
    $realLine = MasterFixtures::product(['barcode' => '5000000000055', 'name' => 'Real line']);
    MasterFixtures::product(['barcode' => '5000000000062', 'name' => 'Starter alias', 'merged_into_id' => $realLine->id], MasterSource::Starter);
    MasterFixtures::product(['barcode' => '5000000000079', 'name' => 'Plain starter'], MasterSource::Starter);

    $this->artisan('catalogue:remove-starter')
        ->expectsOutputToContain('Removed 2 starter set rows from the master catalogue. Kept 2')
        ->assertSuccessful();

    expect(MasterProduct::query()->orderBy('name')->pluck('name')->all())->toBe(['Admin duplicate', 'Merge target', 'Named by the queue', 'Real line']);
});

test('a product a business already added from the starter set is its own and stays', function () {
    $this->withoutVite();
    $sync = new SyncApiFixtures($this);
    $ids = CatalogueFixtures::seed($sync->company);
    $owner = $this->memberOf($sync->company, CompanyRole::Owner);
    MasterFixtures::product(['barcode' => '5449000000996', 'name' => 'Coca-Cola 500ml', 'department' => 'Soft drinks', 'category' => 'Cola', 'vat_rate' => '20', 'rrp' => '1.85'], MasterSource::Starter);

    $this->actingAs($owner)->post('/app/products/catalogue', ['price_rule' => 'rrp', 'items' => [['barcode' => '5449000000996']], 'departments' => ['Soft drinks' => $ids['department']]])
        ->assertSessionHasNoErrors();
    $this->artisan('catalogue:remove-starter')->assertSuccessful();

    expect(MasterProduct::query()->count())->toBe(0)
        ->and(Product::withoutCompanyScope()->where('company_id', $sync->company->id)->where('name', 'Coca-Cola 500ml')->exists())->toBeTrue();
});
