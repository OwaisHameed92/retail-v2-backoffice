<?php

namespace App\Domain\Sync\Support;

use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\Salon\Support\SalonShops;

/**
 * The shop types one pull is for (W2 salon, D1 dry cleaner): which shop-type rows, settings and rights the pulling shop
 * may receive. A shop that is not of a type gets none of that type's rows (SalonPull, DryCleanerPull).
 * every() = no shop-type filtering, for callers that are not a till's pull.
 */
final readonly class ShopVerticals
{
    public function __construct(public bool $salon = true, public bool $dryCleaner = true) {}

    public static function for(string $companyId, string $branchId): self
    {
        return new self(
            salon: SalonShops::isSalonBranch($companyId, $branchId),
            dryCleaner: DryCleanerShops::isDryCleanerBranch($companyId, $branchId),
        );
    }

    public static function every(): self
    {
        return new self;
    }
}
