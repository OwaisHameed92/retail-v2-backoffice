import { PRICED_BY, SERVICE } from '@/components/app/drycleaning/format';
import { type PriceListItem, type PriceListProps } from '@/components/app/drycleaning/types';
import { FormField } from '@/components/shared/form-section';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';

type ItemForm = {
    name: string;
    service: string;
    piecesPerItem: string;
    price: string;
    expressPrice: string;
    turnaroundDays: string;
    expressTurnaroundDays: string;
    pricedBy: string;
    needsHeatSeal: boolean;
    needsPhoto: boolean;
    vatRateId: string;
};

const blank: ItemForm = {
    name: '',
    service: 'dryClean',
    piecesPerItem: '1',
    price: '',
    expressPrice: '',
    turnaroundDays: '2',
    expressTurnaroundDays: '',
    pricedBy: 'piece',
    needsHeatSeal: false,
    needsPhoto: false,
    vatRateId: '',
};

const fromItem = (item: PriceListItem): ItemForm => ({
    name: item.name,
    service: item.service ?? 'other',
    piecesPerItem: String(item.piecesPerItem),
    price: item.price,
    expressPrice: item.expressPrice ?? '',
    turnaroundDays: String(item.turnaroundDays),
    expressTurnaroundDays: item.expressTurnaroundDays !== null ? String(item.expressTurnaroundDays) : '',
    pricedBy: item.pricedBy ?? 'piece',
    needsHeatSeal: item.needsHeatSeal,
    needsPhoto: item.needsPhoto,
    vatRateId: item.vatRateId ?? '',
});

/** Add or change a price-list item (PORTAL-ADMIN §3.1). Every dry cleaner's till gets it at its next sync. */
export function ItemDialog({
    open,
    onOpenChange,
    item,
    vatRates,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    item: PriceListItem | null;
    vatRates: PriceListProps['vatRates'];
}) {
    const form = useForm<ItemForm>(blank);
    const per = form.data.pricedBy === 'kg' ? ' per kg' : form.data.pricedBy === 'measure' ? ' per unit measured' : '';

    useEffect(() => {
        if (open) {
            form.setData(item ? fromItem(item) : blank);
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, item]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            expressPrice: data.expressPrice.trim() === '' ? null : data.expressPrice,
            expressTurnaroundDays: data.expressTurnaroundDays.trim() === '' ? null : data.expressTurnaroundDays,
            vatRateId: data.vatRateId === '' ? null : data.vatRateId,
        }));
        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (item) {
            form.put(route('app.drycleaning.items.update', item.productId), options);
        } else {
            form.post(route('app.drycleaning.items.store'), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-xl">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{item ? `Edit ${item.name}` : 'Add an item'}</DialogTitle>
                        <DialogDescription>Your dry cleaner tills get it at their next sync and use it on new tickets.</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="item-name" label="Name" error={form.errors.name} className="sm:col-span-2">
                            <Input
                                id="item-name"
                                value={form.data.name}
                                maxLength={120}
                                onChange={(e) => form.setData('name', e.target.value)}
                                autoFocus
                            />
                        </FormField>
                        <FormField id="item-service" label="Service" error={form.errors.service}>
                            <Select value={form.data.service} onValueChange={(value) => form.setData('service', value)}>
                                <SelectTrigger id="item-service">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(SERVICE).map(([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField
                            id="item-pieces"
                            label="Pieces (tags per item)"
                            error={form.errors.piecesPerItem}
                            help="A suit is 2, a 3-piece suit 3."
                        >
                            <Input
                                id="item-pieces"
                                type="number"
                                min={1}
                                max={20}
                                value={form.data.piecesPerItem}
                                onChange={(e) => form.setData('piecesPerItem', e.target.value)}
                            />
                        </FormField>
                        <FormField id="item-priced-by" label="Priced" error={form.errors.pricedBy}>
                            <Select value={form.data.pricedBy} onValueChange={(value) => form.setData('pricedBy', value)}>
                                <SelectTrigger id="item-priced-by">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(PRICED_BY).map(([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField id="item-price" label={`Price inc VAT${per}`} error={form.errors.price} help="£0.00 shows as not priced yet.">
                            <Input
                                id="item-price"
                                inputMode="decimal"
                                placeholder="0.00"
                                value={form.data.price}
                                onChange={(e) => form.setData('price', e.target.value)}
                            />
                        </FormField>
                        <FormField
                            id="item-express-price"
                            label={`Express price${per}`}
                            optional
                            error={form.errors.expressPrice}
                            help="Blank: the express upcharge applies."
                        >
                            <Input
                                id="item-express-price"
                                inputMode="decimal"
                                placeholder="0.00"
                                value={form.data.expressPrice}
                                onChange={(e) => form.setData('expressPrice', e.target.value)}
                            />
                        </FormField>
                        <FormField id="item-ready" label="Ready in (working days)" error={form.errors.turnaroundDays} help="0 = same day.">
                            <Input
                                id="item-ready"
                                type="number"
                                min={0}
                                max={60}
                                value={form.data.turnaroundDays}
                                onChange={(e) => form.setData('turnaroundDays', e.target.value)}
                            />
                        </FormField>
                        <FormField
                            id="item-express-ready"
                            label="Express ready in"
                            optional
                            error={form.errors.expressTurnaroundDays}
                            help="Blank: the shop's express default."
                        >
                            <Input
                                id="item-express-ready"
                                type="number"
                                min={0}
                                max={30}
                                value={form.data.expressTurnaroundDays}
                                onChange={(e) => form.setData('expressTurnaroundDays', e.target.value)}
                            />
                        </FormField>
                        <FormField
                            id="item-vat"
                            label="VAT rate"
                            optional
                            error={form.errors.vatRateId}
                            help="Blank: the department's rate."
                            className="sm:col-span-2"
                        >
                            <Select
                                value={form.data.vatRateId || 'default'}
                                onValueChange={(value) => form.setData('vatRateId', value === 'default' ? '' : value)}
                            >
                                <SelectTrigger id="item-vat">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="default">The department&apos;s rate</SelectItem>
                                    {vatRates.map((r) => (
                                        <SelectItem key={r.value} value={r.value}>
                                            {r.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                        <div className="flex flex-wrap gap-x-6 gap-y-3 sm:col-span-2">
                            <Label className="flex items-center gap-2 font-normal">
                                <Checkbox checked={form.data.needsHeatSeal} onCheckedChange={(v) => form.setData('needsHeatSeal', v === true)} />
                                Ask for a heat-seal tag
                            </Label>
                            <Label className="flex items-center gap-2 font-normal">
                                <Checkbox checked={form.data.needsPhoto} onCheckedChange={(v) => form.setData('needsPhoto', v === true)} />
                                Ask for a photo at drop-off
                            </Label>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="animate-spin" />}
                            {item ? 'Save item' : 'Add item'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
