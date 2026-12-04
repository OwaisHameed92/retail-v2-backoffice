<?php

namespace App\Domain\DryCleaning\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which shops are Dry Cleaners (dry cleaner pack 2026-12-02, README §2, PORTAL-ADMIN §1; D1). The shop type is chosen on
 * the till only: its setup wizard (or the owner's one-off "Turn on dry cleaning") writes `vertical.drycleaner` = "true"
 * at branch scope for that shop. That setting alone makes a shop a dry cleaner:
 *
 * | What the tills sent                                                       | The shop                              |
 * |---------------------------------------------------------------------------|---------------------------------------|
 * | `vertical.drycleaner` = "true", scope branch, scopeId = the shop           | a Dry Cleaner                         |
 * | `setup.business_type` = DryCleaner without that switch (set up before it) | not one: the till shows nothing either |
 * | anything else (the portal's business type included)                       | not one                               |
 *
 * Unlike a salon, neither the business type on the portal nor `setup.business_type` counts, and the switch is per shop
 * (the price list, upcharges, accounts and preferences are company-wide rows, shown when any shop is one: anyDryCleaner).
 *
 * Reads the tables directly (no tenant scope needed): the pull runs outside a company context.
 */
final class DryCleanerShops
{
    /** The shop-type switch only the till writes (SettingSyncPolicy::TILL_WRITES_ONLY_PREFIXES `vertical.`). */
    public const FLAG = 'vertical.drycleaner';

    /** The prefix of every dry cleaning setting and right. */
    public const PREFIX = 'drycleaner.';

    public static function isDryCleanerBranch(string $companyId, string $branchId): bool
    {
        return self::switchedOn($companyId)->where('scope_id', $branchId)->exists();
    }

    /** Any shop of the business is a dry cleaner (the company-wide dry cleaning pages and words show). */
    public static function anyDryCleaner(string $companyId): bool
    {
        return self::switchedOn($companyId)->exists();
    }

    /**
     * The business's dry cleaner shops (branch ids).
     *
     * @return list<string>
     */
    public static function branchIds(string $companyId): array
    {
        return self::switchedOn($companyId)->orderBy('scope_id')->pluck('scope_id')->map(fn ($id) => (string) $id)->unique()->values()->all();
    }

    /**
     * Every live shop of the business is a dry cleaner (and it has at least one): the company-wide screens then hide
     * what a dry cleaner has no use for (DryCleanerHidden). A business with a grocery as well keeps them.
     */
    public static function allDryCleaners(string $companyId): bool
    {
        $shops = DB::table('branches')->where('company_id', $companyId)->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (string) $id)->all();

        return $shops !== [] && array_diff($shops, self::branchIds($companyId)) === [];
    }

    /** A DryClean* table (the 28 of the pack). */
    public static function isDryCleanEntity(string $entity): bool
    {
        return str_starts_with($entity, 'DryClean');
    }

    /** A `drycleaner.*` setting key, or the dry cleaner switch. */
    public static function isDryCleanerSetting(string $key): bool
    {
        $key = strtolower($key);

        return str_starts_with($key, self::PREFIX) || $key === self::FLAG;
    }

    /** A `drycleaner.*` right. */
    public static function isDryCleanerRight(string $key): bool
    {
        return str_starts_with(strtolower($key), self::PREFIX);
    }

    /** Live (not removed) branch-scope switches of the business that are on. */
    private static function switchedOn(string $companyId): Builder
    {
        return DB::table('till_settings')
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->where('scope', 'branch')
            ->where('setting_key', self::FLAG)
            ->whereRaw('LOWER(value) = ?', ['true']);
    }
}
