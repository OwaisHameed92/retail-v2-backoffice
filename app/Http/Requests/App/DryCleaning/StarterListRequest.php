<?php

namespace App\Http\Requests\App\DryCleaning;

use App\Http\Requests\App\Setup\CompanyWideWriteRequest;

/** "Add UK starter list" (D3): with the example prices, or every price at £0.00. Company-wide: not by a one-shop user. */
class StarterListRequest extends CompanyWideWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['withPrices' => ['required', 'boolean']];
    }
}
