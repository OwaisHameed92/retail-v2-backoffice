<?php

namespace App\Http\Controllers\App;

use App\Domain\DryCleaning\Actions\SendDryCleanRequest;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Requests\ShopRequestPayload;
use App\Domain\DryCleaning\Support\DryCleaningAccess;
use App\Domain\DryCleaning\Support\DryCleanRequestRights;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Requests from the Production and Alterations screens (D5c): plants and tailors (group b), alterations and the plant
 * send-out (group f). `drycleaning.manage` (route) and DryCleanRequestRights (a one-shop manager: their shop). The till
 * does it and answers on the Requests list.
 */
class DryCleaningShopRequestsController extends Controller
{
    public function __construct(private readonly CurrentCompany $tenancy) {}

    public function store(Request $request, SendDryCleanRequest $send): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $action = DryCleanPortalAction::tryFrom((string) $request->input('action'));

        if ($action === null || ! in_array($action, ShopRequestPayload::ACTIONS, true)) {
            throw ValidationException::withMessages(['action' => 'That request is not sent from this screen.']);
        }

        $filters = DryCleaningFilters::everyShop($this->tenancy);
        $built = ShopRequestPayload::build($action, $request->all(), $filters, CarbonImmutable::now('UTC'));
        abort_unless(DryCleanRequestRights::may($this->tenancy, $built['shop'], $action), 403);

        $sent = $send->handle(
            $this->tenancy->require(), $built['shop'], $action, $built['target'], $built['payload'], $built['basedOn'],
            (string) $request->user()?->name,
        );

        return back()->with('success', "{$sent->reference} sent to {$filters->shopName($built['shop'])}. The shop's till does it at its next sync; its answer shows under Requests.");
    }
}
