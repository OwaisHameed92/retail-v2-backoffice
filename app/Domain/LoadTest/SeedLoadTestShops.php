<?php

namespace App\Domain\LoadTest;

use App\Domain\Sync\Actions\IssueSyncKey;
use App\Domain\Sync\Enums\IdKind;
use App\Domain\Sync\Enums\IdMapAction;
use App\Domain\Sync\Enums\SyncKeySource;
use App\Domain\Sync\Models\IdMapping;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Register;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Module 7.6: makes the load test's synthetic shops. Each one is its own business with one shop, 1 to `$maxTills`
 * tills (the first is the main till) and a sync key, the way a real shop is after its licence is redeemed. Its tills
 * use the portal's own ids (id_map "adopted" to themselves), so a pushed batch needs no id translation table.
 *
 * Writes storage/app/private/loadtest/tills.json (the sync keys, in plain text: a test server only). Running it again adds
 * more shops to the file; it never touches a business it did not make.
 */
final class SeedLoadTestShops
{
    public function __construct(private readonly IssueSyncKey $issueKey) {}

    /**
     * @return list<array{companyId: string, branchId: string, key: string, tills: list<array{id: string, code: string}>}> the shops made
     */
    public function handle(int $shops, int $maxTills, ?callable $progress = null): array
    {
        if ($refusal = LoadTestGuard::refusal()) {
            throw new RuntimeException($refusal);
        }

        $file = LoadTestTills::read();
        $first = count($file) + 1;
        $made = [];

        for ($n = $first; $n < $first + $shops; $n++) {
            $made[] = DB::transaction(fn () => $this->shop($n, 1 + ($n - 1) % max(1, $maxTills)));

            if ($progress !== null) {
                $progress($n - $first + 1);
            }
        }

        LoadTestTills::write([...$file, ...$made]);

        return $made;
    }

    /**
     * @return array{companyId: string, branchId: string, key: string, tills: list<array{id: string, code: string}>}
     */
    private function shop(int $n, int $tills): array
    {
        $name = sprintf('%s %04d', config('loadtest.name_prefix'), $n);
        $company = Company::query()->create(['name' => $name, 'legal_name' => $name.' Ltd', 'status' => CompanyStatus::Active]);

        $branch = new Branch(['company_id' => $company->id, 'code' => 'LT', 'name' => $name.' shop', 'is_active' => true]);
        $branch->max_registers = $tills;
        $branch->save();

        $made = [];

        for ($i = 1; $i <= $tills; $i++) {
            $made[] = Register::query()->create([
                'company_id' => $company->id, 'branch_id' => $branch->id, 'code' => Register::codeFor($i),
                'name' => 'Till '.$i, 'is_main_till' => $i === 1, 'is_active' => true,
            ]);
        }

        $map = [[IdKind::Company, $company->id], [IdKind::Branch, $branch->id]];

        foreach ($made as $register) {
            $map[] = [IdKind::Register, $register->id];
        }

        foreach ($map as [$kind, $id]) {
            IdMapping::withoutCompanyScope()->create([
                'kind' => $kind, 'till_id' => $id, 'portal_id' => $id, 'company_id' => $company->id,
                'branch_id' => $branch->id, 'action' => IdMapAction::Adopted,
            ]);
        }

        return [
            'companyId' => $company->id,
            'branchId' => $branch->id,
            'key' => $this->issueKey->handle($branch, SyncKeySource::Admin),
            'tills' => array_map(fn (Register $register) => ['id' => $register->id, 'code' => $register->code], $made),
        ];
    }
}
