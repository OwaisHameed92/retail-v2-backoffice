<?php

namespace App\Http\Controllers\Api\Pda;

use App\Domain\Catalogue\Support\ProductShops;
use App\Domain\Handheld\Actions\SaveHandheldProduct;
use App\Domain\Handheld\Actions\SetHandheldProductArchived;
use App\Domain\Handheld\Queries\HandheldCatalogueOptions;
use App\Domain\Handheld\Queries\HandheldProductDetail;
use App\Domain\TillData\Models\Product;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateHandheldToken;
use App\Http\Requests\Api\Pda\PdaProductRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Handheld product add / edit / archive (owner 2026-12-16, docs/pda-api.md §2.4): the form's pick lists, one product
 * with what the form edits, add (201), edit the details, archive ("delete") and restore. Products are the business's
 * (company scope); another business's id is "not found". Writes answer `{success, message, type, data}` with the
 * product as `GET /api/pda/products/{id}` shows it, and `data.changed` false when nothing changed.
 */
class PdaProductController extends Controller
{
    public function __construct(private readonly HandheldProductDetail $detail) {}

    public function options(HandheldCatalogueOptions $options): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $options->handle()]);
    }

    public function show(Request $request, string $product): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->detail->handle(Product::query()->findOrFail($product), AuthenticateHandheldToken::shop($request))]);
    }

    public function store(PdaProductRequest $request, SaveHandheldProduct $save): JsonResponse
    {
        $shop = AuthenticateHandheldToken::shop($request);
        // Products per shop: in a business whose new products stay in their shop, one added here is this shop's.
        $saved = DB::transaction(function () use ($request, $save, $shop) {
            $saved = $save->create(AuthenticateHandheldToken::user($request), $request->product());

            if (ProductShops::scope((string) $shop->company_id) === ProductShops::SCOPE_SHOP) {
                ProductShops::limit((string) $shop->company_id, [(string) $saved->product->id], (string) $shop->id);
            }

            return $saved;
        });

        return $this->reply($request, $saved->product, true, 'product_created', "{$saved->product->name} added — the tills get it at their next sync.", 201);
    }

    public function update(PdaProductRequest $request, string $product, SaveHandheldProduct $save): JsonResponse
    {
        $saved = $save->update(AuthenticateHandheldToken::user($request), Product::query()->findOrFail($product), $request->product());
        $changed = $saved->changed !== [];

        return $this->reply($request, $saved->product, $changed, 'product_updated', $changed ? 'Product saved — the tills get the change at their next sync.' : 'No change — nothing to save.');
    }

    public function archive(Request $request, string $product, SetHandheldProductArchived $set): JsonResponse
    {
        $model = Product::query()->findOrFail($product);
        $changed = $set->handle(AuthenticateHandheldToken::user($request), $model, true);

        return $this->reply($request, $model, $changed, 'product_archived', $changed
            ? "{$model->name} archived — the tills stop offering it at their next sync. It can be restored."
            : "{$model->name} is already archived.");
    }

    public function restore(Request $request, string $product, SetHandheldProductArchived $set): JsonResponse
    {
        $model = Product::query()->findOrFail($product);
        $changed = $set->handle(AuthenticateHandheldToken::user($request), $model, false);

        return $this->reply($request, $model, $changed, 'product_restored', $changed
            ? "{$model->name} is active again — the tills offer it from their next sync."
            : "{$model->name} is already active.");
    }

    private function reply(Request $request, Product $product, bool $changed, string $type, string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'type' => $type,
            'data' => [...$this->detail->handle($product->refresh(), AuthenticateHandheldToken::shop($request)), 'changed' => $changed, 'is_synced' => false],
        ], $status);
    }
}
