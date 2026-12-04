<?php

namespace App\Domain\DryCleaning\Actions;

use App\Domain\DryCleaning\Support\DryCleaningServices;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Models\DryCleanUpcharge;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds or changes an upcharge (D3, PORTAL-ADMIN §3.2): company-wide, hub-owned, pulled by every dry cleaner's till.
 * Only one upcharge is the express charge: making one express takes it off the old one in the same save, so both
 * changes reach the till together (as the till does it). An upcharge is never deleted: it is switched off
 * (`isActive` false). Nothing is written when nothing changed. Audited.
 *
 * `$data`: name, kind (perPiece | perTicket | percent), amount, services (list of stored names; empty = every
 * service), isExpress, isActive, sortOrder (optional).
 */
final class SaveUpcharge
{
    public function __construct(private readonly RecordAudit $audit, private readonly CurrentCompany $tenancy) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Company $company, ?string $id, array $data): DryCleanUpcharge
    {
        return $this->tenancy->runAs($company, fn (): DryCleanUpcharge => DB::transaction(function () use ($id, $data): DryCleanUpcharge {
            $row = $id !== null ? DryCleanUpcharge::query()->find($id) : null;

            if ($id !== null && $row === null) {
                throw ValidationException::withMessages(['name' => 'This upcharge no longer exists.']);
            }

            $created = $row === null;
            $row ??= (new DryCleanUpcharge)->forceFill(['sort_order' => (int) DryCleanUpcharge::query()->max('sort_order') + 1]);
            $before = $created ? null : self::snapshot($row);
            $express = (bool) ($data['isExpress'] ?? false);

            $row->forceFill([
                'name' => trim((string) $data['name']),
                'kind' => $data['kind'],
                'amount' => Money::normalise($data['amount']),
                'services' => DryCleaningServices::storedList($data['services'] ?? []),
                'is_express' => $express,
                'is_active' => (bool) ($data['isActive'] ?? true),
                ...(isset($data['sortOrder']) ? ['sort_order' => (int) $data['sortOrder']] : []),
            ]);

            if (! $created && ! $row->isDirty()) {
                return $row;
            }

            if ($express) {
                $this->clearOtherExpress($row);
            }

            if (! $created) {
                $row->row_version = (int) $row->row_version + 1;
            }

            $row->save();
            $this->audit->handle($created ? 'drycleaning.upcharge_added' : 'drycleaning.upcharge_changed', $row, $before, self::snapshot($row));

            return $row;
        }));
    }

    /** The old express charge stops being one, in the same transaction (PORTAL-ADMIN §3.2). */
    private function clearOtherExpress(DryCleanUpcharge $keep): void
    {
        $others = DryCleanUpcharge::query()->where('is_express', true)->when($keep->exists, fn ($q) => $q->whereKeyNot($keep->id))->get();

        foreach ($others as $other) {
            $before = self::snapshot($other);
            $other->forceFill(['is_express' => false, 'row_version' => (int) $other->row_version + 1])->save();
            $this->audit->handle('drycleaning.upcharge_changed', $other, $before, self::snapshot($other), ['reason' => 'Another upcharge became the express charge']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function snapshot(DryCleanUpcharge $row): array
    {
        return [
            'name' => (string) $row->name, 'kind' => $row->getAttribute('kind')?->value, 'amount' => Money::normalise($row->amount ?? '0'),
            'services' => (string) $row->services, 'express' => (bool) $row->is_express, 'active' => (bool) $row->is_active,
        ];
    }
}
