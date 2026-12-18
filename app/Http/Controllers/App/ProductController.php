<?php

namespace App\Http\Controllers\App;

use App\Domain\Catalogue\Actions\ArchiveProduct;
use App\Domain\Catalogue\Actions\RestoreProduct;
use App\Domain\Catalogue\Actions\SaveProduct;
use App\Domain\Catalogue\Actions\SetProductShops;
use App\Domain\Catalogue\Queries\CatalogueOptions;
use App\Domain\Catalogue\Queries\ProductForm;
use App\Domain\Catalogue\Queries\ProductList;
use App\Domain\Catalogue\Support\ProductShops;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Enums\Ability;
use App\Domain\TillData\Models\Product;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\ProductShopsRequest;
use App\Http\Requests\App\SaveProductRequest;
use App\Http\Requests\App\Setup\CompanyWideWriteRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Products of the tenant portal (module 4.2): list (`catalogue.view`), create / edit / archive / restore
 * (`catalogue.manage`: owner and manager). Products are hub-owned: every save reaches every till at its next pull.
 * Everything runs in the current company's scope: another business's product is simply not found.
 */
class ProductController extends Controller
{
    public function __construct(private readonly CurrentCompany $tenancy) {}

    public function index(Request $request): Response
    {
        return Inertia::render('app/products/index', [
            ...ProductList::for($request),
            'options' => CatalogueOptions::all(),
            'canManage' => $this->canManage(),
        ]);
    }

    public function create(CompanyWideWriteRequest $request): Response
    {
        return Inertia::render('app/products/form', [...ProductForm::for(null), 'canManage' => true]);
    }

    public function store(SaveProductRequest $request, SaveProduct $save, SetProductShops $shops): RedirectResponse
    {
        $saved = DB::transaction(function () use ($request, $save, $shops) {
            $saved = $save->handle(null, $request->productAttributes(), $request->barcodes(), $request->units());
            $shops->handle($saved->product, $request->shopIds());

            return $saved;
        });

        return redirect()->route('app.products.show', $saved->product->id)
            ->with('success', "{$saved->product->name} added. Your tills get it at their next sync.");
    }

    public function show(string $product): Response
    {
        return Inertia::render('app/products/form', [
            ...ProductForm::for(Product::query()->findOrFail($product)),
            'canManage' => $this->canManage(),
        ]);
    }

    public function update(SaveProductRequest $request, string $product, SaveProduct $save, SetProductShops $shops): RedirectResponse
    {
        $model = Product::query()->findOrFail($product);
        [$saved, $moved] = DB::transaction(fn () => [
            $save->handle($model, $request->productAttributes(), $request->barcodes(), $request->units()),
            $request->hasShops() && $shops->handle($model, $request->shopIds()),
        ]);

        return back()->with('success', $saved->changed === [] && ! $moved ? 'Nothing to save: no changes.' : 'Product saved. Your tills get the change at their next sync.');
    }

    /**
     * Products per shop (owner 2026-12-18): the shops of every product the list's filters match (all pages).
     */
    public function shops(ProductShopsRequest $request, SetProductShops $shops): RedirectResponse
    {
        $ids = ProductList::ids($request);

        if ($ids === []) {
            return back()->with('error', 'No products match these filters.');
        }

        $changed = $shops->many((string) $this->tenancy->id(), $ids, $request->shopIds());
        $where = $request->shopIds() === null ? 'every shop' : (count($request->shopIds()) === 1 ? 'one shop' : count($request->shopIds()).' shops');

        return back()->with('success', $changed === 0
            ? 'Nothing to change: those products were already sold there.'
            : number_format($changed).' '.($changed === 1 ? 'product is' : 'products are')." now sold in {$where}. Tills get the change at their next sync.");
    }

    /** Where a product a till adds goes: every shop, or only the shop that added it. */
    public function newProductsScope(CompanyWideWriteRequest $request, RecordAudit $audit): RedirectResponse
    {
        $scope = $request->validate(['scope' => ['required', Rule::in([ProductShops::SCOPE_ALL, ProductShops::SCOPE_SHOP])]])['scope'];
        $company = $this->tenancy->require();
        $before = ProductShops::scope($company->id);

        if ($before !== $scope) {
            $company->forceFill(['new_products_scope' => $scope])->save();
            $audit->handle('catalogue.new_products_scope_changed', $company, ['new_products_scope' => $before], ['new_products_scope' => $scope], [], null, $company->id);
        }

        return back()->with('success', $scope === ProductShops::SCOPE_SHOP
            ? 'New products added on a till now stay in that shop.'
            : 'New products added on a till now go to every shop.');
    }

    public function archive(CompanyWideWriteRequest $request, string $product, ArchiveProduct $archive): RedirectResponse
    {
        $model = $archive->handle(Product::query()->findOrFail($product));

        return back()->with('success', "{$model->name} archived. Tills stop offering it at their next sync.");
    }

    public function restore(CompanyWideWriteRequest $request, string $product, RestoreProduct $restore): RedirectResponse
    {
        $model = $restore->handle(Product::query()->findOrFail($product));

        return back()->with('success', "{$model->name} is active again.");
    }

    /** Catalogue changes reach every shop: a one-shop user may look only (module 4.3 owner decision). */
    private function canManage(): bool
    {
        return $this->tenancy->can(Ability::CatalogueManage) && $this->tenancy->restrictedBranchId() === null;
    }
}
