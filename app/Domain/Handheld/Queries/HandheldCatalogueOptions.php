<?php

namespace App\Domain\Handheld\Queries;

use App\Domain\Catalogue\Queries\CatalogueOptions;
use App\Domain\TillData\Enums\AgeRule;
use App\Domain\TillData\Models\Category;
use App\Domain\TillData\Models\Department;
use App\Domain\TillData\Models\VatRate;

/**
 * `GET /api/pda/catalogue-options` (docs/pda-api.md §2.4): the pick lists of the handheld's product form, from the
 * portal's own (CatalogueOptions): active departments, active categories and sub-categories (`parent_id` set), VAT
 * rates (the business default first) and age rules. Small enough to send whole; the app may keep them for the day.
 */
final class HandheldCatalogueOptions
{
    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function handle(): array
    {
        return [
            'departments' => Department::query()->where('is_active', true)->orderBy('position')->orderBy('name')
                ->get(['id', 'name', 'default_vat_rate_id'])
                ->map(fn (Department $d) => ['id' => $d->id, 'name' => (string) $d->name, 'default_vat_rate_id' => $d->default_vat_rate_id])->values()->all(),
            'categories' => Category::query()->where('is_active', true)->orderBy('position')->orderBy('name')
                ->get(['id', 'name', 'department_id', 'parent_category_id', 'default_vat_rate_id', 'age_rule_default'])
                ->map(fn (Category $c) => [
                    'id' => $c->id, 'name' => (string) $c->name, 'department_id' => $c->department_id, 'parent_id' => $c->parent_category_id,
                    'default_vat_rate_id' => $c->default_vat_rate_id, 'age_rule_default' => $c->age_rule_default->value ?? 'none',
                ])->values()->all(),
            'vat_rates' => VatRate::query()->orderByDesc('is_default')->orderByDesc('percentage')->get(['id', 'name', 'percentage', 'is_default'])
                ->map(fn (VatRate $v) => [
                    'id' => $v->id, 'name' => (string) $v->name, 'percentage' => (string) $v->percentage, 'is_default' => (bool) $v->is_default,
                ])->values()->all(),
            'age_rules' => array_map(fn (AgeRule $r) => ['value' => $r->value, 'label' => CatalogueOptions::ageRule($r)], AgeRule::cases()),
        ];
    }
}
