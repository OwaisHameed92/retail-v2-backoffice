<?php

use App\Domain\Shared\Models\AuditLog;
use App\Domain\Shared\Support\Ulid;
use App\Domain\Tenancy\Actions\ResetCompanyData;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Billing\BillingTestHelpers;
use Tests\Feature\Billing\GoCardless\GoCardlessTestHelpers;
use Tests\Feature\Licensing\LicensingTestHelpers;
use Tests\Feature\Tenants\TenantTestHelpers;

uses(TenantTestHelpers::class, LicensingTestHelpers::class, BillingTestHelpers::class, GoCardlessTestHelpers::class);

/* tenant:reset-data / ResetCompanyData: one business's trading data goes (backed up first); the business stays. */
beforeEach(function () {
    Mail::fake();
    Storage::fake('local');
    $this->atLondon('2026-10-24 10:00');
    $this->setVat(true);
    $this->fakeGoCardless();
});

/** A trading business: tills, a paid invoice, plus a department, product, barcode, sale and VAT rate. */
function tradingBusiness(object $test, string $name, string $code): Company
{
    $company = $test->payingTenant($name, 1, $code);
    $test->issuedFor($company);
    $test->pay($company, '10.00', []);
    $now = now('UTC');
    $row = fn (array $extra) => ['company_id' => $company->id, 'created_at' => $now, 'updated_at' => $now, ...$extra];
    DB::table('vat_rates')->insert($row(['id' => Ulid::new(), 'name' => 'Standard', 'code' => 'S', 'percentage' => 20]));
    DB::table('departments')->insert($row(['id' => $dept = Ulid::new(), 'name' => 'Grocery']));
    DB::table('products')->insert($row(['id' => $product = Ulid::new(), 'name' => 'Beans', 'department_id' => $dept, 'is_active' => true]));
    DB::table('product_barcodes')->insert($row(['id' => Ulid::new(), 'product_id' => $product, 'barcode' => '5000'.$code]));
    DB::table('sales')->insert($row(['id' => $sale = Ulid::new()]));
    DB::table('sale_lines')->insert($row(['id' => Ulid::new(), 'sale_id' => $sale, 'product_id' => $product]));
    DB::table('id_map')->insert(['kind' => 'product', 'till_id' => 'T-'.$code, 'portal_id' => 'P-'.$code, 'company_id' => $company->id, 'action' => 'created', 'created_at' => $now]);

    return $company;
}

function companyRows(string $companyId): array
{
    $counts = [];

    foreach (array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name') as $table) {
        if (Schema::hasColumn($table, 'company_id') && ($n = DB::table($table)->where('company_id', $companyId)->count()) > 0) {
            $counts[$table] = $n;
        }
    }

    return $counts;
}

test('every kept table exists', function () {
    $missing = array_values(array_filter(ResetCompanyData::KEEP, fn (string $t) => ! Schema::hasTable($t) || ! Schema::hasColumn($t, 'company_id')));

    expect($missing)->toBe([]);
});

test('every billing table with a company_id is kept (the portal\'s own invoices, their lines, payments)', function () {
    $billing = [];

    foreach (['2026_09_28_100000_create_billing_accounts_table', '2026_09_28_100001_create_invoices_table', '2026_09_28_100002_create_payments_table', '2026_09_30_100000_add_gocardless_billing'] as $migration) {
        preg_match_all("/Schema::create\('([a-z_]+)'/", (string) file_get_contents(database_path("migrations/{$migration}.php")), $m);
        $billing = [...$billing, ...$m[1]];
    }

    $withCompany = array_values(array_filter($billing, fn (string $t) => Schema::hasColumn($t, 'company_id')));

    expect($withCompany)->toContain('invoice_lines')
        ->and(array_values(array_diff($withCompany, ResetCompanyData::KEEP)))->toBe([]);
});

test('resetting clears the trading data, keeps the business, backs up first and leaves other businesses alone', function () {
    $stoney = tradingBusiness($this, 'Stoney Mini Mart', 'STN');
    $khan = tradingBusiness($this, 'Khan Mini Mart', 'KHN');
    $khanBefore = companyRows($khan->id);

    $plan = app(ResetCompanyData::class)->plan($stoney);
    expect($plan['clear'])->toHaveKeys(['products', 'product_barcodes', 'departments', 'sales', 'sale_lines', 'id_map'])
        ->and($plan['keep'])->toHaveKeys(['branches', 'registers', 'licences', 'invoices', 'payments', 'billing_accounts', 'company_user', 'vat_rates']);

    $result = app(ResetCompanyData::class)->handle($stoney);
    $after = companyRows($stoney->id);

    expect(array_intersect(array_keys($after), array_keys($plan['clear'])))->toBe([])
        ->and(array_keys($after))->toContain('branches', 'registers', 'licences', 'invoices', 'company_user', 'vat_rates')
        ->and(Company::query()->find($stoney->id))->not->toBeNull()
        ->and($result['removed']['products'])->toBe(1)
        ->and(companyRows($khan->id))->toBe($khanBefore)
        ->and(AuditLog::query()->where('action', 'company.data_reset')->sole()->meta['backup'] ?? null)->toBe($result['backup']);

    $lines = array_filter(explode("\n", gzdecode(Storage::disk('local')->get($result['backup'].'/products.jsonl.gz'))));
    expect($lines)->toHaveCount(1)
        ->and(json_decode((string) reset($lines), true)['name'])->toBe('Beans');
});

test('tenant:reset-data is a dry run without --yes and needs the exact name with it', function () {
    $stoney = tradingBusiness($this, 'Stoney Mini Mart', 'STN');

    $this->artisan('tenant:reset-data', ['company' => $stoney->id])
        ->expectsOutputToContain('Dry run: nothing cleared')
        ->assertSuccessful();
    expect(DB::table('products')->where('company_id', $stoney->id)->count())->toBe(1);

    $this->artisan('tenant:reset-data', ['company' => $stoney->id, '--yes' => true])
        ->expectsQuestion("This cannot be undone (a backup is kept). Type the business's exact name to go on", 'Stoney')
        ->expectsOutputToContain('Nothing cleared')
        ->assertFailed();
    expect(DB::table('products')->where('company_id', $stoney->id)->count())->toBe(1);

    $this->artisan('tenant:reset-data', ['company' => $stoney->id, '--yes' => true])
        ->expectsQuestion("This cannot be undone (a backup is kept). Type the business's exact name to go on", 'Stoney Mini Mart')
        ->expectsOutputToContain('Stoney Mini Mart cleared')
        ->assertSuccessful();
    expect(DB::table('products')->where('company_id', $stoney->id)->count())->toBe(0)
        ->and(DB::table('branches')->where('company_id', $stoney->id)->count())->toBeGreaterThan(0);
});
