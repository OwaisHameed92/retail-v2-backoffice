<?php

namespace App\Domain\Handheld\Actions;

use App\Domain\Catalogue\Actions\SaveProduct;
use App\Domain\Catalogue\Data\SavedProduct;
use App\Domain\Handheld\Models\HandheldUser;
use App\Domain\Handheld\Support\PdaErrors;
use App\Domain\Shared\Exceptions\ApiException;
use App\Domain\Shared\Support\Money;
use App\Domain\TillData\Models\Category;
use App\Domain\TillData\Models\Department;
use App\Domain\TillData\Models\Product;
use App\Domain\TillData\Models\ProductBarcode;
use App\Domain\TillData\Models\VatRate;
use Illuminate\Validation\ValidationException;

/**
 * `POST /api/pda/products` and `PUT /api/pda/products/{id}` (owner 2026-12-16, docs/pda-api.md §2.4): a handheld adds a
 * product or changes its details through SaveProduct, the portal product form's own path. So the same checks apply
 * (department and category of this business and of each other, VAT rate, a barcode on one product only, a product
 * code used once), every till gets the change at its next sync, and `product.created` / `product.updated` is audited
 * as the handheld user.
 *
 * Only for a handheld user with `can_manage_products` (403 PRODUCT_CHANGE_NOT_ALLOWED). An archived product must be
 * restored first (422 PRODUCT_ARCHIVED).
 *
 * Add: what the app leaves out takes the portal's defaults — the VAT rate of the category, else of the department,
 * else the business's default rate; the category's age rule; sold per piece (`pcs`, unit code PCS; `kg` = KG and
 * weighed); stock tracked; cost 0. Edit: only the members sent change; prices go through the price and cost calls;
 * `add_barcodes` / `remove_barcodes` change the barcodes and keep the others as they are (case and pack barcodes too).
 * Errors are keyed as the request names its fields.
 */
final class SaveHandheldProduct
{
    /** Request member => product column. */
    private const COLUMNS = [
        'product_name' => 'name', 'product_code' => 'sku', 'brand' => 'brand', 'department_id' => 'department_id',
        'category_id' => 'category_id', 'sub_category_id' => 'sub_category_id', 'vat_rate_id' => 'vat_rate_id',
        'unit_type' => 'unit_type', 'unit_code' => 'unit_code', 'is_weighed' => 'is_weighed', 'age_rule' => 'age_rule',
        'track_stock' => 'track_stock', 'retail' => 'sell_price', 'cost' => 'cost_price',
    ];

    public function __construct(private readonly SaveProduct $save) {}

    /**
     * @param  array<string, mixed>  $input  PdaProductRequest::product()
     *
     * @throws ApiException|ValidationException
     */
    public function create(HandheldUser $user, array $input): SavedProduct
    {
        self::allowed($user);

        $attributes = $this->attributes($input);
        $category = Category::query()->find((string) $input['category_id']);
        $attributes['vat_rate_id'] ??= $category->default_vat_rate_id
            ?? Department::query()->whereKey((string) $input['department_id'])->value('default_vat_rate_id')
            ?? VatRate::query()->where('is_default', true)->value('id')
            ?? VatRate::query()->orderByDesc('percentage')->value('id');
        $attributes['age_rule'] ??= $category->age_rule_default->value ?? 'none';
        $attributes['unit_type'] ??= 'pcs';
        $attributes['unit_code'] ??= $attributes['unit_type'] === 'kg' ? 'KG' : 'PCS';
        $attributes['is_weighed'] ??= $attributes['unit_type'] === 'kg';
        $attributes['track_stock'] ??= true;
        $attributes['cost_price'] ??= '0';
        $attributes['sell_price'] = Money::normalise((string) $attributes['sell_price'], 2);

        $barcodes = [];
        $keys = [];

        foreach ($input['barcodes'] ?? [] as $i => $barcode) {
            $barcodes[] = ['barcode' => $barcode, 'pack_qty' => 1, 'is_primary' => $i === 0];
            $keys[] = "barcodes.{$i}";
        }

        return $this->save(null, $attributes, $barcodes, $keys);
    }

    /**
     * @param  array<string, mixed>  $input  PdaProductRequest::product()
     *
     * @throws ApiException|ValidationException
     */
    public function update(HandheldUser $user, Product $product, array $input): SavedProduct
    {
        self::allowed($user);

        if (! $product->is_active) {
            throw PdaErrors::productArchived('details');
        }

        $attributes = $this->attributes($input);

        if (array_key_exists('unit_type', $attributes)) {
            $kg = $attributes['unit_type'] === 'kg';
            $attributes['unit_code'] ??= $kg ? 'KG' : ($product->unit_code === 'KG' ? 'PCS' : $product->unit_code);
            $attributes['is_weighed'] ??= $kg;
        }

        [$barcodes, $keys] = $this->barcodeChanges($product, $input['add_barcodes'] ?? [], $input['remove_barcodes'] ?? []);

        return $this->save($product, $attributes, $barcodes, $keys);
    }

    /** @throws ApiException */
    public static function allowed(HandheldUser $user): void
    {
        if (! $user->can_manage_products) {
            throw PdaErrors::productChangeNotAllowed();
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function attributes(array $input): array
    {
        $attributes = [];

        foreach (self::COLUMNS as $member => $column) {
            if (array_key_exists($member, $input)) {
                $attributes[$column] = $input[$member];
            }
        }

        if (isset($attributes['unit_code'])) {
            $attributes['unit_code'] = mb_strtoupper((string) $attributes['unit_code']);
        }

        return $attributes;
    }

    /**
     * The product's barcodes after the change, as SaveProduct takes them (null = leave them as they are), and the
     * request key of each row (an added barcode's error names it).
     *
     * @param  list<string>  $add
     * @param  list<string>  $remove
     * @return array{0: list<array{id: string|null, barcode: string, pack_qty: int, is_primary: bool}>|null, 1: list<string>}
     *
     * @throws ValidationException
     */
    private function barcodeChanges(Product $product, array $add, array $remove): array
    {
        if ($add === [] && $remove === []) {
            return [null, []];
        }

        $existing = ProductBarcode::query()->where('product_id', $product->id)->orderByDesc('is_primary')->orderBy('created_at')->orderBy('id')->get();
        $on = $existing->pluck('barcode')->all();
        $errors = [];

        foreach ($remove as $i => $barcode) {
            if (! in_array($barcode, $on, true)) {
                $errors["remove_barcodes.{$i}"] = "Barcode {$barcode} is not on this product.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $rows = [];
        $keys = [];

        $base = [];   // row index => a barcode of the base unit (a single item, not a case or pack)

        foreach ($existing as $barcode) {
            if (! in_array($barcode->barcode, $remove, true)) {
                $base[count($rows)] = (int) $barcode->pack_qty === 1 && blank($barcode->unit_code) && blank($barcode->product_unit_id);
                $rows[] = ['id' => $barcode->id, 'barcode' => $barcode->barcode, 'pack_qty' => (int) $barcode->pack_qty, 'is_primary' => (bool) $barcode->is_primary];
                $keys[] = 'barcodes';
            }
        }

        foreach ($add as $i => $barcode) {
            if (! in_array($barcode, array_column($rows, 'barcode'), true)) {   // already on the product: nothing to add
                $base[count($rows)] = true;
                $rows[] = ['id' => null, 'barcode' => $barcode, 'pack_qty' => 1, 'is_primary' => false];
                $keys[] = "add_barcodes.{$i}";
            }
        }

        // The main barcode was removed: the first single-item barcode takes over (never a case barcode while there is one).
        if ($rows !== [] && ! in_array(true, array_column($rows, 'is_primary'), true)) {
            $rows[(int) (array_search(true, $base, true) ?: 0)]['is_primary'] = true;
        }

        return [$rows, $keys];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array{id?: string|null, barcode: string, pack_qty: int, is_primary: bool}>|null  $barcodes
     * @param  list<string>  $barcodeKeys
     *
     * @throws ValidationException
     */
    private function save(?Product $product, array $attributes, ?array $barcodes, array $barcodeKeys): SavedProduct
    {
        try {
            return $this->save->handle($product, $attributes, $barcodes);
        } catch (ValidationException $e) {
            $names = array_flip(self::COLUMNS);
            $errors = [];

            foreach ($e->errors() as $key => $messages) {
                if (preg_match('/^barcodes\.(\d+)\.barcode$/', $key, $m) === 1) {
                    $key = $barcodeKeys[(int) $m[1]] ?? 'barcodes';
                } else {
                    $key = $names[$key] ?? $key;
                }

                $errors[$key] = [...($errors[$key] ?? []), ...$messages];
            }

            throw ValidationException::withMessages($errors);
        }
    }
}
