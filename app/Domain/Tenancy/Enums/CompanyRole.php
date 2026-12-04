<?php

namespace App\Domain\Tenancy\Enums;

/**
 * A user's role inside one company (stored on the company_user pivot).
 */
enum CompanyRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Accountant = 'accountant';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::Accountant => 'Accountant',
            self::Staff => 'Staff',
        };
    }

    /**
     * Default permission map for the role.
     *
     * @return list<Ability>
     */
    public function abilities(): array
    {
        return match ($this) {
            self::Owner => Ability::cases(),
            self::Manager => [
                Ability::DashboardView,
                Ability::SalesView,
                Ability::CatalogueView,
                Ability::CatalogueManage,
                Ability::PricesManage,
                Ability::PromotionsManage,
                Ability::StockView,
                Ability::StockManage,
                Ability::CustomersView,
                Ability::CustomersManage,
                Ability::ReportsView,
                Ability::SettingsManage,
                Ability::SyncManage,
                Ability::StaffManage,
                Ability::SuppliersManage,
                Ability::ShopsView,
                Ability::ShopsManage,
                Ability::CashView,
                Ability::PurchasingView,
                Ability::PurchasingManage,
                Ability::StaffView,
                Ability::TransfersView,
                Ability::AccountsView,
                Ability::NewsView,
                Ability::NewsManage,
                Ability::ComplianceView,
                Ability::ComplianceManage,
                Ability::CalendarManage,
                Ability::PharmacyView,
                Ability::ParcelsView,
                Ability::AiUse,
                Ability::LabelsPrint,
                Ability::StoreManage,
                Ability::OrdersOnline,
                Ability::SalonManage,
                Ability::DryCleaningView,
                Ability::DryCleaningManage,
            ],
            self::Accountant => [
                Ability::DashboardView,
                Ability::SalesView,
                Ability::StockView,
                Ability::ReportsView,
                Ability::BillingView,
                Ability::ShopsView,
                Ability::CashView,
                Ability::PurchasingView,
                Ability::StaffView,
                Ability::TransfersView,
                Ability::AccountsView,
                Ability::AccountsExport,
                Ability::NewsView,
                Ability::ComplianceView,
                Ability::PharmacyView,
                Ability::AiUse,
            ],
            self::Staff => [
                Ability::DashboardView,
                Ability::SalesView,
                Ability::CatalogueView,
                Ability::StockView,
                Ability::CustomersView,
                // Audit OSA-32: shop-floor staff pick and hand over online orders, without changing the store.
                Ability::OrdersOnline,
            ],
        };
    }

    public function can(Ability|string $ability): bool
    {
        $ability = $ability instanceof Ability ? $ability : Ability::tryFrom($ability);

        return $ability !== null && in_array($ability, $this->abilities(), true);
    }
}
