import { FilterSelect } from '@/components/app/setup/fields';
import { type TableParams } from '@/components/shared/data-table';
import { PageHeader } from '@/components/shared/page-header';
import { PageTabs } from '@/components/shared/page-tabs';
import { StatusPill, type StatusTone } from '@/components/shared/status-badge';
import AppLayout from '@/layouts/app-layout';
import { dateLocale, zonedDateFormat } from '@/lib/country';
import { Head, Link } from '@inertiajs/react';
import { type ReactNode } from 'react';
import { type DryCleaningFilters } from './types';

/** The till's lists in plain words (dry cleaner pack, drycleaner/samples/enums.json). An unknown value shows as sent. */
export const TICKET_STATUS: Record<string, { label: string; tone: StatusTone }> = {
    inProgress: { label: 'In progress', tone: 'info' },
    ready: { label: 'Ready', tone: 'success' },
    collected: { label: 'Collected', tone: 'neutral' },
    cancelled: { label: 'Cancelled', tone: 'neutral' },
    disposed: { label: 'Disposed of', tone: 'violet' },
};

export const STAGE: Record<string, string> = {
    received: 'Received',
    atPlant: 'At plant',
    backFromPlant: 'Back from plant',
    cleaning: 'Cleaning',
    qualityCheck: 'Quality check',
    ready: 'Ready',
    collected: 'Collected',
};

export const SERVICE: Record<string, string> = {
    dryClean: 'Dry clean',
    laundry: 'Laundry',
    pressOnly: 'Press only',
    wetClean: 'Wet clean',
    household: 'Household',
    bridal: 'Bridal',
    alteration: 'Alterations',
    repair: 'Repairs',
    shoeRepair: 'Shoe repair',
    other: 'Other',
};

export const ALTERATION_KIND: Record<string, string> = {
    hem: 'Hem',
    takeIn: 'Take in',
    letOut: 'Let out',
    sleeves: 'Sleeves',
    taper: 'Taper',
    zip: 'Zip',
    buttons: 'Buttons',
    patch: 'Patch',
    lining: 'Lining',
    darn: 'Darn',
    other: 'Other',
};

export const ALTERATION_STATUS: Record<string, { label: string; tone: StatusTone }> = {
    pinned: { label: 'Pinned', tone: 'neutral' },
    withTailor: { label: 'With the tailor', tone: 'info' },
    readyForFitting: { label: 'Ready for fitting', tone: 'success' },
    fitted: { label: 'Fitted', tone: 'success' },
    reAlter: { label: 'Re-alter', tone: 'warning' },
    done: { label: 'Done', tone: 'neutral' },
};

export const FITTING_OUTCOME: Record<string, string> = { ok: 'Fits', reAlter: 'Needs re-altering', noShow: 'Did not come' };

export const CLAIM_KIND: Record<string, string> = { damage: 'Damage', loss: 'Loss', notDone: 'Not done', wrongItem: 'Wrong item', other: 'Other' };

export const CLAIM_REMEDY: Record<string, string> = {
    reclean: 'Re-clean',
    priceReduction: 'Price reduction',
    refund: 'Refund',
    compensation: 'Compensation',
    rejected: 'Rejected',
};

export const CLAIM_STATUS: Record<string, { label: string; tone: StatusTone }> = {
    open: { label: 'Open', tone: 'warning' },
    offered: { label: 'Offer made', tone: 'info' },
    accepted: { label: 'Offer accepted', tone: 'success' },
    rejected: { label: 'Rejected', tone: 'neutral' },
    closed: { label: 'Closed', tone: 'neutral' },
};

/** A portal request's status (D5a, REQUESTS.md): the till applies or refuses it. */
export const REQUEST_STATUS: Record<string, { label: string; tone: StatusTone }> = {
    pending: { label: 'Waiting for the shop', tone: 'warning' },
    applied: { label: 'Done', tone: 'success' },
    refused: { label: 'Refused', tone: 'danger' },
    cancelled: { label: 'Cancelled', tone: 'neutral' },
};

export const CLAIM_EVENT: Record<string, string> = {
    opened: 'Opened',
    note: 'Note',
    offered: 'Offer made',
    accepted: 'Offer accepted',
    rejected: 'Rejected',
    reclean: 'Re-clean booked',
    refund: 'Refunded',
    compensation: 'Compensation paid',
    closed: 'Closed',
    reopened: 'Reopened',
};

export const DISPOSAL_KIND: Record<string, string> = {
    sold: 'Sold',
    donated: 'Given to charity',
    destroyed: 'Destroyed',
    returnedLate: 'Returned late',
};

export const NOTICE_KIND: Record<string, string> = {
    noticeToCollect: 'Notice to collect',
    noticeOfIntentionToSell: 'Notice of intention to sell',
    reminder: 'Reminder',
};

export const NOTICE_METHOD: Record<string, string> = {
    hand: 'By hand',
    post: 'Post',
    recorded: 'Recorded delivery',
    signedFor: 'Signed for',
    specialDelivery: 'Special delivery',
    email: 'E-mail',
    sms: 'Text message',
};

export const CONTACT_KIND: Record<string, string> = { call: 'Call', text: 'Text', email: 'E-mail', letter: 'Letter', visit: 'Visit', other: 'Other' };

export const MESSAGE_CHANNEL: Record<string, string> = { sms: 'Text', whatsApp: 'WhatsApp', email: 'E-mail' };

export const MESSAGE_STATUS: Record<string, { label: string; tone: StatusTone }> = {
    pending: { label: 'Waiting', tone: 'neutral' },
    sent: { label: 'Sent', tone: 'success' },
    failed: { label: 'Failed', tone: 'danger' },
    cancelled: { label: 'Cancelled', tone: 'neutral' },
};

export const PRICED_BY: Record<string, string> = { piece: 'Per piece', kg: 'Per kg', measure: 'Per unit measured' };

export const UPCHARGE_KIND: Record<string, string> = { perPiece: '£ a piece', perTicket: '£ once a ticket', percent: '% of the line' };

/** An upcharge's `services` names (PascalCase, as the till stores them) in words. */
export const STORED_SERVICE: Record<string, string> = {
    DryClean: 'Dry clean',
    Laundry: 'Laundry',
    PressOnly: 'Press only',
    WetClean: 'Wet clean',
    Household: 'Household',
    Bridal: 'Bridal',
    Alteration: 'Alterations',
    Repair: 'Repairs',
    ShoeRepair: 'Shoe repair',
    Other: 'Other',
};

/** "Same day" for 0, else "2 working days". */
export function readyIn(days: number | null): string {
    return days === null ? '—' : days === 0 ? 'Same day' : `${days} working day${days === 1 ? '' : 's'}`;
}

export const INVOICE_STATUS: Record<string, { label: string; tone: StatusTone }> = {
    draft: { label: 'Draft', tone: 'neutral' },
    issued: { label: 'Issued', tone: 'info' },
    paid: { label: 'Paid', tone: 'success' },
    void: { label: 'Void', tone: 'neutral' },
};

export const PAYMENT_KIND: Record<string, string> = {
    deposit: 'Deposit',
    partPayment: 'Paid at drop-off',
    collection: 'Paid at collection',
    refund: 'Refund',
};

export const PHOTO_KIND: Record<string, string> = { intake: 'At drop-off', claim: 'For a claim', fitting: 'At a fitting' };

export const STARCH: Record<string, string> = { none: 'No starch', light: 'Light starch', medium: 'Medium starch', heavy: 'Heavy starch' };
export const FINISH: Record<string, string> = { hanger: 'On a hanger', folded: 'Folded' };
export const CREASE: Record<string, string> = { noPreference: 'No crease preference', crease: 'Crease', noCrease: 'No crease' };
export const ACCOUNT_KIND: Record<string, string> = { hotel: 'Hotel', corporate: 'Business', agent: 'Agent', other: 'Other' };

/** A word for a list value, or the value as the till sent it. */
export function word(words: Record<string, string>, value: string | null | undefined): string {
    return value ? (words[value] ?? value) : '—';
}

export function Pill({ map, value }: { map: Record<string, { label: string; tone: StatusTone }>; value: string | null }) {
    if (!value) {
        return <span className="text-muted-foreground">—</span>;
    }

    return <StatusPill tone={map[value]?.tone ?? 'neutral'}>{map[value]?.label ?? value}</StatusPill>;
}

/** A ticket's status, "Overdue" when in progress past its promised time (a ticket on the rail is never overdue). */
export function TicketStatus({ status, overdue }: { status: string | null; overdue: boolean }) {
    return overdue ? <StatusPill tone="danger">Overdue</StatusPill> : <Pill map={TICKET_STATUS} value={status} />;
}

const dateTimeFormat = () => zonedDateFormat(dateLocale(), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
const dayFormat = () => zonedDateFormat(dateLocale(), { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });

/** "2 Dec 2026, 17:30" in UK time, from a UTC instant. */
export function shopDateTime(iso: string | null): string {
    return iso ? dateTimeFormat().format(new Date(iso)) : '—';
}

/** "Wed 2 Dec 2026" in UK time, from a UTC instant. */
export function shopDay(iso: string | null): string {
    return iso ? dayFormat().format(new Date(iso)) : '—';
}

export function TicketLink({ id, ticketNo }: { id: string; ticketNo: number | null }) {
    return (
        <Link href={route('app.drycleaning.ticket', id)} className="text-primary font-medium tabular-nums hover:underline">
            {ticketNo !== null ? `#${ticketNo}` : 'Ticket'}
        </Link>
    );
}

type Tab = 'tickets' | 'production' | 'alterations' | 'uncollected' | 'claims' | 'requests' | 'priceList' | 'accounts' | 'settings';

/** The Dry cleaning frame: header, the section tabs (PORTAL-ADMIN §3, in the till's order), then the page. */
export function DryCleaningPageLayout({
    tab,
    title,
    description,
    children,
}: {
    tab: Tab;
    title: string;
    description: ReactNode;
    children: ReactNode;
}) {
    return (
        <AppLayout>
            <Head title={`${title} · Dry cleaning`} />
            <PageHeader
                title="Dry cleaning"
                description={description}
                tabs={
                    <PageTabs
                        label="Dry cleaning sections"
                        tabs={[
                            { label: 'Tickets', href: route('app.drycleaning.tickets'), active: tab === 'tickets' },
                            { label: 'Production', href: route('app.drycleaning.production'), active: tab === 'production' },
                            { label: 'Alterations', href: route('app.drycleaning.alterations'), active: tab === 'alterations' },
                            { label: 'Uncollected', href: route('app.drycleaning.uncollected'), active: tab === 'uncollected' },
                            { label: 'Claims', href: route('app.drycleaning.claims'), active: tab === 'claims' },
                            { label: 'Requests', href: route('app.drycleaning.requests'), active: tab === 'requests' },
                            { label: 'Price list', href: route('app.drycleaning.price-list'), active: tab === 'priceList' },
                            { label: 'Accounts', href: route('app.drycleaning.accounts'), active: tab === 'accounts' },
                            { label: 'Settings', href: route('app.drycleaning.settings'), active: tab === 'settings' },
                        ]}
                    />
                }
            />
            <div className="grid min-w-0 gap-6 [&>*]:min-w-0">{children}</div>
        </AppLayout>
    );
}

/** Shop picker: only when the user sees more than one dry cleaner shop and is not pinned to one. */
export function ShopFilter({ filters, update }: { filters: DryCleaningFilters; update: (params: TableParams) => void }) {
    if (filters.shopLocked || filters.shops.length < 2) {
        return null;
    }

    return (
        <FilterSelect
            value={filters.shop}
            onChange={(value) => update({ shop: value ?? 'all', page: undefined })}
            all="Every dry cleaner shop"
            options={filters.shops}
            label="Filter by shop"
        />
    );
}

/** "Read only here" note: every change happens on the till (PORTAL-ADMIN §3, §6 item 5). */
export const TILL_ONLY = 'Read only: marking ready, collecting, taking payment, letters and every other ticket action happen on the till.';
