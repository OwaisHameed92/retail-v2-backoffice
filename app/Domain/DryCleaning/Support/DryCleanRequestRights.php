<?php

namespace App\Domain\DryCleaning\Support;

use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Enums\Ability;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\TillData\Enums\DryCleanPortalAction;

/**
 * Who on the portal may send (or cancel) a request to a dry cleaner's till (D5a). The portal checks its own copy of the
 * rights and sends `requestedByUserId` null (REQUESTS.md §1), so this is the only check before the till's own rules:
 *
 * - `drycleaning.manage` (owner, manager);
 * - a one-shop manager only for their own shop;
 * - disposing of uncollected goods (`uncollectedDispose`) only the owner.
 */
final class DryCleanRequestRights
{
    public static function may(CurrentCompany $tenancy, string $branchId, ?DryCleanPortalAction $action): bool
    {
        if (! $tenancy->can(Ability::DryCleaningManage)) {
            return false;
        }

        $restricted = $tenancy->restrictedBranchId();

        if ($restricted !== null && $restricted !== $branchId) {
            return false;
        }

        return ! in_array($action, DryCleanRequestActions::OWNER_ONLY, true) || $tenancy->role() === CompanyRole::Owner;
    }
}
