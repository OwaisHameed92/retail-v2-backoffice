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
    };
    pieces: PieceRow[];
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
        shop: string | null;
        sentAt: string | null;
        receivedAt: string | null;
        pieces: number;
        piecesBack: number;
        note: string | null;
    }[];
    rackAudits: { id: string; at: string | null; shop: string | null; scanned: number; missing: number; missingValue: string; note: string | null }[];
    plants: { id: string; name: string; address: string | null; phone: string | null; isActive: boolean; shop: string | null }[];
    filters: DryCleaningFilters;
}

export interface AlterationsProps {
    alterations: Paginated<AlterationRow & { ticketNo: number | null; customerName: string | null; lastOutcome: string | null; shop: string | null }>;
    counts: { status: string; count: number }[];
    status: string;
    tailors: { id: string; name: string; phone: string | null; isExternal: boolean; isActive: boolean; shop: string | null }[];
    filters: DryCleaningFilters;
}

export interface UncollectedProps {
    tickets: Paginated<
        TicketRow & { days: number | null; notices: number; lastNoticeAt: string | null; lastContactAt: string | null; lastReminderAt: string | null }
    >;
    waiting: number;
    buckets: { days: number; tickets: number; owed: string }[];
    age: number | null;
    disposals: (DisposalRow & { ticketNo: number | null; shop: string | null })[];
    filters: DryCleaningFilters;
}

export interface ClaimsProps {
    claims: Paginated<ClaimRow & { ticketNo: number | null; customerName: string | null; garment: string | null; shop: string | null }>;
    counts: { open: number; offered: number; closed: number };
    group: 'open' | 'offered' | 'closed' | 'all';
    bands: { id: string; from: number; to: number; percent: string; note: string | null; isExample: boolean }[];
    filters: DryCleaningFilters;
}

export interface CustomerDryCleaning {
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
