import { DryCleaningPageLayout, STORED_SERVICE } from '@/components/app/drycleaning/format';
import { type DryCleanerSetting, type SettingsProps } from '@/components/app/drycleaning/types';
import { FormField } from '@/components/shared/form-section';
import { SectionCard } from '@/components/shared/section-card';
import { StatusPill } from '@/components/shared/status-badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { router, useForm } from '@inertiajs/react';
import { Info, LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';

type Values = Record<string, string>;

/** `DryClean=2,Laundry=1` ⇄ { DryClean: '2', Laundry: '1' }. */
const parsePairs = (value: string): Record<string, string> =>
    Object.fromEntries(
        value
            .split(',')
            .map((p) => p.split('=').map((x) => x.trim()))
            .filter(([k]) => k),
    );
const joinPairs = (pairs: Record<string, string>): string =>
    Object.keys(STORED_SERVICE)
        .filter((s) => (pairs[s] ?? '').trim() !== '')
        .map((s) => `${s}=${pairs[s].trim()}`)
        .join(',');

function Field({
    setting,
    value,
    error,
    days,
    disabled,
    onChange,
}: {
    setting: DryCleanerSetting;
    value: string;
    error?: string;
    days: string[];
    disabled: boolean;
    onChange: (value: string) => void;
}) {
    const id = `setting-${setting.key.replace(/\./g, '-')}`;
    const aside = setting.isSet ? null : <StatusPill>Default</StatusPill>;

    if (setting.type === 'bool') {
        return (
            <div className="grid gap-1">
                <Label className="flex items-center gap-2">
                    <Checkbox checked={value === 'true'} disabled={disabled} onCheckedChange={(v) => onChange(v === true ? 'true' : 'false')} />
                    {setting.title} {aside}
                </Label>
                <p className="text-muted-foreground pl-6 text-xs">{setting.description}</p>
                {error && <p className="text-danger-foreground pl-6 text-[13px]">{error}</p>}
            </div>
        );
    }

    if (setting.key === 'drycleaner.closed_days') {
        const closed = value.split(',').filter(Boolean);

        return (
            <FormField id={id} label={setting.title} help={setting.description} error={error} labelAside={aside} className="sm:col-span-2">
                <div className="flex flex-wrap gap-x-4 gap-y-2">
                    {days.map((d) => (
                        <Label key={d} className="flex items-center gap-2 font-normal">
                            <Checkbox
                                checked={closed.includes(d)}
                                disabled={disabled}
                                onCheckedChange={(v) => onChange(days.filter((x) => (x === d ? v === true : closed.includes(x))).join(','))}
                            />
                            {d}
                        </Label>
                    ))}
                </div>
            </FormField>
        );
    }

    if (setting.key === 'drycleaner.service_turnaround_days') {
        const pairs = parsePairs(value);

        return (
            <FormField id={id} label={setting.title} help={setting.description} error={error} labelAside={aside} className="sm:col-span-2">
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    {Object.entries(STORED_SERVICE).map(([service, label]) => (
                        <Label key={service} className="grid gap-1 text-xs font-normal">
                            {label}
                            <Input
                                type="number"
                                min={0}
                                max={60}
                                placeholder="Standard"
                                value={pairs[service] ?? ''}
                                disabled={disabled}
                                onChange={(e) => onChange(joinPairs({ ...pairs, [service]: e.target.value }))}
                            />
                        </Label>
                    ))}
                </div>
            </FormField>
        );
    }

    if (setting.key.startsWith('drycleaner.terms.')) {
        return (
            <FormField id={id} label={setting.title} help={setting.description} error={error} labelAside={aside} className="sm:col-span-2">
                <Textarea id={id} rows={3} value={value} disabled={disabled} onChange={(e) => onChange(e.target.value)} />
            </FormField>
        );
    }

    return (
        <FormField id={id} label={setting.title} help={setting.description} error={error} labelAside={aside}>
            <Input
                id={id}
                type={setting.type === 'time' ? 'time' : setting.type === 'number' ? 'number' : 'text'}
                inputMode={setting.type === 'money' ? 'decimal' : undefined}
                min={setting.min ?? undefined}
                max={setting.max ?? undefined}
                value={value}
                disabled={disabled}
                onChange={(e) => onChange(e.target.value)}
            />
        </FormField>
    );
}

/** D3, PORTAL-ADMIN §3.3: one dry cleaner shop's own settings, sent to that shop's tills. */
export default function DryCleaningSettings({ shop, shopName, groups, switchedOn, packVersion, days, filters, canEdit }: SettingsProps) {
    const initial = (): Values => Object.fromEntries(groups.flatMap((g) => g.settings.map((s) => [s.key, s.value])));
    const form = useForm<{ values: Values }>({ values: initial() });
    const disabled = !canEdit || form.processing;

    useEffect(() => {
        form.setData({ values: initial() });
        form.clearErrors();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [shop, groups]);

    const errors = form.errors as Record<string, string | undefined>;
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (shop) {
            form.put(route('app.drycleaning.settings.update', shop), { preserveScroll: true });
        }
    };

    return (
        <DryCleaningPageLayout
            tab="settings"
            title="Settings"
            description="Each dry cleaner shop's own hours, numbers and ticket terms. Changes reach that shop's tills at their next sync."
        >
            {!shop ? (
                <Alert>
                    <Info />
                    <AlertDescription>No dry cleaner shop to set up.</AlertDescription>
                </Alert>
            ) : (
                <form onSubmit={submit} className="grid gap-6">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        {filters.shops.length > 1 && !filters.shopLocked ? (
                            <Select
                                value={shop}
                                onValueChange={(value) => router.get(route('app.drycleaning.settings'), { shop: value }, { preserveScroll: true })}
                            >
                                <SelectTrigger className="h-9 w-full sm:w-60" aria-label="Shop">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {filters.shops.map((s) => (
                                        <SelectItem key={s.value} value={s.value}>
                                            {s.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        ) : (
                            <p className="font-medium">{shopName}</p>
                        )}
                        <p className="text-muted-foreground text-xs">
                            Dry cleaning features {switchedOn ? 'on' : 'off'} (set on the till) · settings list from the EPOS pack of {packVersion}
                        </p>
                    </div>

                    {groups.map((group) => (
                        <SectionCard key={group.title} title={group.title}>
                            <div className="grid gap-5 sm:grid-cols-2">
                                {group.settings.map((s) => (
                                    <Field
                                        key={s.key}
                                        setting={s}
                                        days={days}
                                        disabled={disabled}
                                        value={form.data.values[s.key] ?? ''}
                                        error={errors[`values.${s.key}`]}
                                        onChange={(value) => form.setData('values', { ...form.data.values, [s.key]: value })}
                                    />
                                ))}
                            </div>
                        </SectionCard>
                    ))}

                    {canEdit && (
                        <div className="bg-background/95 sticky bottom-0 flex justify-end gap-2 border-t py-3">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={!form.isDirty || form.processing}
                                onClick={() => form.setData({ values: initial() })}
                            >
                                Undo changes
                            </Button>
                            <Button type="submit" disabled={!form.isDirty || form.processing}>
                                {form.processing && <LoaderCircle className="animate-spin" />}
                                Save settings
                            </Button>
                        </div>
                    )}
                </form>
            )}
        </DryCleaningPageLayout>
    );
}
