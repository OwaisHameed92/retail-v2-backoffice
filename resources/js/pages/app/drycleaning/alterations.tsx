import {
    ALTERATION_KIND,
    ALTERATION_STATUS,
    DryCleaningPageLayout,
    FITTING_OUTCOME,
    Pill,
    shopDateTime,
    ShopFilter,
    TicketLink,
    TILL_ONLY,
    word,
} from '@/components/app/drycleaning/format';
import { type AlterationsProps } from '@/components/app/drycleaning/types';
import { FilterSelect } from '@/components/app/setup/fields';
import { DataTable, useTableQuery } from '@/components/shared/data-table';
import { EmptyState } from '@/components/shared/empty-state';
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { money, number } from '@/components/shared/trading/format';
import { Table, TableBody, TableCell, TableRow } from '@/components/ui/table';
import { type ColumnDef } from '@tanstack/react-table';
import { Ruler } from 'lucide-react';

const ONLY = ['alterations', 'counts', 'status', 'tailors', 'filters'];

type Row = AlterationsProps['alterations']['data'][number];

const columns: ColumnDef<Row>[] = [
    {
        id: 'work',
        header: 'Alteration',
        meta: { mobile: 'title' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span className="font-medium">
                    {word(ALTERATION_KIND, row.original.kind)}
                    {row.original.measurement && ` ${row.original.measurement}${row.original.unit === 'cm' ? ' cm' : '"'}`}
                </span>
                {row.original.detail && <span className="text-muted-foreground text-xs">{row.original.detail}</span>}
            </div>
        ),
    },
    {
        id: 'ticket',
        header: 'Ticket',
        meta: { mobile: 'field' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <TicketLink id={row.original.ticketId} ticketNo={row.original.ticketNo} />
                <span className="text-muted-foreground text-xs">{[row.original.customerName, row.original.shop].filter(Boolean).join(' · ')}</span>
            </div>
        ),
    },
    { id: 'tailor', header: 'Tailor', meta: { mobile: 'field' }, cell: ({ row }) => row.original.tailor ?? '—' },
    {
        id: 'fitting_at',
        header: 'Fitting',
        enableSorting: true,
        meta: { mobile: 'field' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span className="whitespace-nowrap">{shopDateTime(row.original.fittingAt)}</span>
                {row.original.lastOutcome && (
                    <span className="text-muted-foreground text-xs">Last: {word(FITTING_OUTCOME, row.original.lastOutcome)}</span>
                )}
            </div>
        ),
    },
    { id: 'status', header: 'Status', meta: { mobile: 'aside' }, cell: ({ row }) => <Pill map={ALTERATION_STATUS} value={row.original.status} /> },
    {
        id: 'price',
        header: 'Price',
        meta: { align: 'right', mobile: 'field' },
        cell: ({ row }) => <span className="tabular-nums">{row.original.price ? money(row.original.price) : '—'}</span>,
    },
];

/** D2, PORTAL-ADMIN §3.5: alterations and the shop's tailors, read only. */
export default function DryCleaningAlterations({ alterations, counts, status, tailors, filters }: AlterationsProps) {
    const { update, loading } = useTableQuery({ only: ONLY });

    return (
        <DryCleaningPageLayout
            tab="alterations"
            title="Alterations"
            description={`Hems, take-ins and repairs, from pinning to the last fitting. ${TILL_ONLY}`}
        >
            <div className="flex flex-wrap gap-2">
                {counts.map((c) => (
                    <StatusPill key={c.status} tone={ALTERATION_STATUS[c.status]?.tone ?? 'neutral'}>
                        {ALTERATION_STATUS[c.status]?.label ?? c.status} · {number(c.count)}
                    </StatusPill>
                ))}
            </div>

            <DataTable
                columns={columns}
                data={alterations.data}
                meta={alterations.meta}
                onChange={update}
                loading={loading}
                searchPlaceholder="Ticket, customer or detail"
                getRowId={(row) => row.id}
                filters={
                    <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-1 sm:flex-row sm:flex-wrap sm:items-center">
                        <ShopFilter filters={filters} update={update} />
                        <FilterSelect
                            value={status === 'open' ? null : status}
                            onChange={(value) => update({ status: value, page: undefined })}
                            all="Not finished"
                            options={[
                                ...Object.entries(ALTERATION_STATUS).map(([value, s]) => ({ value, label: s.label })),
                                { value: 'every', label: 'Every alteration' },
                            ]}
                            label="Filter by status"
                        />
                    </div>
                }
                empty={<EmptyState icon={Ruler} title="No alterations" body="Alterations taken in on the till appear here." />}
            />

            <SectionCard title="Tailors" description="Added, changed and archived on the till." flush>
                {tailors.length === 0 ? (
                    <EmptyState size="sm" title="No tailors" body="The shop has not set up a tailor on its till." />
                ) : (
                    <Table>
                        <TableBody>
                            {tailors.map((t) => (
                                <TableRow key={t.id}>
                                    <TableCell className="font-medium">{t.name}</TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {[t.isExternal ? 'Outside tailor' : 'In the shop', t.phone, t.shop].filter(Boolean).join(' · ')}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {t.isActive ? <StatusPill tone="success">Working</StatusPill> : <StatusPill>Archived</StatusPill>}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </SectionCard>
        </DryCleaningPageLayout>
    );
}
