<?php

namespace App\Console\Commands;

use App\Domain\Catalogue\Support\ShopGroups;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Shared\Support\Ulid;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Departments and categories per shop (ShopGroups) for a business that already limited products to some shops: each
 * till drops the departments and categories it has no product of, and gets back those it has again. Changes from now
 * on keep the tills in step by themselves; this is for what was there before. Dry run unless --yes.
 */
class TenantRefreshShopGroupsCommand extends Command
{
    protected $signature = 'tenant:refresh-shop-groups
        {company : Business id}
        {--yes : Send the changes to the tills (without it, only counts them)}';

    protected $description = "Send each shop's till only the departments and categories it has products in (dry run unless --yes)";

    public function handle(RecordAudit $audit): int
    {
        $key = trim((string) $this->argument('company'));
        $company = Ulid::isValid($key) ? Company::query()->find($key) : null;

        if ($company === null) {
            $this->error("No business has the id \"{$key}\".");

            return self::FAILURE;
        }

        $groups = [
            'Department' => DB::table('departments')->where('company_id', $company->id)->pluck('id')->map(fn ($id) => (string) $id)->all(),
            'Category' => DB::table('categories')->where('company_id', $company->id)->pluck('id')->map(fn ($id) => (string) $id)->all(),
        ];
        $dry = ! $this->option('yes');
        $tally = ShopGroups::refresh((string) $company->id, $groups, dryRun: $dry);

        $this->line("<info>{$company->name}</info> ({$company->id}): ".count($groups['Department']).' departments, '.count($groups['Category']).' categories.');
        $this->table(['', 'Leave a till', 'Back to a till'], [
            ['Departments', number_format($tally['Department']['leave']), number_format($tally['Department']['back'])],
            ['Categories', number_format($tally['Category']['leave']), number_format($tally['Category']['back'])],
        ]);

        if ($dry) {
            $this->line('Dry run: nothing sent. Add --yes to send.');

            return self::SUCCESS;
        }

        $audit->handle('catalogue.shop_groups_refreshed', $company, null, $tally, companyId: (string) $company->id);
        $this->info('Done: the tills get the change at their next sync.');

        return self::SUCCESS;
    }
}
