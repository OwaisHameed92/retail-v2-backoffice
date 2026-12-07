<?php

namespace App\Domain\LoadTest;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 7.6: what the database looks like during a load test, taken before and after a run (`loadtest:report`).
 * Row-lock waits and their times come from MySQL's counters (since the server started, so compare two snapshots);
 * the queue is the database `jobs` table; sizes are information_schema estimates, indexes included.
 */
final class LoadTestSnapshot
{
    /** The tables a push writes to, and the ones step 0 found largest. */
    public const TABLES = ['sync_applied_changes', 'sales', 'sale_lines', 'sale_payments', 'sale_vats', 'stock_movements', 'customer_orders', 'jobs', 'failed_jobs'];

    /**
     * @return array{takenAt: string, shops: int, locks: array<string, int>, queue: array{waiting: int, oldestSeconds: int, failed: int}, tables: array<string, array{rows: int, mb: float}>}
     */
    public static function take(): array
    {
        return [
            'takenAt' => now()->toIso8601String(),
            'shops' => DB::table('companies')->where('name', 'like', config('loadtest.name_prefix').' %')->count(),
            'locks' => self::locks(),
            'queue' => self::queue(),
            'tables' => self::tables(),
        ];
    }

    /**
     * @return array<string, int> Innodb_row_lock_* counters (MySQL only; empty elsewhere)
     */
    private static function locks(): array
    {
        if (DB::getDriverName() !== 'mysql') {
            return [];
        }

        $locks = [];

        foreach (DB::select("SHOW GLOBAL STATUS LIKE 'Innodb_row_lock%'") as $row) {
            $locks[(string) $row->Variable_name] = (int) $row->Value;
        }

        return $locks;
    }

    /**
     * @return array{waiting: int, oldestSeconds: int, failed: int}
     */
    private static function queue(): array
    {
        $oldest = Schema::hasTable('jobs') ? DB::table('jobs')->min('available_at') : null;

        return [
            'waiting' => Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0,
            'oldestSeconds' => $oldest === null ? 0 : max(0, time() - (int) $oldest),
            'failed' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
        ];
    }

    /**
     * @return array<string, array{rows: int, mb: float}>
     */
    private static function tables(): array
    {
        $tables = [];

        if (DB::getDriverName() === 'mysql') {
            $rows = DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())
                ->whereIn('TABLE_NAME', self::TABLES)
                ->get(['TABLE_NAME as name', 'TABLE_ROWS as rows', DB::raw('DATA_LENGTH + INDEX_LENGTH as bytes')]);

            foreach ($rows as $row) {
                $tables[(string) $row->name] = ['rows' => (int) $row->rows, 'mb' => round((int) $row->bytes / 1048576, 1)];
            }
        } else {
            foreach (self::TABLES as $table) {
                if (Schema::hasTable($table)) {
                    $tables[$table] = ['rows' => DB::table($table)->count(), 'mb' => 0.0];
                }
            }
        }

        ksort($tables);

        return $tables;
    }
}
