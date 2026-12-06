import { STAGE, word } from '@/components/app/drycleaning/format';
import { ukLocal } from '@/components/app/drycleaning/ticket-request-dialog';
import { type AlterationsProps, type ProductionProps, type ShopOption } from '@/components/app/drycleaning/types';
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

type Plant = ProductionProps['plants'][number];
type SendOut = ProductionProps['sendOuts'][number];
type SendablePiece = ProductionProps['sendable'][number];
type Tailor = AlterationsProps['tailors'][number];
type Alteration = AlterationsProps['alterations']['data'][number];

/** `alterationStatus` steps the portal offers (drycleaner/requests/f-alterations-send-out.md). */
export type AlterationStep = 'backFromTailor' | 'fitted' | 'reAlter' | 'noShow';

/** What the user asked to do; null = the dialog is closed. */
export type ShopAsk =
    | { action: 'plantSave'; plant?: Plant }
    | { action: 'plantArchive'; plant: Plant }
    | { action: 'tailorSave'; tailor?: Tailor }
    | { action: 'tailorArchive'; tailor: Tailor }
    | { action: 'sendOutCreate' }
    | { action: 'sendOutReceive'; sendOut: SendOut }
    | { action: 'alterationTailor'; alteration: Alteration }
    | { action: 'alterationStatus'; alteration: Alteration; step: AlterationStep }
    | { action: 'alterationFitting'; alteration: Alteration; record: boolean };

const STEP: Record<AlterationStep, { title: string; description: string }> = {
    backFromTailor: {
        title: 'Back from the tailor',
        description: 'Ready for fitting when a fitting is booked, otherwise done. The piece goes to Ready when its work is finished.',
    },
    fitted: { title: 'Fitted', description: 'The customer tried it on and it fits.' },
    reAlter: { title: 'Re-alter', description: 'Free and logged. A ticket on the rail comes off it again until the work is done.' },
    noShow: { title: 'Did not come for the fitting', description: 'Leave the next fitting empty to keep the one booked.' },
};

const OUTCOME: Record<string, string> = { fitted: 'Fits', reAlter: 'Needs re-altering', noShow: 'Did not come' };

type Form = {
    action: ShopAsk['action'];
    shop: string;
    plantId: string;
    tailorId: string;
    alterationId: string;
    sendOutId: string;
    name: string;
    address: string;
    phone: string;
    isExternal: boolean;
    archived: boolean;
    step: string;
    note: string;
    nextFittingAt: string;
    fittingAt: string;
    outcome: string;
    printJobSheet: boolean;
    pieceIds: string[];
    close: boolean;
    rowVersion: number;
};

const BLANK: Form = {
    action: 'plantSave',
    shop: '',
    plantId: '',
    tailorId: '',
    alterationId: '',
    sendOutId: '',
    name: '',
    address: '',
    phone: '',
    isExternal: false,
    archived: true,
    step: '',
    note: '',
    nextFittingAt: '',
    fittingAt: '',
    outcome: '',
    printJobSheet: false,
    pieceIds: [],
    close: false,
    rowVersion: 0,
};

function start(ask: ShopAsk, shop: string): Form {
    switch (ask.action) {
        case 'plantSave':
            return {
                ...BLANK,
                action: ask.action,
                shop,
                plantId: ask.plant?.id ?? '',
                name: ask.plant?.name ?? '',
                address: ask.plant?.address ?? '',
                phone: ask.plant?.phone ?? '',
                rowVersion: ask.plant?.rowVersion ?? 0,
            };
        case 'plantArchive':
            return { ...BLANK, action: ask.action, plantId: ask.plant.id, archived: ask.plant.isActive, rowVersion: ask.plant.rowVersion };
        case 'tailorSave':
            return {
                ...BLANK,
                action: ask.action,
                shop,
                tailorId: ask.tailor?.id ?? '',
                name: ask.tailor?.name ?? '',
                phone: ask.tailor?.phone ?? '',
                isExternal: ask.tailor?.isExternal ?? false,
                rowVersion: ask.tailor?.rowVersion ?? 0,
            };
        case 'tailorArchive':
            return { ...BLANK, action: ask.action, tailorId: ask.tailor.id, archived: ask.tailor.isActive, rowVersion: ask.tailor.rowVersion };
        case 'sendOutCreate':
            return { ...BLANK, action: ask.action, shop };
        case 'sendOutReceive':
            return { ...BLANK, action: ask.action, sendOutId: ask.sendOut.id, rowVersion: ask.sendOut.rowVersion };
        case 'alterationTailor':
            return { ...BLANK, action: ask.action, alterationId: ask.alteration.id, tailorId: '', rowVersion: ask.alteration.rowVersion };
        case 'alterationStatus':
            return { ...BLANK, action: ask.action, alterationId: ask.alteration.id, step: ask.step, rowVersion: ask.alteration.rowVersion };
        case 'alterationFitting':
            return {
                ...BLANK,
                action: ask.action,
                alterationId: ask.alteration.id,
                fittingAt: ask.record ? '' : ukLocal(ask.alteration.fittingAt),
                outcome: ask.record ? 'fitted' : '',
                rowVersion: ask.alteration.rowVersion,
            };
    }
}

function copy(ask: ShopAsk): { title: string; description: string; send: string } {
    switch (ask.action) {
        case 'plantSave':
            return ask.plant
                ? { title: `Change ${ask.plant.name}`, description: 'The plant keeps its send-outs.', send: 'Ask to save it' }
                : { title: 'Add a plant', description: 'A cleaning plant the shop sends work to.', send: 'Ask to add it' };
        case 'plantArchive':
            return ask.plant.isActive
                ? {
                      title: `Archive ${ask.plant.name}`,
                      description: 'It can no longer be picked for a send-out; its send-outs stay.',
                      send: 'Ask to archive it',
                  }
                : { title: `Bring back ${ask.plant.name}`, description: 'It can be picked for send-outs again.', send: 'Ask to bring it back' };
        case 'tailorSave':
            return ask.tailor
                ? { title: `Change ${ask.tailor.name}`, description: 'The tailor keeps their alterations.', send: 'Ask to save it' }
                : { title: 'Add a tailor', description: 'In the shop or outside.', send: 'Ask to add it' };
        case 'tailorArchive':
            return ask.tailor.isActive
                ? {
                      title: `Archive ${ask.tailor.name}`,
                      description: 'Work can no longer be handed to them; their alterations stay.',
                      send: 'Ask to archive it',
                  }
                : { title: `Bring back ${ask.tailor.name}`, description: 'Work can be handed to them again.', send: 'Ask to bring it back' };
        case 'sendOutCreate':
            return {
                title: 'Send to the plant',
                description: 'A new send-out for the pieces ticked; with the plant stages on, each moves to At plant.',
                send: 'Ask to send them',
            };
        case 'sendOutReceive':
            return {
                title: `Back from the plant · ${ask.sendOut.number}`,
                description: 'Tick what came back. The send-out closes itself when every piece is back.',
                send: 'Ask to receive them',
            };
        case 'alterationTailor':
            return { title: 'Hand to a tailor', description: 'The alteration goes to With the tailor.', send: 'Ask to hand it over' };
        case 'alterationStatus':
            return { ...STEP[ask.step], send: 'Ask the shop' };
        case 'alterationFitting':
            return ask.record
                ? {
                      title: 'Record the fitting',
                      description: 'How the fitting went, kept with a fitting row. Book the next one if needed.',
                      send: 'Ask to record it',
                  }
                : {
                      title: 'Book or move the fitting',
                      description: "Leave it empty to take the fitting off. The ticket's promised time follows a later fitting.",
                      send: 'Ask to book it',
                  };
    }
}

function pieceLabel(p: SendablePiece): string {
    return `#${p.ticketNo ?? '—'} · piece ${p.pieceNo}: ${p.description}`;
}

/**
 * Asks a shop's till to change a plant or tailor, send pieces to the plant or take them back, or move an alteration on
 * (D5c, request groups b and f). The till does it with its own rules at its next sync and answers under Requests.
 */
export function ShopRequestDialog({
    ask,
    onClose,
    shops,
    shop,
    plants = [],
    tailors = [],
    sendable = [],
}: {
    ask: ShopAsk | null;
    onClose: () => void;
    shops: ShopOption[];
    shop: string | null;
    plants?: Plant[];
    tailors?: Tailor[];
    sendable?: SendablePiece[];
}) {
    const defaultShop = shop ?? (shops.length === 1 ? shops[0].value : '');
    const form = useForm<Form>(BLANK);

    useEffect(() => {
        if (ask) {
            form.setData(start(ask, defaultShop));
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
    const toggle = (id: string, on: boolean) => set('pieceIds', on ? [...d.pieceIds, id] : d.pieceIds.filter((p) => p !== id));
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('app.drycleaning.requests.store'), { preserveScroll: true, onSuccess: onClose });
    };

    const adding = (ask.action === 'plantSave' && !ask.plant) || (ask.action === 'tailorSave' && !ask.tailor);
    // The page's shop filter (else the only shop) fixes the shop; the piece list holds only the filtered shop's pieces.
    const pickShop = (adding || ask.action === 'sendOutCreate') && shops.length > 1 && !shop;
    const shopPieces = sendable.filter((p) => p.shopId === d.shop);
    const shopPlants = plants.filter((p) => p.shopId === d.shop && p.isActive);
    const alteration = 'alteration' in ask ? ask.alteration : null;
    const shopTailors = alteration ? tailors.filter((t) => t.shopId === alteration.shopId && t.isActive && t.id !== alteration.tailorId) : [];
    const out = ask.action === 'sendOutReceive' ? ask.sendOut.out : [];
    // Errors on a member the dialog has no field for (the row itself, a shop fixed by the filter, the step).
    const rowError =
        form.errors.sendOutId ??
        form.errors.alterationId ??
        form.errors.step ??
        (pickShop ? undefined : form.errors.shop) ??
        (ask.action === 'sendOutCreate' ? undefined : form.errors.plantId) ??
        (ask.action === 'alterationTailor' ? undefined : form.errors.tailorId);
    const noteNeeded = (ask.action === 'alterationStatus' && d.step === 'reAlter') || (ask.action === 'alterationFitting' && d.outcome === 'reAlter');
    const checklist = (pieces: SendablePiece[], empty: string) => (
        <fieldset className="grid gap-2">
            <legend className="mb-1 flex w-full items-center justify-between text-sm font-medium">
                <span>Pieces</span>
                {pieces.length > 1 && (
                    <button
                        type="button"
                        className="text-primary text-xs font-normal hover:underline"
                        onClick={() => set('pieceIds', d.pieceIds.length === pieces.length ? [] : pieces.map((p) => p.id))}
                    >
                        {d.pieceIds.length === pieces.length ? 'Untick all' : 'Tick all'}
                    </button>
                )}
            </legend>
            {pieces.length === 0 ? (
                <p className="text-muted-foreground text-sm">{empty}</p>
            ) : (
                <div className="grid max-h-64 gap-2 overflow-y-auto pr-1">
                    {pieces.map((p) => (
                        <Label key={p.id} className="flex items-center gap-2 font-normal">
                            <Checkbox checked={d.pieceIds.includes(p.id)} onCheckedChange={(v) => toggle(p.id, v === true)} />
                            <span className="min-w-0 truncate">{pieceLabel(p)}</span>
                            <span className="text-muted-foreground shrink-0 text-xs">{word(STAGE, p.stage)}</span>
                        </Label>
                    ))}
                </div>
            )}
            {form.errors.pieceIds && <p className="text-danger-foreground text-[13px]">{form.errors.pieceIds}</p>}
        </fieldset>
    );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>
                            {text.title}
                            {(adding || ask.action === 'sendOutCreate') && !pickShop && shops.length > 1 && (
                                <> · {shops.find((s) => s.value === d.shop)?.label}</>
                            )}
                        </DialogTitle>
                        <DialogDescription>{text.description}</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4">
                        {form.errors.action && <p className="text-danger-foreground text-[13px] leading-5">{form.errors.action}</p>}
                        {rowError && <p className="text-danger-foreground text-[13px] leading-5">{rowError}</p>}

                        {pickShop && (
                            <FormField id="req-shop" label="Shop" error={form.errors.shop}>
                                <Select
                                    value={d.shop}
                                    onValueChange={(value) => form.setData((data) => ({ ...data, shop: value, plantId: '', pieceIds: [] }))}
                                >
                                    <SelectTrigger id="req-shop">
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

                        {(ask.action === 'plantSave' || ask.action === 'tailorSave') && (
                            <>
                                <FormField id="req-name" label="Name" error={form.errors.name}>
                                    <Input id="req-name" value={d.name} maxLength={120} onChange={(e) => set('name', e.target.value)} autoFocus />
                                </FormField>
                                <FormField id="req-phone" label="Phone" optional error={form.errors.phone}>
                                    <Input id="req-phone" type="tel" value={d.phone} maxLength={40} onChange={(e) => set('phone', e.target.value)} />
                                </FormField>
                            </>
                        )}

                        {ask.action === 'plantSave' && (
                            <FormField id="req-address" label="Address" optional error={form.errors.address}>
                                <Textarea
                                    id="req-address"
                                    value={d.address}
                                    maxLength={500}
                                    rows={3}
                                    onChange={(e) => set('address', e.target.value)}
                                />
                            </FormField>
                        )}

                        {ask.action === 'tailorSave' && (
                            <Label className="flex items-center gap-2 font-normal">
                                <Checkbox checked={d.isExternal} onCheckedChange={(v) => set('isExternal', v === true)} />
                                Outside tailor (not in the shop)
                            </Label>
                        )}

                        {ask.action === 'sendOutCreate' && (
                            <>
                                <FormField id="req-plant" label="Plant" error={form.errors.plantId}>
                                    <Select value={d.plantId} onValueChange={(value) => set('plantId', value)} disabled={!d.shop}>
                                        <SelectTrigger id="req-plant">
                                            <SelectValue placeholder={shopPlants.length ? 'Pick a plant' : 'This shop has no plant in use'} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {shopPlants.map((p) => (
                                                <SelectItem key={p.id} value={p.id}>
                                                    {p.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                {d.shop && checklist(shopPieces, 'No piece of this shop is waiting in the shop.')}
                                <FormField id="req-note" label="Note" optional help="e.g. Van at 2" error={form.errors.note}>
                                    <Input id="req-note" value={d.note} maxLength={500} onChange={(e) => set('note', e.target.value)} />
                                </FormField>
                            </>
                        )}

                        {ask.action === 'sendOutReceive' && (
                            <>
                                {checklist(out, 'Every piece is back.')}
                                <Label className="flex items-start gap-2 font-normal">
                                    <Checkbox className="mt-0.5" checked={d.close} onCheckedChange={(v) => set('close', v === true)} />
                                    <span>
                                        Close the send-out
                                        <span className="text-muted-foreground block text-xs">
                                            Pieces still out stay on its missing list; a late one can still come back.
                                        </span>
                                    </span>
                                </Label>
                                {form.errors.close && <p className="text-danger-foreground text-[13px]">{form.errors.close}</p>}
                            </>
                        )}

                        {ask.action === 'alterationTailor' && (
                            <>
                                <FormField id="req-tailor" label="Tailor" error={form.errors.tailorId}>
                                    <Select value={d.tailorId} onValueChange={(value) => set('tailorId', value)}>
                                        <SelectTrigger id="req-tailor">
                                            <SelectValue placeholder={shopTailors.length ? 'Pick a tailor' : 'This shop has no other tailor'} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {shopTailors.map((t) => (
                                                <SelectItem key={t.id} value={t.id}>
                                                    {t.name}
                                                    {t.isExternal ? ' (outside)' : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                <Label className="flex items-center gap-2 font-normal">
                                    <Checkbox checked={d.printJobSheet} onCheckedChange={(v) => set('printJobSheet', v === true)} />
                                    Print the job sheet on the till
                                </Label>
                            </>
                        )}

                        {ask.action === 'alterationFitting' && ask.record && (
                            <FormField id="req-outcome" label="How it went" error={form.errors.outcome}>
                                <Select value={d.outcome} onValueChange={(value) => set('outcome', value)}>
                                    <SelectTrigger id="req-outcome">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {Object.entries(OUTCOME).map(([value, label]) => (
                                            <SelectItem key={value} value={value}>
                                                {label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                        )}

                        {ask.action === 'alterationFitting' && (
                            <FormField
                                id="req-fitting"
                                label={ask.record ? 'Next fitting (UK)' : 'Fitting (UK)'}
                                optional
                                error={form.errors.fittingAt}
                            >
                                <Input
                                    id="req-fitting"
                                    type="datetime-local"
                                    value={d.fittingAt}
                                    onChange={(e) => set('fittingAt', e.target.value)}
                                    autoFocus={!ask.record}
                                />
                            </FormField>
                        )}

                        {ask.action === 'alterationStatus' && ask.step === 'noShow' && (
                            <FormField id="req-next" label="Next fitting (UK)" optional error={form.errors.nextFittingAt}>
                                <Input
                                    id="req-next"
                                    type="datetime-local"
                                    value={d.nextFittingAt}
                                    onChange={(e) => set('nextFittingAt', e.target.value)}
                                />
                            </FormField>
                        )}

                        {alteration && (
                            <FormField
                                id="req-alt-note"
                                label={noteNeeded ? 'What to change' : 'Note'}
                                optional={!noteNeeded}
                                help={noteNeeded ? 'The tailor works from this note.' : undefined}
                                error={form.errors.note}
                            >
                                <Textarea id="req-alt-note" value={d.note} maxLength={500} rows={3} onChange={(e) => set('note', e.target.value)} />
                            </FormField>
                        )}
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose} disabled={form.processing}>
                            Close
                        </Button>
                        <Button
                            type="submit"
                            variant={(ask.action === 'plantArchive' || ask.action === 'tailorArchive') && d.archived ? 'destructive' : 'default'}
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
