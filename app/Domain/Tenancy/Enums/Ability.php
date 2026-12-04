<?php

namespace App\Domain\Tenancy\Enums;

/**
 * Tenant portal abilities. Checked with CurrentCompany::can() or the `company.can:<ability>` route middleware.
 */
enum Ability: string
{
    case DashboardView = 'dashboard.view';
    case SalesView = 'sales.view';
    case CatalogueView = 'catalogue.view';
    case CatalogueManage = 'catalogue.manage';
    case PricesManage = 'prices.manage';
    case PromotionsManage = 'promotions.manage';
    case StockView = 'stock.view';
    case StockManage = 'stock.manage';
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case ReportsView = 'reports.view';
    case SettingsManage = 'settings.manage';
    case UsersManage = 'users.manage';
    case BillingView = 'billing.view';

    /** Review and settle sync conflicts (a shop's change the portal kept out). Owner and manager. */
    case SyncManage = 'sync.manage';

    /** Set up or change how the business pays (Direct Debit). Owner only. */
    case BillingManage = 'billing.manage';

    /** Till staff, their PINs and fobs, and what each till role may do (module 4.5). Owner and manager. */
    case StaffManage = 'staff.manage';

    /** The business's suppliers, sent to every till (module 4.5). Owner and manager. */
    case SuppliersManage = 'suppliers.manage';

    /** Shops and tills: shop details, read-only licences, till health, requests sent (module 4.7). Owner, manager, accountant. */
    case ShopsView = 'shops.view';

    /** Edit a shop's details and ask for more tills (module 4.7). Owner and manager (a one-shop manager: their shop). */
    case ShopsManage = 'shops.manage';

    /** Edit the business's own details (legal name, VAT number…) sent to every till (module 4.7). Owner only. */
    case BusinessManage = 'business.manage';

    /** Shifts, Z reports, cash office, card settlements, day locks and variance alerts, read only (module 5.4). Owner, manager, accountant. */
    case CashView = 'cash.view';

    /** Purchase orders, deliveries, supplier invoices, credits, returns, payments and statements (module 5.2). Owner, manager, accountant. */
    case PurchasingView = 'purchasing.view';

    /** Draft, send and cancel head-office orders for a shop (module 5.2). Owner and a manager of every shop. */
    case PurchasingManage = 'purchasing.manage';

    /** Clock events, timesheets, payroll CSV and the rota, read only (module 5.6). Owner, manager, accountant. */
    case StaffView = 'staff.view';

    /** Stock transfers between shops, their relay to the receiving till and discrepancies, read only (module 5.3). Owner, manager, accountant. */
    case TransfersView = 'transfers.view';

    /** Chart of accounts, journals, trial balance, P&L, balance sheet, expenses, VAT return helper, fixed assets; read only (module 5.5). Owner, manager, accountant. */
    case AccountsView = 'accounts.view';

    /** News titles, deliveries, returns and credits, vouchers and the weekly news summary, read (module 5.8). Owner, manager, accountant. */
    case NewsView = 'news.view';

    /** Create, edit and archive news titles (module 5.8). Owner and manager; a one-shop manager only for their own shop. */
    case NewsManage = 'news.manage';

    /** Age checks and refusals, incidents, training, diary checks, licences held, recalls and the exceptions report (module 5.7). Owner, manager, accountant. */
    case ComplianceView = 'compliance.view';

    /** Raise, edit and close product recalls sent to every till (module 5.7). Owner and a manager of every shop. */
    case ComplianceManage = 'compliance.manage';

    /** Shops' opening hours (sent to the tills), special days and seasonal events with last year's sales (module 5.9). Owner, manager. */
    case CalendarManage = 'calendar.manage';

    /** Dispensing records and medicine classes (module 5.10); editing classes also needs catalogue.manage. Owner, manager, accountant. */
    case PharmacyView = 'pharmacy.view';

    /** Parcel activity and carriers, read only (module 5.10). Owner, manager. */
    case ParcelsView = 'parcels.view';

    /** The business's activity log (who changed what in the portal and on its account). Owner only by default. */
    case AuditView = 'audit.view';

    /** Customer data export and erasure (anonymise), data retention (module 7.7, GDPR). Owner only. */
    case PrivacyManage = 'privacy.manage';

    /** Journals and sales summaries exported to Xero, QuickBooks or Sage, and their account mapping (gap #8). Owner and accountant. */
    case AccountsExport = 'accounts.export';

    /** The portal AI assistant (module 6.2). Owner, manager, accountant; its tools still need their own abilities. */
    case AiUse = 'ai.use';

    /** Shelf-edge labels: the shop's label queue, templates and printing (gap #6). Owner and manager (a one-shop manager: their shop). */
    case LabelsPrint = 'labels.print';

    /** The online store: its builder, collection shops, delivery and payments, products shown online and emails (docs/online-store.md). Owner and manager. */
    case StoreManage = 'store.manage';

    /** Audit OSA-32: work the online orders (board, order page, pick list, status, lines, resend link, taking orders). Owner, manager and staff (a one-shop user: their shop). */
    case OrdersOnline = 'orders.online';

    /** Salon W3b: the "Salon" page (stylists' calendar feeds on and off, online booking requests read only). Owner and manager; only for salon shops while SALON_ONLINE is on. */
    case SalonManage = 'salon.manage';

    /** Dry Cleaner D2: the "Dry cleaning" pages (tickets, production, alterations, uncollected goods, claims), read only. Owner and manager (a one-shop manager: their shop); only for a business with a dry cleaner shop. */
    case DryCleaningView = 'drycleaning.view';

    /** Dry Cleaner D3: change the dry cleaning price list, upcharges, settings, business accounts, compensation table and customers' preferences (sent to the dry cleaner's tills). Owner and manager; company-wide lists not by a one-shop user. */
    case DryCleaningManage = 'drycleaning.manage';
}
