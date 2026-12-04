import { ACCOUNT_KIND, CREASE, FINISH, shopDateTime, STARCH, TicketLink, TicketStatus, word } from '@/components/app/drycleaning/format';
import { type CustomerDryCleaning } from '@/components/app/drycleaning/types';
import { DescriptionList } from '@/components/shared/description-list';
import { EmptyState } from '@/components/shared/empty-state';
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { money, number } from '@/components/shared/trading/format';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@inertiajs/react';
import { LoaderCircle, Shirt } from 'lucide-react';

function Choice({
    id,
    label,
    value,
    options,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    options: Record<string, string>;
    onChange: (v: string) => void;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <Select value={value} onValueChange={onChange}>
                <SelectTrigger id={id}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {Object.entries(options).map(([v, l]) => (
                        <SelectItem key={v} value={v}>
                            {l}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </div>
    );
}

/** The customer's standing preferences: read only, or a small form when the user may change the dry cleaning lists. */
function PreferencesCard({ data }: { data: CustomerDryCleaning }) {
    const p = data.preferences;
    const form = useForm({ starch: p?.starch ?? 'none', finish: p?.finish ?? 'hanger', crease: p?.crease ?? 'noPreference', note: p?.note ?? '' });

    if (!data.canEdit) {
        return (
            <SectionCard title="Preferences" description="Printed on every new ticket.">
                {p ? (
                    <DescriptionList
                        layout="rows"
                        items={[
                            { label: 'Starch', value: word(STARCH, p.starch) },
                            { label: 'Finish', value: word(FINISH, p.finish) },
                            { label: 'Crease', value: word(CREASE, p.crease) },
                            { label: 'Standing note', value: p.note ?? '—' },
                        ]}
                    />
                ) : (
                    <p className="text-muted-foreground text-sm">No standing preferences.</p>
                )}
            </SectionCard>
        );
    }

    return (
        <SectionCard title="Preferences" description="Printed on every new ticket. Your dry cleaner tills get a change at their next sync.">
            <form
                className="grid gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(route('app.drycleaning.preferences.update', data.customerId), { preserveScroll: true });
                }}
            >
                <div className="grid gap-4 sm:grid-cols-3">
                    <Choice id="pref-starch" label="Starch" value={form.data.starch} options={STARCH} onChange={(v) => form.setData('starch', v)} />
                    <Choice id="pref-finish" label="Finish" value={form.data.finish} options={FINISH} onChange={(v) => form.setData('finish', v)} />
                    <Choice id="pref-crease" label="Crease" value={form.data.crease} options={CREASE} onChange={(v) => form.setData('crease', v)} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="pref-note">Standing note</Label>
                    <Textarea id="pref-note" rows={2} maxLength={500} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                    {form.errors.note && <p className="text-danger-foreground text-[13px]">{form.errors.note}</p>}
                </div>
                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing || !form.isDirty}>
                        {form.processing && <LoaderCircle className="animate-spin" />}
                        Save preferences
                    </Button>
                </div>
            </form>
        </SectionCard>
    );
}

/**
 * The customer's "Dry cleaning" tab (D2, PORTAL-ADMIN §3.9): standing preferences the till prints on every new ticket,
 * their business account and their latest tickets. Read only here; preferences and accounts become editable later.
 */
export function DryCleaningCustomerPanel({ data }: { data: CustomerDryCleaning }) {
    const { account, tickets } = data;

    return (
        <div className="grid gap-6">
            <div className="grid grid-cols-1 gap-6 lg:grid-cols-2 [&>*]:min-w-0">
                <PreferencesCard data={data} />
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
