<?php

namespace App\Domain\Catalogue\Queries;

use App\Domain\Catalogue\Import\ImportColumns;
use App\Domain\Shared\Support\CsvText;
use App\Domain\TillData\Models\Category;
use App\Domain\TillData\Models\Department;
use App\Domain\TillData\Models\Product;
use App\Domain\TillData\Models\ProductBarcode;
use App\Domain\TillData\Models\VatRate;

/**
 * The business's products as a CSV the product import reads back: the import template's columns in its order, one row
 * per product. So a catalogue can be backed up, edited in a spreadsheet and imported again, or imported into another
 * business (e.g. a new one of the same owner).
 *
 * - Barcode: the product's single-unit barcode (the primary one first). Other barcodes, case barcodes and pack sizes
 *   are not in the import's columns, so they are left out.
 * - VAT: the percentage (20, 5, 0), which the import matches in any business, not this business's own codes.
 * - Sell price: the business price. Shop prices, promotions, suppliers, stock and variants are not part of it.
 * - Archived products are included with Active "no".
 * - Text cells that a spreadsheet would run as a formula are written safely (CsvText); the import reads them back.
 */
final class ProductCsvExport
{
    private const CHUNK = 1000;

    /**
     * Writes the header and every product of the current business to `$out`; returns the number of products.
     *
     * @param  resource  $out
     */
    public function write($out): int
    {
        fputcsv($out, array_map(fn (array $field) => $field['label'], ImportColumns::fields()), ',', '"', '');

        $departments = Department::query()->withTrashed()->pluck('name', 'id')->all();
        $categories = Category::query()->withTrashed()->pluck('name', 'id')->all();
        $vat = VatRate::query()->withTrashed()->pluck('percentage', 'id')->all();
        $count = 0;

        Product::query()->orderBy('id')->chunkById(self::CHUNK, function ($products) use ($out, $departments, $categories, $vat, &$count) {
            $barcodes = [];

            foreach (ProductBarcode::query()->whereIn('product_id', $products->modelKeys())->where('pack_qty', 1)
                ->orderByDesc('is_primary')->orderBy('created_at')->get(['product_id', 'barcode']) as $barcode) {
                $barcodes[$barcode->product_id] ??= $barcode->barcode;
            }

            foreach ($products as $product) {
                /** @var Product $product */
                fputcsv($out, $this->row($product, $barcodes[$product->id] ?? '', $departments, $categories, $vat), ',', '"', '');
                $count++;
            }
        });

        return $count;
    }

    /**
     * In ImportColumns::FIELDS order.
     *
     * @param  array<string, string>  $departments
     * @param  array<string, string>  $categories
     * @param  array<string, string>  $vat
     * @return list<string>
     */
    private function row(Product $product, string $barcode, array $departments, array $categories, array $vat): array
    {
        $row = [
            'barcode' => $barcode,
            'sku' => CsvText::safe($product->sku ?? ''),
            'name' => CsvText::safe($product->name),
            'short_name' => CsvText::safe($product->short_name === $product->name ? '' : $product->short_name),
            'brand' => CsvText::safe($product->brand ?? ''),
            'description' => CsvText::safe($product->description ?? ''),
            'department' => CsvText::safe($departments[$product->department_id] ?? ''),
            'category' => CsvText::safe($categories[$product->category_id] ?? ''),
            'vat' => isset($vat[$product->vat_rate_id]) ? self::number((string) $vat[$product->vat_rate_id]) : '',
            'sell_price' => (string) $product->sell_price,
            'cost_price' => (string) $product->cost_price,
            'unit_code' => CsvText::safe($product->unit_code),
            'age_rule' => $product->age_rule->value ?? 'none',
            'track_stock' => $product->track_stock ? 'yes' : 'no',
            'min_stock_qty' => $product->min_stock_qty === null ? '' : self::number($product->min_stock_qty),
            'reorder_qty' => $product->reorder_qty === null ? '' : self::number($product->reorder_qty),
            'is_active' => $product->is_active && $product->archived_at === null ? 'yes' : 'no',
        ];

        return array_map(fn (string $field) => $row[$field], array_keys(ImportColumns::FIELDS));
    }

    /** "20.0000" → "20", "2.5000" → "2.5". */
    private static function number(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
