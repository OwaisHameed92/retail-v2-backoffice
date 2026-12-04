<?php

namespace App\Http\Requests\App\DryCleaning;

use App\Http\Requests\App\Setup\CompanyWideWriteRequest;
use Illuminate\Validation\Rule;

/**
 * A business account (D3, PORTAL-ADMIN §3.6), with the till's limits: invoice day 1–28, payment terms 0–120 days, an
 * agent's commission 0–100 %, contact up to 120 characters, a valid invoice e-mail. Not by a one-shop user (403).
 */
class DryCleanAccountRequest extends CompanyWideWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customerId' => ['required', 'string', 'max:64'],
            'kind' => ['required', Rule::in(['hotel', 'corporate', 'agent', 'other'])],
            'priceListId' => ['nullable', 'string', 'max:64'],
            'invoiceDayOfMonth' => ['required', 'integer', 'min:1', 'max:28'],
            'paymentTermsDays' => ['required', 'integer', 'min:0', 'max:120'],
            'agentCommissionPercent' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'poRequired' => ['boolean'],
            'contactName' => ['nullable', 'string', 'max:120'],
            'invoiceEmail' => ['nullable', 'email:rfc', 'max:255'],
            'isActive' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['invoiceDayOfMonth' => 'invoice day', 'paymentTermsDays' => 'payment terms', 'agentCommissionPercent' => 'commission', 'invoiceEmail' => 'invoice e-mail'];
    }
}
