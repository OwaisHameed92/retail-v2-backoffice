<?php

namespace App\Http\Controllers\App;

use App\Domain\DryCleaning\Actions\SaveCompensationTable;
use App\Domain\DryCleaning\Actions\SaveCustomerPrefs;
use App\Domain\DryCleaning\Support\DryCleaningAccess;
use App\Domain\Tenancy\CurrentCompany;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\DryCleaning\CompensationTableRequest;
use App\Http\Requests\App\DryCleaning\CustomerPrefsRequest;
use Illuminate\Http\RedirectResponse;

/**
 * The smaller company-wide dry cleaning lists (D3): the compensation table (PORTAL-ADMIN §3.8) and a customer's standing
 * preferences (§3.9). Hub-owned, sent to every dry cleaner's till. `drycleaning.manage` (route), never a one-shop user.
 */
class DryCleaningListsController extends Controller
{
    private const SYNCED = 'Your dry cleaner tills get it at their next sync.';

    public function __construct(private readonly CurrentCompany $tenancy) {}

    public function compensation(CompensationTableRequest $request, SaveCompensationTable $save): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $changed = $save->handle($this->tenancy->require(), $request->validated('bands'));

        return back()->with('success', $changed === 0 ? 'Nothing to save: no changes.' : 'Compensation table saved. '.self::SYNCED);
    }

    public function preferences(CustomerPrefsRequest $request, string $customer, SaveCustomerPrefs $save): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $changed = $save->handle($this->tenancy->require(), $customer, $request->validated());

        return back()->with('success', $changed ? 'Preferences saved. '.self::SYNCED : 'Nothing to save: no changes.');
    }
}
