<?php

namespace App\Console\Commands;

use App\Domain\LoadTest\LoadTestGuard;
use App\Domain\LoadTest\LoadTestRunner;
use App\Domain\LoadTest\LoadTestTills;
use App\Domain\LoadTest\PushTemplate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Module 7.6 step 1: the load generator (see LoadTestRunner). Every seeded till pushes a sale every --every seconds
 * for --minutes; prints reply-time percentiles and errors, and writes each push to a CSV. Test servers only.
 */
class LoadTestRunCommand extends Command
{
    protected $signature = 'loadtest:run
        {--url= : The portal to push to (default: this install\'s APP_URL)}
        {--minutes=10 : How long to push for}
        {--every=30 : Seconds between one till\'s pushes}
        {--shops=0 : Use only the first N seeded shops (0: all)}
        {--concurrency=200 : Most pushes open at once}';

    protected $description = 'Load test (test servers only): push sales from every seeded till and time the replies';

    public function handle(): int
    {
        $url = (string) ($this->option('url') ?: config('app.url'));

        if ($refusal = LoadTestGuard::refusal($url)) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $shops = LoadTestTills::read();
        $limit = (int) $this->option('shops');
        $shops = $limit > 0 ? array_slice($shops, 0, $limit) : $shops;

        if ($shops === []) {
            $this->error('No seeded shops: run loadtest:seed first.');

            return self::FAILURE;
        }

        $tills = array_sum(array_map(fn (array $shop) => count($shop['tills']), $shops));
        $every = max(1, (int) $this->option('every'));
        $seconds = max(1, (int) round((float) $this->option('minutes') * 60));
        $this->info(sprintf('Pushing to %s from %d shops, %d tills: a sale every %d s per till (about %.1f pushes a second) for %d s.', $url, count($shops), $tills, $every, $tills / $every, $seconds));

        $runner = new LoadTestRunner($url, $shops, PushTemplate::fromSample(), $every, max(1, (int) $this->option('concurrency')));
        $last = 0;
        $results = $runner->run($seconds, function (array $results, int $open) use (&$last) {
            if (time() - $last >= 10) {
                $last = time();
                $summary = LoadTestRunner::summary($results);
                $this->line(sprintf('  %s  pushes %d  errors %d  p95 %.0f ms  open %d', now()->format('H:i:s'), $summary['pushes'], $summary['errors'], $summary['p95'], $open));
            }
        });

        $summary = LoadTestRunner::summary($results);
        $this->newLine();
        $this->table(['Pushes', 'Errors', 'Per second', 'p50 ms', 'p95 ms', 'p99 ms', 'Max ms', 'Max lag ms'], [array_values($summary)]);
        $this->errorsTable($results);

        $csv = sprintf('%s/run-%s.csv', config('loadtest.directory'), now()->format('Ymd-His'));
        Storage::disk('local')->put($csv, $this->csv($results));
        $this->info('Each push: storage/app/private/'.$csv);

        if ($summary['maxLagMs'] > 1000) {
            $this->warn('The generator ran over a second late: it could not keep up. Raise --concurrency or run it on a bigger machine.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<array{till: string, started: float, ms: float, lagMs: float, status: int, accepted: int, error: string}>  $results
     */
    private function errorsTable(array $results): void
    {
        $errors = array_count_values(array_filter(array_column($results, 'error')));

        if ($errors !== []) {
            arsort($errors);
            $this->table(['Error', 'Pushes'], array_map(fn (string $error, int $count) => [$error, $count], array_keys($errors), $errors));
        }
    }

    /**
     * @param  list<array{till: string, started: float, ms: float, lagMs: float, status: int, accepted: int, error: string}>  $results
     */
    private function csv(array $results): string
    {
        $lines = ['started_at,till,ms,lag_ms,status,accepted,error'];

        foreach ($results as $result) {
            $lines[] = implode(',', [
                gmdate('Y-m-d\TH:i:s', (int) $result['started']).sprintf('.%03dZ', (int) (fmod($result['started'], 1) * 1000)),
                $result['till'], $result['ms'], $result['lagMs'], $result['status'], $result['accepted'],
                '"'.str_replace('"', '""', $result['error']).'"',
            ]);
        }

        return implode("\n", $lines)."\n";
    }
}
