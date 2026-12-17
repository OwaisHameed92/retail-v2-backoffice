<?php

namespace App\Console\Commands;

use App\Domain\Shared\Support\Ulid;
use App\Domain\Tenancy\Actions\RemoveDuplicateSettings;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Console\Command;

/**
 * Removes the old, unused copy of a business's till settings (RemoveDuplicateSettings). Without --yes it only lists
 * every setting that shows twice and what would happen to each row. With --yes it asks for the business's exact name.
 */
class TenantRemoveDuplicateSettingsCommand extends Command
{
    protected $signature = 'tenant:remove-duplicate-settings
        {company : Business id}
        {--yes : Remove (without it, only shows what would go)}';

    protected $description = "Remove the old, unused copy of a business's till settings after its tills were set up again (dry run unless --yes)";

    public function handle(RemoveDuplicateSettings $remove): int
    {
        $key = trim((string) $this->argument('company'));
        $company = Ulid::isValid($key) ? Company::query()->find($key) : null;

        if ($company === null) {
            $this->error("No business has the id \"{$key}\".");

            return self::FAILURE;
        }

        $plan = $remove->plan($company);
        $this->line("<info>{$company->name}</info> ({$company->id})");

        if ($plan['rows'] === []) {
            $this->line('No setting shows twice. Nothing to do.');

            return self::SUCCESS;
        }

        $this->table(['Table', 'Setting', 'Created', 'Action'], array_map(fn (array $r) => [$r['table'], $r['key'], $r['created_at'], $r['action']], $plan['rows']));
        $this->line('To remove:');
        $this->table(['Table', 'Rows'], collect($plan['remove'])->map(fn (int $n, string $t) => [$t, $n])->values()->all());

        if ($plan['remove'] === []) {
            $this->line('Every old copy is in use. Nothing to remove.');

            return self::SUCCESS;
        }

        if (! $this->option('yes')) {
            $this->line('Dry run: nothing removed. Add --yes to remove.');

            return self::SUCCESS;
        }

        if (trim((string) $this->ask("The tills drop these at their next sync. Type the business's exact name to go on")) !== $company->name) {
            $this->line('Name does not match. Nothing removed.');

            return self::FAILURE;
        }

        $removed = $remove->handle($company);
        $this->info("{$company->name}: ".array_sum($removed).' old setting rows removed. They stay in the database (deleted), so one can be brought back.');

        return self::SUCCESS;
    }
}
