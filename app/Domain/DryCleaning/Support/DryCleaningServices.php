<?php

namespace App\Domain\DryCleaning\Support;

/**
 * The dry cleaning services (DryCleanService, PORTAL-ADMIN §3.1): the till's category name for each (one category per
 * service inside the "Dry cleaning" department) and the name an upcharge's `services` list stores it under
 * (`DryClean,Laundry`, PascalCase, §3.2).
 */
final class DryCleaningServices
{
    /** @var array<string, array{category: string, stored: string}> service (as on an item) => its names */
    public const ALL = [
        'dryClean' => ['category' => 'Dry clean', 'stored' => 'DryClean'],
        'laundry' => ['category' => 'Laundry', 'stored' => 'Laundry'],
        'pressOnly' => ['category' => 'Press only', 'stored' => 'PressOnly'],
        'wetClean' => ['category' => 'Wet clean', 'stored' => 'WetClean'],
        'household' => ['category' => 'Household', 'stored' => 'Household'],
        'bridal' => ['category' => 'Bridal', 'stored' => 'Bridal'],
        'alteration' => ['category' => 'Alterations', 'stored' => 'Alteration'],
        'repair' => ['category' => 'Repairs', 'stored' => 'Repair'],
        'shoeRepair' => ['category' => 'Shoe repair', 'stored' => 'ShoeRepair'],
        'other' => ['category' => 'Other', 'stored' => 'Other'],
    ];

    /** @return list<string> the names an upcharge's `services` may hold */
    public static function stored(): array
    {
        return array_column(self::ALL, 'stored');
    }

    /**
     * An upcharge's services, cleaned: known names only, in the till's order, no repeats; empty = every service.
     *
     * @param  list<string>|string|null  $services
     */
    public static function storedList(array|string|null $services): string
    {
        $asked = is_array($services) ? $services : explode(',', (string) $services);
        $asked = array_map(fn ($s) => trim((string) $s), $asked);

        return implode(',', array_values(array_filter(self::stored(), fn (string $s) => in_array($s, $asked, true))));
    }
}
