<?php

namespace App\Domain\Pharmacy\Support;

use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\OnlineStore\Support\OnlineOrdersAccess;
use App\Domain\OnlineStore\Support\OnlineStoreSwitch;
use App\Domain\Salon\Support\SalonOnline;
use App\Domain\Shared\Country\CountryModules;
use App\Domain\Tenancy\Enums\Ability;
use App\Domain\Tenancy\Enums\BusinessType;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Models\DispensingRecord;
use App\Domain\TillData\Models\MedicineClassification;
use App\Domain\TillData\Models\Parcel;
use App\Domain\TillData\Models\ParcelCarrier;

/**
 * Which service modules a business uses (module 5.10). No plan feature covers them (the 11 till features have no
 * pharmacy or parcels), so the business type decides, and a till that already recorded one wins:
 * - Pharmacy: business type Pharmacy, or any dispensing record or medicine class.
 * - Parcels: every business type except salons, clothing and footwear shops and cash and carries, or any carrier or
 *   parcel on a till.
 * The menu hides what a business does not use (HandleInertiaRequests) and the pages answer 404. Pharmacy is also off
 * where the country profile hides it (Pakistan plan P10: the NHS England model, until a DRAP version exists).
 */
final class ServiceModules
{
    /** Business types that do not take parcels unless a till says otherwise. */
    public const NO_PARCELS = [BusinessType::Salon, BusinessType::ClothingFootwear, BusinessType::CashAndCarry];

    public static function pharmacy(Company $company): bool
    {
        if (! CountryModules::on(CountryModules::PHARMACY)) {
            return false;
        }

        return $company->business_type === BusinessType::Pharmacy
            || DispensingRecord::withoutCompanyScope()->where('company_id', $company->id)->exists()
            || MedicineClassification::withoutCompanyScope()->where('company_id', $company->id)->exists();
    }

    public static function parcels(Company $company): bool
    {
        if (DryCleanerShops::allDryCleaners($company->id)) {
            return false; // D3: a dry cleaner hides Parcels (PORTAL-ADMIN §2).
        }

        return ! in_array($company->business_type, self::NO_PARCELS, true)
            || ParcelCarrier::withoutCompanyScope()->where('company_id', $company->id)->exists()
            || Parcel::withoutCompanyScope()->where('company_id', $company->id)->exists();
    }

    /**
     * The role's abilities less the modules this business does not use (for the menu).
     *
     * @param  list<string>  $abilities
     * @return list<string>
     */
    public static function visibleAbilities(?Company $company, array $abilities): array
    {
        if ($company === null) {
            return $abilities;
        }

        return array_values(array_filter($abilities, fn (string $ability) => match ($ability) {
            Ability::PharmacyView->value => self::pharmacy($company),
            Ability::ParcelsView->value => self::parcels($company),
            // D3: a business of dry cleaners only does not see Newspapers in the menu (PORTAL-ADMIN §2); the pages stay.
            Ability::NewsView->value, Ability::NewsManage->value => ! DryCleanerShops::allDryCleaners($company->id),
            // The online store's menu items (OS-3, OS-4) only while the store is available to this business
            // (ONLINE_STORE + country flag, OS-6: its add-on and cloud sync).
            Ability::StoreManage->value => OnlineStoreSwitch::availableFor($company),
            // Audit OSA-32, OSA-5: "Online orders" while the board can be worked (also with open orders left after the store went off).
            Ability::OrdersOnline->value => OnlineOrdersAccess::reachable($company),
            // Salon W3b: the "Salon" page only for a business with a salon shop while SALON_ONLINE is on.
            Ability::SalonManage->value => SalonOnline::availableFor($company),
            // Dry Cleaner D2: the "Dry cleaning" pages only for a business with a dry cleaner shop (its till's switch).
            Ability::DryCleaningView->value, Ability::DryCleaningManage->value => DryCleanerShops::anyDryCleaner($company->id),
            default => true,
        }));
    }
}
