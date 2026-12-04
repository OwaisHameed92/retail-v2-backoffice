<?php

namespace App\Http\Requests\App\DryCleaning;

use App\Domain\DryCleaning\Support\DryCleaningServices;
use App\Http\Requests\App\Setup\CompanyWideWriteRequest;
use Illuminate\Validation\Rule;

/**
 * A price-list item (D3, PORTAL-ADMIN §3.1), with the till's limits: name 1–120 characters, 1–20 pieces, prices £0.00
 * or more, 0–60 working days (0 = same day), express 0–30 or blank. Company-wide: not by a one-shop user (403).
 */
class PriceListItemRequest extends CompanyWideWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:120'],
            'service' => ['required', Rule::in(array_keys(DryCleaningServices::ALL))],
            'piecesPerItem' => ['required', 'integer', 'min:1', 'max:20'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999.99', 'decimal:0,2'],
            'expressPrice' => ['nullable', 'numeric', 'min:0', 'max:99999.99', 'decimal:0,2'],
            'turnaroundDays' => ['required', 'integer', 'min:0', 'max:60'],
            'expressTurnaroundDays' => ['nullable', 'integer', 'min:0', 'max:30'],
            'pricedBy' => ['required', Rule::in(['piece', 'kg', 'measure'])],
            'needsHeatSeal' => ['boolean'],
            'needsPhoto' => ['boolean'],
            'vatRateId' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'piecesPerItem' => 'pieces', 'turnaroundDays' => 'ready in', 'expressTurnaroundDays' => 'express ready in',
            'expressPrice' => 'express price', 'pricedBy' => 'priced by', 'vatRateId' => 'VAT rate',
        ];
    }
}
