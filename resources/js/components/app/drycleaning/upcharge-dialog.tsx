import { STORED_SERVICE, UPCHARGE_KIND } from '@/components/app/drycleaning/format';
import { type Upcharge } from '@/components/app/drycleaning/types';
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

type UpchargeForm = {
    name: string;
    kind: string;
    amount: string;
    services: string[];
    isExpress: boolean;
    isActive: boolean;
};

const blank: UpchargeForm = { name: '', kind: 'perPiece', amount: '', services: [], isExpress: false, isActive: true };

/**
 * Add or change an upcharge (PORTAL-ADMIN §3.2). Only one upcharge is the express charge: ticking it here takes it off
 * the current one.
 */
export function UpchargeDialog({
    open,
    onOpenChange,
    upcharge,
    currentExpress,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    upcharge: Upcharge | null;
    currentExpress: Upcharge | null;
}) {
    const form = useForm<UpchargeForm>(blank);
    const replaces = form.data.isExpress && currentExpress !== null && currentExpress.id !== upcharge?.id ? currentExpress : null;

    useEffect(() => {
        if (open) {
            form.setData(
                upcharge
                    ? {
                          name: upcharge.name,
                          kind: upcharge.kind ?? 'perPiece',
                          amount: upcharge.amount,
                          services: upcharge.services,
                          isExpress: upcharge.isExpress,
                          isActive: upcharge.isActive,
                      }
                    : blank,
            );
            form.clearErrors();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, upcharge]);

    const toggle = (service: string, on: boolean) =>
        form.setData('services', on ? [...form.data.services, service] : form.data.services.filter((s) => s !== service));

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => onOpenChange(false) };

        if (upcharge) {
            form.put(route('app.drycleaning.upcharges.update', upcharge.id), options);
        } else {
            form.post(route('app.drycleaning.upcharges.store'), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="grid gap-5">
                    <DialogHeader>
                        <DialogTitle>{upcharge ? `Edit ${upcharge.name}` : 'Add an upcharge'}</DialogTitle>
                        <DialogDescription>
                            An extra charge the till adds to a ticket. It prints on the price list, so customers see it up front.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField id="upcharge-name" label="Name" error={form.errors.name} className="sm:col-span-2">
                            <Input
                                id="upcharge-name"
                                value={form.data.name}
                                maxLength={80}
                                onChange={(e) => form.setData('name', e.target.value)}
                                autoFocus
                            />
                        </FormField>
                        <FormField id="upcharge-kind" label="Charged" error={form.errors.kind}>
                            <Select value={form.data.kind} onValueChange={(value) => form.setData('kind', value)}>
                                <SelectTrigger id="upcharge-kind">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(UPCHARGE_KIND).map(([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>
                        <FormField id="upcharge-amount" label={form.data.kind === 'percent' ? 'Percent' : 'Amount (£)'} error={form.errors.amount}>
                            <Input
                                id="upcharge-amount"
                                inputMode="decimal"
                                placeholder="0.00"
                                value={form.data.amount}
                                onChange={(e) => form.setData('amount', e.target.value)}
                            />
                        </FormField>
                    </div>

                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">Applies to</legend>
                        <p className="text-muted-foreground text-xs">Tick none for every service.</p>
                        <div className="grid grid-cols-2 gap-2">
                            {Object.entries(STORED_SERVICE).map(([value, label]) => (
                                <Label key={value} className="flex items-center gap-2 font-normal">
                                    <Checkbox checked={form.data.services.includes(value)} onCheckedChange={(v) => toggle(value, v === true)} />
                                    {label}
                                </Label>
                            ))}
                        </div>
                        {form.errors.services && <p className="text-danger-foreground text-[13px]">{form.errors.services}</p>}
                    </fieldset>

                    <div className="grid gap-3">
                        <Label className="flex items-center gap-2 font-normal">
                            <Checkbox checked={form.data.isExpress} onCheckedChange={(v) => form.setData('isExpress', v === true)} />
                            This is the express charge
                        </Label>
                        {replaces && <p className="text-warning-foreground text-xs">{replaces.name} stops being the express charge when you save.</p>}
                        <Label className="flex items-center gap-2 font-normal">
                            <Checkbox checked={form.data.isActive} onCheckedChange={(v) => form.setData('isActive', v === true)} />
                            In use
                        </Label>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <LoaderCircle className="animate-spin" />}
                            {upcharge ? 'Save upcharge' : 'Add upcharge'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
