<?php

namespace App\Domain\Catalogue\Support;

use App\Domain\TillData\Registry\EntityDefinition;
use App\Domain\TillData\Sync\BranchDepartures;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Products per shop, on push: a till may change only the products, departments and categories its own shop sees.
 *
 * Asian Supermarket, 2026-12-22: Vape Hub's till still showed three of Asian's categories (VEGETABLE, ONLY FRUIT,
 * G/K) and archived them there; the push archived them for the whole business, so they left Asian's tills too. A
 * department, category, product (or a row about a product: barcode, price history…) is one row for the business, so
 * a change from a shop that does not see it (ProductShops::soldIn, ShopGroups::visible) is kept out: the push records
 * a sync conflict and the till gets a `D` again so the row leaves it. New rows, rows the shop sees, and every
 * business that never limits a product are not affected.
 */
final class ShopEdits
{
    /**
     * Existing rows of this entity the shop does not see.
     *
     * @param  list<string>  $ids  ids already stored for the company
     * @return array<string, true>
     */
    public static function notThisShop(EntityDefinition $def, string $companyId, string $branchId, array $ids): array
    {
        if ($ids === [] || ! self::applies($def) || ! ShopGroups::used($companyId)) {
            return [];
        }

        $query = DB::table($def->table)->where('company_id', $companyId)->whereIn('id', $ids);
        $sees = match (true) {
            isset(ShopGroups::ENTITIES[$def->entity]) => ShopGroups::visible($query, $def->entity, $branchId),
            $def->entity === 'Product' => ProductShops::soldIn($query, $branchId, "{$def->table}.id"),
            default => ProductShops::visibleTo($query, $def, $branchId),
        };
        $seen = array_flip($sees->pluck('id')->map(fn ($id) => (string) $id)->all());

        return array_fill_keys(array_values(array_filter($ids, fn (string $id) => ! isset($seen[$id]))), true);
    }

    /**
     * Departments or categories another shop also sells products in (a product of it limited to another shop, or
     * sold in every shop). One shop's till may not archive or delete these for the business.
     *
     * Asian Supermarket, 2026-12-24: 1st STOP sells one product of Asian's VEGETABLE (A1 CURRY LEAF), so it sees
     * that category; its till archived it and the push archived it for Asian too, again and again.
     *
     * @param  list<string>  $ids  ids already stored for the company
     * @return array<string, true>
     */
    public static function usedByOtherShops(EntityDefinition $def, string $companyId, string $branchId, array $ids): array
    {
        if ($ids === [] || ! isset(ShopGroups::ENTITIES[$def->entity]) || ! ShopGroups::used($companyId)) {
            return [];
        }

        $columns = $def->entity === 'Department' ? ['department_id'] : ['category_id', 'sub_category_id'];
        $shared = [];

        foreach (array_chunk($ids, 500) as $chunk) {
            $products = DB::table('products')->where('company_id', $companyId)->whereNull('deleted_at')
                ->where(function (Builder $q) use ($columns, $chunk) {
                    foreach ($columns as $column) {
                        $q->orWhereIn($column, $chunk);
                    }
                })
                ->where(fn (Builder $q) => $q
                    ->whereNotExists(fn (Builder $s) => $s->selectRaw('1')->from(ProductShops::TABLE)->whereColumn(ProductShops::TABLE.'.product_id', 'products.id'))
                    ->orWhereExists(fn (Builder $s) => $s->selectRaw('1')->from(ProductShops::TABLE)->whereColumn(ProductShops::TABLE.'.product_id', 'products.id')->where(ProductShops::TABLE.'.branch_id', '!=', $branchId)));

            foreach ($products->get($columns) as $row) {
                foreach ($columns as $column) {
                    $shared[(string) $row->{$column}] = true;
                }
            }
        }

        return array_intersect_key($shared, array_flip($ids));
    }

    /**
     * The shop's till gets a `D` for these rows again (at its next pull), so they leave it.
     *
     * @param  list<string>  $ids
     */
    public static function sendBack(EntityDefinition $def, string $companyId, string $branchId, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $at = now('UTC')->format('Y-m-d H:i:s');
        DB::table(BranchDepartures::TABLE)->upsert(
            array_map(fn (string $id) => ['company_id' => $companyId, 'entity' => $def->entity, 'entity_id' => $id, 'branch_id' => $branchId, 'from_branch_id' => '', 'hub_version' => null, 'departed_at' => $at], $ids),
            ['entity', 'entity_id', 'branch_id'],
            ['company_id', 'from_branch_id', 'hub_version', 'departed_at'],
        );
    }

    private static function applies(EntityDefinition $def): bool
    {
        return isset(ShopGroups::ENTITIES[$def->entity]) || $def->entity === 'Product' || ProductShops::column($def) !== null;
    }
}
