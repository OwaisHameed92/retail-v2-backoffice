<?php

namespace App\Domain\Reporting\Reports;

use App\Domain\DryCleaning\Reports\AccountInvoicesReport;
use App\Domain\DryCleaning\Reports\ClaimsReport;
use App\Domain\DryCleaning\Reports\DepositsHeldReport;
use App\Domain\DryCleaning\Reports\DisposalsReport;
use App\Domain\DryCleaning\Reports\DueAndOverdueReport;
use App\Domain\DryCleaning\Reports\PiecesInStoreReport;
use App\Domain\DryCleaning\Reports\PriceListReport;
use App\Domain\DryCleaning\Reports\ProductionReport;
use App\Domain\DryCleaning\Reports\TakingsByServiceReport;
use App\Domain\DryCleaning\Reports\TicketsByStaffReport;
use App\Domain\DryCleaning\Reports\UncollectedAgingReport;
use App\Domain\Reporting\Reports\Builders\DiscountsReport;
use App\Domain\Reporting\Reports\Builders\HourlyReport;
use App\Domain\Reporting\Reports\Builders\ProductSalesReport;
use App\Domain\Reporting\Reports\Builders\RefundsReport;
use App\Domain\Reporting\Reports\Builders\SalesSummaryReport;
use App\Domain\Reporting\Reports\Builders\ShiftsReport;
use App\Domain\Reporting\Reports\Builders\StaffSalesReport;
use App\Domain\Reporting\Reports\Builders\StockReport;
use App\Domain\Reporting\Reports\Builders\TendersReport;
use App\Domain\Reporting\Reports\Builders\VatReturnReport;
use App\Domain\Shared\Country\Country;
use App\Domain\Tenancy\Enums\Ability;

/**
 * The reports of the tenant portal (module 4.8, `/app/reports/{report}`). Sales figures come from the `rpt_*` tables
 * only; stock (now) and shifts / Z reports from the till's own rows.
 *
 * The "Dry cleaning" area (D4, dry cleaner pack PORTAL-ADMIN §3.10, `samples/reports.json`): the till's eleven
 * `drycleaner.*` reports, built from the dry cleaning rows, listed only for a business with a dry cleaner shop (and a
 * one-shop user only when theirs is one: ReportController). Those the till puts behind a dry cleaning right as well
 * (disposals, claims, account invoices) need `drycleaning.view` too. They read the dry cleaner shops only and ignore the
 * till filter; none compares or groups.
 */
enum ReportKind: string
{
    case Sales = 'sales';
    case Products = 'products';
    case Refunds = 'refunds';
    case Discounts = 'discounts';
    case Vat = 'vat';
    case Tenders = 'tenders';
    case Staff = 'staff';
    case Hourly = 'hourly';
    case Stock = 'stock';
    case Shifts = 'shifts';
    case DcPiecesInStore = 'drycleaner-pieces-in-store';
    case DcDueAndOverdue = 'drycleaner-due-and-overdue';
    case DcProduction = 'drycleaner-production';
    case DcTakingsByService = 'drycleaner-takings-by-service';
    case DcDepositsHeld = 'drycleaner-deposits-held';
    case DcUncollected = 'drycleaner-uncollected-aging';
    case DcDisposals = 'drycleaner-disposals';
    case DcClaims = 'drycleaner-claims';
    case DcAccountInvoices = 'drycleaner-account-invoices';
    case DcTicketsByStaff = 'drycleaner-tickets-by-staff';
    case DcPriceList = 'drycleaner-price-list';

    public function label(): string
    {
        return match ($this) {
            self::Sales => 'Sales summary',
            self::Products => 'Product and department sales',
            self::Refunds => 'Refunds and voids',
            self::Discounts => 'Discounts',
            self::Vat => Country::tax('VAT report'),
            self::Tenders => 'Payments',
            self::Staff => 'Staff sales',
            self::Hourly => 'Busy hours',
            self::Stock => 'Stock',
            self::Shifts => 'Shifts and Z reports',
            self::DcPiecesInStore => 'Pieces in store',
            self::DcDueAndOverdue => 'Due today and overdue',
            self::DcProduction => 'Production',
            self::DcTakingsByService => 'Takings by service and garment',
            self::DcDepositsHeld => 'Deposits held',
            self::DcUncollected => 'Uncollected (by age)',
            self::DcDisposals => 'Disposals',
            self::DcClaims => 'Claims',
            self::DcAccountInvoices => 'Account invoices',
            self::DcTicketsByStaff => 'Tickets by staff',
            self::DcPriceList => 'Price list',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Sales => Country::tax('Sales, VAT and takings by day, week or month, by shop and by till.'),
            self::Products => 'Quantity, net sales, gross profit and margin per product and department.',
            self::Refunds => 'Refunds and voided baskets by day, by till user and by product.',
            self::Discounts => 'Money given away, by source: offers, coupons, staff and manual discounts.',
            self::Vat => Country::tax('Net, VAT and gross per rate and per period, ready for your VAT return.'),
            self::Tenders => 'Takings by payment type (cash, card, vouchers and more) and by period.',
            self::Staff => 'Sales, baskets, refunds and voids per till user.',
            self::Hourly => 'When you trade: a day-by-hour heatmap of sales and transactions.',
            self::Stock => 'Stock on hand, low and out-of-stock lines and stock value at cost, now.',
            self::Shifts => 'Closed shifts: expected against counted per payment type, variance and the Z reports.',
            self::DcPiecesInStore => 'Garments in the shop now, by stage and by service.',
            self::DcDueAndOverdue => 'Tickets promised for today or earlier that are not ready yet.',
            self::DcProduction => 'Pieces moved through the stages, by stage and by staff member.',
            self::DcTakingsByService => 'What collections took, by service and garment; deposits shown apart.',
            self::DcDepositsHeld => 'Money paid up front on tickets still open: held, not sales.',
            self::DcUncollected => 'Ready tickets nobody has collected, by how long they have waited.',
            self::DcDisposals => 'Uncollected goods sold, given away or destroyed, and what is owed back.',
            self::DcClaims => 'Damage, loss and not-done claims, and what was paid.',
            self::DcAccountInvoices => 'Hotel, business and agent account invoices and what is unpaid.',
            self::DcTicketsByStaff => 'Tickets and pieces taken in, by the staff member who wrote them.',
            self::DcPriceList => 'The price list and upcharges, as printed for the counter.',
        };
    }

    /** Hub section. */
    public function section(): string
    {
        return match ($this) {
            self::Sales, self::Products, self::Refunds, self::Discounts => 'Sales',
            self::Vat, self::Tenders => 'Tax and payments',
            self::Staff, self::Hourly => 'People and trading hours',
            self::Stock, self::Shifts => 'Stock and cash',
            default => 'Dry cleaning',
        };
    }

    /** False for stock and the dry cleaning reports of "now": they show the rows as they stand, whatever the dates. */
    public function usesDates(): bool
    {
        return ! in_array($this, [self::Stock, self::DcPiecesInStore, self::DcDueAndOverdue, self::DcDepositsHeld, self::DcUncollected, self::DcPriceList], true);
    }

    public function compares(): bool
    {
        return ! $this->isDryCleaning() && ! in_array($this, [self::Hourly, self::Stock, self::Shifts], true);
    }

    /** One of the Dry cleaning area's reports (D4). */
    public function isDryCleaning(): bool
    {
        return str_starts_with($this->value, 'drycleaner-');
    }

    /** False for dry cleaning: its rows are the shop's, not one till's. */
    public function usesTill(): bool
    {
        return ! $this->isDryCleaning();
    }

    /** The till's own report key (`samples/reports.json`), for a dry cleaning report. */
    public function tillKey(): ?string
    {
        return $this->isDryCleaning() ? 'drycleaner.'.str_replace('-', '_', substr($this->value, strlen('drycleaner-'))) : null;
    }

    /** An ability needed beyond `reports.view`: the dry cleaning right the till asks for too (reports.json `dataPermissions`). */
    public function needs(): ?Ability
    {
        return in_array($this, [self::DcDisposals, self::DcClaims, self::DcAccountInvoices], true) ? Ability::DryCleaningView : null;
    }

    /** Day / week / month grouping of its "by period" table. */
    public function groups(): bool
    {
        return in_array($this, [self::Sales, self::Refunds, self::Discounts, self::Vat, self::Tenders], true);
    }

    /**
     * Tabs inside the report (`?view=`); the first is the default.
     *
     * @return list<array{value: string, label: string}>
     */
    public function views(): array
    {
        return match ($this) {
            self::Stock => [['value' => 'all', 'label' => 'All lines'], ['value' => 'low', 'label' => 'Low stock'], ['value' => 'out', 'label' => 'Out of stock']],
            self::Shifts => [['value' => 'shifts', 'label' => 'Shifts'], ['value' => 'z', 'label' => 'Z reports']],
            default => [],
        };
    }

    /** @return class-string<ReportBuilder> */
    public function builder(): string
    {
        return match ($this) {
            self::Sales => SalesSummaryReport::class,
            self::Products => ProductSalesReport::class,
            self::Refunds => RefundsReport::class,
            self::Discounts => DiscountsReport::class,
            self::Vat => VatReturnReport::class,
            self::Tenders => TendersReport::class,
            self::Staff => StaffSalesReport::class,
            self::Hourly => HourlyReport::class,
            self::Stock => StockReport::class,
            self::Shifts => ShiftsReport::class,
            self::DcPiecesInStore => PiecesInStoreReport::class,
            self::DcDueAndOverdue => DueAndOverdueReport::class,
            self::DcProduction => ProductionReport::class,
            self::DcTakingsByService => TakingsByServiceReport::class,
            self::DcDepositsHeld => DepositsHeldReport::class,
            self::DcUncollected => UncollectedAgingReport::class,
            self::DcDisposals => DisposalsReport::class,
            self::DcClaims => ClaimsReport::class,
            self::DcAccountInvoices => AccountInvoicesReport::class,
            self::DcTicketsByStaff => TicketsByStaffReport::class,
            self::DcPriceList => PriceListReport::class,
        };
    }

    /**
     * The reports offered, in hub order. `$visible` leaves out those this user may not open (the dry cleaning area).
     *
     * @param  (callable(self): bool)|null  $visible
     * @return list<array{value: string, label: string, description: string, section: string}>
     */
    public static function options(?callable $visible = null): array
    {
        $kinds = array_values(array_filter(self::cases(), fn (self $k) => $visible === null || $visible($k)));

        return array_map(fn (self $k) => ['value' => $k->value, 'label' => $k->label(), 'description' => $k->description(), 'section' => $k->section()], $kinds);
    }
}
