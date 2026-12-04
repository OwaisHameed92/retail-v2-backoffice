<?php

namespace App\Domain\DryCleaning\Support;

use App\Domain\Catalogue\Actions\SaveCategory;
use App\Domain\Catalogue\Actions\SaveDepartment;
use App\Domain\TillData\Models\Category;
use App\Domain\TillData\Models\Department;
use App\Domain\TillData\Models\DryCleanItemDetail;
use App\Domain\TillData\Models\Product;
use App\Domain\TillData\Models\VatRate;

/**
 * Where a price-list item lives in the catalogue, the way the till files it (PORTAL-ADMIN §3.1 "Adding an item"):
 *
 * 1. The department "Dry cleaning", hidden from the till's tiles (items are sold through tickets), colour #1F7A8C: the one
 *    the price list already uses, else a live department of that name, else a new one.
 * 2. Inside it, a category per service, named as the till names services ("Dry clean", "Laundry"…), made when missing.
 * 3. The VAT rate: the department's default, else the business's default rate, else code A.
 *
 * Call inside the company scope (the catalogue models are tenant models).
 */
final class PriceListCatalogue
{
    public const DEPARTMENT = 'Dry cleaning';

    public const COLOUR = '#1F7A8C';

    public function __construct(private readonly SaveDepartment $departments, private readonly SaveCategory $categories) {}

    public function department(): Department
    {
        $used = DryCleanItemDetail::query()->join('products', 'products.id', '=', 'dry_clean_item_details.product_id')
            ->whereNotNull('products.department_id')->orderBy('dry_clean_item_details.created_at')->value('products.department_id');
        $department = $used !== null ? Department::query()->find($used) : null;
        $department ??= Department::query()->whereRaw('lower(name) = ?', [mb_strtolower(self::DEPARTMENT)])->orderBy('created_at')->first();

        return $department ?? $this->departments->handle(null, [
            'name' => self::DEPARTMENT, 'colour_hex' => self::COLOUR, 'is_visible_on_till' => false, 'show_in_report' => true,
            'is_active' => true, 'default_vat_rate_id' => self::defaultVatRateId(),
        ]);
    }

    public function category(Department $department, string $service): Category
    {
        $name = DryCleaningServices::ALL[$service]['category'] ?? DryCleaningServices::ALL['other']['category'];
        $found = Category::query()->where('department_id', $department->id)->whereNull('parent_category_id')
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])->orderBy('created_at')->first();

        return $found ?? $this->categories->handle(null, [
            'department_id' => $department->id, 'name' => $name, 'colour_hex' => self::COLOUR, 'is_visible_on_till' => true,
            'is_active' => true, 'default_vat_rate_id' => $department->default_vat_rate_id,
        ]);
    }

    /** The department's default VAT rate, else the business's default, else code A; null when none is set up. */
    public function vatRateId(Department $department): ?string
    {
        $id = (string) $department->default_vat_rate_id;

        return $id !== '' && VatRate::query()->whereKey($id)->exists() ? $id : self::defaultVatRateId();
    }

    /** A product of the price list: it has a dry cleaning detail. */
    public static function isItem(Product $product): bool
    {
        return DryCleanItemDetail::query()->where('product_id', $product->id)->exists();
    }

    private static function defaultVatRateId(): ?string
    {
        $rate = VatRate::query()->where('is_default', true)->orderBy('created_at')->first()
            ?? VatRate::query()->where('code', 'A')->orderBy('created_at')->first();

        return $rate?->id;
    }
}
