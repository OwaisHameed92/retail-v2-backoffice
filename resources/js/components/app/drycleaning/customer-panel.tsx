import { ACCOUNT_KIND, CREASE, FINISH, shopDateTime, STARCH, TicketLink, TicketStatus, word } from '@/components/app/drycleaning/format';
import { type CustomerDryCleaning } from '@/components/app/drycleaning/types';
import { DescriptionList } from '@/components/shared/description-list';
import { EmptyState } from '@/components/shared/empty-state';
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { money, number } from '@/components/shared/trading/format';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Shirt } from 'lucide-react';

/**
 * The customer's "Dry cleaning" tab (D2, PORTAL-ADMIN §3.9): standing preferences the till prints on every new ticket,
 * their business account and their latest tickets. Read only here; preferences and accounts become editable later.
 */
export function DryCleaningCustomerPanel({ data }: { data: CustomerDryCleaning }) {
    const { preferences, account, tickets } = data;

    return (
        <div className="grid gap-6">
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2 [&>*]:min-w-0">
                <SectionCard title="Preferences" description="Printed on every new ticket. Set on the till.">
                    {preferences ? (
                        <DescriptionList
                            layout="rows"
                            items={[
                                { label: 'Starch', value: word(STARCH, preferences.starch) },
                                { label: 'Finish', value: word(FINISH, preferences.finish) },
                                { label: 'Crease', value: word(CREASE, preferences.crease) },
                                { label: 'Standing note', value: preferences.note ?? '—' },
                            ]}
                        />
                    ) : (
                        <p className="text-muted-foreground text-sm">No standing preferences.</p>
                    )}
                </SectionCard>
                <SectionCard title="Business account" description="For hotels, businesses and agents that pay monthly.">
                    {account ? (
                        <DescriptionList
                            layout="rows"
                            items={[
                                {
                                    label: 'Account',
                                    value: (
                                        <span className="flex flex-wrap items-center gap-2">
                                            {word(ACCOUNT_KIND, account.kind)}
                                            {!account.isActive && <StatusPill>Closed</StatusPill>}
                                        </span>
                                    ),
                                },
                                { label: 'Price list', value: account.priceList ?? 'Shop prices' },
                                { label: 'Invoiced on', value: account.invoiceDay ? `Day ${account.invoiceDay} of the month` : '—' },
                                { label: 'Pays within', value: account.paymentTermsDays !== null ? `${number(account.paymentTermsDays)} days` : '—' },
                                { label: 'PO number needed', value: account.poRequired ? 'Yes' : 'No' },
                                { label: 'Contact', value: [account.contactName, account.invoiceEmail].filter(Boolean).join(' · ') || '—' },
                            ]}
                        />
                    ) : (
                        <p className="text-muted-foreground text-sm">Not a business account customer.</p>
                    )}
                </SectionCard>
            </div>

            <SectionCard
                title="Tickets"
                description={`${number(data.openTickets)} open of ${number(data.ticketCount)}. The latest five are shown.`}
                flush
            >
                {tickets.length === 0 ? (
                    <EmptyState size="sm" icon={Shirt} title="No tickets yet" body="Garments this customer brings in appear here." />
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Ticket</TableHead>
                                    <TableHead>Dropped off</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">Still owed</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {tickets.map((t) => (
                                    <TableRow key={t.id}>
                                        <TableCell>
                                            <TicketLink id={t.id} ticketNo={t.ticketNo} />
                                            {t.shop && <span className="text-muted-foreground text-xs"> · {t.shop}</span>}
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap">{shopDateTime(t.droppedAt)}</TableCell>
                                        <TableCell>
                                            <TicketStatus status={t.status} overdue={t.overdue} />
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">{money(t.balance ?? '0')}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </SectionCard>
        </div>
    );
}
