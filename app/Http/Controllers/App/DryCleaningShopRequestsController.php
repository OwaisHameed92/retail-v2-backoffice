<?php

namespace App\Http\Controllers\App;

use App\Domain\DryCleaning\Actions\SendDryCleanRequest;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Requests\ClaimRequestPayload;
use App\Domain\DryCleaning\Requests\InvoiceRequestPayload;
use App\Domain\DryCleaning\Requests\ShopRequestPayload;
use App\Domain\DryCleaning\Requests\UncollectedRequestPayload;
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
 * Requests from the Production and Alterations screens (D5c: plants and tailors, group b; alterations and the plant
 * send-out, group f), the Accounts screen (D5d: invoices, group c), the Claims screen and the ticket page (D5d: a
 * claim, group d), the Uncollected screen and the ticket page (D5e: uncollected goods, group e; disposing: owner only).
 * `drycleaning.manage` (route) and DryCleanRequestRights (a one-shop manager: their shop). The till does it and answers
 * on the Requests list.
 */
class DryCleaningShopRequestsController extends Controller
{
    public function __construct(private readonly CurrentCompany $tenancy) {}

    public function store(Request $request, SendDryCleanRequest $send): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $action = DryCleanPortalAction::tryFrom((string) $request->input('action'));

        $filters = DryCleaningFilters::everyShop($this->tenancy);
        $now = CarbonImmutable::now('UTC');
        $built = match (true) {
            $action === null => throw ValidationException::withMessages(['action' => 'That request is not sent from this screen.']),
            in_array($action, ShopRequestPayload::ACTIONS, true) => ShopRequestPayload::build($action, $request->all(), $filters, $now),
            in_array($action, InvoiceRequestPayload::ACTIONS, true) => InvoiceRequestPayload::build($action, $request->all(), $filters),
            in_array($action, ClaimRequestPayload::ACTIONS, true) => ClaimRequestPayload::build($action, $request->all(), $filters, $now),
            in_array($action, UncollectedRequestPayload::ACTIONS, true) => UncollectedRequestPayload::build($action, $request->all(), $filters, $now),
            default => throw ValidationException::withMessages(['action' => 'That request is not sent from this screen.']),
        };
        abort_unless(DryCleanRequestRights::may($this->tenancy, $built['shop'], $action), 403);

        $sent = $send->handle(
            $this->tenancy->require(), $built['shop'], $action, $built['target'], $built['payload'], $built['basedOn'],
            (string) $request->user()?->name,
        );

        return back()->with('success', "{$sent->reference} sent to {$filters->shopName($built['shop'])}. The shop's till does it at its next sync; its answer shows under Requests.");
    }
}
