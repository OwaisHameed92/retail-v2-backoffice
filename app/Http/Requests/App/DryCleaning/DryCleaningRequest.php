<?php

namespace App\Http\Requests\App\DryCleaning;

use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\Reporting\Support\TradingDay;
use App\Domain\Tenancy\Actions\ResolveCurrentBranch;
use App\Domain\Tenancy\CurrentCompany;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The Dry cleaning pages (D2). The route checks `drycleaning.view`. Filters are read leniently (bookmarkable list URLs):
 * an unknown value is ignored, never an error. A one-shop user is pinned to their shop.
 */
class DryCleaningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function filters(): DryCleaningFilters
    {
        $current = app(ResolveCurrentBranch::class)->handle($this->session());

        return DryCleaningFilters::fromRequest($this, app(CurrentCompany::class), $current?->id);
    }

    /**
     * A query value when it is one of `$allowed`.
     *
     * @param  list<string>  $allowed
     */
    public function choice(string $key, array $allowed, ?string $default = null): ?string
    {
        $value = $this->query($key);

        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    /** A London day (`Y-m-d`) from the query, or null. */
    public function day(string $key): ?string
    {
        $value = $this->query($key);

        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
            ? $value : null;
    }

    /**
     * The UTC window [start, end) of the London days `from`–`to`; either end may be open.
     *
     * @return array{0: string|null, 1: string|null}
     */
    public function window(): array
    {
        [$from, $to] = [$this->day('from'), $this->day('to')];

        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            $from !== null ? TradingDay::window($from)[0]->format('Y-m-d H:i:s') : null,
            $to !== null ? TradingDay::window($to)[1]->format('Y-m-d H:i:s') : null,
        ];
    }
}
