<?php

namespace App\Http\Requests\App\DryCleaning;

use App\Http\Requests\App\Setup\CompanyWideWriteRequest;

/** The compensation table (D3, PORTAL-ADMIN §3.8): ages 0–600 months, 0–100 % of the declared value. Not by a one-shop user. */
class CompensationTableRequest extends CompanyWideWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'bands' => ['present', 'array', 'max:50'],
            'bands.*.id' => ['nullable', 'string', 'max:64'],
            'bands.*.from' => ['required', 'integer', 'min:0', 'max:600'],
            'bands.*.to' => ['required', 'integer', 'min:1', 'max:600'],
            'bands.*.percent' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'bands.*.note' => ['nullable', 'string', 'max:200'],
        ];
    }
}
