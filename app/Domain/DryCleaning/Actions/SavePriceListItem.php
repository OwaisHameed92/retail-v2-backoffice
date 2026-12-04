<?php

namespace App\Domain\DryCleaning\Actions;

use App\Domain\Catalogue\Actions\SaveProduct;
use App\Domain\DryCleaning\Support\PriceListCatalogue;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Models\DryCleanItemDetail;
use App\Domain\TillData\Models\Product;
use App\Domain\TillData\Models\VatRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds or changes a price-list item (D3, PORTAL-ADMIN §3.1): an ordinary Product plus its DryCleanItemDetail, both
 * hub-owned, so every dry cleaner's till gets them in its next pull; the product first, its detail after it (the pull
 * feed's apply order). A new item is filed in the "Dry cleaning" department under its service's category
 * (PriceListCatalogue), stock-off, sold in pieces, at the department's VAT rate unless one is chosen. A changed
 * service moves the product to that service's category. Nothing is written when nothing changed. Audited.
 *
 * `$data`: name, service, piecesPerItem, price, expressPrice (null = the express upcharge applies), turnaroundDays,
 * expressTurnaroundDays (null = the shop's express default), pricedBy, needsHeatSeal, needsPhoto, vatRateId (optional).
 */
final class SavePriceListItem
{
    public function __construct(
        private readonly SaveProduct $products,
        private readonly PriceListCatalogue $catalogue,
        private readonly RecordAudit $audit,
        private readonly CurrentCompany $tenancy,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Company $company, ?string $productId, array $data): Product
    {
        return $this->tenancy->runAs($company, fn (): Product => DB::transaction(function () use ($productId, $data): Product {
            $product = $productId !== null ? Product::query()->find($productId) : null;

            if ($productId !== null && ($product === null || ! PriceListCatalogue::isItem($product))) {
                throw ValidationException::withMessages(['name' => 'This item is not on the dry cleaning price list.']);
            }

            $department = $this->catalogue->department();
            $category = $this->catalogue->category($department, (string) $data['service']);
            $chosen = (string) ($data['vatRateId'] ?? '');
            $vat = $chosen !== '' ? $chosen : ((string) $product?->vat_rate_id !== '' ? (string) $product?->vat_rate_id : $this->catalogue->vatRateId($department));

            if ($vat === null || ! VatRate::query()->whereKey($vat)->exists()) {
                throw ValidationException::withMessages(['vatRateId' => 'Set up a VAT rate first: the item needs one.']);
            }

            $saved = $this->products->handle($product, [
                'name' => trim((string) $data['name']),
                'department_id' => $department->id,
                'category_id' => $category->id,
                'vat_rate_id' => $vat,
                'sell_price' => Money::normalise($data['price']),
                ...($product === null ? ['track_stock' => false, 'unit_type' => 'pcs', 'unit_code' => 'PCS', 'is_active' => true] : []),
            ])->product;

            $this->detail($saved, $data);

            return $saved;
        }));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function detail(Product $product, array $data): void
    {
        $row = DryCleanItemDetail::withTrashed()->where('product_id', $product->id)->orderBy('deleted_at')->first();
        $created = $row === null;
        $row ??= (new DryCleanItemDetail)->forceFill(['product_id' => $product->id, 'sort_order' => (int) DryCleanItemDetail::query()->max('sort_order') + 1]);
        $before = $created ? null : self::snapshot($row);

        $row->forceFill([
            'service' => $data['service'],
            'pieces_per_item' => (int) $data['piecesPerItem'],
            'turnaround_days' => (int) $data['turnaroundDays'],
            'express_price' => ($data['expressPrice'] ?? null) === null || $data['expressPrice'] === '' ? null : Money::normalise($data['expressPrice']),
            'express_turnaround_days' => ($data['expressTurnaroundDays'] ?? null) === null || $data['expressTurnaroundDays'] === '' ? null : (int) $data['expressTurnaroundDays'],
            'priced_by' => $data['pricedBy'],
            'needs_heat_seal' => (bool) ($data['needsHeatSeal'] ?? false),
            'needs_photo' => (bool) ($data['needsPhoto'] ?? false),
            'deleted_at' => null,
        ]);

        if (! $created && ! $row->isDirty()) {
            return;
        }

        if (! $created) {
            $row->row_version = (int) $row->row_version + 1;
        }

        $row->save();
        $this->audit->handle($created ? 'drycleaning.item_added' : 'drycleaning.item_changed', $row, $before, self::snapshot($row), ['item' => $product->name]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function snapshot(DryCleanItemDetail $row): array
    {
        return [
            'service' => $row->getAttribute('service')?->value,
            'pieces' => (int) $row->pieces_per_item, 'turnaround' => (int) $row->turnaround_days,
            'express_price' => $row->express_price !== null ? Money::normalise($row->express_price) : null,
            'express_turnaround' => $row->express_turnaround_days, 'priced_by' => $row->getAttribute('priced_by')?->value,
            'heat_seal' => (bool) $row->needs_heat_seal, 'photo' => (bool) $row->needs_photo,
        ];
    }
}
