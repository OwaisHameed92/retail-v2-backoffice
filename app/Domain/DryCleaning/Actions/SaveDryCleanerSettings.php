<?php

namespace App\Domain\DryCleaning\Actions;

use App\Domain\DryCleaning\Support\DryCleanerSettings;
use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Actions\SaveTillSetting;
use App\Domain\TillData\Enums\SettingScope;
use App\Domain\TillData\Models\TillSetting;
use App\Domain\TillData\Sync\SyncRowIds;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves one dry cleaner shop's dry cleaning settings (D3, PORTAL-ADMIN §3.3): branch-scope Setting rows, sent to that
 * shop's till only. Every value is checked against the pack's limits first (DryCleanerSettings) and nothing is written
 * when one is wrong. Only values that differ from what the shop has (or, unset, from the default) are written. Audited
 * with the keys changed. Never `vertical.drycleaner`, never a shop that is not a dry cleaner.
 *
 * @return int the number of settings changed
 */
final class SaveDryCleanerSettings
{
    public function __construct(private readonly SaveTillSetting $settings, private readonly RecordAudit $audit, private readonly CurrentCompany $tenancy) {}

    /**
     * @param  array<string, mixed>  $values  key => value as the form sent it
     */
    public function handle(Company $company, Branch $shop, array $values): int
    {
        if ($shop->company_id !== $company->id || ! DryCleanerShops::isDryCleanerBranch($company->id, $shop->id)) {
            throw ValidationException::withMessages(['shop' => 'Choose one of your dry cleaner shops.']);
        }

        $defs = DryCleanerSettings::definitions();
        $clean = [];
        $errors = [];

        foreach ($values as $key => $value) {
            [$ok, $error] = DryCleanerSettings::clean((string) $key, $value);
            $error === null ? $clean[$key] = $ok : $errors["values.{$key}"] = $error;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $this->tenancy->runAs($company, fn (): int => DB::transaction(function () use ($company, $shop, $clean, $defs): int {
            $changed = [];

            foreach ($clean as $key => $value) {
                $stored = TillSetting::query()->whereKey(SyncRowIds::setting('branch', $shop->id, $key))->value('value');

                if ($value !== ($stored ?? $defs[$key]['default'])) {
                    $this->settings->handle($company, SettingScope::Branch, $shop, $key, $value);
                    $changed[$key] = ['from' => $stored, 'to' => $value];
                }
            }

            if ($changed !== []) {
                $this->audit->handle('drycleaning.settings_saved', $shop, null, null, ['shop' => $shop->name, 'changed' => $changed]);
            }

            return count($changed);
        }));
    }
}
