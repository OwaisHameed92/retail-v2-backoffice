import { FormSection } from '@/components/shared/form-section';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

export interface Shop {
    id: string;
    name: string;
}

/**
 * Products per shop (owner 2026-12-18): "Every shop" (null, the default, shops opened later get it too) or the shops
 * ticked. Only shown when the business has more than one shop.
 */
export function ShopPicker({
    id,
    shops,
    value,
    onChange,
    error,
    disabled,
}: {
    id: string;
    shops: Shop[];
    value: string[] | null;
    onChange: (value: string[] | null) => void;
    error?: string;
    disabled?: boolean;
}) {
    const every = value === null;

    return (
        <div className="grid gap-3">
            <div className={cn('flex items-start gap-3 rounded-lg border p-3.5', !disabled && 'hover:bg-subtle')}>
                <Checkbox
                    id={`${id}-every`}
                    checked={every}
                    disabled={disabled}
                    onCheckedChange={(state) => onChange(state === true ? null : shops.map((shop) => shop.id))}
                    className="mt-0.5"
                    aria-describedby={`${id}-every-help`}
                />
                <div className="grid gap-0.5">
                    <Label htmlFor={`${id}-every`}>Every shop</Label>
                    <p id={`${id}-every-help`} className="text-muted-foreground text-[13px] leading-5">
                        Shops you open later get it too. Untick to choose shops.
                    </p>
                </div>
            </div>
            {!every && (
                <div className="grid grid-cols-1 gap-2 sm:grid-cols-2" role="group" aria-label="Shops that sell it">
                    {shops.map((shop) => (
                        <div key={shop.id} className="flex items-center gap-3 rounded-lg border px-3.5 py-3">
                            <Checkbox
                                id={`${id}-${shop.id}`}
                                checked={value.includes(shop.id)}
                                disabled={disabled}
                                onCheckedChange={(state) =>
                                    onChange(state === true ? [...value, shop.id] : value.filter((other) => other !== shop.id))
                                }
                            />
                            <Label htmlFor={`${id}-${shop.id}`} className="font-normal">
                                {shop.name}
                            </Label>
                        </div>
                    ))}
                </div>
            )}
            {error && (
                <p id={`${id}-error`} className="text-danger-foreground text-[13px] leading-5" role="alert">
                    {error}
                </p>
            )}
        </div>
    );
}

/** The product form's "Shops" section. */
export function ShopsSection({
    shops,
    value,
    onChange,
    errors,
}: {
    shops: Shop[];
    value: string[] | null;
    onChange: (value: string[] | null) => void;
    errors: Partial<Record<string, string>>;
}) {
    const error = errors.shop_ids ?? Object.entries(errors).find(([key]) => key.startsWith('shop_ids.'))?.[1];

    return (
        <FormSection
            title="Shops"
            description="Which of your shops sell it. Only those tills get it; a shop you untick drops it from its till at the next sync."
        >
            <ShopPicker id="shop_ids" shops={shops} value={value} onChange={onChange} error={error} />
        </FormSection>
    );
}
