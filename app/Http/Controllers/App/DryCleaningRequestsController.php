<?php

namespace App\Http\Controllers\App;

use App\Domain\DryCleaning\Actions\CancelDryCleanRequest;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Queries\RequestList;
use App\Domain\DryCleaning\Support\DryCleaningAccess;
use App\Domain\DryCleaning\Support\DryCleanRequestRights;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\TillData\Models\DryCleanPortalRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Requests to the dry cleaner shops' tills (D5a, docs/drycleaner.md, drycleaner/REQUESTS.md). The list:
 * `drycleaning.view` (route); cancelling a waiting request: `drycleaning.manage` (route) and DryCleanRequestRights (a
 * one-shop manager only for their own shop; a disposal only the owner). Sending comes with each screen's own request
 * forms (D5b–D5e).
 */
class DryCleaningRequestsController extends Controller
{
    public function __construct(private readonly CurrentCompany $tenancy) {}

    public function index(DryCleaningRequest $request): Response
    {
        DryCleaningAccess::ensure($this->tenancy);
        $filters = $request->filters();

        return Inertia::render('app/drycleaning/requests', [
            ...RequestList::for($request, $filters, $this->tenancy),
            'filters' => $filters->toArray(),
            'canEditLists' => DryCleaningAccess::canEditLists($this->tenancy),
        ]);
    }

    public function cancel(string $portalRequest, CancelDryCleanRequest $cancel): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $shops = DryCleaningFilters::everyShop($this->tenancy)->shops;
        $row = DryCleanPortalRequest::query()->whereIn('branch_id', array_keys($shops))->find($portalRequest);

        abort_if($row === null, 404);
        abort_unless(DryCleanRequestRights::may($this->tenancy, (string) $row->branch_id, $row->action), 403);

        $done = $cancel->handle($this->tenancy->require(), $row->id);

        return back()->with('success', "{$done->reference} cancelled. The shop's till gets it at its next sync.");
    }
}
