<?php

namespace App\Domain\DryCleaning\Actions;

use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Enums\DryCleanPortalRequestStatus;
use App\Domain\TillData\Models\DryCleanPortalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Withdraws a request the shop's till has not answered yet (D5a, REQUESTS.md §2 "Withdraw"): the same row sent again
 * with `status: cancelled` and the next row version. Once the till has answered (or it was already cancelled) nothing
 * changes and the user is told so; a till answer that crosses the cancel on the way still wins (EntityWriter,
 * DryCleanRequestFields): the work was done. The caller checks DryCleanRequestRights. Audited.
 */
final class CancelDryCleanRequest
{
    public function __construct(private readonly RecordAudit $audit, private readonly CurrentCompany $tenancy) {}

    public function handle(Company $company, string $id): DryCleanPortalRequest
    {
        return $this->tenancy->runAs($company, fn (): DryCleanPortalRequest => DB::transaction(function () use ($id): DryCleanPortalRequest {
            $request = DryCleanPortalRequest::query()->lockForUpdate()->find($id)
                ?? throw ValidationException::withMessages(['request' => 'This request no longer exists.']);

            if ($request->status !== DryCleanPortalRequestStatus::Pending) {
                throw ValidationException::withMessages(['request' => $request->status === DryCleanPortalRequestStatus::Cancelled
                    ? "{$request->reference} is already cancelled."
                    : "The shop has already answered {$request->reference}; it can no longer be cancelled."]);
            }

            $before = SendDryCleanRequest::snapshot($request);
            $request->forceFill([
                'status' => DryCleanPortalRequestStatus::Cancelled,
                'row_version' => (int) $request->row_version + 1,
            ])->save();

            $this->audit->handle('drycleaning.request_cancelled', $request, $before, SendDryCleanRequest::snapshot($request));

            return $request;
        }));
    }
}
