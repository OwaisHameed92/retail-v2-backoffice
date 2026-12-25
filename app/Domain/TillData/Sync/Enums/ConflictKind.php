<?php

namespace App\Domain\TillData\Sync\Enums;

/**
 * Why a sync_conflicts row was recorded.
 */
enum ConflictKind: string
{
    /** A till pushed a hub-owned row the portal edited after the till's change. The portal row was kept. */
    case HubEditNewer = 'hubEditNewer';

    /**
     * A till pushed a hub-owned row with a `baseVersion` below the portal's current version for it (the portal
     * changed the row meanwhile, §19.3). The portal row was kept.
     */
    case HubVersionNewer = 'hubVersionNewer';

    /**
     * A till pushed a hub-owned row another shop changed after this till's change (by time, or an edit not yet sent
     * to this till when it carries `baseVersion`, §19.3). The stored row was kept.
     */
    case BranchEditNewer = 'branchEditNewer';

    /** A till changed columns of a historic row (completed sale, journal, audit…). Only allowed columns applied. */
    case ImmutableChange = 'immutableChange';

    /** A till soft-deleted its Company, Branch or Register row. Portal-owned: not deleted. */
    case TenancyDelete = 'tenancyDelete';

    /**
     * Products per shop: a till changed a product, department or category its shop does not sell (ShopEdits). Not
     * applied, so the other shops keep it; the till gets a `D` for it again.
     */
    case NotThisShop = 'notThisShop';

    /**
     * Products per shop: a till archived or deleted a department or category other shops still sell products in
     * (ShopEdits::usedByOtherShops). Not applied, so it stays for them; only that till has it archived.
     */
    case UsedByOtherShops = 'usedByOtherShops';

    public function label(): string
    {
        return match ($this) {
            self::HubEditNewer => 'Edited on the portal since',
            self::HubVersionNewer => 'Newer portal version',
            self::BranchEditNewer => 'Another shop edited it since',
            self::ImmutableChange => 'Change to a historic record',
            self::TenancyDelete => 'Shop, till or business deleted',
            self::NotThisShop => 'Not sold in this shop',
            self::UsedByOtherShops => 'Other shops still use it',
        };
    }

    /** A hub-owned row the stored version was kept for (the shop's change can still be taken). */
    public function isHubRow(): bool
    {
        return in_array($this, [self::HubEditNewer, self::HubVersionNewer, self::BranchEditNewer], true);
    }
}
