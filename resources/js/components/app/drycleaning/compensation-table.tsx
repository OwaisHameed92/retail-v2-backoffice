import { type ClaimsProps } from '@/components/app/drycleaning/types';
import { EmptyState } from '@/components/shared/empty-state';
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { number } from '@/components/shared/trading/format';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { useForm } from '@inertiajs/react';
import { LoaderCircle, Plus, Trash2 } from 'lucide-react';
import { useEffect } from 'react';

type Band = { id: string | null; from: string; to: string; percent: string; note: string };

const toForm = (bands: ClaimsProps['bands']): Band[] =>
    bands.map((b) => ({ id: b.id, from: String(b.from), to: String(b.to), percent: b.percent, note: b.note ?? '' }));

/**
 * The compensation table (PORTAL-ADMIN §3.8): item age bands and the share of the declared value paid. Editable as a
 * whole when the user may change the dry cleaning lists; saving confirms example rows. Two rows never cover the same age.
 */
export function CompensationTable({ bands, canEdit }: { bands: ClaimsProps['bands']; canEdit: boolean }) {
    const form = useForm<{ bands: Band[] }>({ bands: toForm(bands) });
    const errors = form.errors as Record<string, string | undefined>;

    useEffect(() => {
        form.setData({ bands: toForm(bands) });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [bands]);

    const set = (i: number, patch: Partial<Band>) =>
        form.setData(
            'bands',
            form.data.bands.map((b, n) => (n === i ? { ...b, ...patch } : b)),
        );
    const add = () => {
        const last = form.data.bands[form.data.bands.length - 1];
        const from = last ? last.to : '0';
        form.setData('bands', [...form.data.bands, { id: null, from, to: String(Number(from) + 12), percent: '', note: '' }]);
    };
    const save = () => form.put(route('app.drycleaning.compensation.update'), { preserveScroll: true });
    const examples = bands.some((b) => b.isExample);

    if (!canEdit) {
        return (
            <SectionCard title="Compensation table" description="What share of the declared value is paid for an item of each age." flush>
                {bands.length === 0 ? (
                    <EmptyState
                        size="sm"
                        title="No compensation table yet"
                        body="The till ships it empty; the shop fills it in before its first claim."
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Item age</TableHead>
                                <TableHead className="text-right">Paid</TableHead>
                                <TableHead>Note</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {bands.map((b) => (
                                <TableRow key={b.id}>
                                    <TableCell className="tabular-nums">
                                        {number(b.from)}–{number(b.to)} months{' '}
                                        {b.isExample && <StatusPill tone="warning">Example, not confirmed</StatusPill>}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">{b.percent}%</TableCell>
                                    <TableCell className="text-muted-foreground">{b.note ?? '—'}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </SectionCard>
        );
    }

    return (
        <SectionCard
            title="Compensation table"
            description={
                examples
                    ? 'These are the till’s example values: check them and save to confirm.'
                    : 'What share of the declared value is paid for an item of each age. Ages may touch but never overlap.'
            }
            actions={
                <Button variant="outline" onClick={add}>
                    <Plus />
                    Add a row
                </Button>
            }
        >
            <div className="grid gap-3">
                {form.data.bands.length === 0 && <p className="text-muted-foreground text-sm">No rows yet. Add the first age band.</p>}
                {form.data.bands.length > 0 && (
                    <div className="text-muted-foreground hidden grid-cols-[6rem_6rem_6rem_1fr_auto] gap-2 text-xs font-medium sm:grid" aria-hidden>
                        <span>From (months)</span>
                        <span>To (months)</span>
                        <span>Paid (%)</span>
                        <span>Note</span>
                        <span className="w-9" />
                    </div>
                )}
                {form.data.bands.map((b, i) => (
                    <div
                        key={b.id ?? `new-${i}`}
                        className="grid grid-cols-[1fr_1fr_1fr_auto] items-start gap-2 sm:grid-cols-[6rem_6rem_6rem_1fr_auto]"
                    >
                        <Input
                            aria-label="Age from (months)"
                            type="number"
                            min={0}
                            max={600}
                            value={b.from}
                            onChange={(e) => set(i, { from: e.target.value })}
                        />
                        <Input
                            aria-label="Age to (months)"
                            type="number"
                            min={1}
                            max={600}
                            value={b.to}
                            onChange={(e) => set(i, { to: e.target.value })}
                        />
                        <Input
                            aria-label="Percent paid"
                            inputMode="decimal"
                            placeholder="%"
                            value={b.percent}
                            onChange={(e) => set(i, { percent: e.target.value })}
                        />
                        <Input
                            aria-label="Note"
                            className="col-span-3 sm:col-span-1"
                            placeholder="Note"
                            maxLength={200}
                            value={b.note}
                            onChange={(e) => set(i, { note: e.target.value })}
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="size-9"
                            aria-label="Remove this row"
                            onClick={() =>
                                form.setData(
                                    'bands',
                                    form.data.bands.filter((_, n) => n !== i),
                                )
                            }
                        >
                            <Trash2 />
                        </Button>
                        {(errors[`bands.${i}.from`] || errors[`bands.${i}.to`] || errors[`bands.${i}.percent`]) && (
                            <p className="text-danger-foreground col-span-full text-xs">
                                {errors[`bands.${i}.from`] ?? errors[`bands.${i}.to`] ?? errors[`bands.${i}.percent`]}
                            </p>
                        )}
                    </div>
                ))}
                <p className="text-muted-foreground text-xs">From and to are the item&apos;s age in months; the percent is of the declared value.</p>
                {errors.bands && <p className="text-danger-foreground text-[13px]">{errors.bands}</p>}
                <div className="flex justify-end">
                    <Button onClick={save} disabled={form.processing || (!form.isDirty && !examples)}>
                        {form.processing && <LoaderCircle className="animate-spin" />}
                        {examples ? 'Confirm and save' : 'Save table'}
                    </Button>
                </div>
            </div>
        </SectionCard>
    );
}
