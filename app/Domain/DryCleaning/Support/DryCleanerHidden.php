<?php

namespace App\Domain\DryCleaning\Support;

/**
 * What a Dry Cleaner keeps out of sight (D3, PORTAL-ADMIN §2, the pack's `samples/hidden-in-a-dry-cleaner.json`, read
 * directly): the till's settings, rights and product options a dry cleaner has no use for. Hidden is never switched
 * off: a hidden setting keeps its value and a role keeps a hidden right it already holds (SaveRolePermissions).
 *
 * A shop's own screen (its till settings) hides them when that shop is a dry cleaner; the company-wide screens (product
 * form, role editor, menu) only when every shop of the business is one (DryCleanerShops::allDryCleaners).
 */
final class DryCleanerHidden
{
    /** The age rules a dry cleaner does not offer (PORTAL-ADMIN §2 "Age rule choices"). */
    public const AGE_RULES = ['tobaccoGenerational', 'nicotine', 'lottery18', 'energyDrink16', 'paracetamol16', 'fireworks18'];

    /** @return list<string> */
    public static function settingKeys(): array
    {
        return array_values(array_map('strval', self::pack()['settingKeys'] ?? []));
    }

    /** @return list<string> */
    public static function rightKeys(): array
    {
        return array_values(array_map('strval', self::pack()['rightKeys'] ?? []));
    }

    /**
     * @return array<string, mixed>
     */
    private static function pack(): array
    {
        return DryCleanerPack::json('samples/hidden-in-a-dry-cleaner.json');
    }
}
