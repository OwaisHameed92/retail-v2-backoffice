<?php

namespace App\Console\Commands;

use App\Domain\LoadTest\LoadTestGuard;
use App\Domain\LoadTest\LoadTestSnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Module 7.6 step 1: the database side of a load test (see LoadTestSnapshot): row-lock waits, the queue and table
 * sizes. Run it before and after `loadtest:run`; it saves each snapshot and shows the change since the last one.
 */
class LoadTestReportCommand extends Command
{
    protected $signature = 'loadtest:report';

    protected $description = 'Load test (test servers only): row-lock waits, queue backlog and table sizes, against the last snapshot';

    public function handle(): int
    {
        if ($refusal = LoadTestGuard::refusal()) {
            $this->error($refusal);

            return self::FAILURE;
        }

        $disk = Storage::disk('local');
        $dir = config('loadtest.directory');
        $previous = collect($disk->files($dir))->filter(fn (string $file) => str_starts_with(basename($file), 'snapshot-'))->sort()->last();
        $before = $previous === null ? null : json_decode((string) $disk->get($previous), true);
        $now = LoadTestSnapshot::take();
        $disk->put(sprintf('%s/snapshot-%s.json', $dir, now()->format('Ymd-His')), json_encode($now, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        $this->info(sprintf('Load-test shops: %d.%s', $now['shops'], $before === null ? '' : ' Change since '.$before['takenAt'].' in brackets.'));
        if ($now['locks'] !== []) {
            $this->table(['Row locks', 'Value'], array_map(
                fn (string $name, int $value) => [$name, $value.self::change($value, $before['locks'][$name] ?? null)],
                array_keys($now['locks']), $now['locks'],
            ));
        }

        $this->line(sprintf('Lock waits over the period: %s.', self::waits($now['locks'], $before['locks'] ?? null)));
        $this->table(['Queue', 'Value'], [
            ['Jobs waiting', $now['queue']['waiting']],
            ['Oldest waiting (s)', $now['queue']['oldestSeconds']],
            ['Failed jobs', $now['queue']['failed'].self::change($now['queue']['failed'], $before['queue']['failed'] ?? null)],
        ]);
        $this->table(['Table', 'Rows (estimate)', 'MB'], array_map(fn (string $table, array $size) => [
            $table,
            $size['rows'].self::change($size['rows'], $before['tables'][$table]['rows'] ?? null),
            $size['mb'].self::change($size['mb'], $before['tables'][$table]['mb'] ?? null),
        ], array_keys($now['tables']), $now['tables']));

        return self::SUCCESS;
    }

    private static function change(int|float $now, int|float|null $before): string
    {
        return $before === null ? '' : sprintf(' (%+g)', round($now - $before, 1));
    }

    /**
     * Waits and their average between the two snapshots (MySQL's own average is since the server started).
     *
     * @param  array<string, int>  $now
     * @param  array<string, int>|null  $before
     */
    private static function waits(array $now, ?array $before): string
    {
        if ($now === []) {
            return 'not measured (MySQL only)';
        }

        $waits = ($now['Innodb_row_lock_waits'] ?? 0) - ($before['Innodb_row_lock_waits'] ?? 0);
        $ms = ($now['Innodb_row_lock_time'] ?? 0) - ($before['Innodb_row_lock_time'] ?? 0);

        return sprintf('%d, %s ms on average; the longest since MySQL started: %d ms', $waits, $waits > 0 ? round($ms / $waits) : 0, $now['Innodb_row_lock_time_max'] ?? 0);
    }
}
