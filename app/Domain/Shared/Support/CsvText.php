<?php

namespace App\Domain\Shared\Support;

/**
 * Text that people typed (names, notes), made safe for a CSV that opens in Excel: a value starting with `=`, `+`,
 * `-`, `@`, tab or carriage return gets an apostrophe in front, so it is never run as a formula (CSV injection).
 */
final class CsvText
{
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    public static function safe(mixed $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], self::FORMULA_STARTS, true) ? "'".$value : $value;
    }

    /** The reverse, for a CSV read back (the product import): drops the apostrophe safe() put in front. */
    public static function read(string $value): string
    {
        return strlen($value) > 1 && $value[0] === "'" && in_array($value[1], self::FORMULA_STARTS, true) ? substr($value, 1) : $value;
    }
}
