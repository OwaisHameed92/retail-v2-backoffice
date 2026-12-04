import { DryCleaningPageLayout, PRICED_BY, readyIn, SERVICE, STORED_SERVICE, UPCHARGE_KIND, word } from '@/components/app/drycleaning/format';
import { ItemDialog } from '@/components/app/drycleaning/item-dialog';
import { type PriceListItem, type PriceListProps, type Upcharge } from '@/components/app/drycleaning/types';
import { UpchargeDialog } from '@/components/app/drycleaning/upcharge-dialog';
import { FilterSelect } from '@/components/app/setup/fields';
import { DataTable, useTableQuery } from '@/components/shared/data-table';
import { EmptyState } from '@/components/shared/empty-state';
import { PageTabs } from '@/components/shared/page-tabs';
import { RowActions } from '@/components/shared/row-actions';
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { money, number } from '@/components/shared/trading/format';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { router } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { Archive, ArchiveRestore, Info, ListPlus, Pencil, Plus, Tags } from 'lucide-react';
import { useMemo, useState } from 'react';

const ONLY = ['items', 'upcharges', 'service', 'unpriced', 'archived', 'counts', 'canEdit', 'vatRates'];

function upchargeAmount(u: Upcharge): string {
    return u.kind === 'percent' ? `${Number(u.amount).toString()}%` : money(u.amount);
}

/** "Add UK starter list": the till's own list, with its example prices or every price at £0.00. */
function StarterDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void }) {
    const [busy, setBusy] = useState(false);
    const add = (withPrices: boolean) => {
        setBusy(true);
        router.post(
            route('app.drycleaning.starter'),
            { withPrices },
            { preserveScroll: true, onFinish: () => setBusy(false), onSuccess: () => onOpenChange(false) },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Add the UK starter list</DialogTitle>
                    <DialogDescription>
                        66 everyday items and 11 upcharges, as the till offers them. Anything already on your list is skipped, so adding twice changes
                        nothing.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2 sm:justify-between">
                    <Button variant="outline" disabled={busy} onClick={() => add(false)}>
                        All at £0.00 (not priced yet)
                    </Button>
                    <Button disabled={busy} onClick={() => add(true)}>
                        With example prices
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** D3, PORTAL-ADMIN §3.1–§3.2: the dry cleaning price list (items and upcharges), sent to every dry cleaner's till. */
export default function DryCleaningPriceList({ items, upcharges, vatRates, service, unpriced, archived, counts, canEdit }: PriceListProps) {
    const { update, loading } = useTableQuery({ only: ONLY });
    const [view, setView] = useState<'items' | 'upcharges'>('items');
    const [editing, setEditing] = useState<{ open: boolean; item: PriceListItem | null }>({ open: false, item: null });
    const [charge, setCharge] = useState<{ open: boolean; upcharge: Upcharge | null }>({ open: false, upcharge: null });
    const [starter, setStarter] = useState(false);
    const express = upcharges.find((u) => u.isExpress) ?? null;
    const archive = (item: PriceListItem) =>
        router.post(
            route(item.isActive ? 'app.drycleaning.items.archive' : 'app.drycleaning.items.restore', item.productId),
            {},
            { preserveScroll: true },
        );

    const columns = useMemo<ColumnDef<PriceListItem>[]>(
        () => [
            {
                id: 'product_name',
                header: 'Item',
                enableSorting: true,
                meta: { mobile: 'title' },
                cell: ({ row }) => (
                    <div className="grid leading-5">
                        <span className="font-medium">
                            {row.original.name} {!row.original.isActive && <StatusPill>Archived</StatusPill>}
                        </span>
                        <span className="text-muted-foreground text-xs">
                            {[
                                word(SERVICE, row.original.service),
                                `${number(row.original.piecesPerItem)} piece${row.original.piecesPerItem === 1 ? '' : 's'}`,
                                row.original.needsHeatSeal && 'heat seal',
                                row.original.needsPhoto && 'photo',
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </span>
                    </div>
                ),
            },
            {
                id: 'status',
                header: 'Price',
                meta: { align: 'right', mobile: 'aside' },
                cell: ({ row }) =>
                    Number(row.original.price) > 0 ? (
                        <div className="grid justify-items-end leading-5 tabular-nums">
                            <span className="font-medium">{money(row.original.price)}</span>
                            {row.original.pricedBy !== 'piece' && (
                                <span className="text-muted-foreground text-xs">{word(PRICED_BY, row.original.pricedBy).toLowerCase()}</span>
                            )}
                        </div>
                    ) : (
                        <StatusPill tone="warning">Not priced yet</StatusPill>
                    ),
            },
            {
                id: 'express',
                header: 'Express price',
                meta: { align: 'right', mobile: 'field' },
                cell: ({ row }) => (
                    <span className="tabular-nums">
                        {row.original.expressPrice !== null ? (
                            money(row.original.expressPrice)
                        ) : (
                            <span className="text-muted-foreground">Upcharge</span>
                        )}
                    </span>
                ),
            },
            {
                id: 'ready',
                header: 'Ready in',
                meta: { mobile: 'field' },
                cell: ({ row }) => (
                    <div className="grid leading-5">
                        <span>{readyIn(row.original.turnaroundDays)}</span>
                        {row.original.expressTurnaroundDays !== null && (
                            <span className="text-muted-foreground text-xs">Express {readyIn(row.original.expressTurnaroundDays).toLowerCase()}</span>
                        )}
                    </div>
                ),
            },
            {
                id: 'actions',
                header: '',
                meta: { mobile: 'actions' },
                cell: ({ row }) => (
                    <RowActions
                        label={`Actions for ${row.original.name}`}
                        actions={[
                            { label: 'Edit', icon: Pencil, onSelect: () => setEditing({ open: true, item: row.original }), hidden: !canEdit },
                            {
                                label: row.original.isActive ? 'Archive' : 'Put back on the list',
                                icon: row.original.isActive ? Archive : ArchiveRestore,
                                onSelect: () => archive(row.original),
                                hidden: !canEdit,
                            },
                        ]}
                    />
                ),
            },
        ],
        [canEdit],
    );

    return (
        <DryCleaningPageLayout
            tab="priceList"
            title="Price list"
            description="What each item and extra charge costs. Changes reach your dry cleaner tills at their next sync."
        >
            <Alert>
                <Info />
                <AlertDescription>
                    Every price and extra charge here prints on the price list and shows in the live total on the till, so customers see the full
                    price up front (DMCC Act 2024).
                </AlertDescription>
            </Alert>

            <PageTabs
                label="Price list sections"
                value={view}
                onChange={(value) => setView(value as 'items' | 'upcharges')}
                tabs={[
                    { label: 'Items', value: 'items', count: counts.items },
                    { label: 'Upcharges', value: 'upcharges', count: upcharges.filter((u) => u.isActive).length },
                ]}
            />

            {view === 'items' ? (
                <div id="tab-panel-items" role="tabpanel">
                    <DataTable
                        columns={columns}
                        data={items.data}
                        meta={items.meta}
                        onChange={update}
                        loading={loading}
                        searchPlaceholder="Find an item"
                        getRowId={(row) => row.productId}
                        filters={
                            <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-1 sm:flex-row sm:flex-wrap sm:items-center">
                                <FilterSelect
                                    value={service}
                                    onChange={(value) => update({ service: value, page: undefined })}
                                    all="Every service"
                                    options={Object.entries(SERVICE).map(([value, label]) => ({ value, label }))}
                                    label="Filter by service"
                                />
                                <FilterSelect
                                    value={unpriced ? '1' : null}
                                    onChange={(value) => update({ unpriced: value, page: undefined })}
                                    all="Priced or not"
                                    options={[{ value: '1', label: `Not priced yet (${number(counts.unpriced)})` }]}
                                    label="Filter by price"
                                />
                                <FilterSelect
                                    value={archived ? '1' : null}
                                    onChange={(value) => update({ archived: value, page: undefined })}
                                    all="In use"
                                    options={[{ value: '1', label: 'In use and archived' }]}
                                    label="Show archived"
                                />
                            </div>
                        }
                        toolbarActions={
                            canEdit ? (
                                <div className="flex gap-2">
                                    <Button variant="outline" onClick={() => setStarter(true)}>
                                        <ListPlus />
                                        UK starter list
                                    </Button>
                                    <Button onClick={() => setEditing({ open: true, item: null })}>
                                        <Plus />
                                        Add item
                                    </Button>
                                </div>
                            ) : undefined
                        }
                        empty={
                            <EmptyState
                                icon={Tags}
                                title={counts.items === 0 ? 'No price list yet' : 'No items match'}
                                body={
                                    counts.items === 0 ? 'Add items one by one, or start from the UK starter list.' : 'Try another service or search.'
                                }
                            />
                        }
                    />
                </div>
            ) : (
                <div id="tab-panel-upcharges" role="tabpanel">
                    <SectionCard
                        title="Upcharges"
                        description={
                            express
                                ? `${express.name} is the express charge.`
                                : 'No express charge yet: express items use their own express price only.'
                        }
                        actions={
                            canEdit ? (
                                <Button onClick={() => setCharge({ open: true, upcharge: null })}>
                                    <Plus />
                                    Add upcharge
                                </Button>
                            ) : undefined
                        }
                        flush
                    >
                        {upcharges.length === 0 ? (
                            <EmptyState
                                size="sm"
                                icon={Tags}
                                title="No upcharges yet"
                                body="Add one, or start from the UK starter list on the Items tab."
                            />
                        ) : (
                            <div className="overflow-x-auto">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Upcharge</TableHead>
                                            <TableHead>Applies to</TableHead>
                                            <TableHead className="text-right">Amount</TableHead>
                                            <TableHead className="w-10" />
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {upcharges.map((u) => (
                                            <TableRow key={u.id} className={u.isActive ? '' : 'opacity-60'}>
                                                <TableCell>
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-medium">{u.name}</span>
                                                        {u.isExpress && <StatusPill tone="warning">Express</StatusPill>}
                                                        {!u.isActive && <StatusPill>Not in use</StatusPill>}
                                                    </div>
                                                    <span className="text-muted-foreground text-xs">{word(UPCHARGE_KIND, u.kind)}</span>
                                                </TableCell>
                                                <TableCell className="text-muted-foreground">
                                                    {u.services.length === 0
                                                        ? 'Every service'
                                                        : u.services.map((s) => STORED_SERVICE[s] ?? s).join(', ')}
                                                </TableCell>
                                                <TableCell className="text-right font-medium tabular-nums">{upchargeAmount(u)}</TableCell>
                                                <TableCell>
                                                    {canEdit && (
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className="size-8"
                                                            aria-label={`Edit ${u.name}`}
                                                            onClick={() => setCharge({ open: true, upcharge: u })}
                                                        >
                                                            <Pencil />
                                                        </Button>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </SectionCard>
                </div>
            )}

            {canEdit && (
                <>
                    <ItemDialog
                        open={editing.open}
                        onOpenChange={(open) => setEditing((s) => ({ ...s, open }))}
                        item={editing.item}
                        vatRates={vatRates}
                    />
                    <UpchargeDialog
                        open={charge.open}
                        onOpenChange={(open) => setCharge((s) => ({ ...s, open }))}
                        upcharge={charge.upcharge}
                        currentExpress={express}
                    />
                    <StarterDialog open={starter} onOpenChange={setStarter} />
                </>
            )}
        </DryCleaningPageLayout>
    );
}
