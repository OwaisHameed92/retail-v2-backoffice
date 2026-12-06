import { ClaimRequestDialog, type ClaimAsk, type ClaimStep } from '@/components/app/drycleaning/claim-request-dialog';
import { CompensationTable } from '@/components/app/drycleaning/compensation-table';
import {
    CLAIM_KIND,
    CLAIM_REMEDY,
    CLAIM_STATUS,
    DryCleaningPageLayout,
    Pill,
    shopDay,
    ShopFilter,
    TicketLink,
    TILL_ONLY,
    word,
} from '@/components/app/drycleaning/format';
import { type ClaimsProps } from '@/components/app/drycleaning/types';
import { DataTable, useTableQuery } from '@/components/shared/data-table';
import { EmptyState } from '@/components/shared/empty-state';
import { PageTabs } from '@/components/shared/page-tabs';
import { RowActions, type RowAction } from '@/components/shared/row-actions';
import { money, number } from '@/components/shared/trading/format';
import { type ColumnDef } from '@tanstack/react-table';
import { ShieldAlert } from 'lucide-react';
import { useMemo, useState } from 'react';

const ONLY = ['claims', 'counts', 'group', 'bands', 'filters', 'canEditLists', 'canRequest'];

type Row = ClaimsProps['claims']['data'][number];

/** What may be asked of the till for a claim in this status (the till still decides: drycleaner/requests/d-claims.md). */
function offered(row: Row, ask: (a: ClaimAsk) => void): RowAction[] {
    const status = row.status ?? '';
    const closed = status === 'closed' || status === 'rejected';
    const step = (s: ClaimStep, label: string, hidden: boolean, destructive = false): RowAction => ({
        label,
        hidden,
        destructive,
        onSelect: () => ask({ action: 'claimStep', claim: row, step: s }),
    });

    return [
        { label: 'Make an offer', hidden: closed || status === 'accepted', onSelect: () => ask({ action: 'claimOffer', claim: row }) },
        step('accepted', 'Customer accepted', status !== 'offered'),
        step('declined', 'Customer turned it down', status !== 'offered'),
        step('note', 'Add a note', status === 'closed'),
        step('reopen', 'Reopen', !closed),
        { label: 'Close', hidden: closed, onSelect: () => ask({ action: 'claimClose', claim: row }) },
        step('reject', 'Reject the claim', closed, true),
    ];
}

const baseColumns: ColumnDef<Row>[] = [
    {
        id: 'opened_at',
        header: 'Opened',
        enableSorting: true,
        meta: { mobile: 'title' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span className="font-medium whitespace-nowrap">{shopDay(row.original.openedAt)}</span>
                <span className="text-xs">
                    <TicketLink id={row.original.ticketId} ticketNo={row.original.ticketNo} />
                    <span className="text-muted-foreground">{row.original.customerName ? ` · ${row.original.customerName}` : ''}</span>
                </span>
            </div>
        ),
    },
    {
        id: 'claim',
        header: 'Claim',
        meta: { mobile: 'field' },
        cell: ({ row }) => (
            <div className="grid max-w-md leading-5">
                <span className="font-medium">
                    {word(CLAIM_KIND, row.original.kind)}
                    {row.original.garment ? ` · ${row.original.garment}` : ''}
                </span>
                {row.original.description && <span className="text-muted-foreground line-clamp-2 text-xs">{row.original.description}</span>}
                {row.original.customerWants && <span className="text-muted-foreground text-xs">Wants: {row.original.customerWants}</span>}
            </div>
        ),
    },
    {
        id: 'value',
        header: 'Declared value',
        meta: { align: 'right', mobile: 'field' },
        cell: ({ row }) => (
            <div className="grid justify-items-end leading-5 tabular-nums">
                <span>{row.original.declaredValue ? money(row.original.declaredValue) : '—'}</span>
                {row.original.itemAgeMonths !== null && (
                    <span className="text-muted-foreground text-xs">{number(row.original.itemAgeMonths)} months old</span>
                )}
            </div>
        ),
    },
    {
        id: 'remedy',
        header: 'Remedy',
        meta: { mobile: 'field' },
        cell: ({ row }) =>
            row.original.remedy ? (
                <span>
                    {word(CLAIM_REMEDY, row.original.remedy)}
                    {row.original.amount && Number(row.original.amount) > 0 ? ` ${money(row.original.amount)}` : ''}
                </span>
            ) : (
                '—'
            ),
    },
    {
        id: 'deadline_at',
        header: 'Answer by',
        enableSorting: true,
        meta: { mobile: 'field' },
        cell: ({ row }) => <span className="whitespace-nowrap">{shopDay(row.original.deadlineAt)}</span>,
    },
    { id: 'status', header: 'Status', meta: { mobile: 'aside' }, cell: ({ row }) => <Pill map={CLAIM_STATUS} value={row.original.status} /> },
];

/**
 * D2, PORTAL-ADMIN §3.8: damage, loss and not-done claims, and the compensation table. D5d: owners and managers ask
 * the shop's till to make an offer, record the customer's answer, add a note, reject, close or reopen a claim
 * (request group d); a claim is opened from its ticket. No money moves here.
 */
export default function DryCleaningClaims({ claims, counts, group, bands, filters, canEditLists, canRequest }: ClaimsProps) {
    const { update, loading } = useTableQuery({ only: ONLY });
    const [asking, setAsking] = useState<ClaimAsk | null>(null);
    const columns = useMemo<ColumnDef<Row>[]>(
        () =>
            canRequest
                ? [
                      ...baseColumns,
                      {
                          id: 'actions',
                          header: () => <span className="sr-only">Actions</span>,
                          meta: { align: 'right', mobile: 'actions' },
                          cell: ({ row }) => <RowActions label="Ask the shop about this claim" actions={offered(row.original, setAsking)} />,
                      },
                  ]
                : baseColumns,
        [canRequest],
    );
    const tab = (value: ClaimsProps['group']) => ({
        value,
        label: { open: 'Open', offered: 'Offered', closed: 'Closed', all: 'All' }[value],
        count: value === 'all' ? undefined : counts[value],
    });

    return (
        <DryCleaningPageLayout
            tab="claims"
            title="Claims"
            description={
                canRequest
                    ? "Damage, loss and not-done claims. Use … on a claim to ask the shop's till to record an offer or a step; open a claim from its ticket. Refunds, pay-outs and re-cleans happen at the counter."
                    : `Damage, loss and not-done claims. Offers, refunds and pay-outs go through the till. ${TILL_ONLY}`
            }
        >
            <PageTabs
                label="Claims by status"
                tabs={(['open', 'offered', 'closed', 'all'] as const).map(tab)}
                value={group}
                onChange={(value) => update({ group: value === 'open' ? undefined : value, page: undefined })}
            />

            <div id={`tab-panel-${group}`} role="tabpanel">
                <DataTable
                    columns={columns}
                    data={claims.data}
                    meta={claims.meta}
                    onChange={update}
                    loading={loading}
                    searchPlaceholder="Ticket, customer or description"
                    getRowId={(row) => row.id}
                    filters={<ShopFilter filters={filters} update={update} />}
                    empty={<EmptyState icon={ShieldAlert} title="No claims here" body="Claims opened on the till appear here." />}
                />
            </div>

            <CompensationTable bands={bands} canEdit={canEditLists} />

            <ClaimRequestDialog ask={asking} onClose={() => setAsking(null)} />
        </DryCleaningPageLayout>
    );
}
