<?php

use App\Domain\LoadTest\LoadTestGuard;
use App\Domain\LoadTest\LoadTestRunner;
use App\Domain\LoadTest\LoadTestTills;
use App\Domain\LoadTest\PushTemplate;
use App\Domain\Shared\Support\Ulid;
use App\Domain\Sync\Enums\IdKind;
use App\Domain\Sync\Models\IdMapping;
use App\Domain\Sync\Models\SyncKey;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Register;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\ContractSchema;

/*
 * Module 7.6 step 1: the load-test kit. It is off unless switched on, never runs against a live portal, and what it
 * pushes is a valid push the portal stores like a real till's.
 */
beforeEach(function () {
    Storage::fake('local');
    config(['loadtest.enabled' => true, 'app.url' => 'https://loadtest.example.test']);
});

/**
 * POST one batch as the seeded till would send it.
 *
 * @param  array{companyId: string, branchId: string, key: string, tills: list<array{id: string, code: string}>}  $shop
 */
function loadTestPush(array $shop, int $till, string $body): TestResponse
{
    return test()->call('POST', '/api/v1/sync/push', [], [], [], [
        'HTTP_AUTHORIZATION' => 'Bearer '.$shop['key'],
        'HTTP_X_SSPOS_COMPANY_ID' => $shop['companyId'],
        'HTTP_X_SSPOS_BRANCH_ID' => $shop['branchId'],
        'HTTP_X_SSPOS_REGISTER_ID' => $shop['tills'][$till]['id'],
        'HTTP_X_SSPOS_CONTRACT' => '1',
        'HTTP_X_SSPOS_STORE_PROTOCOL' => '1',
        'HTTP_X_SSPOS_APP_VERSION' => 'loadtest',
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json; charset=utf-8',
        'HTTP_CONTENT_ENCODING' => 'gzip',
    ], (string) gzencode($body));
}

test('the kit is off unless LOADTEST_ENABLED, and refuses the live portals whatever the switch says', function () {
    expect(LoadTestGuard::refusal())->toBeNull()
        ->and(LoadTestGuard::refusal('http://10.0.0.5:8080'))->toBeNull()
        ->and(LoadTestGuard::refusal('https://retail-v2-portal.sspos.co.uk'))->toContain('live portal')
        ->and(LoadTestGuard::refusal('PAK-POS.sspos.co.uk/'))->toContain('live portal');

    config(['app.url' => 'https://retail-v2-portal.sspos.co.uk']);
    expect(LoadTestGuard::refusal())->toContain('retail-v2-portal.sspos.co.uk is a live portal');

    config(['loadtest.enabled' => false, 'app.url' => 'https://loadtest.example.test']);
    expect(LoadTestGuard::refusal())->toContain('LOADTEST_ENABLED');
});

test('loadtest commands do nothing when the kit is off or on a live portal', function (array $config, string $command) {
    config($config);

    $this->artisan($command)->assertFailed();

    expect(Company::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'off' => [['loadtest.enabled' => false]],
    'live' => [['app.url' => 'https://retail-v2-portal.sspos.co.uk']],
])->with(['loadtest:seed --shops=2', 'loadtest:run --minutes=0.01', 'loadtest:report']);

test('loadtest:run refuses to push to a live portal named with --url', function () {
    $this->artisan('loadtest:seed --shops=1')->assertSuccessful();

    $this->artisan('loadtest:run', ['--url' => 'https://pak-pos.sspos.co.uk', '--minutes' => '0.01'])
        ->expectsOutputToContain('pak-pos.sspos.co.uk is a live portal')
        ->assertFailed();
});

test('loadtest:seed makes one business per shop with 1, 2, 3 tills, adopted ids and a sync key each, and adds to tills.json', function () {
    $this->artisan('loadtest:seed', ['--shops' => 4, '--max-tills' => 3])
        ->expectsOutputToContain('Added 4 shops with 7 tills')
        ->assertSuccessful();
    $this->artisan('loadtest:seed', ['--shops' => 1])->assertSuccessful();

    $shops = LoadTestTills::read();
    $companies = Company::query()->orderBy('name')->pluck('name')->all();

    expect($companies)->toBe(['Load test 0001', 'Load test 0002', 'Load test 0003', 'Load test 0004', 'Load test 0005'])
        ->and(array_map(fn (array $shop) => count($shop['tills']), $shops))->toBe([1, 2, 3, 1, 2])
        ->and(Branch::withoutCompanyScope()->count())->toBe(5)
        ->and(Register::withoutCompanyScope()->where('is_main_till', true)->count())->toBe(5)
        ->and(Register::withoutCompanyScope()->find($shops[2]['tills'][2]['id'])->code)->toBe('03')
        ->and(Branch::withoutCompanyScope()->find($shops[2]['branchId'])->max_registers)->toBe(3)
        ->and(SyncKey::withoutCompanyScope()->count())->toBe(5)
        ->and(IdMapping::withoutCompanyScope()->count())->toBe(5 * 2 + 9)
        ->and(IdMapping::withoutCompanyScope()->whereColumn('till_id', '!=', 'portal_id')->count())->toBe(0)
        ->and(IdMapping::withoutCompanyScope()->where('kind', IdKind::Register)->where('till_id', $shops[1]['tills'][1]['id'])->value('branch_id'))->toBe($shops[1]['branchId'])
        ->and(substr(sprintf('%o', fileperms(Storage::disk('local')->path(LoadTestTills::path()))), -3))->toBe('600');
});

test('a template batch is a valid push: fresh row ids, the shop\'s own ids, seqs from the given one, times moved to now', function () {
    $template = PushTemplate::fromSample();
    $now = CarbonImmutable::parse('2026-12-07T10:00:00Z');
    [$company, $branch, $register] = [Ulid::new(), Ulid::new(), Ulid::new()];
    $one = $template->changes($company, $branch, $register, '02', 500, 7, $now);
    $two = $template->changes($company, $branch, $register, '02', 509, 8, $now);
    $sale = $one[0];

    expect($template->size())->toBe(9)
        ->and(array_column($one, 'seq'))->toBe(range(500, 508))
        ->and(array_intersect(array_column($one, 'entityId'), array_column($two, 'entityId')))->toBe([])
        ->and($sale['entity'])->toBe('Sale')
        ->and([$sale['companyId'], $sale['branchId'], $sale['registerId']])->toBe([$company, $branch, $register])
        ->and($sale['payload']['id'])->toBe($sale['entityId'])
        ->and($sale['key'])->toBe('Sale:'.$sale['entityId'].':1')
        ->and($sale['payload']['receiptNumber'])->toBe('LT-02-000007')
        ->and($sale['at'])->toBe('2026-12-07T10:00:00Z')
        ->and(array_unique(array_map(fn (array $c) => $c['payload']['saleId'] ?? $sale['entityId'], array_slice($one, 0, 6))))->toBe([$sale['entityId']])
        ->and($one[8]['payload']['reference'])->toBe('LT-02-000007')
        ->and($one[8]['payload']['dueDate'])->toBe('2026-12-10T00:18:48Z')
        ->and(json_encode($one))->not->toContain('01K5T0Q8C4000000000000C001')->not->toContain('01K5VB000000000SR001000482');

    $data = json_decode($template->body($company, $branch, $register, '02', 500, 7, $now));
    expect([...ContractSchema::errors($data, 'schemas/push-request.schema.json'), ...array_merge([], ...array_map(fn ($c) => ContractSchema::changeErrors($c), $data))])->toBe([]);
});

test('the portal stores a template batch from each seeded till like a real sale, and the next batch is not taken for a retry', function () {
    $this->artisan('loadtest:seed', ['--shops' => 2, '--max-tills' => 2])->assertSuccessful();
    $shop = LoadTestTills::read()[1];
    $template = PushTemplate::fromSample();

    $first = loadTestPush($shop, 0, $template->body($shop['companyId'], $shop['branchId'], $shop['tills'][0]['id'], '01', 1000, 1))->assertOk();
    $second = loadTestPush($shop, 1, $template->body($shop['companyId'], $shop['branchId'], $shop['tills'][1]['id'], '02', 1009, 1))->assertOk();

    expect($first->json('accepted'))->toBe(9)
        ->and($first->json('acknowledgedSeq'))->toBe(1008)
        ->and($second->json('accepted'))->toBe(9)
        ->and($second->json('acknowledgedSeq'))->toBe(1017)
        ->and(DB::table('sales')->where('company_id', $shop['companyId'])->orderBy('receipt_number')->pluck('register_id', 'receipt_number')->all())
        ->toBe(['LT-01-000001' => $shop['tills'][0]['id'], 'LT-02-000001' => $shop['tills'][1]['id']])
        ->and(DB::table('sale_lines')->count())->toBe(4)
        ->and(DB::table('sync_applied_changes')->where('branch_id', $shop['branchId'])->count())->toBe(18);
});

test('the run summary gives reply-time percentiles, errors and the rate', function () {
    $results = array_map(fn (int $i) => [
        'till' => 'T', 'started' => 1000.0 + $i / 10, 'ms' => (float) $i, 'lagMs' => $i === 50 ? 1500.0 : 0.0,
        'status' => $i <= 98 ? 200 : 500, 'accepted' => $i <= 98 ? 9 : 0, 'error' => $i <= 98 ? '' : 'HTTP 500',
    ], range(1, 100));

    expect(LoadTestRunner::summary($results))->toBe([
        'pushes' => 100, 'errors' => 2, 'perSecond' => 10.1, 'p50' => 50.0, 'p95' => 95.0, 'p99' => 99.0, 'max' => 100.0, 'maxLagMs' => 1500.0,
    ])->and(LoadTestRunner::summary([])['pushes'])->toBe(0);
});

test('loadtest:report saves a snapshot and shows the change since the last one', function () {
    $this->artisan('loadtest:seed', ['--shops' => 2])->assertSuccessful();
    $this->artisan('loadtest:report')->expectsOutputToContain('Load-test shops: 2.')->assertSuccessful();
    $this->artisan('loadtest:seed', ['--shops' => 1])->assertSuccessful();

    $this->travel(1)->seconds();
    $this->artisan('loadtest:report')->expectsOutputToContain('Load-test shops: 3. Change since')->assertSuccessful();

    expect(collect(Storage::disk('local')->files('loadtest'))->filter(fn ($file) => str_contains($file, 'snapshot-'))->count())->toBe(2);
});
