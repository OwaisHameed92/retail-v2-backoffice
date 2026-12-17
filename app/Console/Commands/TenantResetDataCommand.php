<?php

namespace App\Console\Commands;

use App\Domain\Shared\Support\Ulid;
use App\Domain\Tenancy\Actions\ResetCompanyData;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Console\Command;

/**
 * Clears one business's trading data and keeps the business (ResetCompanyData); with --sales only its sales and day-end
 * records. Without --yes it only shows what would be cleared and kept. With --yes it still asks for the business's exact name before anything goes.
 */
class TenantResetDataCommand extends Command
{
    protected $signature = 'tenant:reset-data
        {company : Business id}
        {--sales : Only sales and day-end records (shifts, cash-ups, Z reports, daily totals); stock and the rest stay}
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

        $sales = (bool) $this->option('sales');
        $plan = $reset->plan($company, $sales);
        $this->line("<info>{$company->name}</info> ({$company->id})".($sales ? ' — sales and day-end records only' : ''));
        $this->line('Cleared:');
        $this->table(['Table', 'Rows'], collect($plan['clear'])->map(fn (int $n, string $t) => [$t, number_format($n)])->values()->all());

        if ($sales) {
            $this->line('Everything else stays (products, stock levels and movements, customers, settings…): '.number_format(array_sum($plan['keep'])).' rows.');
        } else {
            $this->line('Kept:');
            $this->table(['Table', 'Rows'], collect($plan['keep'])->map(fn (int $n, string $t) => [$t, number_format($n)])->values()->all());
        }

        $this->line('To clear: '.number_format(array_sum($plan['clear'])).' rows in '.count($plan['clear']).' tables.');

        if ($plan['linked'] !== []) {
            $this->warn('Other records point at these sales or shifts, so nothing can be cleared until they are looked at:');
            $this->table(['Table.column', 'Rows'], collect($plan['linked'])->map(fn (int $n, string $t) => [$t, number_format($n)])->values()->all());

            return self::FAILURE;
        }

        if (! $this->option('yes')) {
            $this->line('Dry run: nothing cleared. Add --yes to back up and clear.');

            return self::SUCCESS;
        }

        if (trim((string) $this->ask("This cannot be undone (a backup is kept). Type the business's exact name to go on")) !== $company->name) {
            $this->line('Name does not match. Nothing cleared.');

            return self::FAILURE;
        }

        $result = $reset->handle($company, $sales);
        $this->info("{$company->name} cleared: ".number_format(array_sum($result['removed'])).' rows.');
        $this->line('Backup: '.$result['backup'].' (local disk)');

        return self::SUCCESS;
    }
}
