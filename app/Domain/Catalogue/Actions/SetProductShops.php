<?php

namespace App\Domain\Catalogue\Actions;

use App\Domain\Catalogue\Support\ProductShops;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Models\Product;
use App\Domain\TillData\Sync\BranchDepartures;
use App\Domain\TillData\Sync\HubVersions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sets which shops sell a product, or many at once (ProductShops): null = every shop, or a list of the business's
 * shops.
 *
 * A shop that loses a product gets a `D` for it and for every row about it (barcodes, units, aliases…), children
 * first, through the shops-a-row-left table the pull already reads (BranchDepartures): its till drops them and the
 * other shops keep theirs. A shop that gains it gets the product and those rows again: they are queued for the next
 * pull version (sent to every shop that sells it, the same content again), and a shop that once pushed it may now be
 * sent it too. Products whose shops stay the same are left alone. Work goes in batches of 500 products, so a whole
 * department can be moved in one request.
 */
final class SetProductShops
{
    private const CHUNK = 500;

    public function __construct(private readonly RecordAudit $audit) {}

    /**
     * @param  list<string>|null  $shopIds  null = every shop
     *
     * @throws ValidationException
     */
    public function handle(Product $product, ?array $shopIds, string $key = 'shop_ids'): bool
    {
        return $this->many((string) $product->company_id, [(string) $product->id], $shopIds, $key) === 1;
    }

    /**
     * @param  list<string>  $productIds  products of the company
     * @param  list<string>|null  $shopIds  null = every shop
     * @return int products whose shops changed
     *
     * @throws ValidationException
     */
    public function many(string $companyId, array $productIds, ?array $shopIds, string $key = 'shop_ids'): int
    {
        $shops = DB::table('branches')->where('company_id', $companyId)->whereNull('deleted_at')->orderBy('name')->pluck('name', 'id')->all();
        $all = array_map('strval', array_keys($shops));
        sort($all);

        if ($shopIds !== null) {
            $shopIds = array_values(array_unique(array_map('strval', $shopIds)));
            sort($shopIds);

            if ($shopIds === []) {
                throw ValidationException::withMessages([$key => 'Choose at least one shop, or "Every shop".']);
            }

            if (array_diff($shopIds, $all) !== []) {
                throw ValidationException::withMessages([$key => 'Choose shops of this business.']);
            }
        }

        $changed = 0;
        $single = count($productIds) === 1 ? $productIds[0] : null;
        $before = null;

        foreach (array_chunk(array_values(array_unique($productIds)), self::CHUNK) as $chunk) {
            $current = ProductShops::forProducts($chunk);
            $removed = [];
            $added = [];
            $ids = [];

            foreach ($chunk as $id) {
                $before = $current[$id] ?? null;

                if ($before === $shopIds) {
                    continue;
                }

                $ids[] = $id;
                $had = $before ?? $all;
                $has = $shopIds ?? $all;

                if (($gone = array_values(array_diff($had, $has))) !== []) {
                    $removed[$id] = $gone;
                }

                if (($new = array_values(array_diff($has, $had))) !== []) {
                    $added[$id] = $new;
                }
            }

            if ($ids === []) {
                continue;
            }

            DB::transaction(function () use ($companyId, $ids, $shopIds, $removed, $added): void {
                DB::table(ProductShops::TABLE)->whereIn('product_id', $ids)->delete();

                if ($shopIds !== null) {
                    $now = now('UTC');
                    $rows = [];

                    foreach ($ids as $id) {
                        foreach ($shopIds as $shop) {
                            $rows[] = ['company_id' => $companyId, 'product_id' => $id, 'branch_id' => $shop, 'created_at' => $now, 'updated_at' => $now];
                        }
                    }

                    foreach (array_chunk($rows, self::CHUNK) as $part) {
                        DB::table(ProductShops::TABLE)->insert($part);
                    }
                }

                $rows = $this->rows($companyId, array_values(array_unique([...array_keys($removed), ...array_keys($added)])));
                $this->depart($companyId, $rows, $removed);
                $this->arrive($companyId, $rows, $added);
            });

            $changed += count($ids);
        }

        if ($changed > 0) {
            $name = fn (?array $list) => $list === null ? 'Every shop' : implode(', ', array_map(fn (string $id) => $shops[$id] ?? $id, $list));

            if ($single !== null) {
                $product = Product::withoutCompanyScope()->where('company_id', $companyId)->find($single);
                $this->audit->handle('product.shops_changed', $product, ['shops' => $name($before)], ['shops' => $name($shopIds)], ['name' => $product?->name], companyId: $companyId);
            } else {
                $this->audit->handle('product.shops_changed', Company::query()->find($companyId), null, ['shops' => $name($shopIds)], ['products' => $changed], companyId: $companyId);
            }
        }

        return $changed;
    }

    /**
     * Every pulled row about the products, children first and the products last: [entity, table, row id => product id].
     *
     * @param  list<string>  $productIds
     * @return list<array{0: string, 1: string, 2: array<string, string>}>
     */
    private function rows(string $companyId, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = [];

        foreach (array_reverse(HubVersions::entities()) as $def) {
            $column = ProductShops::column($def);

            if ($column === null) {
                continue;
            }

            $found = [];

            foreach (array_chunk($productIds, self::CHUNK) as $chunk) {
                foreach (DB::table($def->table)->where('company_id', $companyId)->whereIn($column, $chunk)->get(['id', $column]) as $row) {
                    $found[(string) $row->id] = (string) $row->{$column};
                }
            }

            if ($found !== []) {
                $rows[] = [$def->entity, $def->table, $found];
            }
        }

        return $rows;
    }

    /**
     * @param  list<array{0: string, 1: string, 2: array<string, string>}>  $rows
     * @param  array<string, list<string>>  $removed  product id => shops that lose it
     */
    private function depart(string $companyId, array $rows, array $removed): void
    {
        if ($removed === []) {
            return;
        }

        $at = now('UTC')->format('Y-m-d H:i:s');

        foreach ($rows as [$entity, , $found]) {
            $departures = [];

            foreach ($found as $id => $productId) {
                foreach ($removed[$productId] ?? [] as $shop) {
                    $departures[] = ['company_id' => $companyId, 'entity' => $entity, 'entity_id' => $id, 'branch_id' => $shop, 'from_branch_id' => '', 'hub_version' => null, 'departed_at' => $at];
                }
            }

            foreach (array_chunk($departures, self::CHUNK) as $chunk) {
                DB::table(BranchDepartures::TABLE)->upsert($chunk, ['entity', 'entity_id', 'branch_id'], ['company_id', 'from_branch_id', 'hub_version', 'departed_at']);
            }
        }
    }

    /**
     * @param  list<array{0: string, 1: string, 2: array<string, string>}>  $rows
     * @param  array<string, list<string>>  $added  product id => shops that gain it
     */
    private function arrive(string $companyId, array $rows, array $added): void
    {
        if ($added === []) {
            return;
        }

        $shops = array_values(array_unique(array_merge(...array_values($added))));

        foreach (array_reverse($rows) as [$entity, $table, $found]) {
            $ids = array_keys(array_filter($found, fn (string $productId) => isset($added[$productId])));

            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                DB::table(BranchDepartures::TABLE)->where('entity', $entity)->whereIn('entity_id', $chunk)->whereIn('branch_id', $shops)->delete();
                DB::table($table)->where('company_id', $companyId)->whereIn('id', $chunk)->update(['hub_version' => null]);
                // A shop that pushed the row itself is never sent it; it may no longer have it.
                DB::table($table)->where('company_id', $companyId)->whereIn('id', $chunk)->whereIn('origin_branch_id', $shops)->update(['origin_branch_id' => null]);
            }
        }
    }
}
