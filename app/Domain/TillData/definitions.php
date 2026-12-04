<?php

/*
|--------------------------------------------------------------------------
| Till entity store: hand-written overrides for `php artisan till:entities:generate`
|--------------------------------------------------------------------------
|
| The generator reads every <contract>/schemas/entities/*.schema.json, the ownership map in
| samples/ownership.json and this file, then writes the migrations, models, enums and EntityRegistry.
| Everything not listed here is inferred from the schema (see docs/till-data.md, "Overrides").
|
| Field names are the till's camelCase names. Column lists in `indexes` use the portal's snake_case columns.
| Custom behaviour belongs in hand-written traits listed under `traits`, never in generated files.
|
*/

use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\Tenancy\Models\Register;
use App\Domain\TillData\Concerns\SaleLineQueries;
use App\Domain\TillData\Concerns\SaleQueries;
use App\Domain\TillData\Concerns\ShopPriceRows;
use App\Domain\TillData\Concerns\StockMovementQueries;

return [
    // Till 0.1.85 pack (2026-11-08, W1): the released folder as the EPOS team sent it. Contract tests still validate
    // against v1.4.1 too (an older till's rows must keep passing); the 0.1.85 schemas are a superset of it.
    'contract' => 'docs/contracts/portal-api-0.1.85/docs/web-portal-api',

    /*
     * Packs that only add to the contract, oldest first; a later one's files win over the earlier ones' and the
     * contract's, every other file is read from the one before (Generator\ContractFiles).
     * - Salon / Barber (2026-11-08, W2): the till's `feat/salon-barber` branch, NOT released. 41 Salon* tables, new
     *   list values, settings keys. docs/salon.md.
     * - Dry Cleaner (2026-12-02, D1): released in till 0.1.89+. 28 DryClean* tables; its ownership.json is a superset
     *   of the salon pack's. docs/drycleaner.md.
     * - Dry Cleaner requests (2026-12-03, D5a): the till's `main`, NOT released yet. One hub-owned table,
     *   DryCleanPortalRequest (the portal asks, the shop's main till does it and answers). docs/drycleaner.md.
     */
    'overlays' => [
        'docs/contracts/salon-barber-2026-11-08/docs/web-portal-api',
        'docs/contracts/drycleaner-2026-12-02/docs/web-portal-api',
        'docs/contracts/drycleaner-2026-12-03/docs/web-portal-api',
    ],

    /*
     * Ownership the portal keeps although a pack's samples/ownership.json says otherwise. WorkshopOrder: the dry cleaner
     * pack lists it as `hub` (the BikeBook connector's `hubSent` row, contract proposal workshop-order); the portal keeps
     * it on the Workshop module's own tables and sends it with WorkshopOrderFeed, so the generated store treats it as
     * before (never stored here, never in the generic pull).
     */
    'ownershipPins' => ['WorkshopOrder' => 'local'],

    /*
     * The contract release this run writes migrations for. Migrations are additive: <prefix>00_create_till_<release>
     * _tables.php creates the tables earlier releases lack, <prefix>01_add_till_<release>_columns.php adds their
     * missing columns and indexes. database/till-schema.json records what each release's migrations made (v1.1:
     * the ten 2026_09_27_1100NN group migrations). For the next contract: new name and a later prefix.
     */
    'release' => ['name' => 'drycleaner-2026-12-03', 'migrationPrefix' => '2026_12_22_1000'],

    /* Entity groups: the order tables are created in. Every schema entity must be in exactly one group. */
    'groups' => [
        'catalogue' => [
            'Department', 'Category', 'Unit', 'VatRate', 'TaxRule', 'Product', 'ProductBarcode', 'ProductAlias',
            'ProductUnit', 'ProductSupplier', 'ProductRecall', 'ProductRecallBranchState', 'PriceHistory', 'ExchangeRate', 'BranchProduct',
            'PriceChangeBatch', 'PriceChangeLine', 'ScalePluItem', 'ShelfLabel', 'TopSellerTile', 'HighValueCountItem',
            'MedicineClassification', 'ProductAllergenMatrix', 'BranchPrice',
        ],
        'promotions' => [
            'PromotionRule', 'PromotionItem', 'PromotionCoupon', 'PromotionRedemption', 'CouponRedemption',
            'SeasonalEvent', 'SeasonalEventUplift',
        ],
        'customers' => [
            'Customer', 'Consent', 'CustomerTransaction', 'CustomerCorrection', 'CustomerOrder', 'CustomerOrderPayment',
            'StoreCreditVoucher', 'VoucherTransaction', 'EReceiptLog', 'AccountPayDate',
        ],
        'sales' => [
            'Sale', 'SaleLine', 'SalePayment', 'SaleVat', 'PaymentAttempt', 'OfflineCardReconciliation', 'HeldOrder',
            'AgeRefusal', 'SalesDaily', 'HourlySales', 'TenderDaily',
        ],
        'stock' => [
            'StockMovement', 'StockLayer', 'FifoStockLayer', 'StockReservation', 'StockTake', 'StockTakeSection',
            'StockTakeLine', 'DateCheck', 'StockTransfer', 'StockTransferLine', 'StockTransferReceipt',
            'StockTransferReceiptLine',
        ],
        'purchasing' => [
            'Supplier', 'PurchaseOrder', 'PurchaseOrderLine', 'GoodsReceipt', 'GoodsReceiptLine', 'SupplierInvoice',
            'SupplierInvoiceLine', 'SupplierCreditNote', 'SupplierCreditNoteLine', 'SupplierPayment',
            'SupplierPaymentAllocation', 'StandingOrder', 'StandingOrderLine', 'RebateAgreement', 'RebateAccrual',
            'NewsTitle', 'NewsDelivery', 'NewsDeliveryLine', 'NewsVoucherRedemption', 'PurchaseReturn',
            'PurchaseReturnLine',
        ],
        'cash' => [
            'PaymentType', 'Reason', 'Shift', 'ShiftTender', 'CashCount', 'CashMovement', 'CashOfficeBanking',
            'CashOfficeReconciliation', 'ChangeOrder', 'CardSettlement', 'ZReport', 'DayLock', 'ShopRoutineRun',
        ],
        'accounts' => [
            'Account', 'JournalEntry', 'JournalLine', 'FinancialYear', 'FinancialPeriod', 'VatReturn', 'Expense',
            'RecurringBill', 'FixedAssetCategory', 'FixedAsset',
        ],
        'staff' => ['User', 'Role', 'ClockEvent', 'RotaShift', 'TimesheetApproval', 'WageRate', 'TrainingRecord', 'RolePermission'],
        'system' => [
            'AuditLog', 'ExceptionLog', 'AlertSubscription', 'BackupRun', 'BranchHoursOverride', 'ComplianceLicence',
            'HardwareCheck', 'ImportColumnMap', 'ImportJob', 'Licence', 'LicenceAddOnTrial',
            'PrintJob', 'PrinterProfile', 'ScaleCalibrationLog', 'SyncConflict', 'UpdateRun', 'LayoutProfile',
            'ParcelCarrier', 'Parcel', 'Setting',
        ],
        'compliance' => [
            'DiaryCheckDefinition', 'DiaryCheckRecord', 'TemperatureUnit', 'IncidentReport', 'DispensingRecord',
            'DispensingItem',
        ],
        // Salon / Barber (W2, unreleased till branch). SalonClientMedical is `local`: no table, never stored.
        'salon' => [
            'SalonCommissionPlan', 'SalonCommissionTier', 'SalonCommissionCategoryRate', 'SalonCommissionFixedService',
            'SalonLevel', 'SalonResource', 'SalonServiceDetail', 'SalonServiceLevelPrice', 'SalonServiceAddOn',
            'SalonStampCardRule', 'SalonPackageDefinition', 'SalonConsultationFormTemplate', 'SalonOnlineBooking',
            'SalonStaffProfile', 'SalonStaffService', 'SalonBlock', 'SalonRepeatRule', 'SalonAppointment',
            'SalonAppointmentService', 'SalonWaitlistEntry', 'SalonQueueEntry', 'SalonQueueEntryService',
            'SalonSaleLineStaff', 'SalonLineStaffCorrection', 'SalonTip', 'SalonTipShare', 'SalonTipPayout',
            'SalonRenterAgreement', 'SalonRenterStatement', 'SalonClientCard', 'SalonTechnicalRecord', 'SalonClientPhoto',
            'SalonConsultationAnswer', 'SalonPatchTest', 'SalonStampCard', 'SalonStampEvent', 'SalonPackageHolding',
            'SalonPackageUse', 'SalonMessageTemplate', 'SalonMessageOutboxItem',
        ],
        // Dry Cleaner (D1, till 0.1.89+): 7 hub-owned company-wide tables, then the shop's own (tickets and what hangs off them).
        'drycleaner' => [
            'DryCleanItemDetail', 'DryCleanUpcharge', 'DryCleanCustomerPrefs', 'DryCleanCompensationBand',
            'DryCleanAccountPriceList', 'DryCleanAccountPrice', 'DryCleanAccount',
            'DryCleanTicketCounter', 'DryCleanTicket', 'DryCleanPiece', 'DryCleanPieceEvent', 'DryCleanNotice',
            'DryCleanTraceEntry', 'DryCleanDisposal', 'DryCleanMessage', 'DryCleanClaim', 'DryCleanClaimEvent',
            'DryCleanPhoto', 'DryCleanAccountInvoice', 'DryCleanAccountInvoiceLine', 'DryCleanTailor',
            'DryCleanAlteration', 'DryCleanFitting', 'DryCleanPlant', 'DryCleanSendOut', 'DryCleanSendOutLine',
            'DryCleanRackAudit', 'DryCleanRackAuditLine', 'DryCleanPortalRequest',
        ],
    ],

    /*
     * Till rows stored on the portal's own tables (module 1.2). Only `tillFields` are ever written by sync;
     * ids, codes, status, is_active and is_main_till stay portal-owned. `field => column`.
     */
    'tenancy' => [
        'Company' => [
            'table' => 'companies',
            'model' => Company::class,
            'tillFields' => [
                'name' => 'name', 'legalName' => 'legal_name', 'vatNumber' => 'vat_number',
                'companyNumber' => 'company_number', 'address' => 'address', 'phone' => 'phone', 'email' => 'email',
            ],
        ],
        'Branch' => [
            'table' => 'branches',
            'model' => Branch::class,
            'tillFields' => [
                'name' => 'name', 'address' => 'address', 'phone' => 'phone', 'vatNumber' => 'vat_number',
                'nation' => 'nation', 'licensedHoursJson' => 'licensed_hours_json',
                'isDrsReturnPoint' => 'is_drs_return_point', 'areaM2' => 'area_m2', 'nextPoNo' => 'next_po_no',
            ],
        ],
        'Register' => [
            'table' => 'registers',
            'model' => Register::class,
            'tillFields' => [
                'name' => 'name', 'nextSaleNo' => 'next_sale_no', 'nextRefundNo' => 'next_refund_no',
                'nextOrderNo' => 'next_order_no',
            ],
        ],
    ],

    /* Enum class names where the value set is not in samples/enums.json or is shared by several fields. */
    'enumNames' => [
        'Expense.paymentType' => 'ExpensePaymentType',
        'RecurringBill.paymentType' => 'ExpensePaymentType',
        'ImportColumnMap.target' => 'ImportTarget',
        'ImportJob.target' => 'ImportTarget',
        'PriceChangeLine.level' => 'PriceLevel',
        'PriceHistory.level' => 'PriceLevel',
        'PromotionItem.scope' => 'PromotionScope',
        'PromotionRedemption.scope' => 'PromotionScope',
        'PromotionRule.scope' => 'PromotionScope',
        'PromotionRedemption.type' => 'PromotionType',
        'PromotionRule.type' => 'PromotionType',
        'Account.type' => 'AccountType',
        'ProductRecallBranchState.status' => 'ProductRecallStatus',
        // Dry Cleaner (D1): the pack's drycleaner/samples/enums.json names (definitions-drycleaner.php).
        ...(require __DIR__.'/definitions-drycleaner.php')['enumNames'],
    ],

    /*
     * Decimal kinds. Default is `money` (decimal(12,2), MoneyCast). Matched by field name or "Entity.field";
     * "Entity.field" wins over a bare name.
     */
    'decimals' => [
        'cost' => [
            'avgCost', 'caseCost', 'consignmentCost', 'cost', 'costAtSale', 'costPrice', 'expectedUnitCost',
            'lastCost', 'lineCost', 'newCost', 'oldCost', 'supplierPrice', 'unitCost', 'unitCostSnapshot',
            'varianceCost', 'RebateAgreement.rate', 'dispatchedCost', 'receivedCost',
            // Salon: the cost a commission plan may take off before the rate (SalonSaleLineStaff).
            'SalonSaleLineStaff.costAmount',
        ],
        'quantity' => [
            'conversionFactor', 'countedQty', 'expectedQty', 'maxQty', 'maxShiftHours', 'maxStockQty', 'mileageMiles',
            'minQty', 'minStockQty', 'netMassKg', 'orderedUnits', 'overtimeHours', 'qty', 'qtyAfter',
            'qtyAvailable', 'qtyBefore', 'qtyDelta', 'qtyOnHand', 'qtyRemaining', 'qtyReserved', 'receivedQty',
            'refundQty', 'reorderPoint', 'reorderQty', 'returnedQty', 'snapshotQty', 'totalHours', 'unitsSold',
            'varianceQty', 'volumeMl', 'baseQty', 'unitFactor', 'quantity', 'qtyRequested', 'qtyDispatched',
            'qtyReceived', 'qtyVariance', 'damagedQty',
            // Temperatures (°C) need no more than 4 dp either.
            'safeMinC', 'safeMaxC',
            // Dry cleaning: kg or units measured on a garment line, an alteration's inches / cm.
            'DryCleanPiece.measure', 'DryCleanAlteration.measurement',
        ],
        'percent' => [
            'abvPercent', 'changePercent', 'defaultDepreciationRatePercent', 'depreciationRatePercent',
            'flatRatePercent', 'markdownPercent', 'percent', 'percentage', 'recountThresholdPercent', 'upliftPercent',
            'vatPercentage',
            // Salon commission, rent and card-fee rates.
            'sharePercent', 'servicePercent', 'retailPercent', 'rentPercent', 'cardFeePercent', 'commissionPercentAtSale',
            // Dry cleaning: an agent's commission, an account invoice line's VAT rate.
            'agentCommissionPercent', 'DryCleanAccountInvoiceLine.vatRate',
        ],
        'rate' => ['exchangeRate', 'ExchangeRate.rate'],
    ],

    /* Strings stored verbatim in longText (embedded JSON documents and print payloads). *Json fields are automatic. */
    'longText' => ['payload', 'priceTiers', 'hubChange'],

    /* Free-text strings stored in `text` (no length limit worth enforcing). Other strings are varchar. */
    'text' => [
        'address', 'allergenText', 'attachmentPath', 'cancelReason', 'channels', 'closeNotes', 'deliveryDays',
        'description', 'detail', 'discountReason', 'disputeReason', 'endedReason', 'error', 'errorReportPath',
        'evidence', 'failureReason', 'filePath', 'imagePath', 'instruction', 'lastError', 'lastPushError',
        'logoPath', 'maxQtyReason', 'memo', 'message', 'note', 'notes', 'overrideReason', 'reason', 'reasonText',
        'receiptFile', 'text', 'unlockReason', 'varianceFlags', 'verificationDetail', 'voidReason', 'weekdays',
        'days', 'afterValue', 'beforeValue', 'directions', 'allergensCsv', 'handOverIdCheckNote', 'declineReason',
        'resolutionReason', 'attributeFilter', 'Setting.value', 'lastReminderError',
        // Till 0.1.85: a prescriber's address is free text; an outside system's order id has no length we know.
        'prescriberAddress', 'CustomerOrder.externalOrderId', 'CustomerOrder.externalReference',
        // Salon (W2): client notes, message bodies and the like have no length limit worth enforcing.
        'SalonClientCard.tags', 'SalonClientCard.alertText', 'SalonClientPhoto.caption', 'SalonConsultationAnswer.signatureFilePath',
        'SalonMessageOutboxItem.subject', 'SalonMessageOutboxItem.body', 'SalonMessageOutboxItem.providerMessageId',
        'SalonMessageTemplate.subject', 'SalonMessageTemplate.body', 'SalonOnlineBooking.decisionReason',
        'SalonServiceDetail.onlineDescription', 'SalonStaffProfile.onlineBio', 'SalonTechnicalRecord.formula',
        'SalonTechnicalRecord.productsUsed', 'SalonTechnicalRecord.title', 'SalonPatchTest.productUsed',
        // Dry Cleaner (D1): letters and messages as sent, snapshots, garment and ticket free text, a list of piece ids.
        'DryCleanNotice.addressSnapshot', 'DryCleanNotice.bodySnapshot', 'DryCleanClaim.intakeSnapshot',
        'DryCleanClaim.customerWants', 'DryCleanMessage.subject', 'DryCleanMessage.body', 'DryCleanTicket.preferencesText',
        'DryCleanTicket.ticketChargesText', 'DryCleanTicket.disputeNote', 'DryCleanTicket.readyOverrideReason',
        'DryCleanPiece.chips', 'DryCleanPiece.stainWhere', 'DryCleanPiece.upchargesText', 'DryCleanPiece.riskNote',
        'DryCleanDisposal.pieceIds', 'DryCleanCustomerPrefs.standingNote',
        // Dry Cleaner requests (D5a): the till's refusal in its own words.
        'DryCleanPortalRequest.resultMessage',
    ],

    /* Integers that may exceed 2^31. */
    'bigIntegers' => [
        'sizeBytes', 'elapsedMs', 'lastSeq', 'lastPushedSeq', 'lastPulledVersion', 'hubVersion', 'branchVersion',
    ],

    /*
     * Members every payload may carry that the till computes rather than stores. Never stored, never put in
     * `extra`. Object/array members (Money objects, navigation collections) are derived automatically unless the
     * entity lists them under `json`.
     */
    'derived' => ['isDeleted', 'domainEvents', 'key'],

    /*
     * Per entity. Keys (all optional):
     *   table, class      Table / model class name (defaults: snake plural / entity name).
     *   parent            [ParentEntity, parentKeyField]: child rows get branch_id (and register_id when the
     *                     parent is register-scoped) from the parent, else from the push header.
     *   scope             Force a scope (company|sender|branch|register|child). A `parent` with a non-child
     *                     scope only adds the relations.
     *   columns           field => column name overrides.
     *   derived           Extra derived members (computed from the same row; not stored).
     *   json              Object/array members that ARE stored (json column).
     *   secret            String fields stored as HMAC hash + last 4 only (<column>_hash, <column>_last4).
     *   drop              Secret members never stored at all: no column, not in `extra`, not in a conflict payload.
     *                     Members the contract has removed may stay listed, so an older till's value is still dropped.
     *   keyedBy           Keyed rows (contract §10.3: Setting, RolePermission): no ULID or row version of their own;
     *                     the row id is derived from these payload fields (SyncRowIds), whatever id the till sent.
     *   hidden            Fields hidden from toArray()/JSON.
     *   indexes           Extra indexes (lists of columns). (company_id, updated_at), (company_id, branch_id)
     *                     and the parent key are indexed automatically.
     *   immutable         Historic rows (contract §11): once frozen only `mutable` fields, deleted_at and
     *                     the sync columns change. `when` = the stored row matches; `whenParent` = the parent
     *                     matched at the change's seq; `always` = frozen once stored.
     *   traits            Hand-written traits added to the model.
     */
    'entities' => [
        // Sales (register scope; children inherit branch/register from the sale).
        'Sale' => [
            'derived' => ['isCompleted'],
            'indexes' => [
                ['company_id', 'branch_id', 'completed_at'],
                ['company_id', 'register_id', 'number'],
                ['company_id', 'receipt_number'],
                ['company_id', 'customer_id'],
                ['shift_id'],
            ],
            'immutable' => [
                'when' => ['status' => ['completed', 'voided']],
                'mutable' => ['status', 'voidReasonId', 'voidedBy'],
            ],
            'traits' => [SaleQueries::class],
        ],
        'SaleLine' => [
            'parent' => ['Sale', 'saleId'],
            'indexes' => [['company_id', 'product_id']],
            'immutable' => ['whenParent' => ['status' => ['completed', 'voided']], 'mutable' => []],
            'traits' => [SaleLineQueries::class],
        ],
        'SalePayment' => [
            'parent' => ['Sale', 'saleId'],
            'indexes' => [['company_id', 'payment_type_id']],
            'immutable' => ['whenParent' => ['status' => ['completed', 'voided']], 'mutable' => ['status']],
        ],
        'SaleVat' => [
            'parent' => ['Sale', 'saleId'],
            'indexes' => [['company_id', 'vat_rate_id']],
            'immutable' => ['whenParent' => ['status' => ['completed', 'voided']], 'mutable' => []],
        ],
        'SalesDaily' => [
            'table' => 'sales_daily',
            'indexes' => [['company_id', 'branch_id', 'date'], ['company_id', 'product_id', 'date']],
        ],
        'HourlySales' => ['indexes' => [['company_id', 'branch_id', 'date']]],
        'TenderDaily' => ['table' => 'tender_daily', 'indexes' => [['company_id', 'branch_id', 'date']]],
        'PaymentAttempt' => ['indexes' => [['sale_id']]],

        // Customers and orders.
        // owed / creditHeld (till 0.1.51) are worked out from balance on the till: never stored, we derive them.
        'Customer' => ['derived' => ['isAnonymised', 'owed', 'creditHeld'], 'indexes' => [['company_id', 'card_no']]],
        // Pay dates and reminder state (till 0.1.51): branch-owned, read-only. isCurrent / lastTryFailed are worked out.
        'AccountPayDate' => [
            'derived' => ['isCurrent', 'lastTryFailed'],
            'indexes' => [['company_id', 'customer_id', 'replaced_at']],
        ],
        'Consent' => ['parent' => ['Customer', 'customerId'], 'scope' => 'sender'],
        'CustomerOrder' => [
            'derived' => ['balanceDue', 'isOpen'],
            'indexes' => [['company_id', 'branch_id', 'status'], ['company_id', 'reference']],
        ],
        'CustomerOrderPayment' => [
            'parent' => ['CustomerOrder', 'orderId'],
            'indexes' => [['sale_id']],
            'immutable' => ['always' => true, 'mutable' => []],
        ],
        'CustomerTransaction' => ['indexes' => [['company_id', 'customer_id', 'at']]],
        'StoreCreditVoucher' => ['derived' => ['isActivated', 'hasBalance'], 'indexes' => [['company_id', 'barcode']]],

        // Catalogue (hub-owned company-wide rows; parents only add relations).
        'Product' => ['indexes' => [['company_id', 'sku'], ['company_id', 'department_id'], ['company_id', 'category_id']]],
        'ProductBarcode' => ['parent' => ['Product', 'productId'], 'scope' => 'company', 'indexes' => [['company_id', 'barcode']]],
        'ProductAlias' => ['parent' => ['Product', 'productId'], 'scope' => 'company'],
        'ProductUnit' => ['parent' => ['Product', 'productId'], 'scope' => 'company'],
        'ProductSupplier' => ['parent' => ['Product', 'productId'], 'scope' => 'company', 'indexes' => [['company_id', 'supplier_id']]],
        // Till 0.1.52: `ProductRecall.isOpen` left the schema; an older till's value is dropped, never kept in `extra`.
        'ProductRecall' => ['drop' => ['isOpen']],
        // Till 0.1.52: a recall is company-wide; each shop's own close / reopen is its branch-owned state row (no row
        // = open in that shop). isOpen is worked out from status.
        'ProductRecallBranchState' => ['derived' => ['isOpen'], 'indexes' => [['company_id', 'recall_id', 'branch_id']]],
        'PriceHistory' => ['indexes' => [['company_id', 'product_id', 'at']]],
        'BranchProduct' => ['indexes' => [['company_id', 'branch_id', 'product_id']]],
        // A shop's own price (v1.4 §10.5, SHOP-OR-EVERY-SHOP.md): hub-owned, written by the portal and (v1.4.1) by
        // that shop's till. Its branchId must be the pushing branch; pulled only by that branch.
        'BranchPrice' => [
            'parent' => ['Product', 'productId'],
            'scope' => 'branch',
            'indexes' => [['company_id', 'branch_id', 'product_id', 'valid_from_utc']],
            'traits' => [ShopPriceRows::class],
        ],
        'PriceChangeBatch' => ['derived' => ['isEditable', 'canGoLive', 'canCancel', 'isClosed']],
        // The line's own branchId is the price's target branch (null = all), not the owning branch.
        'PriceChangeLine' => ['parent' => ['PriceChangeBatch', 'batchId'], 'columns' => ['branchId' => 'price_branch_id']],
        'PromotionItem' => ['parent' => ['PromotionRule', 'promotionRuleId'], 'scope' => 'company'],
        'PromotionCoupon' => ['parent' => ['PromotionRule', 'promotionRuleId'], 'scope' => 'company'],
        'MedicineClassification' => ['parent' => ['Product', 'productId'], 'scope' => 'company'],
        'ProductAllergenMatrix' => ['indexes' => [['company_id', 'product_id']]],
        'PromotionRedemption' => ['indexes' => [['company_id', 'branch_id', 'trading_date'], ['sale_id']]],
        'CouponRedemption' => ['indexes' => [['sale_id']]],

        // Stock.
        'StockMovement' => [
            'indexes' => [['company_id', 'branch_id', 'product_id', 'at'], ['ref_id']],
            'traits' => [StockMovementQueries::class],
        ],
        'StockLayer' => ['indexes' => [['company_id', 'branch_id', 'product_id']]],
        'FifoStockLayer' => ['indexes' => [['company_id', 'branch_id', 'product_id']]],
        'StockReservation' => ['derived' => ['isHeld']],
        'StockTake' => ['derived' => ['isClosed']],
        'StockTakeSection' => ['parent' => ['StockTake', 'stockTakeId'], 'scope' => 'branch'],
        'StockTakeLine' => ['parent' => ['StockTake', 'stockTakeId'], 'scope' => 'branch', 'derived' => ['isCounted']],
        // Branch-to-branch transfers (v1.3; relayed to the receiving branch in v1.4). Each row has its own branchId.
        'StockTransfer' => ['indexes' => [['company_id', 'from_branch_id'], ['company_id', 'to_branch_id'], ['company_id', 'reference']]],
        'StockTransferLine' => ['parent' => ['StockTransfer', 'transferId'], 'scope' => 'branch', 'indexes' => [['company_id', 'product_id']]],
        'StockTransferReceipt' => ['parent' => ['StockTransfer', 'transferId'], 'scope' => 'branch'],
        'StockTransferReceiptLine' => [
            'parent' => ['StockTransferReceipt', 'receiptId'],
            'scope' => 'branch',
            'indexes' => [['transfer_id'], ['transfer_line_id']],
        ],

        // Purchasing.
        // v1.4.1: `reference` (PO-LDS-000001 / HO-LDS-000123) is what people see; isFromHeadOffice / hasReceivingStarted
        // are worked out from origin and status on the till.
        'PurchaseOrder' => [
            'derived' => ['isEditable', 'isOpen', 'isFromHeadOffice', 'hasReceivingStarted'],
            'indexes' => [['company_id', 'supplier_id'], ['company_id', 'reference']],
        ],
        'PurchaseOrderLine' => ['parent' => ['PurchaseOrder', 'purchaseOrderId'], 'derived' => ['isFullyReceived']],
        'GoodsReceipt' => ['indexes' => [['company_id', 'supplier_id']]],
        'GoodsReceiptLine' => ['parent' => ['GoodsReceipt', 'goodsReceiptId']],
        'SupplierInvoice' => ['indexes' => [['company_id', 'supplier_id']]],
        'SupplierInvoiceLine' => ['parent' => ['SupplierInvoice', 'supplierInvoiceId']],
        'SupplierCreditNote' => ['indexes' => [['company_id', 'supplier_id']]],
        'SupplierCreditNoteLine' => ['parent' => ['SupplierCreditNote', 'supplierCreditNoteId']],
        'SupplierPayment' => ['indexes' => [['company_id', 'supplier_id']]],
        'SupplierPaymentAllocation' => ['parent' => ['SupplierPayment', 'supplierPaymentId']],
        'StandingOrderLine' => ['parent' => ['StandingOrder', 'standingOrderId']],
        'RebateAccrual' => ['derived' => ['isOutstanding']],
        'NewsDeliveryLine' => ['parent' => ['NewsDelivery', 'deliveryId']],
        'NewsVoucherRedemption' => ['indexes' => [['company_id', 'branch_id', 'redeemed_at']]],
        // Purchase returns (v1.4.1): branch-owned, read-only to the portal, like goods receipts.
        'PurchaseReturn' => ['indexes' => [['company_id', 'supplier_id'], ['company_id', 'goods_receipt_id']]],
        'PurchaseReturnLine' => ['parent' => ['PurchaseReturn', 'purchaseReturnId'], 'indexes' => [['company_id', 'product_id']]],

        // Cash and end of day.
        'Shift' => ['derived' => ['isOpen'], 'indexes' => [['company_id', 'branch_id', 'opened_at']]],
        'ShiftTender' => ['parent' => ['Shift', 'shiftId'], 'scope' => 'register'],
        'CashCount' => ['indexes' => [['shift_id']]],
        'CashMovement' => ['indexes' => [['company_id', 'branch_id', 'at'], ['shift_id']]],
        'CardSettlement' => ['derived' => ['isMatched']],
        'ZReport' => ['indexes' => [['company_id', 'branch_id', 'period_end']]],

        // Accounts.
        'Account' => ['table' => 'ledger_accounts'],
        'JournalEntry' => [
            'indexes' => [['company_id', 'date']],
            'immutable' => ['always' => true, 'mutable' => ['isReversed', 'reversedByEntryId']],
        ],
        'JournalLine' => [
            'parent' => ['JournalEntry', 'journalEntryId'],
            'indexes' => [['company_id', 'account_id']],
            'immutable' => ['always' => true, 'mutable' => []],
        ],
        'FinancialPeriod' => ['parent' => ['FinancialYear', 'financialYearId'], 'scope' => 'sender'],
        'FixedAsset' => ['derived' => ['isDisposed']],
        'Expense' => ['indexes' => [['company_id', 'branch_id', 'expense_date']]],

        // Staff. `pinHash` and `rfid` sign a person in at the till: never shown.
        // `remoteApprovalSecret` (+ `…SetAt`) left the contract in v1.4 (§10.7): an older till's value is never stored.
        'User' => [
            'table' => 'till_users',
            'class' => 'TillUser',
            'hidden' => ['pinHash', 'rfid'],
            'drop' => ['remoteApprovalSecret', 'remoteApprovalSecretSetAt'],
        ],
        // Role permissions (v1.4 §10.3): keyed by (roleId, permissionKey); `I` = granted, `D` = taken away.
        'RolePermission' => [
            'table' => 'till_role_permissions',
            'class' => 'TillRolePermission',
            'keyedBy' => ['roleId', 'permissionKey'],
            'indexes' => [['company_id', 'role_id']],
        ],
        'TrainingRecord' => ['indexes' => [['company_id', 'user_id']]],
        'Role' => ['table' => 'till_roles', 'class' => 'TillRole', 'json' => ['permissions']],
        'ClockEvent' => ['indexes' => [['company_id', 'user_id', 'at']]],

        // System. Names that clash with portal tables get a till_ prefix.
        'AuditLog' => [
            'table' => 'till_audit_logs',
            'class' => 'TillAuditLog',
            'indexes' => [['company_id', 'branch_id', 'at'], ['company_id', 'entity_name', 'entity_id']],
            'immutable' => ['always' => true, 'mutable' => []],
        ],
        // The real licences are module 1.3's; this is the till's copy. The key is a secret: hash + last 4 only.
        'Licence' => ['table' => 'till_licences', 'class' => 'TillLicence', 'secret' => ['licenceKey']],
        'LicenceAddOnTrial' => ['table' => 'till_licence_add_on_trials', 'class' => 'TillLicenceAddOnTrial', 'derived' => ['isOverUsageCap']],
        'SyncConflict' => ['table' => 'till_sync_conflicts', 'class' => 'TillSyncConflict', 'derived' => ['isOpen']],
        // SyncState is `local` since v1.4 (never synced, never stored): its v1.3.1 table till_sync_states is left as is.
        // Shared settings (v1.4 §10.3): keyed by (scope, scopeId, key). Deny-listed ones are never stored
        // (App\Domain\TillData\Sync\SettingSyncPolicy). `key` is a reserved word in MySQL: column setting_key.
        'Setting' => [
            'table' => 'till_settings',
            'class' => 'TillSetting',
            'keyedBy' => ['scope', 'scopeId', 'key'],
            'columns' => ['key' => 'setting_key'],
            'indexes' => [['company_id', 'scope', 'scope_id', 'setting_key']],
        ],
        'PrintJob' => ['derived' => ['isPending']],
        'Parcel' => ['parent' => ['ParcelCarrier', 'carrierId'], 'scope' => 'branch', 'indexes' => [['company_id', 'tracking_code']]],

        // Compliance diary, incidents, pharmacy (v1.3). Children carry their own branchId: parents add relations.
        'DiaryCheckRecord' => [
            'parent' => ['DiaryCheckDefinition', 'diaryCheckDefinitionId'],
            'scope' => 'branch',
            'indexes' => [['company_id', 'branch_id', 'recorded_at']],
        ],
        'IncidentReport' => ['indexes' => [['company_id', 'branch_id', 'occurred_at']]],
        'DispensingRecord' => ['indexes' => [['company_id', 'branch_id', 'dispensed_at'], ['company_id', 'patient_customer_id'], ['sale_id']]],
        'DispensingItem' => ['parent' => ['DispensingRecord', 'dispensingRecordId'], 'scope' => 'branch'],

        // Salon / Barber (W2): app/Domain/TillData/definitions-salon.php.
        ...require __DIR__.'/definitions-salon.php',

        // Dry Cleaner (D1): app/Domain/TillData/definitions-drycleaner.php.
        ...(require __DIR__.'/definitions-drycleaner.php')['entities'],
    ],
];
