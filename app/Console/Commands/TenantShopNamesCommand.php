<?php

namespace App\Console\Commands;

use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Shared\Support\Ulid;
use App\Domain\ShopSettings\Support\ShopIdentity;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Console\Command;

/**
 * Each shop's own name, address and phone on its till (ShopIdentity) for a business that had two or more shops before
 * new shops got them by themselves: fills each shop's missing rows from its details on the Shops page, never
 * replacing a row a till already set. Dry run unless --yes.
 */
class TenantShopNamesCommand extends Command
{
    protected $signature = 'tenant:shop-names
        {company : Business id}
        {--yes : Send the names to the tills (without it, only lists them)}';

    protected $description = "Give each shop's till its own shop name, address and phone (dry run unless --yes)";

    public function handle(ShopIdentity $identity, RecordAudit $audit): int
    {
        $key = trim((string) $this->argument('company'));
        $company = Ulid::isValid($key) ? Company::query()->find($key) : null;

        if ($company === null) {
            $this->error("No business has the id \"{$key}\".");

            return self::FAILURE;
        }

        $dry = ! $this->option('yes');
        $changes = $identity->sync($company, dryRun: $dry);

        $this->line("<info>{$company->name}</info> ({$company->id})");

        if ($changes === []) {
            $this->line('Nothing to do: every shop already has its own name and address (or the business has one shop).');

            return self::SUCCESS;
        }

        $this->table(['Shop', 'Setting', 'Now', 'Becomes'], array_map(
            fn (array $c): array => [$c['shop'], $c['key'], $c['before'] ?? '(business-wide value)', $c['after']], $changes,
        ));

        if ($dry) {
            $this->line('Dry run: nothing sent. Add --yes to send.');

            return self::SUCCESS;
        }

        $audit->handle('till_settings.shop_names_set', $company, null, ['changes' => $changes], companyId: (string) $company->id);
        $this->info('Done: each till gets its own shop name at its next sync.');

        return self::SUCCESS;
    }
}
