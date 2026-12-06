import { ClaimRequestDialog, type ClaimAsk } from '@/components/app/drycleaning/claim-request-dialog';
import {
    ALTERATION_KIND,
    ALTERATION_STATUS,
    CLAIM_EVENT,
    CLAIM_KIND,
    CLAIM_REMEDY,
    CLAIM_STATUS,
    CONTACT_KIND,
    DISPOSAL_KIND,
    FITTING_OUTCOME,
    MESSAGE_CHANNEL,
    MESSAGE_STATUS,
    NOTICE_KIND,
    NOTICE_METHOD,
    PAYMENT_KIND,
    PHOTO_KIND,
    Pill,
    REQUEST_STATUS,
    SERVICE,
    shopDateTime,
    STAGE,
    TicketStatus,
    TILL_ONLY,
    word,
} from '@/components/app/drycleaning/format';
import { TicketRequestDialog, type TicketAction } from '@/components/app/drycleaning/ticket-request-dialog';
import { type TicketDetailProps } from '@/components/app/drycleaning/types';
import { printLetter, UncollectedRequestDialog, type UncollectedAsk } from '@/components/app/drycleaning/uncollected-request-dialog';
import { DescriptionList } from '@/components/shared/description-list';
import { PageHeader } from '@/components/shared/page-header';
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { money, number } from '@/components/shared/trading/format';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';

/** What may be asked of the till for a ticket in this status (drycleaner/requests/a-tickets.md). */
function offered(status: string | null): { action: TicketAction; label: string }[] {
    const notes: { action: TicketAction; label: string }[] = [
        { action: 'ticketNote', label: 'Ticket note' },
        { action: 'pieceNote', label: 'Garment note' },
    ];

    if (status === 'inProgress') {
        return [
            { action: 'ticketCollectionDate', label: 'Move collection date' },
            { action: 'ticketReady', label: 'Mark ready' },
            { action: 'pieceStage', label: 'Move pieces to a stage' },
            ...notes,
            { action: 'ticketDispute', label: 'Dispute' },
        ];
    }

    if (status === 'ready') {
        return [
            { action: 'ticketRackSlot', label: 'Rail slot' },
            { action: 'ticketResendReady', label: 'Resend ready message' },
            { action: 'pieceStage', label: 'Move pieces to a stage' },
            ...notes,
            { action: 'ticketDispute', label: 'Dispute' },
        ];
    }

    return notes;
}

function Section({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return (
        <SectionCard title={title} description={description} flush>
            <div className="overflow-x-auto">{children}</div>
        </SectionCard>
    );
}

function Muted({ children }: { children: ReactNode }) {
    return <span className="text-muted-foreground text-xs">{children}</span>;
}

/**
 * D2, PORTAL-ADMIN §3.4 "Ticket detail": one ticket as the till sent it. D5b: changes go as requests the shop's till does
 * (group a), listed here with its answers.
 */
export default function DryCleaningTicket(props: TicketDetailProps) {
    const {
        ticket,
        pieces,
        events,
        payments,
        sales,
        messages,
        alterations,
        claims,
        notices,
        contacts,
        disposals,
        photos,
        requests,
        canRequest,
        canDispose,
    } = props;
    const [asking, setAsking] = useState<TicketAction | null>(null);
    const [claiming, setClaiming] = useState<ClaimAsk | null>(null);
    const [uncollected, setUncollected] = useState<UncollectedAsk | null>(null);
    const held = { id: ticket.id, ticketNo: ticket.ticketNo, rowVersion: ticket.rowVersion };
    const { abilities } = usePage<SharedData>().props;
    const canSales = abilities.includes('sales.view');
    const canCustomers = abilities.includes('customers.view');
    const owed = Number(ticket.balance ?? 0) > 0.005;
    const saleLink = (id: string | null, label: ReactNode) =>
        id && canSales ? (
            <Link href={route('app.sales.show', id)} className="text-primary hover:underline">
                {label}
            </Link>
        ) : (
            label
        );

    return (
        <AppLayout>
            <Head title={`Ticket ${ticket.ticketNo} · Dry cleaning`} />
            <PageHeader
                title={`Ticket #${ticket.ticketNo}`}
                description={
                    canRequest
                        ? "As the shop's till sent it. Ask the shop below; handing garments back and taking money happen at the counter."
                        : TILL_ONLY
                }
                back={{ href: route('app.drycleaning.tickets'), label: 'Tickets' }}
                status={<TicketStatus status={ticket.status} overdue={ticket.overdue} />}
            />

            <div className="grid min-w-0 gap-6 [&>*]:min-w-0">
                {ticket.status === 'disposed' && (
                    <div className="bg-violet-soft text-violet-foreground rounded-card border px-4 py-3 text-sm">
                        The goods on this ticket were disposed of after the uncollected-goods letters. Its order still shows the balance the customer
                        owed; the money raised and anything owed back are under Disposals below.
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3 [&>*]:min-w-0">
                    <SectionCard title="Ticket" className="lg:col-span-2">
                        <DescriptionList
                            columns={3}
                            items={[
                                {
                                    label: 'Customer',
                                    value:
                                        ticket.customerId && canCustomers ? (
                                            <Link href={route('app.customers.show', ticket.customerId)} className="text-primary hover:underline">
                                                {ticket.customerName || 'Customer'}
                                            </Link>
                                        ) : (
                                            ticket.customerName || '—'
                                        ),
                                },
                                { label: 'Phone', value: ticket.customerPhone || '—' },
                                { label: 'Shop', value: ticket.shop ?? '—' },
                                { label: 'Barcode', value: ticket.barcode, mono: true },
                                { label: 'Dropped off', value: shopDateTime(ticket.droppedAt) },
                                { label: 'Promised', value: shopDateTime(ticket.readyAt) },
                                { label: 'Work finished', value: shopDateTime(ticket.readyStampedAt) },
                                { label: 'Collected', value: shopDateTime(ticket.collectedAt) },
                                { label: 'Rail slot', value: ticket.rackSlot ?? '—' },
                                { label: 'Pieces', value: number(ticket.piecesCount) },
                                ...(ticket.isQuickDrop
                                    ? [{ label: 'Quick drop', value: `${number(ticket.quickDropCount)} items, not itemised yet` }]
                                    : []),
                                ...(ticket.poNumber ? [{ label: 'PO number', value: ticket.poNumber }] : []),
                                ...(ticket.readyOverrideReason
                                    ? [{ label: 'Marked ready early because', value: ticket.readyOverrideReason, wide: true }]
                                    : []),
                                ...(ticket.preferences ? [{ label: 'Customer preferences', value: ticket.preferences, wide: true }] : []),
                                ...(ticket.notes ? [{ label: 'Notes', value: ticket.notes, wide: true }] : []),
                                ...(ticket.disputedAt
                                    ? [{ label: `Disputed ${shopDateTime(ticket.disputedAt)}`, value: ticket.disputeNote ?? 'No note', wide: true }]
                                    : []),
                            ]}
                        />
                        <div className="mt-4 flex flex-wrap gap-1">
                            {ticket.isExpress && <StatusPill tone="warning">Express</StatusPill>}
                            {ticket.isOnAccount && <StatusPill tone="info">On account</StatusPill>}
                        </div>
                    </SectionCard>
                    <SectionCard title="Money">
                        <DescriptionList
                            layout="rows"
                            items={[
                                { label: 'Ticket total', value: ticket.total !== null ? money(ticket.total) : '—' },
                                { label: 'Paid', value: ticket.paid !== null ? money(ticket.paid) : '—' },
                                {
                                    label: 'Still owed',
                                    value: (
                                        <span className={owed ? 'text-warning-foreground font-semibold' : ''}>{money(ticket.balance ?? '0')}</span>
                                    ),
                                },
                                ...(ticket.ticketCharges && Number(ticket.ticketCharges) > 0
                                    ? [{ label: ticket.ticketChargesText ?? 'Ticket charges', value: money(ticket.ticketCharges) }]
                                    : []),
                                ...(ticket.depositApplied && Number(ticket.depositApplied) > 0
                                    ? [{ label: 'Deposit used', value: money(ticket.depositApplied) }]
                                    : []),
                            ]}
                        />
                    </SectionCard>
                </div>

                {(canRequest || requests.length > 0) && (
                    <Section
                        title="Ask the shop"
                        description="The shop's main till does each request with its own rules, usually within a minute of its next sync, and answers here."
                    >
                        {canRequest && (
                            <div className="flex flex-wrap gap-2 p-4">
                                {offered(ticket.status).map((o) => (
                                    <Button key={o.action} variant="outline" size="sm" onClick={() => setAsking(o.action)}>
                                        {o.label}
                                    </Button>
                                ))}
                                <Button variant="outline" size="sm" onClick={() => setClaiming({ action: 'claimOpen', ticket, pieces })}>
                                    Open a claim
                                </Button>
                                {ticket.status === 'ready' && (
                                    <>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setUncollected({ action: 'uncollectedContact', ticket: held })}
                                        >
                                            Log a contact
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setUncollected({
                                                    action: 'uncollectedNotice',
                                                    step: 'prepare',
                                                    ticket: held,
                                                    kind: 'noticeToCollect',
                                                })
                                            }
                                        >
                                            Make a notice to collect
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                setUncollected({
                                                    action: 'uncollectedNotice',
                                                    step: 'prepare',
                                                    ticket: held,
                                                    kind: 'noticeOfIntentionToSell',
                                                })
                                            }
                                        >
                                            Make a notice of intention to sell
                                        </Button>
                                        {canDispose && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => setUncollected({ action: 'uncollectedDispose', ticket: held })}
                                            >
                                                Dispose of the goods
                                            </Button>
                                        )}
                                    </>
                                )}
                            </div>
                        )}
                        {requests.length > 0 && (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Sent</TableHead>
                                        <TableHead>Request</TableHead>
                                        <TableHead>Shop's answer</TableHead>
                                        <TableHead>Status</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {requests.map((r) => (
                                        <TableRow key={r.id}>
                                            <TableCell className="whitespace-nowrap">
                                                <div className="grid leading-5">
                                                    <span className="font-medium">{r.reference}</span>
                                                    <Muted>{[shopDateTime(r.requestedAt), r.requestedBy].filter(Boolean).join(' · ')}</Muted>
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {r.actionLabel}
                                                {r.pieceNo !== null && <Muted>{` · piece ${r.pieceNo}`}</Muted>}
                                            </TableCell>
                                            <TableCell>
                                                {r.resultMessage || r.resultCode ? (
                                                    <div className="grid max-w-md leading-5">
                                                        {r.resultMessage && <span>{r.resultMessage}</span>}
                                                        <Muted>
                                                            {[r.resultCode, r.appliedAt && shopDateTime(r.appliedAt)].filter(Boolean).join(' · ')}
                                                        </Muted>
                                                    </div>
                                                ) : (
                                                    <span className="text-muted-foreground">—</span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <Pill map={REQUEST_STATUS} value={r.status} />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </Section>
                )}

                <Section title="Pieces" description="Each tagged garment piece. A line's price sits on its first piece.">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Piece</TableHead>
                                <TableHead>Garment</TableHead>
                                <TableHead>Stage</TableHead>
                                <TableHead>Tag</TableHead>
                                <TableHead className="text-right">Price</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {pieces.map((p) => (
                                <TableRow key={p.id}>
                                    <TableCell className="whitespace-nowrap tabular-nums">
                                        {p.pieceNo} of {ticket.piecesCount}
                                        {p.piecesInItem > 1 && <Muted>{` · part ${p.pieceInItem}/${p.piecesInItem}`}</Muted>}
                                    </TableCell>
                                    <TableCell>
                                        <div className="grid leading-5">
                                            <span className="font-medium">
                                                {p.description} {p.isExpress && <StatusPill tone="warning">Express</StatusPill>}
                                            </span>
                                            <Muted>
                                                {[word(SERVICE, p.service), p.colour, p.pattern, p.brand, p.measure ? `${p.measure} measured` : null]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </Muted>
                                            {(p.chips.length > 0 || p.stainWhere || p.upcharges || p.note || p.riskNote) && (
                                                <Muted>
                                                    {[
                                                        p.chips.join(', '),
                                                        p.stainWhere && `Stain: ${p.stainWhere}`,
                                                        p.upcharges,
                                                        p.note,
                                                        p.riskNote && `Risk: ${p.riskNote}`,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </Muted>
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <div className="grid leading-5">
                                            <span>{p.disposedAt ? 'Disposed of' : word(STAGE, p.stage)}</span>
                                            <Muted>
                                                {[shopDateTime(p.collectedAt ?? p.stageAt), p.stageBy, p.rackSlot && `rail ${p.rackSlot}`]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </Muted>
                                        </div>
                                    </TableCell>
                                    <TableCell className="font-mono text-xs">{p.tagBarcode ?? '—'}</TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {Number(p.price) > 0 ? money(p.price) : '—'}
                                        {p.declaredValue && <Muted>{` declared ${money(p.declaredValue)}`}</Muted>}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </Section>

                {(payments.length > 0 || sales.length > 0) && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2 [&>*]:min-w-0">
                        <Section title="Payments" description="Deposits are money held for the customer, not sales.">
                            {payments.length === 0 ? (
                                <p className="text-muted-foreground px-4 py-3 text-sm sm:px-6">No payment taken yet.</p>
                            ) : (
                                <Table>
                                    <TableBody>
                                        {payments.map((p) => (
                                            <TableRow key={p.id}>
                                                <TableCell>{word(PAYMENT_KIND, p.kind)}</TableCell>
                                                <TableCell className="whitespace-nowrap">{saleLink(p.saleId, shopDateTime(p.at))}</TableCell>
                                                <TableCell className="text-right tabular-nums">{money(p.amount)}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </Section>
                        <Section title="Sales" description="The till sales for this ticket: deposits and collections.">
                            {sales.length === 0 ? (
                                <p className="text-muted-foreground px-4 py-3 text-sm sm:px-6">No till sale for this ticket yet.</p>
                            ) : (
                                <Table>
                                    <TableBody>
                                        {sales.map((s) => (
                                            <TableRow key={s.id}>
                                                <TableCell>{saleLink(s.id, s.receipt ? `Receipt ${s.receipt}` : 'Sale')}</TableCell>
                                                <TableCell className="whitespace-nowrap">{shopDateTime(s.at)}</TableCell>
                                                <TableCell className="text-right tabular-nums">{money(s.total)}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </Section>
                    </div>
                )}

                {alterations.length > 0 && (
                    <Section title="Alterations">
                        <Table>
                            <TableBody>
                                {alterations.map((a) => (
                                    <TableRow key={a.id}>
                                        <TableCell>
                                            <div className="grid leading-5">
                                                <span className="font-medium">
                                                    {word(ALTERATION_KIND, a.kind)}
                                                    {a.measurement && ` ${a.measurement}${a.unit === 'cm' ? ' cm' : '"'}`}
                                                    {a.pieceNo !== null && <Muted>{` · piece ${a.pieceNo}`}</Muted>}
                                                </span>
                                                {a.detail && <Muted>{a.detail}</Muted>}
                                                {a.fittings.map((f) => (
                                                    <Muted
                                                        key={f.id}
                                                    >{`Fitting ${shopDateTime(f.at)}: ${word(FITTING_OUTCOME, f.outcome)}${f.note ? ` · ${f.note}` : ''}`}</Muted>
                                                ))}
                                            </div>
                                        </TableCell>
                                        <TableCell>{a.tailor ?? '—'}</TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            {a.fittingAt ? `Fitting ${shopDateTime(a.fittingAt)}` : '—'}
                                        </TableCell>
                                        <TableCell>
                                            <Pill map={ALTERATION_STATUS} value={a.status} />
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">{a.price ? money(a.price) : '—'}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Section>
                )}

                {claims.length > 0 && (
                    <Section title="Claims">
                        <div className="divide-y">
                            {claims.map((c) => (
                                <div key={c.id} className="grid gap-2 px-4 py-3 sm:px-6">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">{word(CLAIM_KIND, c.kind)}</span>
                                        <Pill map={CLAIM_STATUS} value={c.status} />
                                        <Muted>{`Opened ${shopDateTime(c.openedAt)}${c.pieceNo !== null ? ` · piece ${c.pieceNo}` : ''}`}</Muted>
                                    </div>
                                    {c.description && <p className="text-sm">{c.description}</p>}
                                    <Muted>
                                        {[
                                            c.customerWants && `Customer wants: ${c.customerWants}`,
                                            c.declaredValue && `declared ${money(c.declaredValue)}`,
                                            c.itemAgeMonths !== null && `${c.itemAgeMonths} months old`,
                                            c.remedy &&
                                                `${word(CLAIM_REMEDY, c.remedy)}${c.amount && Number(c.amount) > 0 ? ` ${money(c.amount)}` : ''}`,
                                            c.deadlineAt && `answer by ${shopDateTime(c.deadlineAt)}`,
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </Muted>
                                    {c.events.length > 0 && (
                                        <ol className="border-muted grid gap-1 border-l-2 pl-3">
                                            {c.events.map((e) => (
                                                <li key={e.id} className="text-sm">
                                                    <span className="font-medium">{word(CLAIM_EVENT, e.kind)}</span>
                                                    {e.amount && Number(e.amount) > 0 && ` ${money(e.amount)}`}
                                                    <Muted>{` · ${shopDateTime(e.at)}${e.by ? ` · ${e.by}` : ''}`}</Muted>
                                                    {e.note && <div className="text-muted-foreground text-xs">{e.note}</div>}
                                                </li>
                                            ))}
                                        </ol>
                                    )}
                                </div>
                            ))}
                        </div>
                    </Section>
                )}

                {(notices.length > 0 || contacts.length > 0) && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2 [&>*]:min-w-0">
                        <Section
                            title="Letters"
                            description={
                                canRequest
                                    ? 'Uncollected-goods letters the till made. Print one, hand it over or post it, then record it as given.'
                                    : 'Uncollected-goods letters as sent from the till.'
                            }
                        >
                            {notices.length === 0 ? (
                                <p className="text-muted-foreground px-4 py-3 text-sm sm:px-6">No letters sent.</p>
                            ) : (
                                <div className="divide-y">
                                    {notices.map((n) => (
                                        <details key={n.id} className="px-4 py-3 sm:px-6">
                                            <summary className="cursor-pointer text-sm">
                                                <span className="font-medium">{word(NOTICE_KIND, n.kind)}</span>
                                                <Muted>
                                                    {n.sentAt
                                                        ? ` · ${word(NOTICE_METHOD, n.method)} · ${shopDateTime(n.sentAt)}${n.trackingNo ? ` · ${n.trackingNo}` : ''}`
                                                        : ` · made ${shopDateTime(n.createdAt)}, not given yet`}
                                                </Muted>
                                            </summary>
                                            {(canRequest || n.body) && (
                                                <div className="mt-2 flex flex-wrap gap-2">
                                                    {n.body && (
                                                        <Button type="button" variant="outline" size="sm" onClick={() => printLetter(n)}>
                                                            Print
                                                        </Button>
                                                    )}
                                                    {canRequest && !n.sentAt && ticket.status === 'ready' && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setUncollected({
                                                                    action: 'uncollectedNotice',
                                                                    step: 'posted',
                                                                    ticket: held,
                                                                    notice: n,
                                                                })
                                                            }
                                                        >
                                                            Record as given
                                                        </Button>
                                                    )}
                                                    {canRequest && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            size="sm"
                                                            onClick={() =>
                                                                setUncollected({
                                                                    action: 'uncollectedNotice',
                                                                    step: 'email',
                                                                    ticket: held,
                                                                    notice: n,
                                                                })
                                                            }
                                                        >
                                                            E-mail a copy
                                                        </Button>
                                                    )}
                                                </div>
                                            )}
                                            {n.address && <p className="text-muted-foreground mt-2 text-xs whitespace-pre-line">{n.address}</p>}
                                            {n.body && <p className="mt-2 text-sm whitespace-pre-line">{n.body}</p>}
                                        </details>
                                    ))}
                                </div>
                            )}
                        </Section>
                        <Section title="Contact attempts">
                            {contacts.length === 0 ? (
                                <p className="text-muted-foreground px-4 py-3 text-sm sm:px-6">None recorded.</p>
                            ) : (
                                <Table>
                                    <TableBody>
                                        {contacts.map((c) => (
                                            <TableRow key={c.id}>
                                                <TableCell>{word(CONTACT_KIND, c.kind)}</TableCell>
                                                <TableCell className="whitespace-nowrap">{shopDateTime(c.at)}</TableCell>
                                                <TableCell>
                                                    {c.note ?? '—'}
                                                    {c.by && <Muted>{` · ${c.by}`}</Muted>}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </Section>
                    </div>
                )}

                {disposals.length > 0 && (
                    <Section title="Disposals">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>How</TableHead>
                                    <TableHead>When</TableHead>
                                    <TableHead className="text-right">Raised</TableHead>
                                    <TableHead className="text-right">Costs</TableHead>
                                    <TableHead className="text-right">Owed to customer</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {disposals.map((d) => (
                                    <TableRow key={d.id}>
                                        <TableCell>
                                            {word(DISPOSAL_KIND, d.kind)}
                                            <Muted>{` · ${number(d.pieces)} pieces`}</Muted>
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">{shopDateTime(d.at)}</TableCell>
                                        <TableCell className="text-right tabular-nums">{money(d.proceeds)}</TableCell>
                                        <TableCell className="text-right tabular-nums">{money(d.costs)}</TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {money(d.owedToCustomer)}
                                            {d.paidOutAt && <Muted>{` paid ${shopDateTime(d.paidOutAt)}`}</Muted>}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Section>
                )}

                {messages.length > 0 && (
                    <Section title="Messages" description="Texts and e-mails the till sent the customer.">
                        <Table>
                            <TableBody>
                                {messages.map((m) => (
                                    <TableRow key={m.id}>
                                        <TableCell className="whitespace-nowrap">{word(MESSAGE_CHANNEL, m.channel)}</TableCell>
                                        <TableCell>
                                            <div className="grid leading-5">
                                                <span>{m.subject ?? m.template ?? 'Message'}</span>
                                                {m.body && <Muted>{m.body}</Muted>}
                                                {m.error && <span className="text-destructive text-xs">{m.error}</span>}
                                            </div>
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">{shopDateTime(m.sentAt ?? m.dueAt)}</TableCell>
                                        <TableCell>
                                            <Pill map={MESSAGE_STATUS} value={m.status} />
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </Section>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2 [&>*]:min-w-0">
                    <Section title="Stage history">
                        {events.length === 0 ? (
                            <p className="text-muted-foreground px-4 py-3 text-sm sm:px-6">No piece has been moved yet.</p>
                        ) : (
                            <Table>
                                <TableBody>
                                    {events.map((e) => (
                                        <TableRow key={e.id}>
                                            <TableCell className="whitespace-nowrap">{shopDateTime(e.at)}</TableCell>
                                            <TableCell>
                                                {e.pieceNo !== null ? `Piece ${e.pieceNo}: ` : ''}
                                                {word(STAGE, e.from)} → {word(STAGE, e.to)}
                                                {(e.by || e.note) && <Muted>{` · ${[e.by, e.note].filter(Boolean).join(' · ')}`}</Muted>}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </Section>
                    <Section title="Photos" description="The pictures stay on the shop's main till; the portal lists them only.">
                        {photos.length === 0 ? (
                            <p className="text-muted-foreground px-4 py-3 text-sm sm:px-6">No photos taken.</p>
                        ) : (
                            <Table>
                                <TableBody>
                                    {photos.map((p) => (
                                        <TableRow key={p.id}>
                                            <TableCell>{word(PHOTO_KIND, p.kind)}</TableCell>
                                            <TableCell>{p.pieceNo !== null ? `Piece ${p.pieceNo}` : 'Ticket'}</TableCell>
                                            <TableCell className="whitespace-nowrap">{shopDateTime(p.takenAt)}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </Section>
                </div>
            </div>
            <TicketRequestDialog action={asking} onClose={() => setAsking(null)} ticket={ticket} pieces={pieces} />
            <ClaimRequestDialog ask={claiming} onClose={() => setClaiming(null)} />
            <UncollectedRequestDialog ask={uncollected} onClose={() => setUncollected(null)} />
        </AppLayout>
    );
}
