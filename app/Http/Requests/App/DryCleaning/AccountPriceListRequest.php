<?php

namespace App\Http\Requests\App\DryCleaning;

use App\Http\Requests\App\Setup\CompanyWideWriteRequest;

/** An account price list and its prices (D3, PORTAL-ADMIN §3.6): name ≤ 80, notes ≤ 500, prices £0.00 or more. Not by a one-shop user. */
class AccountPriceListRequest extends CompanyWideWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'],
            'isActive' => ['boolean'],
            'prices' => ['array', 'max:500'],
            'prices.*.productId' => ['required', 'string', 'max:64'],
            'prices.*.price' => ['required', 'numeric', 'min:0', 'max:99999.99', 'decimal:0,2'],
            'prices.*.expressPrice' => ['nullable', 'numeric', 'min:0', 'max:99999.99', 'decimal:0,2'],
        ];
    }
}
