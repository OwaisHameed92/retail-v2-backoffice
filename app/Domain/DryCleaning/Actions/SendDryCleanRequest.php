<?php

namespace App\Domain\DryCleaning\Actions;

use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\DryCleaning\Support\DryCleanRequestFields;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Domain\TillData\Enums\DryCleanPortalRequestStatus;
use App\Domain\TillData\Models\DryCleanPortalRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends a request to one dry cleaner shop's main till (D5a, drycleaner/REQUESTS.md): a hub-owned `DryCleanPortalRequest`
 * row, `pending`, in that shop's next pull only. The till does the work with its own rules and answers on the row
 * (applied / refused); EntityWriter takes its answer.
 *
 * - Only to a dry cleaner shop (`vertical.drycleaner` "true"): the till of any other shop refuses and logs it.
 * - `reference` is the business's next `PR-000001`, `PR-000002`… (the company row is locked while it is taken).
 * - `payloadJson`: the action's own fields as a JSON string, at most 4,000 characters.
 * - `requestedBy`: the portal user's name as the shop's staff see it ("Head office" when blank, except a disposal:
 *   that needs a person's name and is refused here without one); `requestedByUserId` always null (the portal
 *   checked its own rights: the caller uses DryCleanRequestRights).
 * - `basedOnRowVersion`: the target row's version the user was looking at (the till refuses `stale` when the shop
 *   changed it since), or null for no check.
 *
 * A person's action only: never call this from a timer or a job (REQUESTS.md §2 "Never automate the law"). Audited.
 */
final class SendDryCleanRequest
{
    public const PREFIX = 'PR-';

    public function __construct(private readonly RecordAudit $audit, private readonly CurrentCompany $tenancy) {}

    /**
     * @param  array<string, mixed>  $payload  the action's fields, camelCase, times as UTC `…Z`
     */
    public function handle(
        Company $company,
        string $branchId,
        DryCleanPortalAction $action,
        string $targetId,
        array $payload,
        ?int $basedOnRowVersion,
        string $requestedBy,
    ): DryCleanPortalRequest {
        if (! DryCleanerShops::isDryCleanerBranch($company->id, $branchId)) {
            throw ValidationException::withMessages(['shop' => 'Requests go to dry cleaner shops only.']);
        }

        $json = json_encode((object) $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        if (mb_strlen($json) > DryCleanRequestFields::PAYLOAD_MAX) {
            throw ValidationException::withMessages(['payload' => 'This request is too long for the shop\'s till (4,000 characters at most).']);
        }

        $by = mb_substr(trim($requestedBy), 0, DryCleanRequestFields::REQUESTED_BY_MAX);

        // The law's last step is a named person's decision: the till refuses a disposal with no name
        // (`drycleaner.request.uncollected.person_needed`, EPOS reply 2026-12-06), so "Head office" never stands in.
        if ($action === DryCleanPortalAction::UncollectedDispose && $by === '') {
            throw ValidationException::withMessages(['action' => 'Disposing of goods needs a person\'s name: add your name to your profile, then ask again.']);
        }

        return $this->tenancy->runAs($company, fn (): DryCleanPortalRequest => DB::transaction(function () use ($company, $branchId, $action, $targetId, $json, $basedOnRowVersion, $by): DryCleanPortalRequest {
            Company::query()->whereKey($company->id)->lockForUpdate()->first();
            $now = CarbonImmutable::now('UTC');

            $request = (new DryCleanPortalRequest)->forceFill([
                'branch_id' => $branchId,
                'reference' => $this->nextReference(),
                'action' => $action,
                'target_id' => $targetId,
                'payload_json' => $json,
                'based_on_row_version' => $basedOnRowVersion,
                'requested_by' => $by === '' ? 'Head office' : $by,
                'requested_by_user_id' => null,
                'requested_at' => $now,
                'status' => DryCleanPortalRequestStatus::Pending,
                'result_code' => '',
                'result_message' => '',
                'result_id' => null,
                'applied_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $request->save();

            $this->audit->handle('drycleaning.request_sent', $request, null, self::snapshot($request));

            return $request;
        }));
    }

    /** The business's next reference: one more than its highest `PR-` number (six digits, more once past 999,999). */
    private function nextReference(): string
    {
        $last = DryCleanPortalRequest::query()->withTrashed()
            ->where('reference', 'like', self::PREFIX.'%')
            ->orderByRaw('LENGTH(reference) DESC')->orderByDesc('reference')
            ->value('reference');
        $highest = $last === null ? 0 : (int) substr((string) $last, strlen(self::PREFIX));

        return self::PREFIX.str_pad((string) ($highest + 1), 6, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, mixed>
     */
    public static function snapshot(DryCleanPortalRequest $request): array
    {
        return [
            'reference' => (string) $request->reference, 'shop' => (string) $request->branch_id,
            'action' => $request->action?->value, 'target' => (string) $request->target_id,
            'payload' => (string) $request->payload_json, 'basedOnRowVersion' => $request->based_on_row_version,
            'status' => $request->status?->value,
        ];
    }
}
