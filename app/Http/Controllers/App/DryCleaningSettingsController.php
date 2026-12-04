<?php

namespace App\Http\Controllers\App;

use App\Domain\DryCleaning\Actions\SaveDryCleanerSettings;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Queries\SettingsPage;
use App\Domain\DryCleaning\Support\DryCleaningAccess;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Enums\Ability;
use App\Domain\Tenancy\Models\Branch;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dry cleaning settings (D3, PORTAL-ADMIN §3.3), one dry cleaner shop at a time. Viewing: `drycleaning.view`;
 * changing: `drycleaning.manage` (route). The settings are the shop's own (branch scope), so a one-shop manager may
 * change their own shop's, never another's.
 */
class DryCleaningSettingsController extends Controller
{
    public function __construct(private readonly CurrentCompany $tenancy) {}

    public function show(DryCleaningRequest $request): Response
    {
        DryCleaningAccess::ensure($this->tenancy);
        $filters = $request->filters();

        return Inertia::render('app/drycleaning/settings', [
            ...SettingsPage::for($filters),
            'filters' => $filters->toArray(),
            'canEdit' => $this->tenancy->can(Ability::DryCleaningManage),
        ]);
    }

    public function update(Request $request, string $shop, SaveDryCleanerSettings $save): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $request->validate(['values' => ['required', 'array']]);
        abort_unless(array_key_exists($shop, DryCleaningFilters::everyShop($this->tenancy)->shops), 404);

        $changed = $save->handle($this->tenancy->require(), Branch::query()->findOrFail($shop), (array) $request->input('values'));

        return back()->with('success', $changed === 0 ? 'Nothing to save: no changes.' : "Saved {$changed} setting".($changed === 1 ? '' : 's').'. This shop\'s tills get them at their next sync.');
    }
}
