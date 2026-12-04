<?php

namespace App\Http\Requests\App\DryCleaning;

use App\Http\Requests\App\Setup\CompanyWideWriteRequest;
use Illuminate\Validation\Rule;

/** A customer's standing dry cleaning preferences (D3, PORTAL-ADMIN §3.9). Company-wide: not by a one-shop user. */
class CustomerPrefsRequest extends CompanyWideWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'starch' => ['required', Rule::in(['none', 'light', 'medium', 'heavy'])],
            'finish' => ['required', Rule::in(['hanger', 'folded'])],
            'crease' => ['required', Rule::in(['noPreference', 'crease', 'noCrease'])],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
