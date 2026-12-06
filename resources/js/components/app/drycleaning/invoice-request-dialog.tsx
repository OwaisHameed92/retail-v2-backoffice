import { type AccountInvoiceRow, type DryCleanAccountRow, type ShopOption } from '@/components/app/drycleaning/types';
import { FormField } from '@/components/shared/form-section';
import { money } from '@/components/shared/trading/format';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';

/** What the user asked to do with an account invoice (group c); null = the dialog is closed. */
export type InvoiceAsk =
    | { action: 'invoiceMake' }
    | { action: 'invoiceIssue' | 'invoiceEmail' | 'invoiceVoid' | 'invoicePaid'; invoice: AccountInvoiceRow };

type Form = {
    action: InvoiceAsk['action'];
    shop: string;
    accountId: string;
    invoiceId: string;
    periodFrom: string;
    periodTo: string;
    note: string;
    address: string;
    reason: string;
    rowVersion: number;
};

/** Last month, as the default period: "2026-11-01" to "2026-11-30". */
function lastMonth(): { from: string; to: string } {
    const now = new Date();
    const first = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth() - 1, 1));
    const last = new Date(Date.UTC(now.getUTCFullYear(), now.getUTCMonth(), 0));

    return { from: first.toISOString().slice(0, 10), to: last.toISOString().slice(0, 10) };
}

function copy(ask: InvoiceAsk): { title: string; description: string; send: string } {
    switch (ask.action) {
        case 'invoiceMake':
            return {
                title: 'Make an invoice',
                description:
                    "The shop's till makes (or makes again) the account's draft for the period: its tickets on account collected then and on no other invoice. Nothing is numbered or posted until it is issued.",
                send: 'Ask to make it',
            };
        case 'invoiceIssue':
            return {
                title: `Issue ${ask.invoice.number || 'the draft'}`,
                description: "Numbers and dates it, and sets the due date by the account's terms.",
                send: 'Ask to issue it',
            };
        case 'invoiceEmail':
            return {
                title: `E-mail ${ask.invoice.number}`,
                description: "Sent as its PDF through the shop's own e-mail.",
                send: 'Ask to e-mail it',
            };
        case 'invoiceVoid':
            return {
                title: `Void ${ask.invoice.number || 'the draft'}`,
                description: 'Kept with its number and marked VOID; its tickets are free for a new invoice. No money moves.',
                send: 'Ask to void it',
            };
        case 'invoicePaid':
            return {
                title: `Check ${ask.invoice.number} is paid`,
                description:
                    "Takes no money. The till reads its own ledger and marks the invoice Paid when the account's payments cover it. The payment itself is taken on the till: Dry cleaning → Accounts → Invoices → the invoice → Take payment.",
                send: 'Ask the till to check',
            };
    }
}

/**
 * Asks a shop's till to make, issue, e-mail, void or check an account invoice (D5d, request group c). The till does it
 * with its own rules at its next sync and answers under Requests.
 */
export function InvoiceRequestDialog({
    ask,
    onClose,
    accounts,
    shops,
    shop,
}: {
    ask: InvoiceAsk | null;
    onClose: () => void;
    accounts: DryCleanAccountRow[];
    shops: ShopOption[];
    shop: string | null;
}) {
    const form = useForm<Form>({
        action: 'invoiceMake',
        shop: '',
        accountId: '',
        invoiceId: '',
        periodFrom: '',
        periodTo: '',
        note: '',
        address: '',
        reason: '',
        rowVersion: 0,
    });

    useEffect(() => {
        if (ask) {
            const period = lastMonth();
            const invoice = ask.action === 'invoiceMake' ? null : ask.invoice;
            form.setData({
                action: ask.action,
                shop: shop ?? (shops.length === 1 ? shops[0].value : ''),
                accountId: '',
                invoiceId: invoice?.id ?? '',
                periodFrom: period.from,
                periodTo: period.to,
                note: invoice?.note ?? '',
                address: '',
                reason: '',
                rowVersion: invoice?.rowVersion ?? 0,
            });
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [ask]);

    if (!ask) {
        return null;
    }

    const text = copy(ask);
    const d = form.data;
    const pickShop = ask.action === 'invoiceMake' && shops.length > 1 && !shop;
    const rowError = form.errors.invoiceId ?? (pickShop ? undefined : form.errors.shop);
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('app.drycleaning.requests.store'), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>
                            {text.title}
                            {ask.action !== 'invoiceMake' && ask.invoice.customerName ? ` · ${ask.invoice.customerName}` : ''}
                        </DialogTitle>
                        <DialogDescription>{text.description}</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4">
                        {form.errors.action && <p className="text-danger-foreground text-[13px] leading-5">{form.errors.action}</p>}
                        {rowError && <p className="text-danger-foreground text-[13px] leading-5">{rowError}</p>}

                        {ask.action === 'invoiceMake' && (
                            <>
                                <FormField id="inv-account" label="Account" error={form.errors.accountId}>
                                    <Select value={d.accountId} onValueChange={(value) => form.setData('accountId', value)}>
                                        <SelectTrigger id="inv-account">
                                            <SelectValue placeholder="Pick an account" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {accounts
                                                .filter((a) => a.isActive)
                                                .map((a) => (
                                                    <SelectItem key={a.id} value={a.id}>
                                                        {a.customerName}
                                                    </SelectItem>
                                                ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                {pickShop && (
                                    <FormField id="inv-shop" label="Shop" help="The shop whose tickets go on the invoice." error={form.errors.shop}>
                                        <Select value={d.shop} onValueChange={(value) => form.setData('shop', value)}>
                                            <SelectTrigger id="inv-shop">
                                                <SelectValue placeholder="Pick a shop" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {shops.map((s) => (
                                                    <SelectItem key={s.value} value={s.value}>
                                                        {s.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </FormField>
                                )}
                                <div className="grid grid-cols-2 gap-3">
                                    <FormField id="inv-from" label="From" error={form.errors.periodFrom}>
                                        <Input
                                            id="inv-from"
                                            type="date"
                                            value={d.periodFrom}
                                            onChange={(e) => form.setData('periodFrom', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="inv-to" label="To" error={form.errors.periodTo}>
                                        <Input
                                            id="inv-to"
                                            type="date"
                                            value={d.periodTo}
                                            onChange={(e) => form.setData('periodTo', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                            </>
                        )}

                        {ask.action !== 'invoiceMake' && (
                            <p className="text-muted-foreground text-sm">
                                {[
                                    ask.invoice.shop,
                                    ask.invoice.periodFrom && `${ask.invoice.periodFrom} to ${ask.invoice.periodTo}`,
                                    money(ask.invoice.gross),
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        )}

                        {ask.action === 'invoiceIssue' && (
                            <FormField
                                id="inv-note"
                                label="Payment details on the invoice"
                                optional
                                help="Leave it empty to keep the draft's."
                                error={form.errors.note}
                            >
                                <Textarea
                                    id="inv-note"
                                    value={d.note}
                                    maxLength={500}
                                    rows={3}
                                    placeholder="e.g. Sort code 00-00-00, account 12345678"
                                    onChange={(e) => form.setData('note', e.target.value)}
                                />
                            </FormField>
                        )}

                        {ask.action === 'invoiceEmail' && (
                            <FormField
                                id="inv-address"
                                label="Send to"
                                optional={!!ask.invoice.accountEmail}
                                help={ask.invoice.accountEmail ? `Leave it empty to send it to ${ask.invoice.accountEmail}.` : undefined}
                                error={form.errors.address}
                            >
                                <Input
                                    id="inv-address"
                                    type="email"
                                    value={d.address}
                                    maxLength={255}
                                    placeholder={ask.invoice.accountEmail ?? 'accounts@example.co.uk'}
                                    onChange={(e) => form.setData('address', e.target.value)}
                                    autoFocus
                                />
                            </FormField>
                        )}

                        {ask.action === 'invoiceVoid' && (
                            <FormField id="inv-reason" label="Why" error={form.errors.reason}>
                                <Input
                                    id="inv-reason"
                                    value={d.reason}
                                    maxLength={200}
                                    placeholder="e.g. Wrong room numbers"
                                    onChange={(e) => form.setData('reason', e.target.value)}
                                    autoFocus
                                />
                            </FormField>
                        )}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>
                            Close
                        </Button>
                        <Button type="submit" variant={ask.action === 'invoiceVoid' ? 'destructive' : 'default'} disabled={form.processing}>
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            {text.send}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
