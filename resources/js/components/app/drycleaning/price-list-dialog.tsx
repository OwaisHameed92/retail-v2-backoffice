import { type AccountPriceListRow, type AccountsProps } from '@/components/app/drycleaning/types';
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
import { LoaderCircle, Plus, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';

type PriceRow = { productId: string; price: string; expressPrice: string };
type ListForm = { name: string; notes: string; isActive: boolean; prices: PriceRow[] };

/**
 * An account price list and its prices (PORTAL-ADMIN §3.6): one price per price-list item, with an optional express
 * price. A price taken off the list is removed on the tills too.
 */
export function PriceListDialog({
    open,
    onOpenChange,
    list,
    items,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    list: AccountPriceListRow | null;
    items: AccountsProps['items'];
}) {
    const form = useForm<ListForm>({ name: '', notes: '', isActive: true, prices: [] });
    const [adding, setAdding] = useState('');
    const names = Object.fromEntries(items.map((i) => [i.productId, i]));
    const free = items.filter((i) => i.isActive && !form.data.prices.some((p) => p.productId === i.productId));
    const errors = form.errors as Record<string, string | undefined>;

    useEffect(() => {
        if (open) {
            setAdding('');
            form.setData({
                name: list?.name ?? '',
                notes: list?.notes ?? '',
                isActive: list?.isActive ?? true,
                prices: (list?.prices ?? []).map((p) => ({ productId: p.productId, price: p.price, expressPrice: p.expressPrice ?? '' })),
            });
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, list]);

    const setRow = (i: number, patch: Partial<PriceRow>) =>
        form.setData(
            'prices',
            form.data.prices.map((row, n) => (n === i ? { ...row, ...patch } : row)),
        );
    const add = () => {
        if (!adding) {
            return;
        }
        form.setData('prices', [...form.data.prices, { productId: adding, price: names[adding]?.price ?? '0.00', expressPrice: '' }]);
        setAdding('');
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            prices: data.prices.map((p) => ({ ...p, expressPrice: p.expressPrice.trim() === '' ? null : p.expressPrice })),
        }));
        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (list) {
            form.put(route('app.drycleaning.account-price-lists.update', list.id), options);
        } else {
            form.post(route('app.drycleaning.account-price-lists.store'), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{list ? `Price list · ${list.name}` : 'New account price list'}</DialogTitle>
                        <DialogDescription>Prices for the accounts on this list. Items not on it are charged at shop prices.</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="list-name" label="Name" error={form.errors.name}>
                            <Input
                                id="list-name"
                                maxLength={80}
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                autoFocus
                            />
                        </FormField>
                        <Label className="flex items-center gap-2 self-end pb-2 font-normal">
                            <Checkbox checked={form.data.isActive} onCheckedChange={(v) => form.setData('isActive', v === true)} />
                            In use
                        </Label>
                        <FormField id="list-notes" label="Notes" optional error={form.errors.notes} className="sm:col-span-2">
                            <Textarea
                                id="list-notes"
                                rows={2}
                                maxLength={500}
                                value={form.data.notes}
                                onChange={(e) => form.setData('notes', e.target.value)}
                            />
                        </FormField>
                    </div>

                    <div className="grid gap-2">
                        <p className="text-sm font-medium">Prices</p>
                        {form.data.prices.length === 0 && <p className="text-muted-foreground text-sm">No prices yet: add items below.</p>}
                        {form.data.prices.map((row, i) => (
                            <div
                                key={row.productId}
                                className="grid grid-cols-[1fr_auto] items-start gap-2 rounded-lg border p-2 sm:grid-cols-[1fr_7rem_7rem_auto]"
                            >
                                <div className="grid leading-5">
                                    <span className="text-sm font-medium">{names[row.productId]?.name ?? 'Item no longer on the price list'}</span>
                                    {names[row.productId] && (
                                        <span className="text-muted-foreground text-xs">Shop price {money(names[row.productId].price)}</span>
                                    )}
                                    {errors[`prices.${i}.productId`] && (
                                        <span className="text-danger-foreground text-xs">{errors[`prices.${i}.productId`]}</span>
                                    )}
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="size-8 sm:order-last"
                                    aria-label="Take off the list"
                                    onClick={() =>
                                        form.setData(
                                            'prices',
                                            form.data.prices.filter((_, n) => n !== i),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                                <Input
                                    aria-label="Price"
                                    inputMode="decimal"
                                    value={row.price}
                                    onChange={(e) => setRow(i, { price: e.target.value })}
                                />
                                <Input
                                    aria-label="Express price"
                                    inputMode="decimal"
                                    placeholder="Express"
                                    value={row.expressPrice}
                                    onChange={(e) => setRow(i, { expressPrice: e.target.value })}
                                />
                                {(errors[`prices.${i}.price`] || errors[`prices.${i}.expressPrice`]) && (
                                    <span className="text-danger-foreground col-span-full text-xs">
                                        {errors[`prices.${i}.price`] ?? errors[`prices.${i}.expressPrice`]}
                                    </span>
                                )}
                            </div>
                        ))}
                        <div className="flex gap-2">
                            <Select value={adding} onValueChange={setAdding}>
                                <SelectTrigger className="h-9" aria-label="Item to add">
                                    <SelectValue placeholder={free.length === 0 ? 'Every item is on the list' : 'Choose an item'} />
                                </SelectTrigger>
                                <SelectContent>
                                    {free.map((i) => (
                                        <SelectItem key={i.productId} value={i.productId}>
                                            {i.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Button type="button" variant="outline" disabled={!adding} onClick={add}>
                                <Plus />
                                Add
                            </Button>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="animate-spin" />}
                            {list ? 'Save price list' : 'Add price list'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
