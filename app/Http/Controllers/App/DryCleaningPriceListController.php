<?php

namespace App\Http\Controllers\App;

use App\Domain\Catalogue\Actions\ArchiveProduct;
use App\Domain\Catalogue\Actions\RestoreProduct;
use App\Domain\DryCleaning\Actions\AddStarterPriceList;
use App\Domain\DryCleaning\Actions\SavePriceListItem;
use App\Domain\DryCleaning\Actions\SaveUpcharge;
use App\Domain\DryCleaning\Queries\PriceList;
use App\Domain\DryCleaning\Support\DryCleaningAccess;
use App\Domain\DryCleaning\Support\PriceListCatalogue;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\TillData\Models\Product;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use App\Http\Requests\App\DryCleaning\PriceListItemRequest;
use App\Http\Requests\App\DryCleaning\StarterListRequest;
use App\Http\Requests\App\DryCleaning\UpchargeRequest;
use App\Http\Requests\App\Setup\CompanyWideWriteRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The dry cleaning price list (D3, PORTAL-ADMIN §3.1–§3.2): items and upcharges, company-wide and hub-owned, so every
 * dry cleaner's till gets a change at its next sync. Viewing: `drycleaning.view`; changing: `drycleaning.manage`
 * (route) and never a one-shop user (CompanyWideWriteRequest). Items are archived, never deleted.
 */
class DryCleaningPriceListController extends Controller
{
    private const SYNCED = 'Your dry cleaner tills get it at their next sync.';

    public function __construct(private readonly CurrentCompany $tenancy) {}

    public function index(DryCleaningRequest $request): Response
    {
        DryCleaningAccess::ensure($this->tenancy);

        return Inertia::render('app/drycleaning/price-list', [...PriceList::for($request), 'canEdit' => DryCleaningAccess::canEditLists($this->tenancy)]);
    }

    public function storeItem(PriceListItemRequest $request, SavePriceListItem $save): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $product = $save->handle($this->tenancy->require(), null, $request->validated());

        return back()->with('success', "{$product->name} added to the price list. ".self::SYNCED);
    }

    public function updateItem(PriceListItemRequest $request, string $product, SavePriceListItem $save): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $saved = $save->handle($this->tenancy->require(), $product, $request->validated());

        return back()->with('success', "{$saved->name} saved. ".self::SYNCED);
    }

    public function archiveItem(CompanyWideWriteRequest $request, string $product, ArchiveProduct $archive): RedirectResponse
    {
        $archive->handle($this->item($product));

        return back()->with('success', 'Item archived: new tickets cannot use it. '.self::SYNCED);
    }

    public function restoreItem(CompanyWideWriteRequest $request, string $product, RestoreProduct $restore): RedirectResponse
    {
        $restore->handle($this->item($product));

        return back()->with('success', 'Item back on the price list. '.self::SYNCED);
    }

    public function storeUpcharge(UpchargeRequest $request, SaveUpcharge $save): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $upcharge = $save->handle($this->tenancy->require(), null, $request->validated());

        return back()->with('success', "{$upcharge->name} added. ".self::SYNCED);
    }

    public function updateUpcharge(UpchargeRequest $request, string $upcharge, SaveUpcharge $save): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $saved = $save->handle($this->tenancy->require(), $upcharge, $request->validated());

        return back()->with('success', "{$saved->name} saved. ".self::SYNCED);
    }

    public function starter(StarterListRequest $request, AddStarterPriceList $add): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $added = $add->handle($this->tenancy->require(), $request->boolean('withPrices'));

        return back()->with('success', $added['items'] + $added['upcharges'] === 0
            ? 'Nothing to add: every starter item and upcharge is already on your list.'
            : "Added {$added['items']} items and {$added['upcharges']} upcharges. ".self::SYNCED);
    }

    private function item(string $id): Product
    {
        DryCleaningAccess::ensure($this->tenancy);
        $product = Product::query()->find($id);
        abort_if($product === null || ! PriceListCatalogue::isItem($product), 404);

        return $product;
    }
}
