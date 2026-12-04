<?php

namespace App\Domain\DryCleaning\Support;

use App\Domain\Shared\Support\Money;

/**
 * The dry cleaning settings (D3, PORTAL-ADMIN §3.3), read from the pack's `samples/settings.json` every time (title,
 * help, type, default, limits; EPOS: "read it directly, never a copy"), grouped as the till groups them. Every key is
 * branch scope: each shop has its own hours, numbers and terms. `vertical.drycleaner` is the till's only and is not in
 * the form. Values are kept as the till stores them: "true"/"false", whole numbers, "250.00", "17:30", text.
 */
final class DryCleanerSettings
{
    /** @var array<string, list<string>> group title => keys, in the till's order */
    public const GROUPS = [
        'Turnaround' => ['drycleaner.turnaround_days', 'drycleaner.express_turnaround_days', 'drycleaner.service_turnaround_days'],
        'Same day and ready times' => ['drycleaner.same_day', 'drycleaner.same_day_cutoff', 'drycleaner.same_day_ready_time', 'drycleaner.ready_time'],
        'Closed days' => ['drycleaner.closed_days', 'drycleaner.closed_bank_holidays'],
        'Tickets and tags' => ['drycleaner.first_ticket_number', 'drycleaner.tag_copies', 'drycleaner.print_shop_copy', 'drycleaner.declared_value_prompt', 'drycleaner.alterations_pay_in_full'],
        'Uncollected goods' => ['drycleaner.uncollected_days', 'drycleaner.reminder_days'],
        'Production' => ['drycleaner.stages_plant', 'drycleaner.stages_qc'],
        'Ticket terms' => ['drycleaner.terms.general', 'drycleaner.terms.uncollected', 'drycleaner.terms.lost_ticket', 'drycleaner.terms.alterations', 'drycleaner.terms.shoe_repair'],
    ];

    public const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

    public const TERMS_MAX = 4000;

    /**
     * Every setting the portal may change, from the pack, keyed by key.
     *
     * @return array<string, array{key: string, title: string, description: string, type: string, default: string, min: int|float|null, max: int|float|null}>
     */
    public static function definitions(): array
    {
        $defs = [];

        foreach (DryCleanerPack::json('samples/settings.json') as $s) {
            if (($s['writtenBy'] ?? '') === 'till' || ! str_starts_with((string) $s['key'], DryCleanerShops::PREFIX)) {
                continue;
            }

            $defs[$s['key']] = [
                'key' => (string) $s['key'], 'title' => (string) $s['title'], 'description' => (string) ($s['description'] ?? ''),
                'type' => (string) $s['type'], 'default' => (string) $s['default'], 'min' => $s['min'] ?? null, 'max' => $s['max'] ?? null,
            ];
        }

        return $defs;
    }

    /**
     * The value as the till stores it, or the reason it cannot be.
     *
     * @return array{0: string|null, 1: string|null} [value, error]
     */
    public static function clean(string $key, mixed $value): array
    {
        $def = self::definitions()[$key] ?? null;

        if ($def === null) {
            return [null, 'This setting cannot be changed here.'];
        }

        $text = is_bool($value) ? ($value ? 'true' : 'false') : trim((string) $value);

        return match ($def['type']) {
            'bool' => in_array($text, ['true', 'false', '1', '0'], true) ? [in_array($text, ['true', '1'], true) ? 'true' : 'false', null] : [null, 'Choose yes or no.'],
            'number' => preg_match('/^\d+$/', $text) === 1 && (int) $text >= (int) $def['min'] && (int) $text <= (int) $def['max']
                ? [(string) (int) $text, null] : [null, "Enter a whole number from {$def['min']} to {$def['max']}."],
            'money' => preg_match('/^\d+(\.\d{1,2})?$/', $text) === 1 && (float) $text >= (float) $def['min'] && (float) $text <= (float) $def['max']
                ? [Money::normalise($text), null] : [null, 'Enter an amount from £'.number_format((float) $def['min'], 2).' to £'.number_format((float) $def['max'], 2).'.'],
            'time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $text) === 1 ? [$text, null] : [null, 'Enter a time like 17:30.'],
            default => self::text($key, $text),
        };
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private static function text(string $key, string $text): array
    {
        return match ($key) {
            'drycleaner.service_turnaround_days' => self::serviceDays($text),
            'drycleaner.closed_days' => self::closedDays($text),
            'drycleaner.reminder_days' => self::reminderDays($text),
            default => mb_strlen($text) > self::TERMS_MAX
                ? [null, 'Keep it to '.number_format(self::TERMS_MAX).' characters.']
                : ($key === 'drycleaner.terms.uncollected' && ! str_contains($text, '{0}')
                    ? [null, 'Keep {0}: the till puts the uncollected days there.'] : [$text, null]),
        };
    }

    /**
     * `DryClean=2,Laundry=1`: known services, 0–60 days each, once each; kept in the till's order of services.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private static function serviceDays(string $text): array
    {
        $out = [];

        foreach (array_filter(array_map('trim', explode(',', $text)), fn (string $p) => $p !== '') as $part) {
            [$service, $days] = array_pad(array_map('trim', explode('=', $part, 2)), 2, '');

            if (! in_array($service, DryCleaningServices::stored(), true) || isset($out[$service]) || preg_match('/^\d+$/', $days) !== 1 || (int) $days > 60) {
                return [null, 'Give each service once, as Service=days with 0 to 60 days.'];
            }

            $out[$service] = (int) $days;
        }

        $ordered = array_filter(array_map(fn (string $s) => isset($out[$s]) ? "{$s}={$out[$s]}" : null, DryCleaningServices::stored()));

        return [implode(',', $ordered), null];
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private static function closedDays(string $text): array
    {
        $days = array_values(array_filter(array_map('trim', explode(',', $text)), fn (string $d) => $d !== ''));

        if (array_diff($days, self::DAYS) !== []) {
            return [null, 'Use Mon, Tue, Wed, Thu, Fri, Sat, Sun.'];
        }

        $days = array_values(array_intersect(self::DAYS, $days));

        return count($days) === 7 ? [null, 'Leave at least one day open.'] : [implode(',', $days), null];
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private static function reminderDays(string $text): array
    {
        $days = array_values(array_filter(array_map('trim', explode(',', $text)), fn (string $d) => $d !== ''));

        foreach ($days as $d) {
            if (preg_match('/^\d+$/', $d) !== 1 || (int) $d < 1 || (int) $d > 365) {
                return [null, 'Give days after ready, from 1 to 365, separated by commas.'];
            }
        }

        $days = array_values(array_unique(array_map('intval', $days)));
        sort($days);

        return [implode(',', $days), null];
    }
}
