<?php

namespace App\Domain\DryCleaning\Support;

use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Enums\Ability;

/**
 * Who may reach the Dry cleaning pages (D2, D3): only a business with a dry cleaner shop (else 404); a one-shop user only
 * when their shop is one (else 404). Changing a company-wide list (price list, upcharges, accounts, compensation table)
 * also needs `drycleaning.manage` and is never a one-shop user's (CompanyWideWriteRequest answers 403).
 */
final class DryCleaningAccess
{
    public static function ensure(CurrentCompany $tenancy): void
    {
        $company = $tenancy->require();
        $restricted = $tenancy->restrictedBranchId();

        abort_unless(DryCleanerShops::anyDryCleaner($company->id), 404);
        abort_if($restricted !== null && ! DryCleanerShops::isDryCleanerBranch($company->id, $restricted), 404);
    }

    /** May change the company-wide dry cleaning lists (the screens show their edit buttons). */
    public static function canEditLists(CurrentCompany $tenancy): bool
    {
        return $tenancy->can(Ability::DryCleaningManage) && $tenancy->restrictedBranchId() === null;
    }
}
