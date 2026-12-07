<?php

namespace App\Domain\LoadTest;

use Illuminate\Support\Facades\Storage;

/**
 * Module 7.6: storage/app/private/loadtest/tills.json, the seeded shops with their tills and sync keys (plain text, so the
 * file is readable by its owner only). `loadtest:seed` writes it; `loadtest:run` reads it.
 */
final class LoadTestTills
{
    public static function path(): string
    {
        return config('loadtest.directory').'/tills.json';
    }

    /**
     * @return list<array{companyId: string, branchId: string, key: string, tills: list<array{id: string, code: string}>}>
     */
    public static function read(): array
    {
        $disk = Storage::disk('local');

        if (! $disk->exists(self::path())) {
            return [];
        }

        /** @var list<array{companyId: string, branchId: string, key: string, tills: list<array{id: string, code: string}>}> */
        return json_decode((string) $disk->get(self::path()), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<array{companyId: string, branchId: string, key: string, tills: list<array{id: string, code: string}>}>  $shops
     */
    public static function write(array $shops): void
    {
        $disk = Storage::disk('local');
        $disk->put(self::path(), json_encode($shops, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @chmod($disk->path(self::path()), 0600);
    }
}
