<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Support\DryCleanerPack;
use App\Domain\DryCleaning\Support\DryCleanerSettings;
use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\TillData\Models\TillSetting;

/**
 * The Dry cleaning settings screen (D3, PORTAL-ADMIN §3.3): one dry cleaner shop's settings at a time, grouped as the
 * till groups them, each with the pack's title, help, type and limits, the shop's value (else the default) and
 * whether the shop has set it. The pack version is shown: the list may change with each EPOS release.
 */
final class SettingsPage
{
    /**
     * @return array<string, mixed>
     */
    public static function for(DryCleaningFilters $filters): array
    {
        $shop = $filters->shop ?? array_key_first($filters->shops);
        $defs = DryCleanerSettings::definitions();
        $stored = $shop === null ? collect() : TillSetting::query()->where('scope', 'branch')->where('scope_id', $shop)
            ->where(fn ($q) => $q->where('setting_key', 'like', DryCleanerShops::PREFIX.'%')->orWhere('setting_key', DryCleanerShops::FLAG))
            ->pluck('value', 'setting_key');
        $groups = [];

        foreach (DryCleanerSettings::GROUPS as $title => $keys) {
            $settings = [];

            foreach ($keys as $key) {
                if (isset($defs[$key])) {
                    $settings[] = [...$defs[$key], 'value' => $stored[$key] ?? $defs[$key]['default'], 'isSet' => isset($stored[$key])];
                }
            }

            $groups[] = ['title' => $title, 'settings' => $settings];
        }

        return [
            'shop' => $shop,
            'shopName' => $shop !== null ? ($filters->shops[$shop] ?? null) : null,
            'groups' => $groups,
            'switchedOn' => ($stored[DryCleanerShops::FLAG] ?? null) === 'true',
            'packVersion' => DryCleanerPack::VERSION,
            'days' => DryCleanerSettings::DAYS,
        ];
    }
}
