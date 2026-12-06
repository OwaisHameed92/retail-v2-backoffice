import { AccountDialog } from '@/components/app/drycleaning/account-dialog';
import { ACCOUNT_KIND, DryCleaningPageLayout, INVOICE_STATUS, Pill, ShopFilter, shopDay, word } from '@/components/app/drycleaning/format';
import { InvoiceRequestDialog, type InvoiceAsk } from '@/components/app/drycleaning/invoice-request-dialog';
import { PriceListDialog } from '@/components/app/drycleaning/price-list-dialog';
import { type AccountInvoiceRow, type AccountPriceListRow, type AccountsProps, type DryCleanAccountRow } from '@/components/app/drycleaning/types';
import { FilterSelect } from '@/components/app/setup/fields';
import { DataTable, useTableQuery } from '@/components/shared/data-table';
import { EmptyState } from '@/components/shared/empty-state';
import { PageTabs } from '@/components/shared/page-tabs';
import { RowActions } from '@/components/shared/row-actions';
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { money, number } from '@/components/shared/trading/format';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { Building2, FileText, Pencil, Plus } from 'lucide-react';
import { useMemo, useState } from 'react';

const ONLY = ['accounts', 'priceLists', 'items', 'invoices', 'invoiceStatus', 'filters', 'canEdit', 'canRequest'];

const invoiceColumns: ColumnDef<AccountInvoiceRow>[] = [
    {
        id: 'issued_at',
        header: 'Invoice',
        enableSorting: true,
        meta: { mobile: 'title' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span className="font-medium">{row.original.number}</span>
                <span className="text-muted-foreground text-xs">
                    {[shopDay(row.original.issuedAt), row.original.shop].filter(Boolean).join(' · ')}
                </span>
            </div>
        ),
    },
    {
        id: 'customer',
        header: 'Customer',
        meta: { mobile: 'field' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span>{row.original.customerName ?? '—'}</span>
                {row.original.periodFrom && (
                    <span className="text-muted-foreground text-xs">
                        {row.original.periodFrom} to {row.original.periodTo}
                    </span>
                )}
            </div>
        ),
    },
    { id: 'due_at', header: 'Due', enableSorting: true, meta: { mobile: 'field' }, cell: ({ row }) => shopDay(row.original.dueAt) },
    {
        id: 'gross',
        header: 'Total · paid',
        meta: { align: 'right', mobile: 'field', label: 'Total' },
        cell: ({ row }) => (
            <div className="grid justify-items-end leading-5 tabular-nums">
                <span className="font-medium">{money(row.original.gross)}</span>
                <span className="text-muted-foreground text-xs">
                    {Number(row.original.paid) > 0 ? `${money(row.original.paid)} paid` : 'Nothing paid yet'}
                </span>
            </div>
        ),
    },
    { id: 'status', header: 'Status', meta: { mobile: 'aside' }, cell: ({ row }) => <Pill map={INVOICE_STATUS} value={row.original.status} /> },
];

/** D3, PORTAL-ADMIN §3.6: hotel, business and agent accounts, their price lists, and the invoices the tills issued. */
export default function DryCleaningAccounts({
    accounts,
    priceLists,
    items,
    invoices,
    invoiceStatus,
    candidates,
    filters,
    canEdit,
    canRequest,
}: AccountsProps) {
    const { update, loading } = useTableQuery({ only: ONLY });
    const [asking, setAsking] = useState<InvoiceAsk | null>(null);
    // D5d: each invoice's requests, offered by its status (the till still decides: drycleaner/requests/c-invoices.md).
    const columns = useMemo<ColumnDef<AccountInvoiceRow>[]>(
        () =>
            canRequest
                ? [
                      ...invoiceColumns,
                      {
                          id: 'actions',
                          header: () => <span className="sr-only">Actions</span>,
                          meta: { align: 'right', mobile: 'actions' },
                          cell: ({ row }) => {
                              const invoice = row.original;
                              const ask = (action: Exclude<InvoiceAsk['action'], 'invoiceMake'>) => () => setAsking({ action, invoice });

                              return (
                                  <RowActions
                                      label={invoice.number ? `Ask the shop about invoice ${invoice.number}` : 'Ask the shop about this draft'}
                                      actions={[
                                          { label: 'Issue', hidden: invoice.status !== 'draft', onSelect: ask('invoiceIssue') },
                                          {
                                              label: 'E-mail',
                                              hidden: invoice.status !== 'issued' && invoice.status !== 'paid',
                                              onSelect: ask('invoiceEmail'),
                                          },
                                          { label: 'Check it is paid', hidden: invoice.status !== 'issued', onSelect: ask('invoicePaid') },
                                          {
                                              label: 'Void',
                                              destructive: true,
                                              hidden: invoice.status !== 'draft' && invoice.status !== 'issued',
                                              onSelect: ask('invoiceVoid'),
                                          },
                                      ]}
                                  />
                              );
                          },
                      },
                  ]
                : invoiceColumns,
        [canRequest],
    );
    const { abilities } = usePage<SharedData>().props;
    const [view, setView] = useState<'accounts' | 'lists' | 'invoices'>('accounts');
    const [account, setAccount] = useState<{ open: boolean; row: DryCleanAccountRow | null }>({ open: false, row: null });
    const [list, setList] = useState<{ open: boolean; row: AccountPriceListRow | null }>({ open: false, row: null });

    return (
        <DryCleaningPageLayout
            tab="accounts"
            title="Accounts"
            description={
                canRequest
                    ? "Hotels, businesses and agents that pay monthly. Invoices are asked of the shop's till; payments are taken at its counter."
                    : 'Hotels, businesses and agents that pay monthly. Invoices are made, sent and marked paid on the till.'
            }
        >
            <PageTabs
                label="Account sections"
                value={view}
                onChange={(value) => setView(value as typeof view)}
                tabs={[
                    { label: 'Accounts', value: 'accounts', count: accounts.filter((a) => a.isActive).length },
                    { label: 'Price lists', value: 'lists', count: priceLists.length },
                    { label: 'Invoices', value: 'invoices', count: invoices.meta.total },
                ]}
            />

            {view === 'accounts' && (
                <SectionCard
                    title="Accounts"
                    actions={
                        canEdit ? (
                            <Button onClick={() => setAccount({ open: true, row: null })}>
                                <Plus />
                                Open an account
                            </Button>
                        ) : undefined
                    }
                    flush
                >
                    {accounts.length === 0 ? (
                        <EmptyState
                            size="sm"
                            icon={Building2}
                            title="No business accounts yet"
                            body="Open one for a hotel, business or agent that pays monthly."
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Customer</TableHead>
                                        <TableHead>Price list</TableHead>
                                        <TableHead>Terms</TableHead>
                                        <TableHead className="text-right">Credit limit</TableHead>
                                        <TableHead className="w-10" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {accounts.map((a) => (
                                        <TableRow key={a.id} className={a.isActive ? '' : 'opacity-60'}>
                                            <TableCell>
                                                <div className="grid leading-5">
                                                    <span className="font-medium">
                                                        {abilities.includes('customers.view') ? (
                                                            <Link
                                                                href={route('app.customers.show', a.customerId)}
                                                                className="text-primary hover:underline"
                                                            >
                                                                {a.customerName}
                                                            </Link>
                                                        ) : (
                                                            a.customerName
                                                        )}{' '}
                                                        {!a.isActive && <StatusPill>Closed</StatusPill>}
                                                    </span>
                                                    <span className="text-muted-foreground text-xs">
                                                        {[
                                                            word(ACCOUNT_KIND, a.kind),
                                                            a.kind === 'agent' ? `${a.agentCommissionPercent}% commission` : null,
                                                            a.contactName,
                                                            a.invoiceEmail,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </span>
                                                </div>
                                            </TableCell>
                                            <TableCell>{a.priceList ?? <span className="text-muted-foreground">Shop prices</span>}</TableCell>
                                            <TableCell className="whitespace-nowrap">
                                                Day {a.invoiceDayOfMonth}, pays in {number(a.paymentTermsDays)} days
                                                {a.poRequired && <div className="text-muted-foreground text-xs">PO number needed</div>}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {a.creditLimit && Number(a.creditLimit) > 0 ? money(a.creditLimit) : '—'}
                                            </TableCell>
                                            <TableCell>
                                                {canEdit && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        className="size-8"
                                                        aria-label={`Edit ${a.customerName}'s account`}
                                                        onClick={() => setAccount({ open: true, row: a })}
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
            )}

            {view === 'lists' && (
                <SectionCard
                    title="Account price lists"
                    description="A list's prices replace shop prices for the accounts on it."
                    actions={
                        canEdit ? (
                            <Button onClick={() => setList({ open: true, row: null })}>
                                <Plus />
                                New price list
                            </Button>
                        ) : undefined
                    }
                    flush
                >
                    {priceLists.length === 0 ? (
                        <EmptyState size="sm" icon={FileText} title="No account price lists" body="Accounts without one pay shop prices." />
                    ) : (
                        <div className="overflow-x-auto">
                            <Table>
                                <TableBody>
                                    {priceLists.map((l) => (
                                        <TableRow key={l.id} className={l.isActive ? '' : 'opacity-60'}>
                                            <TableCell>
                                                <div className="grid leading-5">
                                                    <span className="font-medium">
                                                        {l.name} {!l.isActive && <StatusPill>Not in use</StatusPill>}
                                                    </span>
                                                    {l.notes && <span className="text-muted-foreground text-xs">{l.notes}</span>}
                                                </div>
                                            </TableCell>
                                            <TableCell className="text-muted-foreground whitespace-nowrap">
                                                {number(l.prices.length)} prices · {number(l.accounts)} accounts
                                            </TableCell>
                                            <TableCell className="w-10">
                                                {canEdit && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        className="size-8"
                                                        aria-label={`Edit ${l.name}`}
                                                        onClick={() => setList({ open: true, row: l })}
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
            )}

            {view === 'invoices' && canRequest && (
                <div className="flex justify-end">
                    <Button variant="outline" onClick={() => setAsking({ action: 'invoiceMake' })} disabled={!accounts.some((a) => a.isActive)}>
                        <Plus />
                        Make an invoice
                    </Button>
                </div>
            )}

            {view === 'invoices' && (
                <DataTable
                    columns={columns}
                    data={invoices.data}
                    meta={invoices.meta}
                    onChange={update}
                    loading={loading}
                    searchable={false}
                    getRowId={(row) => row.id}
                    filters={
                        <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-1 sm:flex-row sm:flex-wrap sm:items-center">
                            <ShopFilter filters={filters} update={update} />
                            <FilterSelect
                                value={invoiceStatus}
                                onChange={(value) => update({ invoiceStatus: value, page: undefined })}
                                all="Every invoice"
                                options={Object.entries(INVOICE_STATUS).map(([value, s]) => ({ value, label: s.label }))}
                                label="Filter by status"
                            />
                        </div>
                    }
                    empty={<EmptyState icon={FileText} title="No account invoices" body="Invoices issued on the till appear here." />}
                />
            )}

            <InvoiceRequestDialog ask={asking} onClose={() => setAsking(null)} accounts={accounts} shops={filters.shops} shop={filters.shop} />

            {canEdit && (
                <>
                    <AccountDialog
                        open={account.open}
                        onOpenChange={(open) => setAccount((s) => ({ ...s, open }))}
                        account={account.row}
                        priceLists={priceLists}
                        candidates={candidates}
                    />
                    <PriceListDialog open={list.open} onOpenChange={(open) => setList((s) => ({ ...s, open }))} list={list.row} items={items} />
                </>
            )}
        </DryCleaningPageLayout>
    );
}
