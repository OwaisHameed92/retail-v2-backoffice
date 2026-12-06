<?php

namespace App\Http\Controllers\App;

use App\Domain\DryCleaning\Actions\SaveAccountPriceList;
use App\Domain\DryCleaning\Actions\SaveDryCleanAccount;
use App\Domain\DryCleaning\Queries\AccountsPage;
use App\Domain\DryCleaning\Support\DryCleaningAccess;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Enums\Ability;
use App\Domain\TillData\Models\Customer;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\DryCleaning\AccountPriceListRequest;
use App\Http\Requests\App\DryCleaning\DryCleanAccountRequest;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Business accounts (D3, PORTAL-ADMIN §3.6): accounts and their price lists (company-wide, hub-owned, sent to every dry
 * cleaner's till) and the account invoices (read only). Viewing: `drycleaning.view`; changing: `drycleaning.manage`
 * (route), never a one-shop user (CompanyWideWriteRequest).
 */
class DryCleaningAccountsController extends Controller
{
    private const SYNCED = 'Your dry cleaner tills get it at their next sync.';

    public function __construct(private readonly CurrentCompany $tenancy) {}

    public function index(DryCleaningRequest $request): Response
    {
        DryCleaningAccess::ensure($this->tenancy);
        $filters = $request->filters();

        return Inertia::render('app/drycleaning/accounts', [
            ...AccountsPage::for($request, $filters),
            'filters' => $filters->toArray(),
            'canEdit' => DryCleaningAccess::canEditLists($this->tenancy),
            // D5d: may ask a shop's till to make, issue, e-mail, void or check an invoice (a one-shop manager: their shop's).
            'canRequest' => $this->tenancy->can(Ability::DryCleaningManage),
        ]);
    }

    public function storeAccount(DryCleanAccountRequest $request, SaveDryCleanAccount $save): RedirectResponse
    {
        return $this->account($request, null, $save);
    }

    public function updateAccount(DryCleanAccountRequest $request, string $account, SaveDryCleanAccount $save): RedirectResponse
    {
        return $this->account($request, $account, $save);
    }

    public function storePriceList(AccountPriceListRequest $request, SaveAccountPriceList $save): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $list = $save->handle($this->tenancy->require(), null, $request->validated());

        return back()->with('success', "Price list {$list->name} added. ".self::SYNCED);
    }

    public function updatePriceList(AccountPriceListRequest $request, string $list, SaveAccountPriceList $save): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $saved = $save->handle($this->tenancy->require(), $list, $request->validated());

        return back()->with('success', "Price list {$saved->name} saved. ".self::SYNCED);
    }

    private function account(DryCleanAccountRequest $request, ?string $id, SaveDryCleanAccount $save): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $account = $save->handle($this->tenancy->require(), $id, $request->validated());
        $name = Customer::query()->whereKey($account->customer_id)->value('name');

        return back()->with('success', "Account for {$name} saved. ".self::SYNCED);
    }
}
