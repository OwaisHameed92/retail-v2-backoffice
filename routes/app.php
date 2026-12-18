<?php

// Tenant portal area. Loaded under the /app prefix, `app.` name prefix and the "web" middleware group
// (see bootstrap/app.php). Every route here must sit behind `auth`, `verified`, `company` and `two-factor:web`; add
// `company.can:<ability>` for anything role-restricted.

use App\Http\Controllers\App\AccountingExportController;
use App\Http\Controllers\App\AccountsController;
use App\Http\Controllers\App\ActivityController;
use App\Http\Controllers\App\AlertUnsubscribeController;
use App\Http\Controllers\App\AnomalyController;
use App\Http\Controllers\App\AssistantController;
use App\Http\Controllers\App\BillingController;
use App\Http\Controllers\App\CalendarController;
use App\Http\Controllers\App\CashController;
use App\Http\Controllers\App\CatalogueController;
use App\Http\Controllers\App\CatalogueGroupController;
use App\Http\Controllers\App\ComplianceController;
use App\Http\Controllers\App\CustomerController;
use App\Http\Controllers\App\DashboardController;
use App\Http\Controllers\App\DryCleaningAccountsController;
use App\Http\Controllers\App\DryCleaningController;
use App\Http\Controllers\App\DryCleaningListsController;
use App\Http\Controllers\App\DryCleaningPriceListController;
use App\Http\Controllers\App\DryCleaningRequestsController;
use App\Http\Controllers\App\DryCleaningSettingsController;
use App\Http\Controllers\App\DryCleaningShopRequestsController;
use App\Http\Controllers\App\DryCleaningTicketRequestsController;
use App\Http\Controllers\App\HandheldUserController;
use App\Http\Controllers\App\HeadOfficeOrderController;
use App\Http\Controllers\App\InvitationAcceptController;
use App\Http\Controllers\App\InvoiceImportController;
use App\Http\Controllers\App\LabelController;
use App\Http\Controllers\App\NewsController;
use App\Http\Controllers\App\NewsTitleController;
use App\Http\Controllers\App\NotificationController;
use App\Http\Controllers\App\NotificationSettingsController;
use App\Http\Controllers\App\OnlineOrderController;
use App\Http\Controllers\App\OnlineProductController;
use App\Http\Controllers\App\OnlineStoreAisleController;
use App\Http\Controllers\App\OnlineStoreBannerController;
use App\Http\Controllers\App\OnlineStoreClosureController;
use App\Http\Controllers\App\OnlineStoreController;
use App\Http\Controllers\App\OnlineStoreDeliveryController;
use App\Http\Controllers\App\OnlineStoreEmailController;
use App\Http\Controllers\App\OnlineStoreLegalController;
use App\Http\Controllers\App\OnlineStoreShopController;
use App\Http\Controllers\App\ParcelController;
use App\Http\Controllers\App\PharmacyController;
use App\Http\Controllers\App\PortalInvitationController;
use App\Http\Controllers\App\PortalUserController;
use App\Http\Controllers\App\PriceController;
use App\Http\Controllers\App\PrivacyController;
use App\Http\Controllers\App\ProductController;
use App\Http\Controllers\App\ProductImportController;
use App\Http\Controllers\App\ProductRecallController;
use App\Http\Controllers\App\PromotionController;
use App\Http\Controllers\App\PurchasingController;
use App\Http\Controllers\App\ReorderSuggestionController;
use App\Http\Controllers\App\ReportController;
use App\Http\Controllers\App\SaleController;
use App\Http\Controllers\App\SalonController;
use App\Http\Controllers\App\ShopController;
use App\Http\Controllers\App\ShopSettingsController;
use App\Http\Controllers\App\StaffController;
use App\Http\Controllers\App\StaffTimeController;
use App\Http\Controllers\App\StockController;
use App\Http\Controllers\App\StockTakeController;
use App\Http\Controllers\App\SupplierController;
use App\Http\Controllers\App\SwitchBranchController;
use App\Http\Controllers\App\SwitchCompanyController;
use App\Http\Controllers\App\SyncConflictController;
use App\Http\Controllers\App\TillListController;
use App\Http\Controllers\App\TransferController;
use App\Http\Middleware\EnsureOnlineOrdersReachable;
use App\Http\Middleware\EnsureOnlineStoreOn;
use App\Http\Middleware\EnsureSalonOnline;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:web', 'verified', 'company', 'two-factor:web'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    // The business's own activity log (audit.view: owner by default), on screen and as CSV.
    Route::get('activity', [ActivityController::class, 'index'])->name('activity.index')->middleware('company.can:audit.view');
    Route::get('activity/export', [ActivityController::class, 'export'])->name('activity.export')->middleware(['company.can:audit.view', 'throttle:10,1']);

    Route::post('company/switch', SwitchCompanyController::class)->name('company.switch');
    Route::post('branch/switch', SwitchBranchController::class)->name('branch.switch');

    // Module 6.2: the portal AI assistant (top-bar panel, JSON; the question streams as server-sent events). ai.use;
    // its tools still need their own abilities, and a one-shop user's tools stay on their shop.
    Route::prefix('assistant')->name('assistant.')->middleware('company.can:ai.use')->group(function () {
        Route::get('/', [AssistantController::class, 'status'])->name('status');
        Route::post('ask', [AssistantController::class, 'ask'])->name('ask')->middleware('throttle:20,1');
        Route::get('conversations/{conversation}', [AssistantController::class, 'show'])->name('conversations.show')->whereUlid('conversation');
        Route::delete('conversations/{conversation}', [AssistantController::class, 'destroy'])->name('conversations.destroy')->whereUlid('conversation');
        Route::delete('conversations', [AssistantController::class, 'destroyAll'])->name('conversations.destroy-all');
        Route::post('actions/{action}/confirm', [AssistantController::class, 'confirm'])->name('actions.confirm')->whereUlid('action')->middleware('throttle:30,1');
        Route::post('actions/{action}/cancel', [AssistantController::class, 'cancel'])->name('actions.cancel')->whereUlid('action')->middleware('throttle:30,1');
    });

    // Module 1.13: plan, pricing, Direct Debit (set up by the owner: billing.manage) and invoices. Open while suspended.
    Route::prefix('billing')->name('billing')->middleware('company.can:billing.view')->group(function () {
        Route::get('/', [BillingController::class, 'index']);
        Route::middleware('company.can:billing.manage')->group(function () {
            Route::post('direct-debit', [BillingController::class, 'startDirectDebit'])->name('.direct-debit')->middleware(['billing.direct-debit', 'throttle:10,1']);
            Route::get('direct-debit/return', [BillingController::class, 'directDebitReturn'])->name('.direct-debit.return')->middleware('billing.direct-debit');
            // Module 4.10: ask Switch & Save to cancel or to change the bank account (an admin alert; nothing changes here).
            Route::post('requests', [BillingController::class, 'request'])->name('.requests.store')->middleware('throttle:10,1');
        });
        Route::get('invoices/{invoice}/pdf', [BillingController::class, 'invoicePdf'])->name('.invoices.pdf')->whereUlid('invoice')->middleware('throttle:60,1');
    });

    // Module 2.9B: sync conflicts (a shop's change the portal kept out) and the tills' own clashes. Owner and manager.
    Route::prefix('sync')->name('sync.')->middleware('company.can:sync.manage')->group(function () {
        Route::get('conflicts', [SyncConflictController::class, 'index'])->name('conflicts.index');
        Route::get('conflicts/{conflict}', [SyncConflictController::class, 'show'])->name('conflicts.show')->whereUlid('conflict');
        Route::post('conflicts/{conflict}/resolve', [SyncConflictController::class, 'resolve'])->name('conflicts.resolve')->whereUlid('conflict')->middleware('throttle:60,1');
        Route::get('clashes/{clash}', [SyncConflictController::class, 'clash'])->name('clashes.show')->whereUlid('clash');
    });

    // Module 4.1: portal users, invitations and the role matrix. Owner only.
    Route::prefix('users')->name('users.')->middleware('company.can:users.manage')->group(function () {
        Route::get('/', [PortalUserController::class, 'index'])->name('index');
        Route::put('{user}', [PortalUserController::class, 'update'])->name('update')->whereNumber('user');
        Route::post('{user}/deactivate', [PortalUserController::class, 'deactivate'])->name('deactivate')->whereNumber('user');
        Route::post('{user}/reactivate', [PortalUserController::class, 'reactivate'])->name('reactivate')->whereNumber('user');
        Route::delete('{user}', [PortalUserController::class, 'destroy'])->name('destroy')->whereNumber('user');
        Route::post('invitations', [PortalInvitationController::class, 'store'])->name('invitations.store')->middleware('throttle:30,1');
        Route::post('invitations/{invitation}/resend', [PortalInvitationController::class, 'resend'])->name('invitations.resend')->whereUlid('invitation')->middleware('throttle:10,1');
        Route::delete('invitations/{invitation}', [PortalInvitationController::class, 'destroy'])->name('invitations.destroy')->whereUlid('invitation');
    });

    // Handheld (PDA) users (docs/pda-api.md): logins for the Android PDA app, one shop each. Same permission as portal users.
    Route::prefix('handheld-users')->name('handheld-users.')->middleware('company.can:users.manage')->controller(HandheldUserController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('throttle:60,1')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('{handheld}', 'update')->name('update')->whereUlid('handheld');
            Route::post('{handheld}/deactivate', 'deactivate')->name('deactivate')->whereUlid('handheld');
            Route::post('{handheld}/reactivate', 'reactivate')->name('reactivate')->whereUlid('handheld');
            Route::post('{handheld}/password', 'password')->name('password')->whereUlid('handheld');
            Route::post('{handheld}/sign-out', 'signOut')->name('sign-out')->whereUlid('handheld');
        });
    });

    // Module 4.2: products, barcodes, units, departments and categories, CSV import. Read: catalogue.view; edit: catalogue.manage.
    Route::prefix('products')->name('products.')->group(function () {
        Route::middleware('company.can:catalogue.view')->group(function () {
            Route::get('/', [ProductController::class, 'index'])->name('index');
            Route::get('categories', [CatalogueGroupController::class, 'index'])->name('groups');
        });
        Route::middleware(['company.can:catalogue.manage', 'throttle:120,1'])->group(function () {
            Route::get('create', [ProductController::class, 'create'])->name('create');
            Route::post('/', [ProductController::class, 'store'])->name('store');
            Route::put('{product}', [ProductController::class, 'update'])->name('update')->whereUlid('product');
            Route::post('{product}/archive', [ProductController::class, 'archive'])->name('archive')->whereUlid('product');
            Route::post('{product}/restore', [ProductController::class, 'restore'])->name('restore')->whereUlid('product');
            // Products per shop (owner 2026-12-18): the shops of every product the list's filters match, and where a
            // product a till adds goes.
            Route::post('shops', [ProductController::class, 'shops'])->name('shops');
            Route::put('new-products-scope', [ProductController::class, 'newProductsScope'])->name('new-products-scope');
            Route::post('departments', [CatalogueGroupController::class, 'storeDepartment'])->name('departments.store');
            Route::put('departments/{department}', [CatalogueGroupController::class, 'updateDepartment'])->name('departments.update')->whereUlid('department');
            Route::delete('departments/{department}', [CatalogueGroupController::class, 'destroyDepartment'])->name('departments.destroy')->whereUlid('department');
            Route::post('categories', [CatalogueGroupController::class, 'storeCategory'])->name('categories.store');
            Route::put('categories/{category}', [CatalogueGroupController::class, 'updateCategory'])->name('categories.update')->whereUlid('category');
            Route::delete('categories/{category}', [CatalogueGroupController::class, 'destroyCategory'])->name('categories.destroy')->whereUlid('category');
            Route::get('imports', [ProductImportController::class, 'index'])->name('imports.index');
            Route::get('imports/template', [ProductImportController::class, 'template'])->name('imports.template');
            // Every product as a CSV in the import's own columns (backup, spreadsheet edits, or another business).
            Route::get('export', [ProductImportController::class, 'export'])->name('export')->middleware('throttle:10,1');
            Route::post('imports', [ProductImportController::class, 'store'])->name('imports.store');
            Route::get('imports/{import}', [ProductImportController::class, 'show'])->name('imports.show')->whereUlid('import');
            Route::post('imports/{import}/preview', [ProductImportController::class, 'preview'])->name('imports.preview')->whereUlid('import');
            Route::post('imports/{import}/apply', [ProductImportController::class, 'apply'])->name('imports.apply')->whereUlid('import');
            // Starter catalogue and barcode lookup (gap #7): add from the SSPOS master catalogue, the onboarding starter
            // pack, barcode lookup for the product form, and sharing unknown barcodes (anonymous; opt-out).
            Route::get('catalogue', [CatalogueController::class, 'index'])->name('catalogue.index');
            Route::post('catalogue', [CatalogueController::class, 'add'])->name('catalogue.add');
            Route::get('catalogue/lookup', [CatalogueController::class, 'lookup'])->name('catalogue.lookup');
            Route::put('catalogue/sharing', [CatalogueController::class, 'sharing'])->name('catalogue.sharing');
            Route::get('starter', [CatalogueController::class, 'starter'])->name('starter');
            Route::post('starter', [CatalogueController::class, 'addStarter'])->name('starter.add');
        });
        Route::get('{product}', [ProductController::class, 'show'])->name('show')->whereUlid('product')->middleware('company.can:catalogue.view');
    });

    // Module 4.5: suppliers, payment types and reasons, till staff (PINs, fobs) and till role permissions. Owner and
    // manager; a one-shop user may look but not change (CompanyWideWriteRequest).
    Route::prefix('suppliers')->name('suppliers.')->middleware('company.can:suppliers.manage')->group(function () {
        Route::get('/', [SupplierController::class, 'index'])->name('index');
        Route::get('create', [SupplierController::class, 'create'])->name('create');
        Route::post('/', [SupplierController::class, 'store'])->name('store')->middleware('throttle:60,1');
        Route::get('{supplier}/edit', [SupplierController::class, 'edit'])->name('edit')->whereUlid('supplier');
        Route::put('{supplier}', [SupplierController::class, 'update'])->name('update')->whereUlid('supplier')->middleware('throttle:60,1');
        Route::delete('{supplier}', [SupplierController::class, 'destroy'])->name('destroy')->whereUlid('supplier')->middleware('throttle:60,1');
    });
    Route::middleware('company.can:settings.manage')->group(function () {
        Route::get('payment-types', [TillListController::class, 'paymentTypes'])->name('payment-types.index');
        Route::post('payment-types', [TillListController::class, 'storePaymentType'])->name('payment-types.store')->middleware('throttle:60,1');
        Route::put('payment-types/{paymentType}', [TillListController::class, 'updatePaymentType'])->name('payment-types.update')->whereUlid('paymentType')->middleware('throttle:60,1');
        Route::delete('payment-types/{paymentType}', [TillListController::class, 'destroyPaymentType'])->name('payment-types.destroy')->whereUlid('paymentType')->middleware('throttle:60,1');
        Route::get('reasons', [TillListController::class, 'reasons'])->name('reasons.index');
        Route::post('reasons', [TillListController::class, 'storeReason'])->name('reasons.store')->middleware('throttle:60,1');
        Route::put('reasons/{reason}', [TillListController::class, 'updateReason'])->name('reasons.update')->whereUlid('reason')->middleware('throttle:60,1');
        Route::delete('reasons/{reason}', [TillListController::class, 'destroyReason'])->name('reasons.destroy')->whereUlid('reason')->middleware('throttle:60,1');
    });
    // Module 7.8: the user's own alert emails and the notifications bell. Every member (alert types follow the role).
    Route::get('settings/notifications', [NotificationSettingsController::class, 'edit'])->name('notifications.settings');
    Route::put('settings/notifications', [NotificationSettingsController::class, 'update'])->name('notifications.settings.update')->middleware('throttle:30,1');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index')->middleware('throttle:120,1');
    Route::post('notifications/read', [NotificationController::class, 'read'])->name('notifications.read')->middleware('throttle:60,1');
    // Module 4.9: till settings for every shop or one shop (§10.3). A one-shop user: their own shop only.
    Route::prefix('settings')->name('settings.')->middleware('company.can:settings.manage')->group(function () {
        Route::get('/', [ShopSettingsController::class, 'index'])->name('index');
        Route::put('/', [ShopSettingsController::class, 'update'])->name('update')->middleware('throttle:60,1');
    });
    // Module 5.6: staff time, read only (clock events, timesheets and payroll CSV, rota). staff.view; one-shop: their shop.
    Route::prefix('staff/time')->name('staff.time.')->middleware('company.can:staff.view')->group(function () {
        Route::get('/', [StaffTimeController::class, 'clock'])->name('clock');
        Route::get('timesheets', [StaffTimeController::class, 'timesheets'])->name('timesheets');
        Route::get('timesheets/export', [StaffTimeController::class, 'export'])->name('export')->middleware('throttle:20,1');
        Route::get('rota', [StaffTimeController::class, 'rota'])->name('rota');
    });
    Route::prefix('staff')->name('staff.')->middleware('company.can:staff.manage')->group(function () {
        Route::get('/', [StaffController::class, 'index'])->name('index');
        Route::get('create', [StaffController::class, 'create'])->name('create');
        Route::post('/', [StaffController::class, 'store'])->name('store')->middleware('throttle:30,1');
        Route::get('roles', [StaffController::class, 'roles'])->name('roles');
        Route::put('roles/{role}', [StaffController::class, 'updateRole'])->name('roles.update')->whereUlid('role')->middleware('throttle:60,1');
        Route::get('{staff}/edit', [StaffController::class, 'edit'])->name('edit')->whereUlid('staff');
        Route::put('{staff}', [StaffController::class, 'update'])->name('update')->whereUlid('staff')->middleware('throttle:60,1');
        Route::put('{staff}/pin', [StaffController::class, 'pin'])->name('pin')->whereUlid('staff')->middleware('throttle:10,1');
        Route::put('{staff}/fob', [StaffController::class, 'fob'])->name('fob')->whereUlid('staff')->middleware('throttle:30,1');
        Route::delete('{staff}', [StaffController::class, 'destroy'])->name('destroy')->whereUlid('staff')->middleware('throttle:60,1');
    });

    // Module 7.7: privacy (UK GDPR), owner only (privacy.manage): data requests, a customer's data export (ZIP, never
    // kept) and erasure (anonymise), data retention. Every action is audited.
    Route::prefix('privacy')->name('privacy.')->middleware('company.can:privacy.manage')->group(function () {
        Route::get('/', [PrivacyController::class, 'index'])->name('index');
        Route::put('settings', [PrivacyController::class, 'updateSettings'])->name('settings.update')->middleware('throttle:30,1');
        Route::post('retention/apply', [PrivacyController::class, 'applyRetention'])->name('retention.apply')->middleware('throttle:5,1');
        Route::get('customers/{customer}/export', [PrivacyController::class, 'export'])->name('customers.export')->whereUlid('customer')->middleware('throttle:10,1');
        Route::post('customers/{customer}/anonymise', [PrivacyController::class, 'anonymise'])->name('customers.anonymise')->whereUlid('customer')->middleware('throttle:10,1');
        Route::post('requests/{dataRequest}/till-done', [PrivacyController::class, 'tillDone'])->name('requests.till-done')->whereUlid('dataRequest')->middleware('throttle:30,1');
    });

    // Module 4.4: customers, their ledger across shops, statements (screen, PDF, email) and marketing consent. Read:
    // customers.view; add / edit details: customers.manage (a one-shop user may look only, CustomerRequest).
    Route::prefix('customers')->name('customers.')->group(function () {
        Route::middleware('company.can:customers.manage')->group(function () {
            Route::get('create', [CustomerController::class, 'create'])->name('create');
            Route::post('/', [CustomerController::class, 'store'])->name('store')->middleware('throttle:60,1');
            Route::put('{customer}', [CustomerController::class, 'update'])->name('update')->whereUlid('customer')->middleware('throttle:60,1');
            Route::post('{customer}/statement/email', [CustomerController::class, 'emailStatement'])->name('statement.email')->whereUlid('customer')->middleware('throttle:10,1');
        });
        Route::middleware('company.can:customers.view')->group(function () {
            Route::get('/', [CustomerController::class, 'index'])->name('index');
            Route::get('{customer}', [CustomerController::class, 'show'])->name('show')->whereUlid('customer');
            Route::get('{customer}/statement', [CustomerController::class, 'statement'])->name('statement')->whereUlid('customer');
            Route::get('{customer}/statement/pdf', [CustomerController::class, 'statementPdf'])->name('statement.pdf')->whereUlid('customer')->middleware('throttle:30,1');
        });
    });

    // Module 4.6: sales and receipts, read only (the tills' rows); CSV export streamed, or queued when large. sales.view;
    // a one-shop user sees only their shop.
    Route::prefix('sales')->name('sales.')->middleware('company.can:sales.view')->group(function () {
        Route::get('/', [SaleController::class, 'index'])->name('index');
        Route::get('export', [SaleController::class, 'export'])->name('export')->middleware('throttle:10,1');
        Route::get('exports/{export}', [SaleController::class, 'download'])->name('exports.download')->whereUlid('export')->middleware('throttle:30,1');
        Route::get('{sale}', [SaleController::class, 'show'])->name('show')->whereAlphaNumeric('sale');
    });

    // Module 5.4: cash and Z, read only (the tills' rows, day locks included). cash.view; a one-shop user: their shop.
    Route::prefix('cash')->name('cash.')->middleware('company.can:cash.view')->group(function () {
        Route::get('/', [CashController::class, 'index'])->name('index');
        Route::get('shifts/{shift}', [CashController::class, 'shift'])->name('shifts.show')->whereAlphaNumeric('shift');
        Route::get('z', [CashController::class, 'zReports'])->name('z.index');
        Route::get('z/{zReport}', [CashController::class, 'zReport'])->name('z.show')->whereAlphaNumeric('zReport');
        Route::get('banking', [CashController::class, 'banking'])->name('banking');
        Route::get('counts', [CashController::class, 'counts'])->name('counts');
        Route::get('cards', [CashController::class, 'cards'])->name('cards');
        Route::get('days', [CashController::class, 'days'])->name('days');
        Route::get('alerts', [CashController::class, 'alerts'])->name('alerts');
    });

    // Module 5.5: accounts and VAT, read only (the tills' accounts, journals, expenses, VAT returns, fixed assets).
    // accounts.view; a one-shop user: their shop.
    Route::prefix('accounts')->name('accounts.')->middleware('company.can:accounts.view')->group(function () {
        Route::get('/', [AccountsController::class, 'index'])->name('index');
        Route::get('journals', [AccountsController::class, 'journals'])->name('journals.index');
        Route::get('journals/{entry}', [AccountsController::class, 'journal'])->name('journals.show')->whereAlphaNumeric('entry');
        Route::get('trial-balance', [AccountsController::class, 'trialBalance'])->name('trial-balance');
        Route::get('profit-and-loss', [AccountsController::class, 'profitAndLoss'])->name('profit-and-loss');
        Route::get('balance-sheet', [AccountsController::class, 'balanceSheet'])->name('balance-sheet');
        Route::get('expenses', [AccountsController::class, 'expenses'])->name('expenses');
        // The HMRC VAT return (boxes 1–9) is UK-only: 404 where the country profile has `vatReturn` off (Pakistan P3).
        Route::middleware('country.feature:vatReturn')->group(function () {
            Route::get('vat', [AccountsController::class, 'vat'])->name('vat');
            Route::get('vat/print', [AccountsController::class, 'vatPrint'])->name('vat.print');
            Route::get('vat/csv', [AccountsController::class, 'vatCsv'])->name('vat.csv')->middleware('throttle:30,1');
        });
        Route::get('fixed-assets', [AccountsController::class, 'fixedAssets'])->name('fixed-assets');
        // Gap #8: journals for Xero, QuickBooks and Sage (accounts.export: owner and accountant), preview and CSV, and
        // the account / VAT code mapping per package.
        Route::prefix('export')->name('export.')->middleware('company.can:accounts.export')->group(function () {
            Route::get('/', [AccountingExportController::class, 'index'])->name('index');
            Route::get('download', [AccountingExportController::class, 'download'])->name('download')->middleware('throttle:30,1');
            Route::get('mappings', [AccountingExportController::class, 'mappings'])->name('mappings');
            Route::put('mappings', [AccountingExportController::class, 'updateMappings'])->name('mappings.update')->middleware('throttle:30,1');
        });
    });

    // Module 5.1: stock (the tills' rows, read only): on hand, movements, stock takes, valuation, dates and wastage.
    // stock.view; a product's own stock levels (Product is hub-owned): stock.manage. A one-shop user sees only their shop.
    Route::prefix('stock')->name('stock.')->middleware('company.can:stock.view')->group(function () {
        Route::get('/', [StockController::class, 'index'])->name('index');
        Route::get('movements', [StockController::class, 'movements'])->name('movements');
        Route::get('valuation', [StockController::class, 'valuation'])->name('valuation');
        Route::get('expiry', [StockController::class, 'expiry'])->name('expiry');
        Route::get('takes', [StockTakeController::class, 'index'])->name('takes.index');
        Route::get('takes/{take}', [StockTakeController::class, 'show'])->name('takes.show')->whereAlphaNumeric('take');
        Route::get('products/{product}', [StockController::class, 'product'])->name('products.show')->whereAlphaNumeric('product');
        Route::put('products/{product}/levels', [StockController::class, 'updateLevels'])->name('products.levels')->whereAlphaNumeric('product')
            ->middleware(['company.can:stock.manage', 'throttle:60,1']);
    });

    // Module 5.2: purchasing, read only (the shops' orders, deliveries, invoices, credits, returns, payments, rebates,
    // supplier statements): purchasing.view; a one-shop user sees only their shop. Head-office orders for a shop:
    // purchasing.manage and every shop (HeadOfficeOrderRequest).
    Route::prefix('purchasing')->name('purchasing.')->middleware('company.can:purchasing.view')->group(function () {
        Route::middleware('company.can:purchasing.manage')->group(function () {
            Route::get('orders/create', [HeadOfficeOrderController::class, 'create'])->name('orders.create');
            Route::post('orders', [HeadOfficeOrderController::class, 'store'])->name('orders.store')->middleware('throttle:60,1');
            Route::get('orders/{order}/edit', [HeadOfficeOrderController::class, 'edit'])->name('orders.edit')->whereUlid('order');
            Route::put('orders/{order}', [HeadOfficeOrderController::class, 'update'])->name('orders.update')->whereUlid('order')->middleware('throttle:60,1');
            Route::post('orders/{order}/send', [HeadOfficeOrderController::class, 'send'])->name('orders.send')->whereUlid('order')->middleware('throttle:60,1');
            Route::post('orders/{order}/cancel', [HeadOfficeOrderController::class, 'cancel'])->name('orders.cancel')->whereUlid('order')->middleware('throttle:60,1');

            // Module 6.5: invoice import (changes need the plan feature assist_invoice_scan: InvoiceImportRequest).
            Route::prefix('invoices/import')->name('invoices.import.')->group(function () {
                Route::get('/', [InvoiceImportController::class, 'index'])->name('index');
                Route::post('/', [InvoiceImportController::class, 'store'])->name('store')->middleware('throttle:20,1');
                Route::get('{import}', [InvoiceImportController::class, 'show'])->name('show')->whereUlid('import');
                Route::get('{import}/file', [InvoiceImportController::class, 'file'])->name('file')->whereUlid('import')->middleware('throttle:60,1');
                Route::put('{import}', [InvoiceImportController::class, 'update'])->name('update')->whereUlid('import')->middleware('throttle:60,1');
                Route::post('{import}/confirm', [InvoiceImportController::class, 'confirm'])->name('confirm')->whereUlid('import')->middleware('throttle:30,1');
                Route::post('{import}/retry', [InvoiceImportController::class, 'retry'])->name('retry')->whereUlid('import')->middleware('throttle:10,1');
                Route::post('{import}/discard', [InvoiceImportController::class, 'discard'])->name('discard')->whereUlid('import')->middleware('throttle:30,1');
            });

            // Module 6.4: draft one order per shop and supplier from the reorder suggestions (every shop only).
            Route::post('suggestions/orders', [ReorderSuggestionController::class, 'store'])->name('suggestions.store')->middleware('throttle:30,1');
        });
        // Module 6.4: reorder suggestions (a one-shop user: their shop) and the optional AI note (ai.use).
        Route::get('suggestions', [ReorderSuggestionController::class, 'index'])->name('suggestions.index');
        Route::post('suggestions/note', [ReorderSuggestionController::class, 'note'])->name('suggestions.note')->middleware(['company.can:ai.use', 'throttle:10,1']);
        Route::get('/', [PurchasingController::class, 'home'])->name('home');
        Route::get('orders/{order}', [PurchasingController::class, 'order'])->name('orders.show')->whereUlid('order');
        Route::get('statements', [PurchasingController::class, 'statements'])->name('statements.index');
        Route::get('statements/{supplier}', [PurchasingController::class, 'statement'])->name('statements.show')->whereUlid('supplier');
        Route::get('{kind}', [PurchasingController::class, 'index'])->name('index')
            ->whereIn('kind', ['orders', 'deliveries', 'invoices', 'credit-notes', 'returns', 'payments', 'rebates']);
        Route::get('{kind}/{document}', [PurchasingController::class, 'document'])->name('documents.show')
            ->whereIn('kind', ['deliveries', 'invoices', 'credit-notes', 'returns'])->whereUlid('document');
    });

    // Module 5.3: stock transfers between shops, read only (the shops own them; ownership.json has no portal draft for
    // them): transfers.view; a one-shop user sees transfers from or to their shop only. CSVs are throttled.
    Route::prefix('transfers')->name('transfers.')->middleware('company.can:transfers.view')->group(function () {
        Route::get('/', [TransferController::class, 'index'])->name('index');
        Route::get('export', [TransferController::class, 'export'])->name('export')->middleware('throttle:30,1');
        Route::get('discrepancies', [TransferController::class, 'discrepancies'])->name('discrepancies');
        Route::get('discrepancies/export', [TransferController::class, 'discrepanciesExport'])->name('discrepancies.export')->middleware('throttle:30,1');
        Route::get('{transfer}', [TransferController::class, 'show'])->name('show')->whereUlid('transfer');
    });

    // Module 5.8: newspapers and magazines. Read: news.view (titles, the shops' deliveries, returns and credits,
    // vouchers, weekly summary); a one-shop user sees only their shop. Titles: news.manage; a title for every shop
    // needs a user of every shop (NewsTitleRequest).
    Route::prefix('news')->name('news.')->middleware('company.can:news.view')->group(function () {
        Route::middleware('company.can:news.manage')->group(function () {
            Route::get('titles/create', [NewsTitleController::class, 'create'])->name('titles.create');
            Route::post('titles', [NewsTitleController::class, 'store'])->name('titles.store')->middleware('throttle:60,1');
            Route::get('titles/{title}/edit', [NewsTitleController::class, 'edit'])->name('titles.edit')->whereUlid('title');
            Route::put('titles/{title}', [NewsTitleController::class, 'update'])->name('titles.update')->whereUlid('title')->middleware('throttle:60,1');
            Route::post('titles/{title}/archive', [NewsTitleController::class, 'archive'])->name('titles.archive')->whereUlid('title')->middleware('throttle:60,1');
            Route::post('titles/{title}/restore', [NewsTitleController::class, 'restore'])->name('titles.restore')->whereUlid('title')->middleware('throttle:60,1');
        });
        Route::get('/', [NewsController::class, 'home'])->name('home');
        Route::get('summary', [NewsController::class, 'summary'])->name('summary');
        Route::get('deliveries/{delivery}', [NewsController::class, 'delivery'])->name('deliveries.show')->whereUlid('delivery');
        Route::get('{kind}', [NewsController::class, 'index'])->name('index')->whereIn('kind', ['titles', 'deliveries', 'returns', 'vouchers']);
    });

    // Module 5.7: compliance. Read only (the tills' rows) except product recalls, hub-owned: raised and their text edited
    // with compliance.manage and every shop (closed / reopened at a till). compliance.view; a one-shop user sees their shop only.
    Route::prefix('compliance')->name('compliance.')->middleware('company.can:compliance.view')->group(function () {
        Route::get('/', [ComplianceController::class, 'index'])->name('index');
        Route::get('age-checks', [ComplianceController::class, 'ageChecks'])->name('age-checks');
        Route::get('incidents', [ComplianceController::class, 'incidents'])->name('incidents');
        Route::get('incidents/{incident}', [ComplianceController::class, 'incident'])->name('incidents.show')->whereAlphaNumeric('incident');
        Route::get('training', [ComplianceController::class, 'training'])->name('training');
        Route::get('diary', [ComplianceController::class, 'diary'])->name('diary');
        Route::get('licences', [ComplianceController::class, 'licences'])->name('licences');
        Route::get('exceptions', [ComplianceController::class, 'exceptions'])->name('exceptions');
        Route::get('recalls', [ComplianceController::class, 'recalls'])->name('recalls');
        Route::get('recalls/{recall}', [ComplianceController::class, 'recall'])->name('recalls.show')->whereAlphaNumeric('recall');
        Route::middleware(['company.can:compliance.manage', 'throttle:30,1'])->group(function () {
            Route::post('recalls', [ProductRecallController::class, 'store'])->name('recalls.store');
            Route::put('recalls/{recall}', [ProductRecallController::class, 'update'])->name('recalls.update')->whereAlphaNumeric('recall');
        });
    });

    // Module 4.7: shops and tills (licences read only, till health), shop and business details, "Ask for more tills".
    // Read: shops.view; shop edits and requests: shops.manage; business details: business.manage (owner).
    Route::prefix('shops')->name('shops.')->middleware('company.can:shops.view')->group(function () {
        Route::get('/', [ShopController::class, 'index'])->name('index');
        Route::get('business', [ShopController::class, 'business'])->name('business');
        Route::put('business', [ShopController::class, 'updateBusiness'])->name('business.update')->middleware(['company.can:business.manage', 'throttle:30,1']);
        Route::post('requests', [ShopController::class, 'request'])->name('requests.store')->middleware(['company.can:shops.manage', 'throttle:10,1']);
        Route::get('{branch}', [ShopController::class, 'show'])->name('show')->whereUlid('branch');
        Route::put('{branch}', [ShopController::class, 'update'])->name('update')->whereUlid('branch')->middleware(['company.can:shops.manage', 'throttle:30,1']);
    });

    // Module 4.3: shop prices (a new BranchPrice row per change; "every shop" = the business price), the tills' price
    // change batches (read-only) and offers. Read: catalogue.view; change: prices.manage / promotions.manage. A one-shop
    // user changes only their own shop's prices and offers (the form requests).
    Route::prefix('prices')->name('prices.')->group(function () {
        Route::middleware('company.can:catalogue.view')->group(function () {
            Route::get('/', [PriceController::class, 'index'])->name('index');
            Route::get('changes', [PriceController::class, 'changes'])->name('changes');
            Route::get('{product}', [PriceController::class, 'show'])->name('show')->whereUlid('product');
        });
        Route::middleware(['company.can:prices.manage', 'throttle:120,1'])->group(function () {
            Route::post('{product}/shop', [PriceController::class, 'setShop'])->name('shop.store')->whereUlid('product');
            Route::post('{product}/shop/end', [PriceController::class, 'endShop'])->name('shop.end')->whereUlid('product');
            Route::post('{product}/every-shop', [PriceController::class, 'everyShop'])->name('every-shop')->whereUlid('product');
            Route::post('rows/{row}/cancel', [PriceController::class, 'cancel'])->name('rows.cancel')->whereUlid('row');
        });
    });
    Route::prefix('promotions')->name('promotions.')->group(function () {
        Route::get('/', [PromotionController::class, 'index'])->name('index')->middleware('company.can:catalogue.view');
        Route::middleware(['company.can:promotions.manage', 'throttle:120,1'])->group(function () {
            Route::get('create', [PromotionController::class, 'create'])->name('create');
            Route::post('/', [PromotionController::class, 'store'])->name('store');
            Route::put('{promotion}', [PromotionController::class, 'update'])->name('update')->whereUlid('promotion');
            Route::post('{promotion}/end', [PromotionController::class, 'end'])->name('end')->whereUlid('promotion');
        });
        Route::get('{promotion}', [PromotionController::class, 'edit'])->name('edit')->whereUlid('promotion')->middleware('company.can:catalogue.view');
    });

    // Gap #6: shelf-edge labels (portal-only queue per shop, filled by price/offer changes or by hand; preview, PDF,
    // templates). labels.print; a one-shop user works only on their own shop (the requests).
    Route::prefix('labels')->name('labels.')->middleware('company.can:labels.print')->group(function () {
        Route::get('/', [LabelController::class, 'index'])->name('index');
        Route::get('products', [LabelController::class, 'products'])->name('products')->middleware('throttle:120,1');
        Route::middleware('throttle:60,1')->group(function () {
            Route::post('queue', [LabelController::class, 'queue'])->name('queue');
            Route::post('printed', [LabelController::class, 'printed'])->name('printed');
            Route::post('remove', [LabelController::class, 'remove'])->name('remove');
            Route::post('copies', [LabelController::class, 'copies'])->name('copies');
            Route::post('preview', [LabelController::class, 'preview'])->name('preview');
            Route::post('pdf', [LabelController::class, 'pdf'])->name('pdf');
            Route::post('templates', [LabelController::class, 'storeTemplate'])->name('templates.store');
            Route::put('templates/{template}', [LabelController::class, 'updateTemplate'])->name('templates.update')->whereUlid('template');
            Route::delete('templates/{template}', [LabelController::class, 'destroyTemplate'])->name('templates.destroy')->whereUlid('template');
        });
    });

    // Module 5.9: opening hours (portal-kept, sent as the shop.trading_hours setting, used by Till health), the tills'
    // special days and seasonal events (read only) and an event against last year. calendar.manage; one-shop: own shop.
    Route::prefix('calendar')->name('calendar.')->middleware('company.can:calendar.manage')->group(function () {
        Route::get('/', [CalendarController::class, 'hours'])->name('hours');
        Route::put('hours/{branch}', [CalendarController::class, 'updateHours'])->name('hours.update')->whereUlid('branch')->middleware('throttle:30,1');
        Route::get('special-days', [CalendarController::class, 'specialDays'])->name('special-days');
        Route::get('events', [CalendarController::class, 'events'])->name('events');
        Route::get('events/{event}', [CalendarController::class, 'event'])->name('events.show')->whereAlphaNumeric('event');
    });

    // Module 5.10: pharmacy (dispensing read only; medicine classes are hub-owned: catalogue.manage, not one-shop) and
    // parcels (read only). Businesses that do not use them get 404 (ServiceModules), and so does every business where
    // the country profile hides pharmacy (P10, PK).
    Route::prefix('pharmacy')->name('pharmacy.')->middleware(['country.feature:pharmacy', 'company.can:pharmacy.view'])->group(function () {
        Route::get('/', [PharmacyController::class, 'dispensing'])->name('dispensing');
        Route::get('medicines', [PharmacyController::class, 'medicines'])->name('medicines');
        Route::middleware(['company.can:catalogue.manage', 'throttle:60,1'])->group(function () {
            Route::put('medicines/{product}', [PharmacyController::class, 'saveMedicine'])->name('medicines.save')->whereAlphaNumeric('product');
            Route::delete('medicines/{product}', [PharmacyController::class, 'removeMedicine'])->name('medicines.remove')->whereAlphaNumeric('product');
        });
    });
    Route::get('parcels', [ParcelController::class, 'index'])->name('parcels.index')->middleware('company.can:parcels.view');

    // Dry Cleaner D2 (docs/drycleaner.md): tickets, production, alterations, uncollected goods and claims, read only (the
    // shops' tills write every row). drycleaning.view; 404 for a business without a dry cleaner shop (DryCleaningController).
    Route::prefix('dry-cleaning')->name('drycleaning.')->middleware('company.can:drycleaning.view')->group(function () {
        Route::get('/', [DryCleaningController::class, 'tickets'])->name('tickets');
        Route::get('tickets/{ticket}', [DryCleaningController::class, 'ticket'])->name('ticket')->whereUlid('ticket');
        Route::get('production', [DryCleaningController::class, 'production'])->name('production');
        Route::get('alterations', [DryCleaningController::class, 'alterations'])->name('alterations');
        Route::get('uncollected', [DryCleaningController::class, 'uncollected'])->name('uncollected');
        Route::get('claims', [DryCleaningController::class, 'claims'])->name('claims');
        // D5a: requests to the shops' tills (the till does the work and answers); cancel while waiting.
        Route::get('requests', [DryCleaningRequestsController::class, 'index'])->name('requests');
        Route::post('tickets/{ticket}/requests', [DryCleaningTicketRequestsController::class, 'store'])->name('ticket.requests.store')
            ->whereUlid('ticket')->middleware(['company.can:drycleaning.manage', 'throttle:30,1']);
        Route::post('requests', [DryCleaningShopRequestsController::class, 'store'])->name('requests.store')
            ->middleware(['company.can:drycleaning.manage', 'throttle:30,1']);
        Route::post('requests/{portalRequest}/cancel', [DryCleaningRequestsController::class, 'cancel'])->name('requests.cancel')
            ->whereAlphaNumeric('portalRequest')->middleware(['company.can:drycleaning.manage', 'throttle:60,1']);
        // D3: the price list (items and upcharges), hub-owned and sent to the dry cleaner's tills; changes need
        // drycleaning.manage and are never a one-shop user's (CompanyWideWriteRequest).
        Route::get('price-list', [DryCleaningPriceListController::class, 'index'])->name('price-list');
        Route::get('accounts', [DryCleaningAccountsController::class, 'index'])->name('accounts');
        Route::middleware(['company.can:drycleaning.manage', 'throttle:60,1'])->group(function () {
            Route::post('accounts', [DryCleaningAccountsController::class, 'storeAccount'])->name('accounts.store');
            Route::put('accounts/{account}', [DryCleaningAccountsController::class, 'updateAccount'])->name('accounts.update')->whereAlphaNumeric('account');
            Route::post('account-price-lists', [DryCleaningAccountsController::class, 'storePriceList'])->name('account-price-lists.store');
            Route::put('account-price-lists/{list}', [DryCleaningAccountsController::class, 'updatePriceList'])->name('account-price-lists.update')->whereAlphaNumeric('list');
            Route::put('compensation', [DryCleaningListsController::class, 'compensation'])->name('compensation.update');
            Route::put('customers/{customer}/preferences', [DryCleaningListsController::class, 'preferences'])->name('preferences.update')->whereUlid('customer');
        });
        Route::get('settings', [DryCleaningSettingsController::class, 'show'])->name('settings');
        Route::put('settings/{shop}', [DryCleaningSettingsController::class, 'update'])->name('settings.update')->whereUlid('shop')
            ->middleware(['company.can:drycleaning.manage', 'throttle:30,1']);
        Route::middleware(['company.can:drycleaning.manage', 'throttle:60,1'])->group(function () {
            Route::post('price-list/items', [DryCleaningPriceListController::class, 'storeItem'])->name('items.store');
            Route::put('price-list/items/{product}', [DryCleaningPriceListController::class, 'updateItem'])->name('items.update')->whereAlphaNumeric('product');
            Route::post('price-list/items/{product}/archive', [DryCleaningPriceListController::class, 'archiveItem'])->name('items.archive')->whereAlphaNumeric('product');
            Route::post('price-list/items/{product}/restore', [DryCleaningPriceListController::class, 'restoreItem'])->name('items.restore')->whereAlphaNumeric('product');
            Route::post('price-list/upcharges', [DryCleaningPriceListController::class, 'storeUpcharge'])->name('upcharges.store');
            Route::put('price-list/upcharges/{upcharge}', [DryCleaningPriceListController::class, 'updateUpcharge'])->name('upcharges.update')->whereAlphaNumeric('upcharge');
            Route::post('price-list/starter', [DryCleaningPriceListController::class, 'starter'])->name('starter')->middleware('throttle:6,1');
        });
    });

    // Salon W3b (docs/salon.md): stylists' calendar feeds and online booking requests (read only). Owner and manager;
    // 404 unless SALON_ONLINE is on and the business has a salon shop (EnsureSalonOnline). Feed changes reply in JSON.
    Route::prefix('salon')->name('salon.')->middleware(['company.can:salon.manage', EnsureSalonOnline::class])->group(function () {
        Route::get('/', [SalonController::class, 'index'])->name('index');
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('feeds', [SalonController::class, 'issueFeed'])->name('feeds.issue');
            Route::delete('feeds/{feed}', [SalonController::class, 'revokeFeed'])->name('feeds.revoke')->whereUlid('feed');
        });
    });

    // Module 6.6: unusual activity (anomaly findings). reports.view; staff-level findings for owners and managers only,
    // a one-shop user their shop (AnomalyVisibility). Status changes: owners and managers; explanation: ai.use.
    Route::prefix('anomalies')->name('anomalies.')->middleware('company.can:reports.view')->group(function () {
        Route::get('/', [AnomalyController::class, 'index'])->name('index');
        Route::get('{anomaly}', [AnomalyController::class, 'show'])->name('show')->whereUlid('anomaly');
        Route::put('{anomaly}/status', [AnomalyController::class, 'status'])->name('status')->whereUlid('anomaly')->middleware('throttle:60,1');
        Route::post('{anomaly}/explain', [AnomalyController::class, 'explain'])->name('explain')->whereUlid('anomaly')->middleware(['company.can:ai.use', 'throttle:10,1']);
    });

    // Online store OS-4: the online orders board, an order's page and pick list, moving orders on and the "Taking
    // orders" switch. 404 while the online store is switched off; orders.online (audit OSA-32: staff work orders without
    // building the store; the board's "Taking orders" switch is order work too); a one-shop user: own shop's orders.
    // Audit OSA-5: the board and order pages stay open while the business still has orders to finish, even after the
    // add-on, cloud sync or plan goes off (EnsureOnlineOrdersReachable); only new orders stop. OS-9 / OSA-18, 21, 22:
    // undo the last move, change a line, send the customer their order link again.
    Route::prefix('online-orders')->name('online-orders.')->middleware([EnsureOnlineOrdersReachable::class, 'company.can:orders.online'])
        ->controller(OnlineOrderController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('taking', 'taking')->name('taking')->middleware('throttle:30,1');
            Route::get('{order}', 'show')->name('show')->whereUlid('order');
            Route::get('{order}/pick-list', 'pickList')->name('pick-list')->whereUlid('order');
            Route::post('{order}/status', 'status')->name('status')->whereUlid('order')->middleware('throttle:120,1');
            Route::post('{order}/undo', 'undo')->name('undo')->whereUlid('order')->middleware('throttle:60,1');
            Route::post('{order}/lines/{line}', 'line')->name('line')->whereUlid('order')->whereUlid('line')->middleware('throttle:120,1');
            Route::post('{order}/resend-link', 'resend')->name('resend')->whereUlid('order')->middleware('throttle:10,1');
        });
    // Online store OS-3 (docs/online-store.md): store builder, collection shops and products shown online. store.manage;
    // 404 while the online store is off (EnsureOnlineStoreOn). A one-shop user may look; they change only their own shop.
    Route::prefix('online-store')->name('online-store.')->middleware([EnsureOnlineStoreOn::class, 'company.can:store.manage'])->group(function () {
        Route::get('/', [OnlineStoreController::class, 'edit'])->name('edit');
        Route::get('shops', [OnlineStoreShopController::class, 'index'])->name('shops');
        Route::get('products', [OnlineProductController::class, 'index'])->name('products');
        Route::get('delivery', [OnlineStoreDeliveryController::class, 'index'])->name('delivery');
        // OS-11 (audit OSA-2): trader details and the shop's own text for the contact, privacy, terms and cookies pages.
        Route::get('legal', [OnlineStoreLegalController::class, 'edit'])->name('legal');
        Route::put('legal', [OnlineStoreLegalController::class, 'update'])->name('legal.update')->middleware('throttle:30,1');
        // OS-10: the Emails tab (sender, Reply-To, the store's own SMTP server, test email, previews).
        Route::get('emails', [OnlineStoreEmailController::class, 'edit'])->name('emails');
        Route::get('emails/preview/{template}', [OnlineStoreEmailController::class, 'preview'])->name('emails.preview')
            ->where('template', '[a-z0-9-]{1,60}')->middleware('throttle:120,1');
        Route::put('emails', [OnlineStoreEmailController::class, 'update'])->name('emails.update')->middleware('throttle:30,1');
        Route::post('emails/test', [OnlineStoreEmailController::class, 'test'])->name('emails.test')->middleware('throttle:5,10');
        // OS-8: the builder's product picker (JSON) and the home banners.
        Route::get('product-search', [OnlineStoreBannerController::class, 'products'])->name('product-search')->middleware('throttle:120,1');
        Route::middleware('throttle:60,1')->group(function () {
            Route::post('banners', [OnlineStoreBannerController::class, 'store'])->name('banners.store');
            Route::put('banners/order', [OnlineStoreBannerController::class, 'order'])->name('banners.order');
            Route::post('banners/{banner}', [OnlineStoreBannerController::class, 'update'])->name('banners.update')->whereUlid('banner');
            Route::delete('banners/{banner}', [OnlineStoreBannerController::class, 'destroy'])->name('banners.destroy')->whereUlid('banner');
            Route::post('/', [OnlineStoreController::class, 'update'])->name('update');
            // OS-11: the store's aisles (departments or categories; order, shown, name, photo).
            Route::put('aisles', [OnlineStoreAisleController::class, 'update'])->name('aisles.update');
            Route::post('aisles/{aisle}/photo', [OnlineStoreAisleController::class, 'photo'])->name('aisles.photo')->whereAlphaNumeric('aisle');
            Route::delete('aisles/{aisle}/photo', [OnlineStoreAisleController::class, 'removePhoto'])->name('aisles.photo.remove')->whereAlphaNumeric('aisle');
            Route::put('live', [OnlineStoreController::class, 'live'])->name('live');
            Route::put('taking-orders', [OnlineStoreController::class, 'takingOrders'])->name('taking-orders');
            Route::put('shops/{branch}', [OnlineStoreShopController::class, 'update'])->name('shops.update')->whereAlphaNumeric('branch');
            Route::post('products/visibility', [OnlineProductController::class, 'visibility'])->name('products.visibility');
            Route::post('products/{product}', [OnlineProductController::class, 'update'])->name('products.update')->whereAlphaNumeric('product');
            // OS-9: delivery per shop, ways to pay, the store's DNA Payments account; OSA-13: closed days per shop.
            Route::put('delivery/shops/{branch}', [OnlineStoreDeliveryController::class, 'shop'])->name('delivery.shop')->whereAlphaNumeric('branch');
            Route::put('delivery/payments', [OnlineStoreDeliveryController::class, 'payments'])->name('delivery.payments');
            Route::put('delivery/dna', [OnlineStoreDeliveryController::class, 'dna'])->name('delivery.dna');
            Route::delete('delivery/dna', [OnlineStoreDeliveryController::class, 'removeDna'])->name('delivery.dna.remove');
            Route::post('shops/{branch}/closures', [OnlineStoreClosureController::class, 'store'])->name('closures.store')->whereAlphaNumeric('branch');
            Route::delete('shops/{branch}/closures/{closure}', [OnlineStoreClosureController::class, 'destroy'])->name('closures.destroy')
                ->whereAlphaNumeric('branch')->whereUlid('closure');
        });
    });

    // Module 4.8: reports (sales, products, refunds, discounts, VAT, payments, staff, hours, stock, shifts and Z), each
    // on screen, as CSV and printable. reports.view; a one-shop user sees only their shop (BusinessContext).
    Route::prefix('reports')->name('reports.')->middleware('company.can:reports.view')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('{report}', [ReportController::class, 'show'])->name('show');
        Route::get('{report}/export', [ReportController::class, 'export'])->name('export')->middleware('throttle:30,1');
        Route::get('{report}/print', [ReportController::class, 'print'])->name('print')->middleware('throttle:60,1');
    });
});

// Module 7.8: the signed unsubscribe link of an alert email (no sign-in needed). GET asks, POST turns the alert off.
Route::prefix('alerts/unsubscribe/{company}/{user}/{type}')->name('alerts.unsubscribe')
    ->where(['company' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}', 'user' => '[0-9]+', 'type' => '[A-Za-z]{3,32}'])->middleware(['signed', 'throttle:30,1'])->group(function () {
        Route::get('/', [AlertUnsubscribeController::class, 'show']);
        Route::post('/', [AlertUnsubscribeController::class, 'store'])->name('.store');
    });

// Module 4.1: the emailed invitation link. Guests and signed-in users (the invitee is not a member yet); the signature
// and token are checked by the controller. GET shows it, POST accepts, DELETE signs another account out ("Not you?").
Route::prefix('invitations/{invitation}/{token}')->name('invitations.')->where(['invitation' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}', 'token' => '[A-Za-z0-9]{20,100}'])
    ->middleware('throttle:30,1')->group(function () {
        Route::get('/', [InvitationAcceptController::class, 'show'])->name('show');
        Route::post('/', [InvitationAcceptController::class, 'accept'])->name('accept');
        Route::delete('/', [InvitationAcceptController::class, 'switchAccount'])->name('switch-account');
    });
