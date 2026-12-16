<?php

namespace App\Domain\Handheld\Queries;

use App\Domain\Handheld\Support\ShopProductFacts;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\TillData\Models\Category;
use App\Domain\TillData\Models\Department;
use App\Domain\TillData\Models\Product;
use App\Domain\TillData\Models\ProductBarcode;

/**
 * `GET /api/pda/products/{id}` and the reply of the product add / edit / archive calls (docs/pda-api.md §2.4): the list
 * row (the shop's price and stock) plus what the handheld's product form edits: department, category, VAT rate, unit,
 * age rule, stock tracking and every barcode. Archived products are shown too (to restore them).
 */
final class HandheldProductDetail
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Product $product, Branch $shop): array
    {
        $facts = new ShopProductFacts($shop, [$product->id]);
        $names = fn (string $model, ?string $id) => $id === null || $id === '' ? null : $model::query()->whereKey($id)->value('name');

        return [
            ...$facts->row($product),
            'brand' => $product->brand,
            'department_id' => $product->department_id,
            'department_name' => $names(Department::class, $product->department_id),
            'category_id' => $product->category_id,
            'category_name' => $names(Category::class, $product->category_id),
            'sub_category_id' => $product->sub_category_id,
            'sub_category_name' => $names(Category::class, $product->sub_category_id),
            'is_weighed' => (bool) $product->is_weighed,
            'age_rule' => $product->age_rule->value ?? 'none',
            'track_stock' => (bool) $product->track_stock,
            'archived_at' => $product->archived_at?->toIso8601ZuluString(),
            'barcodes' => ProductBarcode::query()->where('product_id', $product->id)->orderByDesc('is_primary')->orderBy('created_at')->orderBy('id')->get()
                ->map(fn (ProductBarcode $b) => [
                    'barcode' => $b->barcode,
                    'pack_qty' => (int) $b->pack_qty,
                    'is_primary' => (bool) $b->is_primary,
                    // A case / pack barcode belongs to one of the product's units; `null` = the base unit.
                    'unit_code' => $b->unit_code,
                ])->values()->all(),
        ];
    }
}
