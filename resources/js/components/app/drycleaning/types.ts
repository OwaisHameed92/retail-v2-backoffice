import { type Paginated } from '@/components/shared/data-table';

/** Dry Cleaner D2 page props (App\Domain\DryCleaning\Queries\*). Times are UTC ISO instants, money is "12.50". */

export interface ShopOption {
    value: string;
    label: string;
}

export interface DryCleaningFilters {
    shop: string | null;
    shopLocked: boolean;
    shops: ShopOption[];
}

export interface TicketRow {
    id: string;
    ticketNo: number;
    barcode: string;
    shop: string | null;
    customerId: string | null;
    customerName: string;
    customerPhone: string;
    droppedAt: string | null;
    readyAt: string | null;
    readyStampedAt: string | null;
    collectedAt: string | null;
    status: string | null;
    overdue: boolean;
    piecesCount: number;
    piecesReady: number;
    piecesCollected: number;
    rackSlot: string | null;
    total: string | null;
    paid: string | null;
    balance: string | null;
    isExpress: boolean;
    isQuickDrop: boolean;
    isOnAccount: boolean;
    disputed: boolean;
}

export type TicketStatusFilter = 'open' | 'inProgress' | 'ready' | 'overdue' | 'dueToday' | 'collected' | 'disposed' | 'every';

export interface TicketsProps {
    tickets: Paginated<TicketRow>;
    counts: { open: number; inProgress: number; dueToday: number; overdue: number; notPaid: number };
    status: TicketStatusFilter;
    owes: boolean;
    from: string | null;
    to: string | null;
    filters: DryCleaningFilters;
}

export interface PieceRow {
    id: string;
    pieceNo: number;
    itemNo: number;
    pieceInItem: number;
    piecesInItem: number;
    description: string;
    service: string | null;
    measure: string | null;
    colour: string | null;
    pattern: string | null;
    brand: string | null;
    chips: string[];
    stainWhere: string | null;
    note: string | null;
    upcharges: string | null;
    price: string;
    declaredValue: string | null;
    riskNote: string | null;
    isExpress: boolean;
    stage: string | null;
    stageAt: string | null;
    stageBy: string | null;
    rackSlot: string | null;
    tagBarcode: string | null;
    collectedAt: string | null;
    collectedSaleId: string | null;
    disposedAt: string | null;
}

export interface AlterationRow {
    id: string;
    ticketId: string;
    pieceId: string | null;
    kind: string | null;
    detail: string | null;
    measurement: string | null;
    unit: string | null;
    pinned: boolean;
    tailor: string | null;
    fittingAt: string | null;
    status: string | null;
    price: string | null;
    notes: string | null;
}

export interface ClaimRow {
    id: string;
    ticketId: string;
    pieceId: string | null;
    kind: string | null;
    openedAt: string | null;
    description: string | null;
    customerWants: string | null;
    declaredValue: string | null;
    itemAgeMonths: number | null;
    remedy: string | null;
    amount: string | null;
    status: string | null;
    deadlineAt: string | null;
    closedAt: string | null;
    recleanTicketId: string | null;
    refundSaleId: string | null;
}

export interface DisposalRow {
    id: string;
    ticketId: string;
    kind: string | null;
    at: string | null;
    pieces: number;
    proceeds: string;
    costs: string;
    owedByCustomer: string;
    owedToCustomer: string;
    paidOutAt: string | null;
    note: string | null;
}

export interface NoticeRow {
    id: string;
    kind: string | null;
    method: string | null;
    sentAt: string | null;
    trackingNo: string | null;
    saleDate: string | null;
    amountOwed: string | null;
    address: string | null;
    body: string | null;
    /** When the till made the letter (D5e). */
    createdAt: string | null;
}

/** A request about this ticket or one of its pieces (D5b), with the till's answer as sent. */
export interface TicketRequestRow {
    id: string;
    reference: string;
    action: string | null;
    actionLabel: string;
    pieceNo: number | null;
    requestedBy: string | null;
    requestedAt: string | null;
    status: string | null;
    resultCode: string | null;
    resultMessage: string | null;
    appliedAt: string | null;
}

export interface TicketDetailProps {
    ticket: TicketRow & {
        readyOverrideReason: string | null;
        quickDropCount: number;
        preferences: string | null;
        ticketCharges: string | null;
        ticketChargesText: string | null;
        depositApplied: string | null;
        notes: string | null;
        disputedAt: string | null;
        disputeNote: string | null;
        poNumber: string | null;
        lastReminderAt: string | null;
        rowVersion: number;
    };
    pieces: (PieceRow & { rowVersion: number })[];
    requests: TicketRequestRow[];
    canRequest: boolean;
    /** D5e: may ask to dispose of the goods (the owner). */
    canDispose: boolean;
    events: {
        id: string;
        at: string | null;
        pieceNo: number | null;
        from: string | null;
        to: string | null;
        by: string | null;
        note: string | null;
    }[];
    payments: { id: string; kind: string | null; amount: string; at: string | null; saleId: string | null }[];
    sales: { id: string; receipt: string | null; type: string | null; total: string; at: string | null }[];
    messages: {
        id: string;
        channel: string | null;
        status: string | null;
        template: string | null;
        to: string | null;
        subject: string | null;
        body: string | null;
        dueAt: string | null;
        sentAt: string | null;
        error: string | null;
        attempts: number;
    }[];
    alterations: (AlterationRow & {
        pieceNo: number | null;
        fittings: { id: string; at: string | null; outcome: string | null; note: string | null }[];
    })[];
    claims: (ClaimRow & {
        pieceNo: number | null;
        events: { id: string; at: string | null; kind: string | null; note: string | null; amount: string | null; by: string | null }[];
    })[];
    notices: NoticeRow[];
    contacts: { id: string; at: string | null; kind: string | null; note: string | null; by: string | null }[];
    disposals: DisposalRow[];
    photos: { id: string; kind: string | null; pieceNo: number | null; takenAt: string | null }[];
    filters: DryCleaningFilters;
}

export interface ProductionProps {
    stages: { stage: string; count: number }[];
    stage: string | null;
    pieces: Paginated<
        PieceRow & { ticketId: string; ticketNo: number | null; customerName: string | null; readyAt: string | null; shop: string | null }
    >;
    sendOuts: {
        id: string;
        number: string;
        plant: string | null;
        shopId: string;
        rowVersion: number;
        /** Pieces still out on it (D5c "Back from the plant"). */
        out: SendablePiece[];
        shop: string | null;
        sentAt: string | null;
        receivedAt: string | null;
        pieces: number;
        piecesBack: number;
        note: string | null;
    }[];
    rackAudits: { id: string; at: string | null; shop: string | null; scanned: number; missing: number; missingValue: string; note: string | null }[];
    plants: {
        id: string;
        name: string;
        shopId: string;
        rowVersion: number;
        address: string | null;
        phone: string | null;
        isActive: boolean;
        shop: string | null;
    }[];
    /** Pieces that may go to a plant (D5c), at most 300. */
    sendable: SendablePiece[];
    filters: DryCleaningFilters;
    canRequest: boolean;
}

/** A piece as the send-out dialogs list it. */
export interface SendablePiece {
    id: string;
    shopId: string;
    pieceNo: number;
    ticketNo: number | null;
    description: string;
    stage: string | null;
}

export interface AlterationsProps {
    alterations: Paginated<
        AlterationRow & {
            ticketNo: number | null;
            customerName: string | null;
            lastOutcome: string | null;
            shop: string | null;
            shopId: string;
            tailorId: string | null;
            rowVersion: number;
        }
    >;
    counts: { status: string; count: number }[];
    status: string;
    tailors: {
        id: string;
        name: string;
        shopId: string;
        rowVersion: number;
        phone: string | null;
        isExternal: boolean;
        isActive: boolean;
        shop: string | null;
    }[];
    filters: DryCleaningFilters;
    canRequest: boolean;
}

export interface UncollectedProps {
    tickets: Paginated<
        TicketRow & {
            days: number | null;
            notices: number;
            lastNoticeAt: string | null;
            lastContactAt: string | null;
            lastReminderAt: string | null;
            rowVersion: number;
        }
    >;
    waiting: number;
    buckets: { days: number; tickets: number; owed: string }[];
    age: number | null;
    disposals: (DisposalRow & { ticketNo: number | null; shop: string | null })[];
    filters: DryCleaningFilters;
    canRequest: boolean;
    /** D5e: disposing of the goods is the owner's alone. */
    canDispose: boolean;
}

export interface ClaimsProps {
    claims: Paginated<
        ClaimRow & {
            ticketNo: number | null;
            customerName: string | null;
            garment: string | null;
            shop: string | null;
            shopId: string;
            rowVersion: number;
            /** The piece's price (the ticket's total for a whole-ticket claim), as a guide. */
            charged: string | null;
            /** The compensation table's figure for it, when it has a declared value and age a band covers. */
            tableFigure: string | null;
        }
    >;
    counts: { open: number; offered: number; closed: number };
    group: 'open' | 'offered' | 'closed' | 'all';
    bands: { id: string; from: number; to: number; percent: string; note: string | null; isExample: boolean }[];
    filters: DryCleaningFilters;
    canEditLists: boolean;
    canRequest: boolean;
}

export interface PortalRequestRow {
    id: string;
    reference: string;
    shop: string | null;
    action: string | null;
    actionLabel: string;
    group: string;
    ticketId: string | null;
    ticketNo: number | null;
    requestedBy: string | null;
    requestedAt: string | null;
    status: string | null;
    statusLabel: string;
    resultCode: string | null;
    resultMessage: string | null;
    appliedAt: string | null;
    canCancel: boolean;
}

export interface RequestsProps {
    requests: Paginated<PortalRequestRow>;
    counts: { waiting: number; answered: number; cancelled: number };
    group: 'waiting' | 'answered' | 'cancelled' | 'all';
    filters: DryCleaningFilters;
    canEditLists: boolean;
}

export interface CustomerDryCleaning {
    customerId: string;
    canEdit: boolean;
    preferences: { starch: string | null; finish: string | null; crease: string | null; note: string | null } | null;
    account: {
        kind: string | null;
        priceList: string | null;
        invoiceDay: number | null;
        paymentTermsDays: number | null;
        poRequired: boolean;
        contactName: string | null;
        invoiceEmail: string | null;
        isActive: boolean;
    } | null;
    openTickets: number;
    tickets: TicketRow[];
    ticketCount: number;
}

/** D3: the price list (App\Domain\DryCleaning\Queries\PriceList). */
export interface PriceListItem {
    productId: string;
    name: string;
    service: string | null;
    piecesPerItem: number;
    price: string;
    expressPrice: string | null;
    turnaroundDays: number;
    expressTurnaroundDays: number | null;
    pricedBy: string | null;
    needsHeatSeal: boolean;
    needsPhoto: boolean;
    vatRateId: string | null;
    isActive: boolean;
}

export interface Upcharge {
    id: string;
    name: string;
    kind: string | null;
    amount: string;
    services: string[];
    isExpress: boolean;
    isActive: boolean;
    sortOrder: number;
}

export interface PriceListProps {
    items: Paginated<PriceListItem>;
    upcharges: Upcharge[];
    vatRates: { value: string; label: string; isDefault: boolean }[];
    service: string | null;
    unpriced: boolean;
    archived: boolean;
    counts: { items: number; unpriced: number };
    canEdit: boolean;
}

/** D3: one dry cleaner shop's settings (App\Domain\DryCleaning\Queries\SettingsPage). */
export interface DryCleanerSetting {
    key: string;
    title: string;
    description: string;
    type: 'bool' | 'number' | 'money' | 'time' | 'text' | string;
    default: string;
    min: number | null;
    max: number | null;
    value: string;
    isSet: boolean;
}

export interface SettingsProps {
    shop: string | null;
    shopName: string | null;
    groups: { title: string; settings: DryCleanerSetting[] }[];
    switchedOn: boolean;
    packVersion: string;
    days: string[];
    filters: DryCleaningFilters;
    canEdit: boolean;
}

/** D3: business accounts (App\Domain\DryCleaning\Queries\AccountsPage). */
export interface DryCleanAccountRow {
    id: string;
    customerId: string;
    customerName: string;
    creditLimit: string | null;
    kind: string | null;
    priceListId: string | null;
    priceList: string | null;
    invoiceDayOfMonth: number;
    paymentTermsDays: number;
    agentCommissionPercent: string;
    poRequired: boolean;
    contactName: string | null;
    invoiceEmail: string | null;
    isActive: boolean;
}

export interface AccountPriceListRow {
    id: string;
    name: string;
    notes: string | null;
    isActive: boolean;
    accounts: number;
    prices: { productId: string; price: string; expressPrice: string | null }[];
}

export interface AccountInvoiceRow {
    id: string;
    number: string;
    customerName: string | null;
    shop: string | null;
    periodFrom: string | null;
    periodTo: string | null;
    issuedAt: string | null;
    dueAt: string | null;
    net: string;
    vat: string;
    gross: string;
    agentCommission: string | null;
    status: string | null;
    sentAt: string | null;
    paid: string;
    /** D5d: what the invoice request forms need. */
    shopId: string;
    rowVersion: number;
    note: string | null;
    lines: number;
    accountEmail: string | null;
}

export interface AccountsProps {
    accounts: DryCleanAccountRow[];
    priceLists: AccountPriceListRow[];
    items: { productId: string; name: string; price: string; isActive: boolean }[];
    invoices: Paginated<AccountInvoiceRow>;
    invoiceStatus: string | null;
    candidates: { id: string; name: string; phone: string | null }[];
    filters: DryCleaningFilters;
    canEdit: boolean;
    canRequest: boolean;
}
