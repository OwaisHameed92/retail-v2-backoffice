import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatNumber } from '@/lib/country';
import { router } from '@inertiajs/react';
import { LoaderCircle, Store } from 'lucide-react';
import { useState } from 'react';
import { ShopPicker } from './shop-picker';
import { type ProductIndexProps } from './types';

/**
 * Products per shop (owner 2026-12-18), on the products list of a business with more than one shop: where a product a
 * till adds goes, and the shops of every product the current filters show (all pages, e.g. a whole department).
 */
export function ProductShopsBar({ shops, newProductsScope, total }: Pick<ProductIndexProps, 'shops' | 'newProductsScope'> & { total: number }) {
    const [open, setOpen] = useState(false);
    const [value, setValue] = useState<string[] | null>(null);
    const [error, setError] = useState<string | undefined>();
    const [saving, setSaving] = useState(false);
    const [confirmEvery, setConfirmEvery] = useState(false);

    // Asian Supermarket 2026-12-18: the choice was flipped to "Every shop" by a stray click and every till then got
    // every other shop's new products for days. Going to "Every shop" now needs a second, explicit yes.
    const setScope = (scope: string) => {
        if (scope === newProductsScope) {
            return;
        }

        if (scope === 'all') {
            setConfirmEvery(true);

            return;
        }

        router.put(route('app.products.new-products-scope'), { scope }, { preserveScroll: true });
    };

    const save = () => {
        setSaving(true);
        router.post(
            route('app.products.shops') + window.location.search,
            { every: value === null, shop_ids: value ?? [] },
            {
                preserveScroll: true,
                onSuccess: () => setOpen(false),
                onError: (errors) => setError(errors.shop_ids ?? Object.values(errors)[0]),
                onFinish: () => setSaving(false),
            },
        );
    };

    return (
        <div className="bg-card flex flex-col gap-3 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between">
            <div className="flex flex-col gap-1.5 sm:flex-row sm:items-center sm:gap-3">
                <Label htmlFor="new-products-scope" className="text-sm font-medium">
                    New products added on a till go to
                </Label>
                <Select value={newProductsScope} onValueChange={setScope}>
                    <SelectTrigger id="new-products-scope" className="h-9 w-full sm:w-64">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Every shop</SelectItem>
                        <SelectItem value="shop">Only the shop that added them</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <Button
                variant="outline"
                disabled={total === 0}
                onClick={() => {
                    setValue(null);
                    setError(undefined);
                    setOpen(true);
                }}
            >
                <Store />
                Shops for these {formatNumber(total)} {total === 1 ? 'product' : 'products'}
            </Button>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            Which shops sell these {formatNumber(total)} {total === 1 ? 'product' : 'products'}?
                        </DialogTitle>
                        <DialogDescription>
                            Applies to every product your filters show, on every page. A shop that stops selling a product drops it from its till at
                            the next sync; its sales history stays.
                        </DialogDescription>
                    </DialogHeader>
                    <ShopPicker id="bulk-shops" shops={shops} value={value} onChange={setValue} error={error} disabled={saving} />
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setOpen(false)} disabled={saving}>
                            Cancel
                        </Button>
                        <Button onClick={save} disabled={saving || (value !== null && value.length === 0)}>
                            {saving && <LoaderCircle className="size-4 animate-spin" aria-hidden />}
                            Save shops
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <Dialog open={confirmEvery} onOpenChange={setConfirmEvery}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Send new till products to every shop?</DialogTitle>
                        <DialogDescription>
                            From now on a product added on any till appears on every shop's till, not just the shop that added it. Products already in
                            the list keep their shops.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setConfirmEvery(false)}>
                            Keep them in their shop
                        </Button>
                        <Button
                            onClick={() => {
                                setConfirmEvery(false);
                                router.put(route('app.products.new-products-scope'), { scope: 'all' }, { preserveScroll: true });
                            }}
                        >
                            Every shop
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
