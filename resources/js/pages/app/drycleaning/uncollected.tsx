import { DISPOSAL_KIND, DryCleaningPageLayout, shopDateTime, shopDay, ShopFilter, TicketLink, word } from '@/components/app/drycleaning/format';
import { type UncollectedProps } from '@/components/app/drycleaning/types';
import { UncollectedRequestDialog, type UncollectedAsk } from '@/components/app/drycleaning/uncollected-request-dialog';
import { FilterSelect } from '@/components/app/setup/fields';
import { DataTable, useTableQuery } from '@/components/shared/data-table';
import { EmptyState } from '@/components/shared/empty-state';
import { RowActions } from '@/components/shared/row-actions';
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { money, number } from '@/components/shared/trading/format';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { router } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { PackageCheck } from 'lucide-react';
import { useMemo, useState } from 'react';

const ONLY = ['tickets', 'waiting', 'buckets', 'age', 'disposals', 'filters', 'canRequest', 'canDispose'];

type Row = UncollectedProps['tickets']['data'][number];

const baseColumns: ColumnDef<Row>[] = [
    {
        id: 'ticket_no',
        header: 'Ticket',
        enableSorting: true,
        meta: { mobile: 'title' },
        cell: ({ row }) => (
            <div className="grid gap-1 leading-5">
                <TicketLink id={row.original.id} ticketNo={row.original.ticketNo} />
                {row.original.disputed && <StatusPill tone="danger">Disputed</StatusPill>}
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
        id: 'ready_stamped_at',
        header: 'Ready since',
        enableSorting: true,
        meta: { mobile: 'field' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span className="whitespace-nowrap">{shopDay(row.original.readyStampedAt)}</span>
                <span className={cn('text-xs', (row.original.days ?? 0) >= 90 ? 'text-destructive font-medium' : 'text-muted-foreground')}>
                    {row.original.days !== null ? `${number(row.original.days)} days` : 'Not stamped'}
                </span>
            </div>
        ),
    },
    {
        id: 'status',
        header: 'Letters · contact',
        meta: { mobile: 'aside', label: 'Letters' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span>
                    {row.original.notices === 0 ? 'No letters' : `${number(row.original.notices)} sent, last ${shopDay(row.original.lastNoticeAt)}`}
                </span>
                <span className="text-muted-foreground text-xs">
                    {row.original.lastContactAt ? `Last contact ${shopDay(row.original.lastContactAt)}` : 'No contact recorded'}
                </span>
            </div>
        ),
    },
    {
        id: 'owed',
        header: 'Still owed',
        meta: { align: 'right', mobile: 'field' },
        cell: ({ row }) => <span className="tabular-nums">{money(row.original.balance ?? '0')}</span>,
    },
];

/**
 * D2, PORTAL-ADMIN §3.7: ready goods nobody has collected, aged from the day the work was finished. The portal never
 * sends a letter or disposes of anything: each step is a person's action on the till.
 */
/**
 * D2, PORTAL-ADMIN §3.7: ready tickets not collected, aged, and the disposals. D5e: owners and managers ask the shop's
 * till to log a contact or make a letter, and the owner to dispose of the goods; each step is a person's decision and
 * the till keeps the law's order. Recording a letter as given, e-mailing or printing it is on the ticket page.
 */
export default function DryCleaningUncollected({ tickets, waiting, buckets, age, disposals, filters, canRequest, canDispose }: UncollectedProps) {
    const { update, loading } = useTableQuery({ only: ONLY });
    const [asking, setAsking] = useState<UncollectedAsk | null>(null);
    const columns = useMemo<ColumnDef<Row>[]>(
        () =>
            canRequest
                ? [
                      ...baseColumns,
                      {
                          id: 'actions',
                          header: () => <span className="sr-only">Actions</span>,
                          meta: { align: 'right', mobile: 'actions' },
                          cell: ({ row }) => {
                              const ticket = { id: row.original.id, ticketNo: row.original.ticketNo, rowVersion: row.original.rowVersion };

                              return (
                                  <RowActions
                                      label={`Ask the shop about ticket ${row.original.ticketNo}`}
                                      actions={[
                                          { label: 'Log a contact', onSelect: () => setAsking({ action: 'uncollectedContact', ticket }) },
                                          {
                                              label: 'Make a notice to collect',
                                              onSelect: () =>
                                                  setAsking({ action: 'uncollectedNotice', step: 'prepare', ticket, kind: 'noticeToCollect' }),
                                          },
                                          {
                                              label: 'Make a notice of intention to sell',
                                              onSelect: () =>
                                                  setAsking({
                                                      action: 'uncollectedNotice',
                                                      step: 'prepare',
                                                      ticket,
                                                      kind: 'noticeOfIntentionToSell',
                                                  }),
                                          },
                                          {
                                              label: 'Make a reminder',
                                              onSelect: () => setAsking({ action: 'uncollectedNotice', step: 'prepare', ticket, kind: 'reminder' }),
                                          },
                                          {
                                              label: 'Letters: print, record as given',
                                              onSelect: () => router.visit(route('app.drycleaning.ticket', row.original.id)),
                                          },
                                          {
                                              label: 'Dispose of the goods',
                                              destructive: true,
                                              hidden: !canDispose,
                                              onSelect: () => setAsking({ action: 'uncollectedDispose', ticket }),
                                          },
                                      ]}
                                  />
                              );
                          },
                      },
                  ]
                : baseColumns,
        [canRequest, canDispose],
    );

    return (
        <DryCleaningPageLayout
            tab="uncollected"
            title="Uncollected"
            description={
                canRequest
                    ? "Ready garments still waiting, aged from the day the work was finished. Use … to ask the shop's till for each step; nothing here is ever sent by itself, and money owed back is paid out at the till."
                    : 'Ready garments still waiting, aged from the day the work was finished. Letters and disposals are done on the till, never from here.'
            }
        >
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {buckets.map((b) => (
                    <button
                        key={b.days}
                        type="button"
                        onClick={() => update({ age: age === b.days ? undefined : String(b.days), page: undefined })}
                        aria-pressed={age === b.days}
                        className={cn(
                            'rounded-card bg-card shadow-card focus-visible:ring-ring grid gap-1 border px-4 py-3 text-left transition focus-visible:ring-2 focus-visible:outline-none',
                            age === b.days ? 'border-primary ring-primary/30 ring-2' : 'hover:border-primary/40',
                        )}
                    >
                        <span className="text-muted-foreground text-xs">{b.days}+ days</span>
                        <span className="text-2xl font-semibold tabular-nums">{number(b.tickets)}</span>
                        <span className="text-muted-foreground text-xs tabular-nums">{money(b.owed)} owed</span>
                    </button>
                ))}
            </div>

            <DataTable
                columns={columns}
                data={tickets.data}
                meta={tickets.meta}
                onChange={update}
                loading={loading}
                searchPlaceholder="Ticket, customer or phone"
                getRowId={(row) => row.id}
                filters={
                    <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-1 sm:flex-row sm:flex-wrap sm:items-center">
                        <ShopFilter filters={filters} update={update} />
                        <FilterSelect
                            value={age !== null ? String(age) : null}
                            onChange={(value) => update({ age: value, page: undefined })}
                            all={`Every ready ticket (${number(waiting)})`}
                            options={buckets.map((b) => ({ value: String(b.days), label: `Waiting ${b.days}+ days` }))}
                            label="Filter by age"
                        />
                    </div>
                }
                empty={<EmptyState icon={PackageCheck} title="Nothing waiting" body="Every ready ticket has been collected." />}
            />

            <SectionCard title="Disposals" description="Goods sold, given away or destroyed after the letters, and what is owed back." flush>
                {disposals.length === 0 ? (
                    <EmptyState size="sm" title="No disposals" body="Disposals done on the till appear here." />
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ticket</TableHead>
                                    <TableHead>How</TableHead>
                                    <TableHead className="text-right">Raised</TableHead>
                                    <TableHead className="text-right">Costs</TableHead>
                                    <TableHead className="text-right">Owed to customer</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {disposals.map((d) => (
                                    <TableRow key={d.id}>
                                        <TableCell>
                                            <div className="grid leading-5">
                                                <TicketLink id={d.ticketId} ticketNo={d.ticketNo} />
                                                <span className="text-muted-foreground text-xs">
                                                    {[shopDateTime(d.at), d.shop].filter(Boolean).join(' · ')}
                                                </span>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {word(DISPOSAL_KIND, d.kind)}{' '}
                                            <span className="text-muted-foreground text-xs">· {number(d.pieces)} pieces</span>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">{money(d.proceeds)}</TableCell>
                                        <TableCell className="text-right tabular-nums">{money(d.costs)}</TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {money(d.owedToCustomer)}
                                            <div className="text-muted-foreground text-xs">
                                                {Number(d.owedToCustomer) > 0 ? (d.paidOutAt ? `Paid ${shopDay(d.paidOutAt)}` : 'Not paid yet') : ''}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </SectionCard>

            <UncollectedRequestDialog ask={asking} onClose={() => setAsking(null)} />
        </DryCleaningPageLayout>
    );
}
