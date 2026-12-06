import { STAGE } from '@/components/app/drycleaning/format';
import { type TicketDetailProps } from '@/components/app/drycleaning/types';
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

/** Group (a) actions (drycleaner/requests/a-tickets.md). */
export type TicketAction =
    | 'ticketCollectionDate'
    | 'ticketNote'
    | 'pieceNote'
    | 'ticketReady'
    | 'pieceStage'
    | 'ticketRackSlot'
    | 'ticketResendReady'
    | 'ticketDispute';

/** Stages a piece may be moved to from the portal (collected is the counter's). */
const STAGES = ['received', 'atPlant', 'backFromPlant', 'cleaning', 'qualityCheck', 'ready'];

const COPY: Record<TicketAction, { title: string; description: string; send: string }> = {
    ticketCollectionDate: {
        title: 'Move the collection date',
        description: 'Later only. With "Tell the customer" the till sends its "delayed" message.',
        send: 'Ask to move it',
    },
    ticketNote: { title: 'Ticket note', description: "Replaces the ticket's note. Leave it empty to clear it.", send: 'Ask to save it' },
    pieceNote: { title: 'Garment note', description: "Replaces one piece's note.", send: 'Ask to save it' },
    ticketReady: {
        title: 'Mark ready',
        description: "Puts the ticket on the rail; every piece still in goes to Ready. The ready message follows the shop's own rules.",
        send: 'Ask to mark it ready',
    },
    pieceStage: { title: 'Move pieces to a stage', description: 'Tick none to move every piece still in the shop.', send: 'Ask to move them' },
    ticketRackSlot: { title: 'Rail slot', description: 'Moves the ticket to another slot on the rail.', send: 'Ask to move it' },
    ticketResendReady: {
        title: 'Resend the ready message',
        description: 'Queues the "ready to collect" message again, by text or e-mail as the shop sends it.',
        send: 'Ask to resend it',
    },
    ticketDispute: {
        title: 'Dispute',
        description: 'While a ticket is disputed no uncollected-goods letters, sale or reminders go. Clear it when settled.',
        send: 'Ask to save it',
    },
};

type Form = {
    action: TicketAction;
    rowVersion: number;
    readyAt: string;
    reason: string;
    notify: boolean;
    note: string;
    pieceId: string;
    rackSlot: string;
    overrideReason: string;
    stage: string;
    pieceIds: string[];
    isDisputed: boolean;
};

/** "2026-12-05T16:00" in UK time, for a datetime-local input. */
export function ukLocal(iso: string | null): string {
    if (!iso) {
        return '';
    }
    const parts = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Europe/London',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(new Date(iso));
    const get = (type: string) => parts.find((p) => p.type === type)?.value ?? '';

    return `${get('year')}-${get('month')}-${get('day')}T${get('hour')}:${get('minute')}`;
}

/**
 * Asks the ticket's shop till to do one thing (D5b). The till does it with its own rules, usually within a minute of
 * its next sync, and answers on the request.
 */
export function TicketRequestDialog({
    action,
    onClose,
    ticket,
    pieces,
}: {
    action: TicketAction | null;
    onClose: () => void;
    ticket: TicketDetailProps['ticket'];
    pieces: TicketDetailProps['pieces'];
}) {
    const inShop = pieces.filter((p) => p.stage !== 'collected' && !p.collectedAt && !p.disposedAt);
    const form = useForm<Form>({
        action: 'ticketNote',
        rowVersion: ticket.rowVersion,
        readyAt: '',
        reason: '',
        notify: true,
        note: '',
        pieceId: '',
        rackSlot: '',
        overrideReason: '',
        stage: '',
        pieceIds: [],
        isDisputed: true,
    });

    useEffect(() => {
        if (action) {
            form.setData({
                action,
                rowVersion: ticket.rowVersion,
                readyAt: ukLocal(ticket.readyAt),
                reason: '',
                notify: true,
                note: action === 'ticketNote' ? (ticket.notes ?? '') : action === 'ticketDispute' ? (ticket.disputeNote ?? '') : '',
                pieceId: '',
                rackSlot: ticket.rackSlot ?? '',
                overrideReason: '',
                stage: '',
                pieceIds: [],
                isDisputed: action === 'ticketDispute' ? !ticket.disputed : true,
            });
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [action]);

    if (!action) {
        return null;
    }

    const copy = COPY[action];
    const choosePiece = (id: string) => {
        const piece = pieces.find((p) => p.id === id);
        form.setData((data) => ({ ...data, pieceId: id, note: piece?.note ?? '', rowVersion: piece?.rowVersion ?? ticket.rowVersion }));
    };
    const togglePiece = (id: string, on: boolean) =>
        form.setData('pieceIds', on ? [...form.data.pieceIds, id] : form.data.pieceIds.filter((p) => p !== id));
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('app.drycleaning.ticket.requests.store', ticket.id), { preserveScroll: true, onSuccess: onClose });
    };
    const pieceLabel = (p: TicketDetailProps['pieces'][number]) => `Piece ${p.pieceNo}: ${p.description}`;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>
                            {copy.title} · Ticket #{ticket.ticketNo}
                        </DialogTitle>
                        <DialogDescription>{copy.description}</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4">
                        {form.errors.action && <p className="text-danger-foreground text-[13px] leading-5">{form.errors.action}</p>}

                        {action === 'ticketCollectionDate' && (
                            <>
                                <FormField id="req-ready-at" label="New collection date and time (UK)" error={form.errors.readyAt}>
                                    <Input
                                        id="req-ready-at"
                                        type="datetime-local"
                                        value={form.data.readyAt}
                                        onChange={(e) => form.setData('readyAt', e.target.value)}
                                        autoFocus
                                    />
                                </FormField>
                                <FormField id="req-reason" label="Reason" optional help="Kept in the till's audit log." error={form.errors.reason}>
                                    <Input
                                        id="req-reason"
                                        value={form.data.reason}
                                        maxLength={500}
                                        onChange={(e) => form.setData('reason', e.target.value)}
                                    />
                                </FormField>
                            </>
                        )}

                        {action === 'pieceNote' && (
                            <FormField id="req-piece" label="Piece" error={form.errors.pieceId}>
                                <Select value={form.data.pieceId} onValueChange={choosePiece}>
                                    <SelectTrigger id="req-piece">
                                        <SelectValue placeholder="Pick a piece" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {pieces.map((p) => (
                                            <SelectItem key={p.id} value={p.id}>
                                                {pieceLabel(p)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                        )}

                        {(action === 'ticketNote' || action === 'pieceNote') && (
                            <FormField id="req-note" label="Note" error={form.errors.note}>
                                <Textarea
                                    id="req-note"
                                    value={form.data.note}
                                    maxLength={action === 'ticketNote' ? 1000 : 500}
                                    rows={4}
                                    onChange={(e) => form.setData('note', e.target.value)}
                                    autoFocus={action === 'ticketNote'}
                                />
                            </FormField>
                        )}

                        {(action === 'ticketReady' || action === 'ticketRackSlot') && (
                            <FormField id="req-slot" label="Rail slot" optional={action === 'ticketReady'} error={form.errors.rackSlot}>
                                <Input
                                    id="req-slot"
                                    value={form.data.rackSlot}
                                    maxLength={20}
                                    placeholder="e.g. B12"
                                    onChange={(e) => form.setData('rackSlot', e.target.value)}
                                    autoFocus
                                />
                            </FormField>
                        )}

                        {action === 'ticketReady' && (
                            <FormField
                                id="req-override"
                                label="Reason to mark it ready with pieces not in"
                                optional
                                help="Only when not every piece is back; without it the till refuses."
                                error={form.errors.overrideReason}
                            >
                                <Input
                                    id="req-override"
                                    value={form.data.overrideReason}
                                    maxLength={500}
                                    onChange={(e) => form.setData('overrideReason', e.target.value)}
                                />
                            </FormField>
                        )}

                        {action === 'pieceStage' && (
                            <>
                                <FormField id="req-stage" label="Move to" error={form.errors.stage}>
                                    <Select value={form.data.stage} onValueChange={(value) => form.setData('stage', value)}>
                                        <SelectTrigger id="req-stage">
                                            <SelectValue placeholder="Pick a stage" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {STAGES.map((s) => (
                                                <SelectItem key={s} value={s}>
                                                    {STAGE[s]}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                <fieldset className="grid gap-2">
                                    <legend className="mb-1 text-sm font-medium">Pieces</legend>
                                    {inShop.map((p) => (
                                        <Label key={p.id} className="flex items-center gap-2 font-normal">
                                            <Checkbox
                                                checked={form.data.pieceIds.includes(p.id)}
                                                onCheckedChange={(v) => togglePiece(p.id, v === true)}
                                            />
                                            {pieceLabel(p)}
                                            <span className="text-muted-foreground text-xs">{STAGE[p.stage ?? ''] ?? ''}</span>
                                        </Label>
                                    ))}
                                    {form.errors.pieceIds && <p className="text-danger-foreground text-[13px]">{form.errors.pieceIds}</p>}
                                </fieldset>
                            </>
                        )}

                        {action === 'ticketDispute' && (
                            <>
                                <Label className="flex items-center gap-2 font-normal">
                                    <Checkbox checked={form.data.isDisputed} onCheckedChange={(v) => form.setData('isDisputed', v === true)} />
                                    The customer disputes this ticket
                                </Label>
                                <FormField id="req-dispute-note" label="What is disputed" optional={!form.data.isDisputed} error={form.errors.note}>
                                    <Textarea
                                        id="req-dispute-note"
                                        value={form.data.note}
                                        maxLength={500}
                                        rows={3}
                                        onChange={(e) => form.setData('note', e.target.value)}
                                    />
                                </FormField>
                            </>
                        )}

                        {(action === 'ticketCollectionDate' || action === 'ticketReady') && (
                            <Label className="flex items-center gap-2 font-normal">
                                <Checkbox checked={form.data.notify} onCheckedChange={(v) => form.setData('notify', v === true)} />
                                Tell the customer
                            </Label>
                        )}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>
                            Close
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            {copy.send}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
