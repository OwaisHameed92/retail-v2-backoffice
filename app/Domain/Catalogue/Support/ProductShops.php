<?php

namespace App\Domain\Catalogue\Support;

use App\Domain\TillData\Registry\EntityDefinition;
use App\Domain\TillData\Sync\SyncContext;
use Illuminate\Contracts\Database\Query\Builder as AnyBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Which shops sell a product (owner 2026-12-18; docs/DECISIONS.md "Products per shop"). A product with no
 * `product_shops` row is sold in every shop, as before; with rows, only in those shops. Only they get the product in
 * their pull, with everything about it (barcodes, units, aliases, suppliers, shop prices…: every hub-owned row with a
 * `product_id`), and the PDA and the portal's shop filter follow the same rule. Products stay one list per business:
 * a barcode is still unique in the business, so an item two shops sell is one product ticked for both.
 *
 * `companies.new_products_scope`: a product a till adds goes to every shop (`all`, the default) or only to the shop
 * that added it (`shop`). Changing a product's shops is SetProductShops.
 */
final class ProductShops
{
    public const TABLE = 'product_shops';

    public const SCOPE_ALL = 'all';

    public const SCOPE_SHOP = 'shop';

    /** The column naming the product in a pulled entity's table, or null when the entity is not about one product. */
    public static function column(EntityDefinition $def): ?string
    {
        if ($def->tenancy || ! $def->isHubOwned() || $def->copy !== null) {
            return null;
        }

        if ($def->entity === 'Product') {
            return 'id';
        }

        foreach ($def->fields as $field) {
            if ($field->column === 'product_id') {
                return 'product_id';
            }
        }

        return null;
    }

    /** Pull feed rows of an entity about a product: only those whose product this shop sells (or no product). */
    public static function visibleTo(Builder $query, EntityDefinition $def, string $branchId): Builder
    {
        $column = self::column($def);

        if ($column === null) {
            return $query;
        }

        $named = "{$def->table}.{$column}";

        return $query->where(fn (Builder $q) => $q->whereNull($named)->orWhere(fn (Builder $w) => self::soldIn($w, $branchId, $named)));
    }

    /**
     * Narrows a product query to the products a shop sells: no shop rows (every shop), or a row for this shop.
     *
     * @template TBuilder of AnyBuilder
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function soldIn(AnyBuilder $query, string $branchId, string $productColumn = 'products.id'): AnyBuilder
    {
        return $query->where(fn ($q) => $q
            ->whereNotExists(fn (Builder $s) => $s->selectRaw('1')->from(self::TABLE)->whereColumn(self::TABLE.'.product_id', $productColumn))
            ->orWhereExists(fn (Builder $s) => $s->selectRaw('1')->from(self::TABLE)->whereColumn(self::TABLE.'.product_id', $productColumn)->where(self::TABLE.'.branch_id', $branchId)));
    }

    /**
     * The shops a product is limited to, or null when it is sold in every shop.
     *
     * @return list<string>|null
     */
    public static function of(string $productId): ?array
    {
        $ids = DB::table(self::TABLE)->where('product_id', $productId)->orderBy('branch_id')->pluck('branch_id')->map(fn ($id) => (string) $id)->all();

        return $ids === [] ? null : $ids;
    }

    /**
     * Shops per product for a page of products (absent = every shop).
     *
     * @param  list<string>  $productIds
     * @return array<string, list<string>>
     */
    public static function forProducts(array $productIds): array
    {
        $map = [];

        foreach (array_chunk($productIds, 500) as $chunk) {
            foreach (DB::table(self::TABLE)->whereIn('product_id', $chunk)->orderBy('branch_id')->get(['product_id', 'branch_id']) as $row) {
                $map[(string) $row->product_id][] = (string) $row->branch_id;
            }
        }

        return $map;
    }

    public static function scope(string $companyId): string
    {
        return DB::table('companies')->where('id', $companyId)->value('new_products_scope') === self::SCOPE_SHOP ? self::SCOPE_SHOP : self::SCOPE_ALL;
    }

    /**
     * A till push wrote products (EntityWriter): in a `shop` business, a product new to the portal is sold only in the
     * shop that added it. A product that was already here keeps its shops.
     *
     * @param  array<string, array<string, mixed>>  $before  the stored rows, by id
     * @param  array<string, array<string, mixed>>  $written  the rows written, by id
     */
    public static function fromPush(EntityDefinition $def, SyncContext $context, array $before, array $written): void
    {
        if ($def->entity !== 'Product') {
            return;
        }

        $new = array_values(array_filter(array_keys($written), fn ($id) => ! isset($before[$id])));

        if ($new !== [] && self::scope($context->companyId) === self::SCOPE_SHOP) {
            self::limit($context->companyId, array_map('strval', $new), $context->branchId);
        }

        // A product moved to another department or category: both the old and the new one may change for a shop.
        $groups = ShopGroups::ofProducts($context->companyId, array_map('strval', array_keys($written)));

        foreach ($before as $row) {
            $groups['Department'][] = (string) ($row['department_id'] ?? '');
            $groups['Category'][] = (string) ($row['category_id'] ?? '');
            $groups['Category'][] = (string) ($row['sub_category_id'] ?? '');
        }

        ShopGroups::refresh($context->companyId, $groups);
    }

    /**
     * The shops chosen, checked: null = every shop; otherwise one or more open shops of the business, sorted.
     *
     * @param  list<string>|null  $shopIds
     * @return list<string>|null
     *
     * @throws ValidationException
     */
    public static function check(string $companyId, ?array $shopIds, string $key = 'shop_ids'): ?array
    {
        if ($shopIds === null) {
            return null;
        }

        $all = DB::table('branches')->where('company_id', $companyId)->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (string) $id)->all();
        $shopIds = array_values(array_unique(array_map('strval', $shopIds)));
        sort($shopIds);

        if ($shopIds === []) {
            throw ValidationException::withMessages([$key => 'Choose at least one shop, or "Every shop".']);
        }

        if (array_diff($shopIds, $all) !== []) {
            throw ValidationException::withMessages([$key => 'Choose shops of this business.']);
        }

        return $shopIds;
    }

    /**
     * Limits brand-new products to one shop (a till push or a PDA add in a `shop` business, or a CSV import for chosen shops). Nothing to send: the
     * product has not been pulled by any shop yet.
     *
     * @param  list<string>  $productIds
     */
    public static function limit(string $companyId, array $productIds, string $branchId): void
    {
        $now = now('UTC');

        foreach (array_chunk($productIds, 500) as $chunk) {
            DB::table(self::TABLE)->insertOrIgnore(array_map(fn (string $id) => [
                'company_id' => $companyId, 'product_id' => $id, 'branch_id' => $branchId, 'created_at' => $now, 'updated_at' => $now,
            ], $chunk));
        }

        ShopGroups::refresh($companyId, ShopGroups::ofProducts($companyId, $productIds));
    }
}
