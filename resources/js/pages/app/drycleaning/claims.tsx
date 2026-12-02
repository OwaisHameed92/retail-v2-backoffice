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
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { money, number } from '@/components/shared/trading/format';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { type ColumnDef } from '@tanstack/react-table';
import { ShieldAlert } from 'lucide-react';

const ONLY = ['claims', 'counts', 'group', 'bands', 'filters'];

type Row = ClaimsProps['claims']['data'][number];

const columns: ColumnDef<Row>[] = [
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

/** D2, PORTAL-ADMIN §3.8: damage, loss and not-done claims, and the compensation table, read only. */
export default function DryCleaningClaims({ claims, counts, group, bands, filters }: ClaimsProps) {
    const { update, loading } = useTableQuery({ only: ONLY });
    const tab = (value: ClaimsProps['group']) => ({
        value,
        label: { open: 'Open', offered: 'Offered', closed: 'Closed', all: 'All' }[value],
        count: value === 'all' ? undefined : counts[value],
    });

    return (
        <DryCleaningPageLayout
            tab="claims"
            title="Claims"
            description={`Damage, loss and not-done claims. Offers, refunds and pay-outs go through the till. ${TILL_ONLY}`}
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

            <SectionCard
                title="Compensation table"
                description="What share of the declared value is paid for an item of each age. The shop sets it on its till; editing it here comes later."
                flush
            >
                {bands.length === 0 ? (
                    <EmptyState
                        size="sm"
                        title="No compensation table yet"
                        body="The till ships it empty; the shop fills it in before its first claim."
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Item age</TableHead>
                                <TableHead className="text-right">Paid</TableHead>
                                <TableHead>Note</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {bands.map((b) => (
                                <TableRow key={b.id}>
                                    <TableCell className="tabular-nums">
                                        {number(b.from)}–{number(b.to)} months{' '}
                                        {b.isExample && <StatusPill tone="warning">Example, not confirmed</StatusPill>}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">{b.percent}%</TableCell>
                                    <TableCell className="text-muted-foreground">{b.note ?? '—'}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </SectionCard>
        </DryCleaningPageLayout>
    );
}
