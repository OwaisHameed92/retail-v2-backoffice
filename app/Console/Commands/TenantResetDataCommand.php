<?php

namespace App\Console\Commands;

use App\Domain\Shared\Support\Ulid;
use App\Domain\Tenancy\Actions\ResetCompanyData;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Console\Command;

/**
 * Clears one business's trading data and keeps the business (ResetCompanyData). Without --yes it only shows what
 * would be cleared and kept. With --yes it still asks for the business's exact name before anything goes.
 */
class TenantResetDataCommand extends Command
{
    protected $signature = 'tenant:reset-data
        {company : Business id}
        {--yes : Back up and clear (without it, only shows what would go)}';

    protected $description = "Clear one business's sales, products, stock and other data, keeping the business (dry run unless --yes)";

    public function handle(ResetCompanyData $reset): int
    {
        $key = trim((string) $this->argument('company'));
        $company = Ulid::isValid($key) ? Company::query()->find($key) : null;

        if ($company === null) {
            $this->error("No business has the id \"{$key}\".");

            return self::FAILURE;
        }

        $plan = $reset->plan($company);
        $this->line("<info>{$company->name}</info> ({$company->id})");
        $this->line('Cleared:');
        $this->table(['Table', 'Rows'], collect($plan['clear'])->map(fn (int $n, string $t) => [$t, number_format($n)])->values()->all());
        $this->line('Kept:');
        $this->table(['Table', 'Rows'], collect($plan['keep'])->map(fn (int $n, string $t) => [$t, number_format($n)])->values()->all());
        $this->line('To clear: '.number_format(array_sum($plan['clear'])).' rows in '.count($plan['clear']).' tables.');

        if (! $this->option('yes')) {
            $this->line('Dry run: nothing cleared. Add --yes to back up and clear.');

            return self::SUCCESS;
        }

        if (trim((string) $this->ask("This cannot be undone (a backup is kept). Type the business's exact name to go on")) !== $company->name) {
            $this->line('Name does not match. Nothing cleared.');

            return self::FAILURE;
        }

        $result = $reset->handle($company);
        $this->info("{$company->name} cleared: ".number_format(array_sum($result['removed'])).' rows.');
        $this->line('Backup: '.$result['backup'].' (local disk)');

        return self::SUCCESS;
    }
}
