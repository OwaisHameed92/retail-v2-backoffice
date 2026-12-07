<?php

namespace App\Console\Commands;

use App\Domain\LoadTest\LoadTestGuard;
use App\Domain\LoadTest\LoadTestTills;
use App\Domain\LoadTest\SeedLoadTestShops;
use Illuminate\Console\Command;

/**
 * Module 7.6 step 1: makes the load test's synthetic shops (see SeedLoadTestShops). Test servers only.
 */
class LoadTestSeedCommand extends Command
{
    protected $signature = 'loadtest:seed
        {--shops=100 : Shops to add (each its own business)}
        {--max-tills=3 : Tills per shop cycle 1, 2, … up to this}';

    protected $description = 'Load test (test servers only): add synthetic businesses, shops, tills and sync keys';

    public function handle(SeedLoadTestShops $seed): int
    {
        if ($refusal = LoadTestGuard::refusal()) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $shops = max(1, (int) $this->option('shops'));
        $bar = $this->output->createProgressBar($shops);
        $made = $seed->handle($shops, max(1, (int) $this->option('max-tills')), fn () => $bar->advance());
        $bar->finish();
        $this->newLine();

        $all = LoadTestTills::read();
        $this->info(sprintf(
            'Added %d shops with %d tills. In all: %d shops, %d tills (storage/app/private/%s).',
            count($made), array_sum(array_map(fn (array $shop) => count($shop['tills']), $made)),
            count($all), array_sum(array_map(fn (array $shop) => count($shop['tills']), $all)), LoadTestTills::path(),
        ));

        return self::SUCCESS;
    }
}
