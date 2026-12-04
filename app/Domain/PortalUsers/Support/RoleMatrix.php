<?php

namespace App\Domain\PortalUsers\Support;

use App\Domain\Billing\Support\ManualCollection;
use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\OnlineStore\Support\OnlineStoreSwitch;
use App\Domain\Salon\Support\SalonOnline;
use App\Domain\Shared\Country\CountryModules;
use App\Domain\Tenancy\Enums\Ability;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Company;

/**
 * The read-only "what each role can do" table (module 4.1), built from CompanyRole::abilities(), the single source of
 * truth for permissions. Labels are for people; a new Ability without a label here shows its key.
 */
final class RoleMatrix
{
    /** @var array<string, array{string, string}> ability value → [group, label] */
    private const LABELS = [
        'dashboard.view' => ['Overview', 'See the dashboard'],
        'sales.view' => ['Selling', 'See sales and receipts'],
        'customers.view' => ['Selling', 'See customers'],
        'customers.manage' => ['Selling', 'Add and edit customers'],
        'promotions.manage' => ['Selling', 'Manage promotions'],
        'store.manage' => ['Selling', 'Build the online store (look, shops, delivery, products, emails)'],
        'orders.online' => ['Selling', 'Work online orders (pick, ready, collected, cancel)'],
        'catalogue.view' => ['Catalogue', 'See products'],
        'catalogue.manage' => ['Catalogue', 'Add and edit products'],
        'prices.manage' => ['Catalogue', 'Change prices'],
        'labels.print' => ['Catalogue', 'Print shelf-edge labels'],
        'stock.view' => ['Catalogue', 'See stock'],
        'stock.manage' => ['Catalogue', 'Adjust stock'],
        'purchasing.view' => ['Catalogue', 'See orders, deliveries, supplier invoices and statements'],
        'purchasing.manage' => ['Catalogue', 'Draft and send head-office orders'],
        'transfers.view' => ['Catalogue', 'See stock transfers between shops'],
        'reports.view' => ['Money', 'See reports'],
        'cash.view' => ['Money', 'See shifts, Z reports and cash office'],
        'billing.view' => ['Money', 'See billing and invoices'],
        'billing.manage' => ['Money', 'Set up the Direct Debit'],
        'settings.manage' => ['Business', 'Change shop settings'],
        'sync.manage' => ['Business', 'Settle sync conflicts'],
        'users.manage' => ['Business', 'Invite and manage portal users'],
        'shops.view' => ['Business', 'See shops, tills and licences'],
        'shops.manage' => ['Business', 'Edit shop details and ask for more tills'],
        'business.manage' => ['Business', 'Edit the business details'],
        'compliance.view' => ['Business', 'See age checks, incidents, training, diary checks, licences and recalls'],
        'compliance.manage' => ['Business', 'Raise and close product recalls'],
        'audit.view' => ['Business', 'See the activity log'],
        'privacy.manage' => ['Business', 'Export or anonymise a customer\'s data and set data retention'],
        'accounts.export' => ['Money', 'Export journals to Xero, QuickBooks or Sage'],
        'ai.use' => ['Business', 'Ask the AI assistant about the business'],
        'salon.manage' => ['Selling', 'Salon: stylists\' calendar feeds and online booking requests'],
        'drycleaning.view' => ['Selling', 'Dry cleaning: tickets, production, alterations, uncollected goods and claims'],
        'drycleaning.manage' => ['Selling', 'Dry cleaning: change the price list, upcharges, settings, accounts and compensation table'],
    ];

    /** One line per role for pickers and the matrix header. */
    public static function roleHelp(CompanyRole $role): string
    {
        return match ($role) {
            CompanyRole::Owner => 'Everything, including portal users and billing. Always every shop.',
            CompanyRole::Manager => 'Runs the shops: products, prices, stock, customers, reports and settings.',
            CompanyRole::Accountant => 'Sales, reports and billing, read only.',
            CompanyRole::Staff => 'Read-only views of sales, products, stock and customers. Works online orders where the shop has an online store.',
        };
    }

    /**
     * @return list<array{value: string, label: string, help: string, canLimitToShop: bool}>
     */
    public static function roles(): array
    {
        return array_map(fn (CompanyRole $role) => [
            'value' => $role->value,
            'label' => $role->label(),
            'help' => self::roleHelp($role),
            'canLimitToShop' => $role !== CompanyRole::Owner,
        ], CompanyRole::cases());
    }

    /**
     * `$company`: the business looking at it; its online store row shows only while its store is available (the
     * switch alone would show it to every business without the add-on).
     *
     * @return list<array{key: string, group: string, label: string, roles: array<string, bool>}>
     */
    public static function rows(?Company $company = null): array
    {
        $rows = [];

        foreach (self::LABELS as $key => [$group, $label]) {
            // The online store row only where the store is available (ONLINE_STORE switch and country flag).
            if (in_array($key, [Ability::StoreManage->value, Ability::OrdersOnline->value], true) && ! ($company !== null ? OnlineStoreSwitch::availableFor($company) : OnlineStoreSwitch::enabled())) {
                continue;
            }

            // Salon W3b: the salon row only while SALON_ONLINE is on (and, for a business, where it has a salon shop).
            if ($key === Ability::SalonManage->value && ! ($company !== null ? SalonOnline::availableFor($company) : SalonOnline::enabled())) {
                continue;
            }

            // Dry Cleaner D2: the dry cleaning row only for a business with a dry cleaner shop (and on the admin matrix).
            if (in_array($key, [Ability::DryCleaningView->value, Ability::DryCleaningManage->value], true) && $company !== null && ! DryCleanerShops::anyDryCleaner($company->id)) {
                continue;
            }

            // Pakistan plan P9: no Direct Debit where fees are paid by hand; the owner still manages the subscription.
            $label = $key === 'billing.manage' && ManualCollection::active() ? 'Manage the subscription' : $label;
            $rows[] = self::row(Ability::from($key), $group, $label);
        }

        foreach (Ability::cases() as $ability) {
            // Pakistan plan P10: no pharmacy row where the country profile hides the module.
            if ($ability === Ability::PharmacyView && ! CountryModules::on(CountryModules::PHARMACY)) {
                continue;
            }

            if (! array_key_exists($ability->value, self::LABELS)) {
                $rows[] = self::row($ability, 'Other', $ability->value);
            }
        }

        return $rows;
    }

    /**
     * @return array{key: string, group: string, label: string, roles: array<string, bool>}
     */
    private static function row(Ability $ability, string $group, string $label): array
    {
        $roles = [];

        foreach (CompanyRole::cases() as $role) {
            $roles[$role->value] = $role->can($ability);
        }

        return ['key' => $ability->value, 'group' => $group, 'label' => $label, 'roles' => $roles];
    }
}
