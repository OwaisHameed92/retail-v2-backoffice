<?php

namespace App\Http\Requests\App\DryCleaning;

use App\Domain\DryCleaning\Support\DryCleaningServices;
use App\Http\Requests\App\Setup\CompanyWideWriteRequest;
use Illuminate\Validation\Rule;

/**
 * An upcharge (D3, PORTAL-ADMIN §3.2): name 1–80 characters; per piece or per ticket in £ (0 or more), or a percent of
 * the line up to 1000; the services it applies to (none = every service). Company-wide: not by a one-shop user (403).
 */
class UpchargeRequest extends CompanyWideWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:1', 'max:80'],
            'kind' => ['required', Rule::in(['perPiece', 'perTicket', 'percent'])],
            'amount' => ['required', 'numeric', 'min:0', 'decimal:0,2', $this->input('kind') === 'percent' ? 'max:1000' : 'max:99999.99'],
            'services' => ['array'],
            'services.*' => ['string', Rule::in(DryCleaningServices::stored())],
            'isExpress' => ['boolean'],
            'isActive' => ['boolean'],
        ];
    }
}
