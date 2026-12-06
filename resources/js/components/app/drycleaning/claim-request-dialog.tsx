import { CLAIM_KIND } from '@/components/app/drycleaning/format';
import { type ClaimsProps, type TicketDetailProps } from '@/components/app/drycleaning/types';
import { FormField } from '@/components/shared/form-section';
import { money } from '@/components/shared/trading/format';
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

type Claim = ClaimsProps['claims']['data'][number];

/** `claimStep` steps the portal sends (paying and re-cleaning are the counter's). */
export type ClaimStep = 'accepted' | 'declined' | 'reject' | 'reopen' | 'note';

/** What the user asked to do about a claim (group d); null = the dialog is closed. */
export type ClaimAsk =
    | { action: 'claimOpen'; ticket: TicketDetailProps['ticket']; pieces: TicketDetailProps['pieces'] }
    | { action: 'claimStep'; claim: Claim; step: ClaimStep }
    | { action: 'claimOffer'; claim: Claim }
    | { action: 'claimClose'; claim: Claim };

const STEP: Record<ClaimStep, { title: string; description: string; reason: boolean }> = {
    note: { title: 'Add a note', description: "Added to the claim's timeline.", reason: true },
    accepted: { title: 'The customer accepted the offer', description: 'The till pays it at the counter with its own refund.', reason: false },
    declined: { title: 'The customer turned the offer down', description: 'The claim is open again for another offer.', reason: true },
    reject: { title: 'Reject the claim', description: 'The shop does not accept it. It can be reopened later.', reason: true },
    reopen: { title: 'Reopen the claim', description: 'A closed or rejected claim is open again.', reason: true },
};

const REMEDY: Record<string, string> = { priceReduction: 'Price reduction', refund: 'Refund (the whole price)', compensation: 'Compensation' };

/** Compensation is for an item damaged, lost or given to someone else. */
const COMPENSATION_KINDS = ['damage', 'loss', 'wrongItem'];

type Form = {
    action: ClaimAsk['action'];
    ticketId: string;
    claimId: string;
    pieceId: string;
    kind: string;
    description: string;
    customerWants: string;
    declaredValue: string;
    itemAgeMonths: string;
    deadlineAt: string;
    step: string;
    reason: string;
    remedy: string;
    amount: string;
    includePriceBack: boolean;
    whyNoReclean: string;
    rowVersion: number;
};

const BLANK: Form = {
    action: 'claimOpen',
    ticketId: '',
    claimId: '',
    pieceId: '',
    kind: 'damage',
    description: '',
    customerWants: '',
    declaredValue: '',
    itemAgeMonths: '',
    deadlineAt: '',
    step: '',
    reason: '',
    remedy: '',
    amount: '',
    includePriceBack: false,
    whyNoReclean: '',
    rowVersion: 0,
};

function start(ask: ClaimAsk): Form {
    if (ask.action === 'claimOpen') {
        return { ...BLANK, action: ask.action, ticketId: ask.ticket.id, rowVersion: ask.ticket.rowVersion };
    }

    const base = { ...BLANK, action: ask.action, claimId: ask.claim.id, rowVersion: ask.claim.rowVersion };

    if (ask.action === 'claimStep') {
        return { ...base, step: ask.step };
    }

    if (ask.action === 'claimOffer') {
        const remedy = COMPENSATION_KINDS.includes(ask.claim.kind ?? '') ? 'compensation' : 'priceReduction';

        return { ...base, remedy, amount: remedy === 'compensation' ? (ask.claim.tableFigure ?? '') : '' };
    }

    return base;
}

function copy(ask: ClaimAsk): { title: string; description: string; send: string } {
    switch (ask.action) {
        case 'claimOpen':
            return {
                title: `Open a claim · Ticket #${ask.ticket.ticketNo}`,
                description: "The till keeps the piece's drop-off record (chips, notes, declared value, risk) with the claim.",
                send: 'Ask to open it',
            };
        case 'claimStep':
            return { ...STEP[ask.step], send: 'Ask the shop' };
        case 'claimOffer':
            return {
                title: 'Make an offer',
                description:
                    "Recorded in the law's order (Consumer Rights Act 2015 s.54–56). Nothing is paid here: the till's own refund pays it at the counter. A free re-clean is taken in at the counter.",
                send: 'Ask to record the offer',
            };
        case 'claimClose':
            return { title: 'Close the claim', description: 'Settled and closed.', send: 'Ask to close it' };
    }
}

/**
 * Asks a shop's till to open a claim, add a step, record an offer or close it (D5d, request group d). Nothing here
 * moves money. The till does it with its own rules at its next sync and answers under Requests.
 */
export function ClaimRequestDialog({ ask, onClose }: { ask: ClaimAsk | null; onClose: () => void }) {
    const form = useForm<Form>(BLANK);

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
    const claim = ask.action === 'claimOpen' ? null : ask.claim;
    const reasonNeeded =
        (ask.action === 'claimStep' && STEP[ask.step].reason) ||
        (ask.action === 'claimClose' && claim?.status !== 'accepted') ||
        (ask.action === 'claimOffer' && d.remedy === 'compensation' && !!claim?.tableFigure && Number(d.amount) !== Number(claim.tableFigure));
    const recleanFirst = ask.action === 'claimOffer' && claim?.kind === 'notDone' && !claim.recleanTicketId && d.remedy !== 'compensation';
    const rowError = form.errors.claimId ?? form.errors.ticketId ?? form.errors.step;
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('app.drycleaning.requests.store'), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{text.title}</DialogTitle>
                        <DialogDescription>{text.description}</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4">
                        {form.errors.action && <p className="text-danger-foreground text-[13px] leading-5">{form.errors.action}</p>}
                        {rowError && <p className="text-danger-foreground text-[13px] leading-5">{rowError}</p>}

                        {claim && (
                            <p className="text-muted-foreground text-sm">
                                {[
                                    `Ticket #${claim.ticketNo ?? '—'}`,
                                    CLAIM_KIND[claim.kind ?? ''],
                                    claim.garment,
                                    claim.charged && `charged ${money(claim.charged)}`,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        )}

                        {ask.action === 'claimOpen' && (
                            <>
                                <div className="grid grid-cols-2 gap-3">
                                    <FormField id="claim-kind" label="About" error={form.errors.kind}>
                                        <Select value={d.kind} onValueChange={(value) => set('kind', value)}>
                                            <SelectTrigger id="claim-kind">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {Object.entries(CLAIM_KIND).map(([value, label]) => (
                                                    <SelectItem key={value} value={value}>
                                                        {label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </FormField>
                                    <FormField id="claim-piece" label="Piece" error={form.errors.pieceId}>
                                        <Select value={d.pieceId || 'all'} onValueChange={(value) => set('pieceId', value === 'all' ? '' : value)}>
                                            <SelectTrigger id="claim-piece">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="all">The whole ticket</SelectItem>
                                                {ask.pieces.map((p) => (
                                                    <SelectItem key={p.id} value={p.id}>
                                                        Piece {p.pieceNo}: {p.description}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </FormField>
                                </div>
                                <FormField id="claim-description" label="What went wrong" error={form.errors.description}>
                                    <Textarea
                                        id="claim-description"
                                        value={d.description}
                                        maxLength={2000}
                                        rows={3}
                                        onChange={(e) => set('description', e.target.value)}
                                        autoFocus
                                    />
                                </FormField>
                                <FormField id="claim-wants" label="What the customer wants" optional error={form.errors.customerWants}>
                                    <Input
                                        id="claim-wants"
                                        value={d.customerWants}
                                        maxLength={500}
                                        onChange={(e) => set('customerWants', e.target.value)}
                                    />
                                </FormField>
                                <div className="grid grid-cols-2 gap-3">
                                    <FormField id="claim-value" label="Declared value (£)" optional error={form.errors.declaredValue}>
                                        <Input
                                            id="claim-value"
                                            inputMode="decimal"
                                            value={d.declaredValue}
                                            placeholder="120.00"
                                            onChange={(e) => set('declaredValue', e.target.value)}
                                        />
                                    </FormField>
                                    <FormField id="claim-age" label="Item age (months)" optional error={form.errors.itemAgeMonths}>
                                        <Input
                                            id="claim-age"
                                            type="number"
                                            min={0}
                                            max={600}
                                            value={d.itemAgeMonths}
                                            onChange={(e) => set('itemAgeMonths', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                <FormField
                                    id="claim-deadline"
                                    label="Answer the customer by (UK)"
                                    optional
                                    help="Empty: the till's 14 days."
                                    error={form.errors.deadlineAt}
                                >
                                    <Input
                                        id="claim-deadline"
                                        type="datetime-local"
                                        value={d.deadlineAt}
                                        onChange={(e) => set('deadlineAt', e.target.value)}
                                    />
                                </FormField>
                            </>
                        )}

                        {ask.action === 'claimOffer' && claim && (
                            <>
                                <div className="grid grid-cols-2 gap-3">
                                    <FormField id="claim-remedy" label="Offer" error={form.errors.remedy}>
                                        <Select
                                            value={d.remedy}
                                            onValueChange={(value) =>
                                                form.setData((data) => ({
                                                    ...data,
                                                    remedy: value,
                                                    amount:
                                                        value === 'compensation'
                                                            ? (claim.tableFigure ?? '')
                                                            : value === 'refund'
                                                              ? (claim.charged ?? '')
                                                              : data.amount,
                                                }))
                                            }
                                        >
                                            <SelectTrigger id="claim-remedy">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {Object.entries(REMEDY)
                                                    .filter(([value]) => value !== 'compensation' || COMPENSATION_KINDS.includes(claim.kind ?? ''))
                                                    .map(([value, label]) => (
                                                        <SelectItem key={value} value={value}>
                                                            {label}
                                                        </SelectItem>
                                                    ))}
                                            </SelectContent>
                                        </Select>
                                    </FormField>
                                    <FormField
                                        id="claim-amount"
                                        label="Amount (£)"
                                        help={
                                            d.remedy === 'compensation' && claim.tableFigure
                                                ? `Compensation table: ${money(claim.tableFigure)}`
                                                : undefined
                                        }
                                        error={form.errors.amount}
                                    >
                                        <Input
                                            id="claim-amount"
                                            inputMode="decimal"
                                            value={d.amount}
                                            placeholder="0.00"
                                            onChange={(e) => set('amount', e.target.value)}
                                        />
                                    </FormField>
                                </div>
                                {d.remedy === 'compensation' && (
                                    <Label className="flex items-center gap-2 font-normal">
                                        <Checkbox checked={d.includePriceBack} onCheckedChange={(v) => set('includePriceBack', v === true)} />
                                        Give the price paid back as well
                                    </Label>
                                )}
                                {recleanFirst && (
                                    <FormField
                                        id="claim-no-reclean"
                                        label="Why not a free re-clean"
                                        help="Work not done: the law asks for the re-clean first."
                                        error={form.errors.whyNoReclean}
                                    >
                                        <Input
                                            id="claim-no-reclean"
                                            value={d.whyNoReclean}
                                            maxLength={500}
                                            onChange={(e) => set('whyNoReclean', e.target.value)}
                                        />
                                    </FormField>
                                )}
                            </>
                        )}

                        {ask.action !== 'claimOpen' && (
                            <FormField
                                id="claim-reason"
                                label={ask.action === 'claimStep' && ask.step === 'note' ? 'Note' : 'Why'}
                                optional={!reasonNeeded}
                                help={
                                    ask.action === 'claimOffer' && reasonNeeded ? 'Not the figure from your compensation table: say why.' : undefined
                                }
                                error={form.errors.reason}
                            >
                                <Textarea
                                    id="claim-reason"
                                    value={d.reason}
                                    maxLength={500}
                                    rows={3}
                                    onChange={(e) => set('reason', e.target.value)}
                                />
                            </FormField>
                        )}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>
                            Close
                        </Button>
                        <Button
                            type="submit"
                            variant={ask.action === 'claimStep' && ask.step === 'reject' ? 'destructive' : 'default'}
                            disabled={form.processing}
                        >
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            {text.send}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
