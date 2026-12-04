import { DryCleaningPageLayout, shopDateTime, ShopFilter, TicketLink, TicketStatus, TILL_ONLY } from '@/components/app/drycleaning/format';
import { type TicketRow, type TicketsProps, type TicketStatusFilter } from '@/components/app/drycleaning/types';
import { FilterSelect } from '@/components/app/setup/fields';
import { DataTable, useTableQuery } from '@/components/shared/data-table';
import { EmptyState } from '@/components/shared/empty-state';
import { MoneyIcon } from '@/components/shared/money-icon';
import { StatCard, StatGrid } from '@/components/shared/stat-card';
import { StatusPill } from '@/components/shared/status-badge';
import { money, number } from '@/components/shared/trading/format';
import { Input } from '@/components/ui/input';
import { type ColumnDef } from '@tanstack/react-table';
import { AlarmClock, CalendarClock, Hourglass, Shirt } from 'lucide-react';

const ONLY = ['tickets', 'counts', 'status', 'owes', 'from', 'to', 'filters'];

const STATUS_OPTIONS: { value: TicketStatusFilter; label: string }[] = [
    { value: 'inProgress', label: 'In progress' },
    { value: 'ready', label: 'Ready to collect' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'dueToday', label: 'Promised for today' },
    { value: 'collected', label: 'Collected' },
    { value: 'disposed', label: 'Disposed of' },
    { value: 'every', label: 'Every ticket' },
];

function Flags({ row }: { row: TicketRow }) {
    const flags = [
        row.isExpress && { key: 'express', label: 'Express', tone: 'warning' as const },
        row.isQuickDrop && { key: 'quick', label: 'Quick drop', tone: 'neutral' as const },
        row.isOnAccount && { key: 'account', label: 'On account', tone: 'info' as const },
        row.disputed && { key: 'disputed', label: 'Disputed', tone: 'danger' as const },
    ].filter((f): f is { key: string; label: string; tone: 'warning' | 'neutral' | 'info' | 'danger' } => Boolean(f));

    return flags.length === 0 ? null : (
        <div className="flex flex-wrap gap-1">
            {flags.map((f) => (
                <StatusPill key={f.key} tone={f.tone}>
                    {f.label}
                </StatusPill>
            ))}
        </div>
    );
}

const columns: ColumnDef<TicketRow>[] = [
    {
        id: 'ticket_no',
        header: 'Ticket',
        enableSorting: true,
        meta: { mobile: 'title' },
        cell: ({ row }) => (
            <div className="grid gap-1 leading-5">
                <span>
                    <TicketLink id={row.original.id} ticketNo={row.original.ticketNo} />
                    <span className="text-muted-foreground ml-2 font-mono text-xs">{row.original.barcode}</span>
                </span>
                <Flags row={row.original} />
            </div>
        ),
    },
    {
        id: 'customer',
        header: 'Customer',
        meta: { mobile: 'field' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span className="font-medium">{row.original.customerName || '—'}</span>
                <span className="text-muted-foreground text-xs">{[row.original.customerPhone, row.original.shop].filter(Boolean).join(' · ')}</span>
            </div>
        ),
    },
    {
        id: 'dropped_at',
        header: 'Dropped off',
        enableSorting: true,
        meta: { mobile: 'field' },
        cell: ({ row }) => <span className="whitespace-nowrap">{shopDateTime(row.original.droppedAt)}</span>,
    },
    {
        id: 'ready_at',
        header: 'Promised',
        enableSorting: true,
        meta: { mobile: 'field' },
        cell: ({ row }) => (
            <span className={row.original.overdue ? 'text-destructive font-medium whitespace-nowrap' : 'whitespace-nowrap'}>
                {shopDateTime(row.original.readyAt)}
            </span>
        ),
    },
    {
        id: 'status',
        header: 'Status',
        meta: { mobile: 'aside' },
        cell: ({ row }) => (
            <div className="grid justify-items-start gap-1">
                <TicketStatus status={row.original.status} overdue={row.original.overdue} />
                {row.original.rackSlot && <span className="text-muted-foreground text-xs">Rail {row.original.rackSlot}</span>}
            </div>
        ),
    },
    {
        id: 'pieces',
        header: 'Pieces',
        meta: { align: 'right', mobile: 'field' },
        cell: ({ row }) => (
            <div className="grid justify-items-end leading-5 tabular-nums">
                <span>{number(row.original.piecesCount)}</span>
                <span className="text-muted-foreground text-xs">
                    {row.original.piecesCollected > 0
                        ? `${number(row.original.piecesCollected)} collected`
                        : `${number(row.original.piecesReady)} ready`}
                </span>
            </div>
        ),
    },
    {
        id: 'balance',
        header: 'Total · still owed',
        meta: { align: 'right', mobile: 'field', label: 'Still owed' },
        cell: ({ row }) => {
            const owed = Number(row.original.balance ?? 0) > 0.005;

            return (
                <div className="grid justify-items-end leading-5 tabular-nums">
                    <span>{row.original.total !== null ? money(row.original.total) : '—'}</span>
                    <span className={owed ? 'text-warning-foreground text-xs font-medium' : 'text-muted-foreground text-xs'}>
                        {owed ? `${money(row.original.balance ?? '0')} to pay` : 'Paid'}
                    </span>
                </div>
            );
        },
    },
];

/** D2, PORTAL-ADMIN §3.4: the dry cleaner's tickets, read only, as the till's Orders screen counts them. */
export default function DryCleaningTickets({ tickets, counts, status, owes, from, to, filters }: TicketsProps) {
    const { update, loading } = useTableQuery({ only: ONLY });
    const pick = (next: TicketStatusFilter, owesToo = false) =>
        update({ status: next === 'open' ? undefined : next, owes: owesToo ? '1' : undefined, page: undefined });

    return (
        <DryCleaningPageLayout
            tab="tickets"
            title="Tickets"
            description={`Garments taken in on your dry cleaner's tills, with what each ticket still owes. ${TILL_ONLY}`}
        >
            <StatGrid columns={4}>
                <StatCard
                    label="Open tickets"
                    value={number(counts.open)}
                    hint={`${number(counts.inProgress)} in progress`}
                    icon={Shirt}
                    tone="primary"
                />
                <StatCard label="Promised for today" value={number(counts.dueToday)} hint="Still open" icon={CalendarClock} tone="neutral" />
                <StatCard
                    label="Overdue"
                    value={number(counts.overdue)}
                    hint="In progress past the promised time"
                    icon={AlarmClock}
                    tone={counts.overdue > 0 ? 'danger' : 'neutral'}
                />
                <StatCard
                    label="Not paid"
                    value={number(counts.notPaid)}
                    hint="Open tickets that still owe"
                    icon={MoneyIcon}
                    tone={counts.notPaid > 0 ? 'warning' : 'neutral'}
                />
            </StatGrid>

            <DataTable
                columns={columns}
                data={tickets.data}
                meta={tickets.meta}
                onChange={update}
                loading={loading}
                searchPlaceholder="Ticket, customer, phone or tag"
                getRowId={(row) => row.id}
                filters={
                    <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-1 sm:flex-row sm:flex-wrap sm:items-center">
                        <ShopFilter filters={filters} update={update} />
                        <FilterSelect
                            value={status === 'open' ? null : status}
                            onChange={(value) => pick((value as TicketStatusFilter | undefined) ?? 'open', owes)}
                            all="Open tickets"
                            options={STATUS_OPTIONS}
                            label="Filter by status"
                        />
                        <FilterSelect
                            value={owes ? '1' : null}
                            onChange={(value) => update({ owes: value, page: undefined })}
                            all="Paid or not"
                            options={[{ value: '1', label: 'Still owes money' }]}
                            label="Filter by payment"
                        />
                        <div className="flex w-full items-center gap-1.5 sm:w-auto">
                            <Input
                                type="date"
                                className="h-9 w-full min-w-0 flex-1 sm:w-38 sm:flex-none"
                                aria-label="Promised from"
                                value={from ?? ''}
                                max={to ?? undefined}
                                onChange={(e) => update({ from: e.target.value || undefined, page: undefined })}
                            />
                            <span className="text-muted-foreground text-sm">to</span>
                            <Input
                                type="date"
                                className="h-9 w-full min-w-0 flex-1 sm:w-38 sm:flex-none"
                                aria-label="Promised to"
                                value={to ?? ''}
                                min={from ?? undefined}
                                onChange={(e) => update({ to: e.target.value || undefined, page: undefined })}
                            />
                        </div>
                    </div>
                }
                empty={
                    <EmptyState
                        icon={Hourglass}
                        title={status === 'open' && !owes && !from && !to && !tickets.meta.search ? 'No open tickets' : 'No tickets match'}
                        body={
                            status === 'open' && !owes && !from && !to && !tickets.meta.search
                                ? 'Tickets taken in on the dry cleaner’s tills appear here after they sync.'
                                : 'Try another status, dates or search.'
                        }
                    />
                }
            />
        </DryCleaningPageLayout>
    );
}
