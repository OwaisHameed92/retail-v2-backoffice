<?php

namespace App\Domain\DryCleaning\Actions;

use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Models\Customer;
use App\Domain\TillData\Models\DryCleanAccount;
use App\Domain\TillData\Models\DryCleanAccountPriceList;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds or changes a business account (D3, PORTAL-ADMIN §3.6): a hotel, business or agent customer that pays monthly.
 * Company-wide, hub-owned, pulled by every dry cleaner's till. One account per customer. An agent's commission only
 * for an agent (else 0). The credit limit stays the customer's own (`creditLimit`, the customer page). Accounts are
 * closed (`isActive` false), never deleted. Nothing is written when nothing changed. Audited.
 *
 * `$data`: customerId, kind, priceListId (null = shop prices), invoiceDayOfMonth (1–28), paymentTermsDays (0–120),
 * agentCommissionPercent (0–100), poRequired, contactName, invoiceEmail, isActive.
 */
final class SaveDryCleanAccount
{
    public function __construct(private readonly RecordAudit $audit, private readonly CurrentCompany $tenancy) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Company $company, ?string $id, array $data): DryCleanAccount
    {
        return $this->tenancy->runAs($company, fn (): DryCleanAccount => DB::transaction(function () use ($id, $data): DryCleanAccount {
            $row = $id !== null ? DryCleanAccount::query()->find($id) : null;
            $customer = Customer::query()->find($data['customerId']);
            $errors = [];

            if ($id !== null && $row === null) {
                $errors['customerId'] = 'This account no longer exists.';
            }

            if ($customer === null || $customer->anonymised_at !== null) {
                $errors['customerId'] = 'Choose one of your customers.';
            } elseif (DryCleanAccount::query()->where('customer_id', $customer->id)->when($row !== null, fn ($q) => $q->whereKeyNot($row->id))->exists()) {
                $errors['customerId'] = "{$customer->name} already has an account.";
            }

            $list = $data['priceListId'] ?? null;

            if ($list !== null && $list !== '' && ! DryCleanAccountPriceList::query()->whereKey($list)->exists()) {
                $errors['priceListId'] = 'Choose one of your account price lists.';
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $created = $row === null;
            $row ??= new DryCleanAccount;
            $before = $created ? null : self::snapshot($row);

            $row->forceFill([
                'customer_id' => $customer->id,
                'kind' => $data['kind'],
                'price_list_id' => $list !== '' ? $list : null,
                'invoice_day_of_month' => (int) $data['invoiceDayOfMonth'],
                'payment_terms_days' => (int) $data['paymentTermsDays'],
                'agent_commission_percent' => $data['kind'] === 'agent' ? (string) ($data['agentCommissionPercent'] ?? '0') : '0',
                'po_required' => (bool) ($data['poRequired'] ?? false),
                'contact_name' => trim((string) ($data['contactName'] ?? '')),
                'invoice_email' => trim((string) ($data['invoiceEmail'] ?? '')),
                'is_active' => (bool) ($data['isActive'] ?? true),
            ]);

            if (! $created && ! $row->isDirty()) {
                return $row;
            }

            if (! $created) {
                $row->row_version = (int) $row->row_version + 1;
            }

            $row->save();
            $this->audit->handle($created ? 'drycleaning.account_added' : 'drycleaning.account_changed', $row, $before, self::snapshot($row), ['customer' => $customer->name]);

            return $row;
        }));
    }

    /**
     * @return array<string, mixed>
     */
    private static function snapshot(DryCleanAccount $row): array
    {
        return [
            'kind' => $row->getAttribute('kind')?->value, 'price_list' => $row->price_list_id, 'invoice_day' => $row->invoice_day_of_month,
            'terms' => $row->payment_terms_days, 'commission' => (string) $row->agent_commission_percent, 'po' => (bool) $row->po_required,
            'contact' => (string) $row->contact_name, 'email' => (string) $row->invoice_email, 'active' => (bool) $row->is_active,
        ];
    }
}
