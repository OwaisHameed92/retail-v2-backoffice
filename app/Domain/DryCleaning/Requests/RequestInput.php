<?php

namespace App\Domain\DryCleaning\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Reading a request form's members (D5b, D5c): trimmed text with the pack's length limits, a row version, a UK local
 * time (`Y-m-d\TH:i`, as a datetime-local input sends it) turned into the UTC `…Z` the till reads, a list of ids, and a
 * refusal on the form's own field.
 */
final class RequestInput
{
    /** @param array<string, mixed> $input */
    public static function text(array $input, string $key, int $max): string
    {
        $value = $input[$key] ?? '';

        if (! is_string($value) && ! is_numeric($value)) {
            self::fail($key, 'This must be text.');
        }

        $value = trim((string) $value);

        if (mb_strlen($value) > $max) {
            self::fail($key, "At most {$max} characters.");
        }

        return $value;
    }

    public static function version(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }

    /**
     * A UK local time from the form, as UTC; null when left empty.
     *
     * @param  array<string, mixed>  $input
     */
    public static function ukTime(array $input, string $key, string $message): ?CarbonImmutable
    {
        $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';

        if ($value === '') {
            return null;
        }

        $time = preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $value, 'Europe/London')
            : null;

        if ($time === null || $time->format('Y-m-d\TH:i') !== $value) {
            self::fail($key, $message);
        }

        return $time->utc();
    }

    /**
     * A shop date (`Y-m-d`, as a date input sends it); null when left empty.
     *
     * @param  array<string, mixed>  $input
     */
    public static function date(array $input, string $key, string $message): ?CarbonImmutable
    {
        $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';

        if ($value === '') {
            return null;
        }

        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC') : null;

        if ($date === null || $date->format('Y-m-d') !== $value) {
            self::fail($key, $message);
        }

        return $date;
    }

    /**
     * An amount in pounds (at most two decimals, 0 to `max`) as the till reads it, a JSON number; null when left empty.
     *
     * @param  array<string, mixed>  $input
     */
    public static function money(array $input, string $key, string $message, float $max = 99999.99): ?float
    {
        $value = $input[$key] ?? null;
        $value = is_int($value) || is_float($value) ? (string) $value : (is_string($value) ? trim(str_replace(['£', ','], '', $value)) : null);

        if ($value === null || $value === '') {
            return null;
        }

        if (preg_match('/^\d+(\.\d{1,2})?$/', $value) !== 1 || (float) $value > $max) {
            self::fail($key, $message);
        }

        return round((float) $value, 2);
    }

    /** A row's enum column as the till's name (`draft`, `offered`…). */
    public static function status(Model $row, string $column): ?string
    {
        $value = $row->getAttribute($column);

        return $value instanceof \BackedEnum ? (string) $value->value : ($value === null ? null : (string) $value);
    }

    public static function iso(?CarbonImmutable $time): ?string
    {
        return $time?->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public static function ids(array $input, string $key): array
    {
        $value = $input[$key] ?? [];

        return array_values(array_unique(array_filter(array_map('strval', is_array($value) ? $value : []), fn (string $id) => $id !== '')));
    }

    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
