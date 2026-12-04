<?php

namespace App\Domain\DryCleaning\Support;

use RuntimeException;

/**
 * The EPOS dry cleaner pack the portal reads its lists from at run time (D3): the settings (`samples/settings.json`, read
 * directly, never copied: EPOS 2026-12-02 "this file may change every release"), the UK starter price list and the
 * rights. VERSION names the pack folder; a new pack is a new folder and a new VERSION.
 */
final class DryCleanerPack
{
    public const VERSION = '2026-12-02';

    public const PATH = 'docs/contracts/drycleaner-2026-12-02/docs/web-portal-api/drycleaner';

    /** @var array<string, array<mixed>> */
    private static array $cache = [];

    /**
     * A file of the pack's `drycleaner/` folder, decoded.
     *
     * @return array<mixed>
     */
    public static function json(string $file): array
    {
        if (isset(self::$cache[$file])) {
            return self::$cache[$file];
        }

        $path = base_path(self::PATH.'/'.$file);
        $json = is_file($path) ? file_get_contents($path) : false;

        if ($json === false) {
            throw new RuntimeException("The dry cleaner pack has no {$file}.");
        }

        return self::$cache[$file] = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }
}
