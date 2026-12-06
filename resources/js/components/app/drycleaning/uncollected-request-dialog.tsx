import { CONTACT_KIND, DISPOSAL_KIND, NOTICE_KIND, NOTICE_METHOD } from '@/components/app/drycleaning/format';
import { type NoticeRow } from '@/components/app/drycleaning/types';
import { FormField } from '@/components/shared/form-section';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';

/** The ticket a request is about. */
export interface UncollectedTicket {
    id: string;
    ticketNo: number;
    rowVersion: number;
}

export type NoticeKind = 'noticeToCollect' | 'noticeOfIntentionToSell' | 'reminder';

/** What the user asked to do about uncollected goods (group e); null = the dialog is closed. */
export type UncollectedAsk =
    | { action: 'uncollectedContact'; ticket: UncollectedTicket }
    | { action: 'uncollectedNotice'; step: 'prepare'; ticket: UncollectedTicket; kind: NoticeKind }
    | { action: 'uncollectedNotice'; step: 'posted' | 'email'; ticket: UncollectedTicket; notice: NoticeRow }
    | { action: 'uncollectedDispose'; ticket: UncollectedTicket };

/** How each letter may be given (e-uncollected.md). */
const METHODS: Record<string, string[]> = {
    noticeToCollect: ['hand', 'post'],
    noticeOfIntentionToSell: ['signedFor', 'specialDelivery'],
    reminder: ['hand', 'post', 'signedFor', 'specialDelivery'],
};

type Form = {
    action: UncollectedAsk['action'];
    ticketId: string;
    step: string;
    kind: string;
    note: string;
    noticeId: string;
    saleDate: string;
    method: string;
    trackingNo: string;
    postedOn: string;
    tellCustomer: boolean;
    proceeds: string;
    costs: string;
    rowVersion: number;
};

function start(ask: UncollectedAsk): Form {
    const base: Form = {
        action: ask.action,
        ticketId: ask.ticket.id,
        step: '',
        kind: '',
        note: '',
        noticeId: '',
        saleDate: '',
        method: '',
        trackingNo: '',
        postedOn: '',
        tellCustomer: true,
        proceeds: '',
        costs: '',
        rowVersion: ask.ticket.rowVersion,
    };

    switch (ask.action) {
        case 'uncollectedContact':
            return { ...base, kind: 'call' };
        case 'uncollectedDispose':
            return { ...base, kind: 'sold' };
        case 'uncollectedNotice':
            return ask.step === 'prepare'
                ? { ...base, step: 'prepare', kind: ask.kind }
                : { ...base, step: ask.step, noticeId: ask.notice.id, method: METHODS[ask.notice.kind ?? '']?.[0] ?? 'hand' };
    }
}

function copy(ask: UncollectedAsk): { title: string; description: string; send: string } {
    switch (ask.action) {
        case 'uncollectedContact':
            return { title: 'Log a contact', description: "One line in the ticket's contact log, as the portal's.", send: 'Ask to log it' };
        case 'uncollectedDispose':
            return {
                title: 'Dispose of the goods',
                description:
                    'Only from the sale date on the notice of intention to sell. The ticket becomes disposed. What a sale leaves owed to the customer is held for them and paid out at the till; no money moves here.',
                send: 'Ask to record it',
            };
        case 'uncollectedNotice':
            if (ask.step === 'prepare') {
                return {
                    title: `Make a ${NOTICE_KIND[ask.kind]?.toLowerCase()}`,
                    description:
                        'The till makes the letter and keeps its words. It does not print or send it: print it (here or at the till), hand it over or post it, then record it as given. Making it again replaces one of the same kind not given yet.',
                    send: 'Ask to make it',
                };
            }

            return ask.step === 'posted'
                ? {
                      title: `Record the ${NOTICE_KIND[ask.notice.kind ?? '']?.toLowerCase() ?? 'letter'} as given`,
                      description: 'Only once it has really been handed over or posted: from then it counts as given.',
                      send: 'Ask to record it',
                  }
                : {
                      title: 'E-mail the customer a copy',
                      description: 'A copy with the letter attached, through the shop’s own e-mail. A copy never counts as giving the letter.',
                      send: 'Ask to e-mail it',
                  };
    }
}

/** Prints a letter from the words the till kept (`bodySnapshot`), with the address it was made out to. */
export function printLetter(notice: NoticeRow): void {
    const win = window.open('', '_blank', 'width=800,height=1000');

    if (!win) {
        return;
    }

    const doc = win.document;
    doc.title = NOTICE_KIND[notice.kind ?? ''] ?? 'Letter';
    const style = doc.createElement('style');
    style.textContent =
        'body{font:12pt/1.5 Georgia,serif;margin:25mm 20mm;color:#000}.address{white-space:pre-line;margin-bottom:12mm}.body{white-space:pre-line}@page{size:A4;margin:0}';
    doc.head.appendChild(style);

    for (const [className, text] of [
        ['address', notice.address],
        ['body', notice.body],
    ] as const) {
        if (text) {
            const block = doc.createElement('div');
            block.className = className;
            block.textContent = text;
            doc.body.appendChild(block);
        }
    }

    win.focus();
    win.print();
}

/**
 * Asks a shop's till to log a contact, make a letter, record it as given, e-mail a copy or dispose of the goods (D5e,
 * request group e). Each step is a person's decision; the till keeps the law's order and answers under Requests.
 */
export function UncollectedRequestDialog({ ask, onClose }: { ask: UncollectedAsk | null; onClose: () => void }) {
    const form = useForm<Form>({
        action: 'uncollectedContact',
        ticketId: '',
        step: '',
        kind: '',
        note: '',
        noticeId: '',
        saleDate: '',
        method: '',
        trackingNo: '',
        postedOn: '',
        tellCustomer: true,
        proceeds: '',
        costs: '',
        rowVersion: 0,
    });

    useEffect(() => {
        if (ask) {
            form.setData(start(ask));
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [ask]);

    if (!ask) {
        return null;
    }

    const text = copy(ask);
    const d = form.data;
    const set = <K extends keyof Form>(key: K, value: Form[K]) => form.setData(key, value);
    const notice = ask.action === 'uncollectedNotice' && ask.step !== 'prepare' ? ask.notice : null;
    const tracked = d.method === 'signedFor' || d.method === 'specialDelivery';
    const rowError = form.errors.ticketId ?? form.errors.step ?? (ask.action === 'uncollectedNotice' ? form.errors.noticeId : undefined);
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
                            {text.title} · Ticket #{ask.ticket.ticketNo}
                        </DialogTitle>
                        <DialogDescription>{text.description}</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4">
                        {form.errors.action && <p className="text-danger-foreground text-[13px] leading-5">{form.errors.action}</p>}
                        {rowError && <p className="text-danger-foreground text-[13px] leading-5">{rowError}</p>}

                        {ask.action === 'uncollectedContact' && (
                            <>
                                <FormField id="unc-kind" label="How" error={form.errors.kind}>
                                    <Select value={d.kind} onValueChange={(value) => set('kind', value)}>
                                        <SelectTrigger id="unc-kind">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {Object.entries(CONTACT_KIND).map(([value, label]) => (
                                                <SelectItem key={value} value={value}>
                                                    {label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                <FormField
                                    id="unc-note"
                                    label="What happened"
                                    help={
                                        d.kind === 'visit'
                                            ? 'A visit after the notice of intention to sell stops the sale until a fresh notice.'
                                            : undefined
                                    }
                                    error={form.errors.note}
                                >
                                    <Textarea
                                        id="unc-note"
                                        value={d.note}
                                        maxLength={500}
                                        rows={3}
                                        placeholder="e.g. No answer, left a voicemail"
                                        onChange={(e) => set('note', e.target.value)}
                                        autoFocus
                                    />
                                </FormField>
                            </>
                        )}

                        {ask.action === 'uncollectedNotice' && ask.step === 'prepare' && ask.kind === 'noticeOfIntentionToSell' && (
                            <FormField
                                id="unc-sale"
                                label="Sale date"
                                optional
                                help="Empty: 3 months and 7 days on, as the till sets it. At least that after posting when money is owed, 5 weeks when nothing is."
                                error={form.errors.saleDate}
                            >
                                <Input id="unc-sale" type="date" value={d.saleDate} onChange={(e) => set('saleDate', e.target.value)} />
                            </FormField>
                        )}

                        {notice && (
                            <p className="text-muted-foreground text-sm">
                                {NOTICE_KIND[notice.kind ?? ''] ?? 'Letter'}
                                {notice.saleDate ? ` · sale date ${notice.saleDate}` : ''}
                            </p>
                        )}

                        {ask.action === 'uncollectedNotice' && ask.step === 'posted' && notice && (
                            <>
                                <div className="grid grid-cols-2 gap-3">
                                    <FormField id="unc-method" label="How it went" error={form.errors.method}>
                                        <Select value={d.method} onValueChange={(value) => set('method', value)}>
                                            <SelectTrigger id="unc-method">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {(METHODS[notice.kind ?? ''] ?? []).map((m) => (
                                                    <SelectItem key={m} value={m}>
                                                        {NOTICE_METHOD[m] ?? m}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </FormField>
                                    <FormField id="unc-posted" label="On" optional help="Empty: today." error={form.errors.postedOn}>
                                        <Input id="unc-posted" type="date" value={d.postedOn} onChange={(e) => set('postedOn', e.target.value)} />
                                    </FormField>
                                </div>
                                {tracked && (
                                    <FormField id="unc-tracking" label="Tracking number" error={form.errors.trackingNo}>
                                        <Input
                                            id="unc-tracking"
                                            value={d.trackingNo}
                                            maxLength={40}
                                            placeholder="AB123456789GB"
                                            onChange={(e) => set('trackingNo', e.target.value)}
                                        />
                                    </FormField>
                                )}
                                <Label className="flex items-center gap-2 font-normal">
                                    <Checkbox checked={d.tellCustomer} onCheckedChange={(v) => set('tellCustomer', v === true)} />
                                    Text the customer that a letter is on its way
                                </Label>
                            </>
                        )}

                        {ask.action === 'uncollectedDispose' && (
                            <>
                                <FormField id="unc-disposal" label="What happened to the goods" error={form.errors.kind}>
                                    <Select
                                        value={d.kind}
                                        onValueChange={(value) =>
                                            form.setData((data) => ({ ...data, kind: value, proceeds: value === 'sold' ? data.proceeds : '' }))
                                        }
                                    >
                                        <SelectTrigger id="unc-disposal">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {Object.entries(DISPOSAL_KIND).map(([value, label]) => (
                                                <SelectItem key={value} value={value}>
                                                    {label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                <div className="grid grid-cols-2 gap-3">
                                    {d.kind === 'sold' && (
                                        <FormField id="unc-proceeds" label="Raised (£)" error={form.errors.proceeds}>
                                            <Input
                                                id="unc-proceeds"
                                                inputMode="decimal"
                                                value={d.proceeds}
                                                placeholder="0.00"
                                                onChange={(e) => set('proceeds', e.target.value)}
                                            />
                                        </FormField>
                                    )}
                                    <FormField id="unc-costs" label="Costs (£)" optional error={form.errors.costs}>
                                        <Input
                                            id="unc-costs"
                                            inputMode="decimal"
                                            value={d.costs}
                                            placeholder="0.00"
                                            onChange={(e) => set('costs', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <FormField id="unc-dispose-note" label="Note" optional error={form.errors.note}>
                                    <Textarea
                                        id="unc-dispose-note"
                                        value={d.note}
                                        maxLength={500}
                                        rows={2}
                                        placeholder="e.g. Sold to a second-hand dealer"
                                        onChange={(e) => set('note', e.target.value)}
                                    />
                                </FormField>
                            </>
                        )}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>
                            Close
                        </Button>
                        <Button type="submit" variant={ask.action === 'uncollectedDispose' ? 'destructive' : 'default'} disabled={form.processing}>
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            {text.send}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
