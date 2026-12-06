<?php

namespace App\Domain\DryCleaning\Support;

use App\Domain\TillData\Registry\EntityDefinition;
use Illuminate\Database\Query\Builder;

/**
 * What a pull sends of the dry cleaning part (dry cleaner pack 2026-12-02, README §2, PORTAL-ADMIN §1 and §4; D1). Used by
 * PullFeed, PullVisibility and PullEnvelopes, next to SalonPull.
 *
 * To a shop that is not a dry cleaner (DryCleanerShops::isDryCleanerBranch): no DryClean* row at all (the tables are left
 * out of the feed), no `drycleaner.*` or `vertical.drycleaner` setting, no `drycleaner.*` right, and no `drycleaner.*`
 * entry inside a Role's permissions; its till refuses them and logs it. For a business with no dry cleaner this changes
 * nothing: those rows do not exist, so its pull is exactly as before.
 *
 * To a dry cleaner: the company-wide hub rows (item details, upcharges, compensation bands, customers' preferences,
 * account price lists, prices and accounts) like Product, and its own portal requests (DryCleanPortalRequest, D5a:
 * only the shop the request names). Branch-owned dry cleaning rows are never in any pull (they are
 * not in the feed: HubVersions).
 */
final class DryCleanerPull
{
    /** The table is left out of this shop's feed. */
    public static function skips(EntityDefinition $def, bool $dryCleaner): bool
    {
        return ! $dryCleaner && DryCleanerShops::isDryCleanEntity($def->entity);
    }

    /** A portal request (D5a) goes to the shop it names, and only there; one with no shop goes nowhere. */
    public static function requestsFor(Builder $query, string $branchId): Builder
    {
        return $query->where('branch_id', $branchId);
    }

    /** No `drycleaner.*` / `vertical.drycleaner` setting for a shop that is not a dry cleaner. */
    public static function withoutDryCleanerSettings(Builder $query): Builder
    {
        return $query->where('setting_key', 'not like', DryCleanerShops::PREFIX.'%')->where('setting_key', '<>', DryCleanerShops::FLAG);
    }

    /** No `drycleaner.*` right for a shop that is not a dry cleaner. */
    public static function withoutDryCleanerRights(Builder $query): Builder
    {
        return $query->where('permission_key', 'not like', DryCleanerShops::PREFIX.'%');
    }

    /**
     * A Role envelope for a shop that is not a dry cleaner: its `drycleaner.*` permissions left out (the role's other
     * rights as stored). Any other envelope is returned as it is.
     *
     * @param  array<string, mixed>  $envelope
     * @return array<string, mixed>
     */
    public static function envelope(array $envelope, bool $dryCleaner): array
    {
        if ($dryCleaner || $envelope['entity'] !== 'Role' || ! is_array($envelope['payload']['permissions'] ?? null)) {
            return $envelope;
        }

        $envelope['payload']['permissions'] = array_values(array_filter(
            $envelope['payload']['permissions'],
            // The schema's {roleId, permissionKey, role} items (decoded as objects by PullPayload), or a bare key.
            fn (mixed $p) => ! is_string($key = match (true) {
                is_object($p) => $p->permissionKey ?? null,
                is_array($p) => $p['permissionKey'] ?? null,
                default => $p,
            }) || ! DryCleanerShops::isDryCleanerRight($key),
        ));

        return $envelope;
    }
}
