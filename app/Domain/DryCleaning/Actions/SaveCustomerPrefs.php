<?php

namespace App\Domain\DryCleaning\Actions;

use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Models\Customer;
use App\Domain\TillData\Models\DryCleanCustomerPrefs;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A customer's standing dry cleaning preferences (D3, PORTAL-ADMIN §3.9): starch, finish, crease and a note, printed on
 * every new ticket. One row per customer, company-wide, hub-owned, pulled by every dry cleaner's till. Nothing is
 * written when nothing changed. Audited.
 *
 * `$data`: starch (none | light | medium | heavy), finish (hanger | folded), crease (noPreference | crease | noCrease),
 * note (≤ 500).
 */
final class SaveCustomerPrefs
{
    public function __construct(private readonly RecordAudit $audit, private readonly CurrentCompany $tenancy) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Company $company, string $customerId, array $data): bool
    {
        return $this->tenancy->runAs($company, fn (): bool => DB::transaction(function () use ($customerId, $data): bool {
            $customer = Customer::query()->find($customerId);

            if ($customer === null || $customer->anonymised_at !== null) {
                throw ValidationException::withMessages(['customer' => 'Choose one of your customers.']);
            }

            $row = DryCleanCustomerPrefs::withTrashed()->where('customer_id', $customer->id)->orderBy('deleted_at')->first();
            $created = $row === null;
            $row ??= (new DryCleanCustomerPrefs)->forceFill(['customer_id' => $customer->id]);
            $row->forceFill(['starch' => $data['starch'], 'finish' => $data['finish'], 'crease' => $data['crease'], 'standing_note' => trim((string) ($data['note'] ?? '')), 'deleted_at' => null]);

            if (! $created && ! $row->isDirty()) {
                return false;
            }

            if (! $created) {
                $row->row_version = (int) $row->row_version + 1;
            }

            $row->save();
            $this->audit->handle('drycleaning.customer_prefs_saved', $row, null, ['starch' => $data['starch'], 'finish' => $data['finish'], 'crease' => $data['crease']], ['customer' => $customer->name]);

            return true;
        }));
    }
}
