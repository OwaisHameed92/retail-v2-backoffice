/**
 * Shop types that hide options (D3, PORTAL-ADMIN §2; PHP `App\Domain\DryCleaning\Support\DryCleanerHidden`). A business
 * whose every shop is a dry cleaner does not see retail-only product options. Hidden is never switched off: a stored
 * value stays as it is and is saved unchanged.
 */
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** The age rules a dry cleaner does not offer. */
export const DRY_CLEANER_HIDDEN_AGE_RULES = ['tobaccoGenerational', 'nicotine', 'lottery18', 'energyDrink16', 'paracetamol16', 'fireworks18'];

/** True when every shop of the business is a dry cleaner. */
export function useDryCleanerOnly(): boolean {
    return usePage<SharedData>().props.shopType?.dryCleanerOnly === true;
}

/** The age rules for a pick list in a dry cleaner business; the value already chosen always stays. */
export function dryCleanerAgeRules<T extends { value: string }>(options: T[], current: string | null | undefined, dryCleanerOnly: boolean): T[] {
    return dryCleanerOnly ? options.filter((o) => !DRY_CLEANER_HIDDEN_AGE_RULES.includes(o.value) || o.value === current) : options;
}
