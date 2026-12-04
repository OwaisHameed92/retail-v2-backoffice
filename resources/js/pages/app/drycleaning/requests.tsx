import { DryCleaningPageLayout, Pill, REQUEST_STATUS, shopDateTime, ShopFilter, TicketLink } from '@/components/app/drycleaning/format';
import { type PortalRequestRow, type RequestsProps } from '@/components/app/drycleaning/types';
import { ConfirmDialog } from '@/components/shared/confirm-dialog';
import { DataTable, useTableQuery } from '@/components/shared/data-table';
import { EmptyState } from '@/components/shared/empty-state';
import { PageTabs } from '@/components/shared/page-tabs';
import { Button } from '@/components/ui/button';
import { router } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { Send } from 'lucide-react';

const ONLY = ['requests', 'counts', 'group', 'filters', 'canEditLists'];

function cancel(request: PortalRequestRow) {
    return new Promise<void>((resolve) =>
        router.post(route('app.drycleaning.requests.cancel', request.id), {}, { preserveScroll: true, onFinish: () => resolve() }),
    );
}

const columns: ColumnDef<PortalRequestRow>[] = [
    {
        id: 'requested_at',
        header: 'Sent',
        enableSorting: true,
        meta: { mobile: 'title' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span className="font-medium whitespace-nowrap">{row.original.reference}</span>
                <span className="text-muted-foreground text-xs whitespace-nowrap">
                    {shopDateTime(row.original.requestedAt)}
                    {row.original.requestedBy ? ` · ${row.original.requestedBy}` : ''}
                </span>
            </div>
        ),
    },
    {
        id: 'action',
        header: 'Request',
        meta: { mobile: 'field' },
        cell: ({ row }) => (
            <div className="grid leading-5">
                <span className="font-medium">{row.original.actionLabel}</span>
                <span className="text-muted-foreground text-xs">
                    {row.original.ticketId ? <TicketLink id={row.original.ticketId} ticketNo={row.original.ticketNo} /> : row.original.group}
                    {row.original.shop ? ` · ${row.original.shop}` : ''}
                </span>
            </div>
        ),
    },
    {
        id: 'answer',
        header: "Shop's answer",
        meta: { mobile: 'field' },
        cell: ({ row }) =>
            row.original.resultMessage || row.original.resultCode ? (
                <div className="grid max-w-md leading-5">
                    {row.original.resultMessage && <span>{row.original.resultMessage}</span>}
                    <span className="text-muted-foreground text-xs">
                        {row.original.resultCode ?? ''}
                        {row.original.appliedAt ? `${row.original.resultCode ? ' · ' : ''}${shopDateTime(row.original.appliedAt)}` : ''}
                    </span>
                </div>
            ) : (
                <span className="text-muted-foreground">—</span>
            ),
    },
    { id: 'status', header: 'Status', meta: { mobile: 'aside' }, cell: ({ row }) => <Pill map={REQUEST_STATUS} value={row.original.status} /> },
    {
        id: 'actions',
        header: '',
        meta: { mobile: 'actions' },
        cell: ({ row }) =>
            row.original.canCancel ? (
                <ConfirmDialog
                    title={`Cancel ${row.original.reference}?`}
                    description="The shop's till gets the cancel at its next sync. If it has already done the request by then, its answer stands."
                    confirmLabel="Cancel request"
                    cancelLabel="Keep it"
                    destructive
                    onConfirm={() => cancel(row.original)}
                    trigger={
                        <Button variant="outline" size="sm">
                            Cancel
                        </Button>
                    }
                />
            ) : null,
    },
];

/** D5a, REQUESTS.md: what the portal asked the shops' tills to do, and each till's answer as it sent it. */
export default function DryCleaningRequests({ requests, counts, group, filters }: RequestsProps) {
    const { update, loading } = useTableQuery({ only: ONLY });
    const tab = (value: RequestsProps['group']) => ({
        value,
        label: { waiting: 'Waiting', answered: 'Answered', cancelled: 'Cancelled', all: 'All' }[value],
        count: value === 'all' ? undefined : counts[value],
    });

    return (
        <DryCleaningPageLayout
            tab="requests"
            title="Requests"
            description="Changes asked of a shop's till. The shop's main till does each one with its own rules, usually within a minute of its next sync, and answers here."
        >
            <PageTabs
                label="Requests by status"
                tabs={(['all', 'waiting', 'answered', 'cancelled'] as const).map(tab)}
                value={group}
                onChange={(value) => update({ group: value === 'all' ? undefined : value, page: undefined })}
            />

            <div id={`tab-panel-${group}`} role="tabpanel">
                <DataTable
                    columns={columns}
                    data={requests.data}
                    meta={requests.meta}
                    onChange={update}
                    loading={loading}
                    searchPlaceholder="Reference, who sent it or the answer"
                    getRowId={(row) => row.id}
                    filters={<ShopFilter filters={filters} update={update} />}
                    empty={
                        <EmptyState
                            icon={Send}
                            title="No requests here"
                            body="Requests sent from the Dry cleaning screens appear here with the shop's answer."
                        />
                    }
                />
            </div>
        </DryCleaningPageLayout>
    );
}
