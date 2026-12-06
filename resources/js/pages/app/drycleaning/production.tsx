import { DryCleaningPageLayout, SERVICE, shopDateTime, ShopFilter, STAGE, TicketLink, TILL_ONLY, word } from '@/components/app/drycleaning/format';
import { ShopRequestDialog, type ShopAsk } from '@/components/app/drycleaning/shop-request-dialog';
import { type ProductionProps } from '@/components/app/drycleaning/types';
import { FilterSelect } from '@/components/app/setup/fields';
import { DataTable, useTableQuery } from '@/components/shared/data-table';
import { EmptyState } from '@/components/shared/empty-state';
import { RowActions } from '@/components/shared/row-actions';
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { money, number } from '@/components/shared/trading/format';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { type ColumnDef } from '@tanstack/react-table';
import { Archive, ArchiveRestore, Factory, Pencil, Plus, Send, Shirt } from 'lucide-react';
import { useState } from 'react';

const ONLY = ['stages', 'stage', 'pieces', 'sendOuts', 'rackAudits', 'plants', 'sendable', 'filters', 'canRequest'];

type PieceRow = ProductionProps['pieces']['data'][number];

const columns: ColumnDef<PieceRow>[] = [
    {
        id: 'piece',
        header: 'Piece',
        meta: { mobile: 'title' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span className="font-medium">{row.original.description}</span>
                <span className="text-muted-foreground font-mono text-xs">{row.original.tagBarcode ?? '—'}</span>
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
    {
        id: 'status',
        header: 'Stage',
        meta: { mobile: 'aside' },
        cell: ({ row }) => (
            <div className="grid justify-items-start gap-1">
                <StatusPill tone={row.original.stage === 'ready' ? 'success' : 'info'}>{word(STAGE, row.original.stage)}</StatusPill>
                {row.original.isExpress && <StatusPill tone="warning">Express</StatusPill>}
            </div>
        ),
    },
    {
        id: 'stage_at',
        header: 'Since',
        enableSorting: true,
        meta: { mobile: 'field' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span className="whitespace-nowrap">{shopDateTime(row.original.stageAt)}</span>
                {row.original.stageBy && <span className="text-muted-foreground text-xs">{row.original.stageBy}</span>}
            </div>
        ),
    },
    { id: 'service', header: 'Service', meta: { mobile: 'field' }, cell: ({ row }) => word(SERVICE, row.original.service) },
    { id: 'rack_slot', header: 'Rail', enableSorting: true, meta: { mobile: 'field' }, cell: ({ row }) => row.original.rackSlot ?? '—' },
    {
        id: 'promised',
        header: 'Promised',
        meta: { mobile: 'field' },
        cell: ({ row }) => <span className="whitespace-nowrap">{shopDateTime(row.original.readyAt)}</span>,
    },
];

/**
 * D2, PORTAL-ADMIN §3.5: pieces through production, plant send-outs and rail checks. D5c: owners and managers ask the
 * shop's till to send pieces to a plant, take them back, and add, change or archive plants (request groups b and f).
 */
export default function DryCleaningProduction({
    stages,
    stage,
    pieces,
    sendOuts,
    rackAudits,
    plants,
    sendable,
    filters,
    canRequest,
}: ProductionProps) {
    const { update, loading } = useTableQuery({ only: ONLY });
    const [asking, setAsking] = useState<ShopAsk | null>(null);
    const total = stages.reduce((sum, s) => sum + s.count, 0);
    const description = canRequest
        ? "Pieces in the shop's hands, stage by stage. Send-outs and plants are asked of the shop's till below; moving a piece and the rail check happen on the till."
        : `Pieces in the shop's hands, stage by stage. ${TILL_ONLY}`;

    return (
        <DryCleaningPageLayout tab="production" title="Production" description={description}>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {stages.map((s) => (
                    <button
                        key={s.stage}
                        type="button"
                        onClick={() => update({ stage: stage === s.stage ? undefined : s.stage, page: undefined })}
                        aria-pressed={stage === s.stage}
                        className={cn(
                            'rounded-card bg-card shadow-card focus-visible:ring-ring grid gap-1 border px-4 py-3 text-left transition focus-visible:ring-2 focus-visible:outline-none',
                            stage === s.stage ? 'border-primary ring-primary/30 ring-2' : 'hover:border-primary/40',
                        )}
                    >
                        <span className="text-muted-foreground text-xs">{word(STAGE, s.stage)}</span>
                        <span className="text-2xl font-semibold tabular-nums">{number(s.count)}</span>
                    </button>
                ))}
            </div>

            <DataTable
                columns={columns}
                data={pieces.data}
                meta={pieces.meta}
                onChange={update}
                loading={loading}
                searchPlaceholder="Tag, garment or rail slot"
                getRowId={(row) => row.id}
                filters={
                    <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-1 sm:flex-row sm:flex-wrap sm:items-center">
                        <ShopFilter filters={filters} update={update} />
                        <FilterSelect
                            value={stage}
                            onChange={(value) => update({ stage: value, page: undefined })}
                            all={`Every stage (${number(total)})`}
                            options={stages.map((s) => ({ value: s.stage, label: word(STAGE, s.stage) }))}
                            label="Filter by stage"
                        />
                    </div>
                }
                empty={
                    <EmptyState icon={Shirt} title="No pieces in store" body="Pieces taken in on the till appear here until they are collected." />
                }
            />

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2 [&>*]:min-w-0">
                <SectionCard
                    title="Sent to the plant"
                    description="Manifests sent out and what has come back."
                    flush
                    actions={
                        canRequest && (
                            <Button variant="outline" size="sm" onClick={() => setAsking({ action: 'sendOutCreate' })}>
                                <Send className="size-4" />
                                Send to the plant
                            </Button>
                        )
                    }
                >
                    {sendOuts.length === 0 ? (
                        <EmptyState size="sm" icon={Factory} title="Nothing sent out" body="Send-outs made on the till appear here." />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Send-out</TableHead>
                                    <TableHead>Sent</TableHead>
                                    <TableHead className="text-right">Back</TableHead>
                                    {canRequest && <TableHead className="w-0" />}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {sendOuts.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell>
                                            <div className="grid leading-5">
                                                <span className="font-medium">{s.number}</span>
                                                <span className="text-muted-foreground text-xs">{[s.plant, s.shop].filter(Boolean).join(' · ')}</span>
                                            </div>
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">{shopDateTime(s.sentAt)}</TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {number(s.piecesBack)} of {number(s.pieces)}
                                            {s.receivedAt && <div className="text-muted-foreground text-xs">{shopDateTime(s.receivedAt)}</div>}
                                        </TableCell>
                                        {canRequest && (
                                            <TableCell className="text-right">
                                                {(s.out.length > 0 || !s.receivedAt) && (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => setAsking({ action: 'sendOutReceive', sendOut: s })}
                                                    >
                                                        Receive
                                                    </Button>
                                                )}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </SectionCard>
                <SectionCard title="Rail checks" description="The latest rack audits: tickets found and missing." flush>
                    {rackAudits.length === 0 ? (
                        <EmptyState size="sm" title="No rail checks yet" body="Rack audits done on the till appear here." />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>When</TableHead>
                                    <TableHead className="text-right">Scanned</TableHead>
                                    <TableHead className="text-right">Missing</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rackAudits.map((a) => (
                                    <TableRow key={a.id}>
                                        <TableCell>
                                            <div className="grid leading-5">
                                                <span className="whitespace-nowrap">{shopDateTime(a.at)}</span>
                                                {(a.shop || a.note) && (
                                                    <span className="text-muted-foreground text-xs">
                                                        {[a.shop, a.note].filter(Boolean).join(' · ')}
                                                    </span>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">{number(a.scanned)}</TableCell>
                                        <TableCell className={cn('text-right tabular-nums', a.missing > 0 && 'text-destructive font-medium')}>
                                            {number(a.missing)}
                                            {a.missing > 0 && <div className="text-xs">{money(a.missingValue)}</div>}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </SectionCard>
            </div>

            <SectionCard
                title="Plants"
                description={
                    canRequest
                        ? 'The cleaning plants the shop sends work to.'
                        : 'The cleaning plants the shop sends work to. Added and changed on the till.'
                }
                flush
                actions={
                    canRequest && (
                        <Button variant="outline" size="sm" onClick={() => setAsking({ action: 'plantSave' })}>
                            <Plus className="size-4" />
                            Add a plant
                        </Button>
                    )
                }
            >
                {plants.length === 0 ? (
                    <EmptyState size="sm" title="No plants" body="The shop has not set up a plant yet." />
                ) : (
                    <Table>
                        <TableBody>
                            {plants.map((p) => (
                                <TableRow key={p.id}>
                                    <TableCell className="font-medium">{p.name}</TableCell>
                                    <TableCell className="text-muted-foreground">
                                        {[p.phone, p.address, p.shop].filter(Boolean).join(' · ') || '—'}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {p.isActive ? <StatusPill tone="success">In use</StatusPill> : <StatusPill>Archived</StatusPill>}
                                    </TableCell>
                                    {canRequest && (
                                        <TableCell className="w-0 text-right">
                                            <RowActions
                                                label={`Actions for ${p.name}`}
                                                actions={[
                                                    { label: 'Change', icon: Pencil, onSelect: () => setAsking({ action: 'plantSave', plant: p }) },
                                                    p.isActive
                                                        ? {
                                                              label: 'Archive',
                                                              icon: Archive,
                                                              destructive: true,
                                                              onSelect: () => setAsking({ action: 'plantArchive', plant: p }),
                                                          }
                                                        : {
                                                              label: 'Bring back',
                                                              icon: ArchiveRestore,
                                                              onSelect: () => setAsking({ action: 'plantArchive', plant: p }),
                                                          },
                                                ]}
                                            />
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </SectionCard>

            <ShopRequestDialog
                ask={asking}
                onClose={() => setAsking(null)}
                shops={filters.shops}
                shop={filters.shop}
                plants={plants}
                sendable={sendable}
            />
        </DryCleaningPageLayout>
    );
}
