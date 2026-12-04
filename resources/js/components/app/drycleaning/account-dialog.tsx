import { ACCOUNT_KIND } from '@/components/app/drycleaning/format';
import { type AccountsProps, type DryCleanAccountRow } from '@/components/app/drycleaning/types';
import { FormField } from '@/components/shared/form-section';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { router, useForm } from '@inertiajs/react';
import { LoaderCircle, Search } from 'lucide-react';
import { useEffect, useState } from 'react';

type AccountForm = {
    customerId: string;
    kind: string;
    priceListId: string;
    invoiceDayOfMonth: string;
    paymentTermsDays: string;
    agentCommissionPercent: string;
    poRequired: boolean;
    contactName: string;
    invoiceEmail: string;
    isActive: boolean;
};

const blank: AccountForm = {
    customerId: '',
    kind: 'hotel',
    priceListId: '',
    invoiceDayOfMonth: '1',
    paymentTermsDays: '30',
    agentCommissionPercent: '0',
    poRequired: false,
    contactName: '',
    invoiceEmail: '',
    isActive: true,
};

/** Open or change a business account (PORTAL-ADMIN §3.6): find the customer (new), then the terms. */
export function AccountDialog({
    open,
    onOpenChange,
    account,
    priceLists,
    candidates,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    account: DryCleanAccountRow | null;
    priceLists: AccountsProps['priceLists'];
    candidates: AccountsProps['candidates'];
}) {
    const form = useForm<AccountForm>(blank);
    const [customer, setCustomer] = useState<string | null>(null);
    const [find, setFind] = useState('');

    useEffect(() => {
        if (open) {
            setFind('');
            setCustomer(account?.customerName ?? null);
            form.setData(
                account
                    ? {
                          customerId: account.customerId,
                          kind: account.kind ?? 'other',
                          priceListId: account.priceListId ?? '',
                          invoiceDayOfMonth: String(account.invoiceDayOfMonth),
                          paymentTermsDays: String(account.paymentTermsDays),
                          agentCommissionPercent: account.agentCommissionPercent,
                          poRequired: account.poRequired,
                          contactName: account.contactName ?? '',
                          invoiceEmail: account.invoiceEmail ?? '',
                          isActive: account.isActive,
                      }
                    : blank,
            );
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, account]);

    useEffect(() => {
        if (!open || customer) {
            return;
        }
        const timer = setTimeout(() => router.reload({ only: ['candidates'], data: { find: find.trim() || undefined } }), 250);

        return () => clearTimeout(timer);
    }, [find, open, customer]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, priceListId: data.priceListId === '' ? null : data.priceListId }));
        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (account) {
            form.put(route('app.drycleaning.accounts.update', account.id), options);
        } else {
            form.post(route('app.drycleaning.accounts.store'), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-xl">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{account ? `Account · ${account.customerName}` : 'Open a business account'}</DialogTitle>
                        <DialogDescription>
                            For hotels, businesses and agents that pay monthly. The credit limit is on the customer&apos;s own page.
                        </DialogDescription>
                    </DialogHeader>

                    {!customer ? (
                        <div className="grid gap-2">
                            <div className="relative">
                                <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
                                <Input
                                    autoFocus
                                    className="pl-8"
                                    placeholder="Search customers by name, phone or card"
                                    value={find}
                                    onChange={(e) => setFind(e.target.value)}
                                    aria-label="Search customers"
                                />
                            </div>
                            <div className="divide-border max-h-64 divide-y overflow-y-auto rounded-lg border">
                                {find.trim().length < 2 ? (
                                    <p className="text-muted-foreground p-3 text-sm">Type at least two letters.</p>
                                ) : candidates.length === 0 ? (
                                    <p className="text-muted-foreground p-3 text-sm">No customer without an account matches.</p>
                                ) : (
                                    candidates.map((c) => (
                                        <button
                                            type="button"
                                            key={c.id}
                                            className="hover:bg-muted/60 grid w-full px-3 py-2 text-left text-sm leading-5"
                                            onClick={() => {
                                                setCustomer(c.name);
                                                form.setData('customerId', c.id);
                                            }}
                                        >
                                            <span className="font-medium">{c.name}</span>
                                            {c.phone && <span className="text-muted-foreground text-xs">{c.phone}</span>}
                                        </button>
                                    ))
                                )}
                            </div>
                            {form.errors.customerId && <p className="text-danger-foreground text-[13px]">{form.errors.customerId}</p>}
                        </div>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 sm:col-span-2">
                                <span className="font-medium">{customer}</span>
                                {!account && (
                                    <Button type="button" variant="ghost" size="sm" onClick={() => setCustomer(null)}>
                                        Change
                                    </Button>
                                )}
                            </div>
                            {form.errors.customerId && <p className="text-danger-foreground text-[13px] sm:col-span-2">{form.errors.customerId}</p>}
                            <FormField id="account-kind" label="Kind" error={form.errors.kind}>
                                <Select value={form.data.kind} onValueChange={(value) => form.setData('kind', value)}>
                                    <SelectTrigger id="account-kind">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {Object.entries(ACCOUNT_KIND).map(([value, label]) => (
                                            <SelectItem key={value} value={value}>
                                                {label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField id="account-list" label="Price list" error={form.errors.priceListId}>
                                <Select
                                    value={form.data.priceListId || 'shop'}
                                    onValueChange={(value) => form.setData('priceListId', value === 'shop' ? '' : value)}
                                >
                                    <SelectTrigger id="account-list">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="shop">Shop prices</SelectItem>
                                        {priceLists.map((l) => (
                                            <SelectItem key={l.id} value={l.id}>
                                                {l.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField id="account-day" label="Invoiced on day" help="1 to 28 of each month." error={form.errors.invoiceDayOfMonth}>
                                <Input
                                    id="account-day"
                                    type="number"
                                    min={1}
                                    max={28}
                                    value={form.data.invoiceDayOfMonth}
                                    onChange={(e) => form.setData('invoiceDayOfMonth', e.target.value)}
                                />
                            </FormField>
                            <FormField id="account-terms" label="Pays within (days)" help="0 to 120." error={form.errors.paymentTermsDays}>
                                <Input
                                    id="account-terms"
                                    type="number"
                                    min={0}
                                    max={120}
                                    value={form.data.paymentTermsDays}
                                    onChange={(e) => form.setData('paymentTermsDays', e.target.value)}
                                />
                            </FormField>
                            {form.data.kind === 'agent' && (
                                <FormField
                                    id="account-commission"
                                    label="Agent's commission (%)"
                                    help="Printed on the invoice, not posted."
                                    error={form.errors.agentCommissionPercent}
                                >
                                    <Input
                                        id="account-commission"
                                        inputMode="decimal"
                                        value={form.data.agentCommissionPercent}
                                        onChange={(e) => form.setData('agentCommissionPercent', e.target.value)}
                                    />
                                </FormField>
                            )}
                            <FormField id="account-contact" label="Contact" optional error={form.errors.contactName}>
                                <Input
                                    id="account-contact"
                                    maxLength={120}
                                    value={form.data.contactName}
                                    onChange={(e) => form.setData('contactName', e.target.value)}
                                />
                            </FormField>
                            <FormField id="account-email" label="Invoice e-mail" optional error={form.errors.invoiceEmail}>
                                <Input
                                    id="account-email"
                                    type="email"
                                    value={form.data.invoiceEmail}
                                    onChange={(e) => form.setData('invoiceEmail', e.target.value)}
                                />
                            </FormField>
                            <div className="flex flex-wrap gap-x-6 gap-y-3 sm:col-span-2">
                                <Label className="flex items-center gap-2 font-normal">
                                    <Checkbox checked={form.data.poRequired} onCheckedChange={(v) => form.setData('poRequired', v === true)} />
                                    PO number needed on every ticket
                                </Label>
                                <Label className="flex items-center gap-2 font-normal">
                                    <Checkbox checked={form.data.isActive} onCheckedChange={(v) => form.setData('isActive', v === true)} />
                                    Account open
                                </Label>
                            </div>
                        </div>
                    )}

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing || !customer}>
                            {form.processing && <LoaderCircle className="animate-spin" />}
                            {account ? 'Save account' : 'Open account'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
