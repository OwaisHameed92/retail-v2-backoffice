<?php

namespace App\Domain\Catalogue\Support;

use App\Domain\TillData\Registry\EntityDefinition;
use App\Domain\TillData\Sync\BranchDepartures;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Departments and categories per shop, worked out from the products (owner 2026-12-18, Asian Supermarket: the second
 * shop's till showed every department of the main shop). A shop's till gets a department or category only when it has
 * a product that shop sells, or when no product uses it yet (a new, empty one goes everywhere, as before). Nothing to
 * set: a business that never limits a product to some shops is not affected at all.
 *
 * The pull filters with visibleTo(). refresh() keeps the tills in step when that changes (a product limited to some
 * shops, moved to another department, or added in one shop): a shop that no longer sees one gets a `D` through
 * sync_branch_departures, a shop that sees it again gets it again.
 */
final class ShopGroups
{
    /** @var array<string, string> entity => table */
    public const ENTITIES = ['Department' => 'departments', 'Category' => 'categories'];

    /** Pull feed rows of a department or category: only those this shop should see (see the class comment). */
    public static function visibleTo(Builder $query, EntityDefinition $def, string $companyId, string $branchId): Builder
    {
        if (! isset(self::ENTITIES[$def->entity]) || ! self::used($companyId)) {
            return $query;
        }

        return self::visible($query, $def->entity, $branchId);
    }

    /**
     * Departments ($entity Department) or categories narrowed to those a shop should see.
     *
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query  over the entity's table
     * @return TBuilder
     */
    public static function visible(Builder $query, string $entity, string $branchId): Builder
    {
        $table = self::ENTITIES[$entity];
        $columns = $entity === 'Department' ? ['department_id'] : ['category_id', 'sub_category_id'];
        $uses = fn (Builder $p, string $column) => $p->selectRaw('1')->from('products')
            ->whereColumn('products.company_id', "{$table}.company_id")->whereColumn("products.{$column}", "{$table}.id")->whereNull('products.deleted_at');

        return $query->where(function (Builder $q) use ($columns, $uses, $branchId) {
            $q->where(function (Builder $none) use ($columns, $uses) {
                foreach ($columns as $column) {
                    $none->whereNotExists(fn (Builder $p) => $uses($p, $column));
                }
            });

            foreach ($columns as $column) {
                $q->orWhereExists(fn (Builder $p) => ProductShops::soldIn($uses($p, $column), $branchId));
            }
        });
    }

    /**
     * The departments and categories of these products (as stored now).
     *
     * @param  list<string>  $productIds
     * @return array{Department: list<string>, Category: list<string>}
     */
    public static function ofProducts(string $companyId, array $productIds): array
    {
        $groups = ['Department' => [], 'Category' => []];

        foreach (array_chunk($productIds, 500) as $chunk) {
            foreach (DB::table('products')->where('company_id', $companyId)->whereIn('id', $chunk)->get(['department_id', 'category_id', 'sub_category_id']) as $row) {
                $groups['Department'][] = (string) $row->department_id;
                $groups['Category'][] = (string) $row->category_id;
                $groups['Category'][] = (string) $row->sub_category_id;
            }
        }

        return $groups;
    }

    /**
     * Brings the tills in step for these departments and categories (ids that are empty or unknown are ignored).
     * With $dryRun nothing is written.
     *
     * @param  array{Department?: list<string|null>, Category?: list<string|null>}  $groups
     * @return array<string, array{leave: int, back: int}> entity => rows to send a `D` / to send again, over all shops
     */
    public static function refresh(string $companyId, array $groups, bool $dryRun = false): array
    {
        $tally = ['Department' => ['leave' => 0, 'back' => 0], 'Category' => ['leave' => 0, 'back' => 0]];
        $shops = DB::table('branches')->where('company_id', $companyId)->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (string) $id)->all();

        if (count($shops) < 2) {
            return $tally;
        }

        foreach (self::ENTITIES as $entity => $table) {
            $ids = array_values(array_unique(array_filter(array_map('strval', $groups[$entity] ?? []), fn (string $id) => $id !== '')));

            foreach (array_chunk($ids, 500) as $chunk) {
                $known = DB::table($table)->where('company_id', $companyId)->whereIn('id', $chunk)->pluck('id')->map(fn ($id) => (string) $id)->all();

                if ($known === []) {
                    continue;
                }

                $gone = [];

                foreach (DB::table(BranchDepartures::TABLE)->where('company_id', $companyId)->where('entity', $entity)->whereIn('entity_id', $known)->get(['entity_id', 'branch_id']) as $row) {
                    $gone[(string) $row->branch_id][(string) $row->entity_id] = true;
                }

                if ($gone === [] && ! self::used($companyId)) {
                    continue; // nothing limited and nothing ever left: every shop sees everything, as before
                }

                foreach ($shops as $shop) {
                    $sees = self::visible(DB::table($table)->where('company_id', $companyId)->whereIn('id', $known), $entity, $shop)
                        ->pluck('id')->map(fn ($id) => (string) $id)->all();
                    $leave = array_values(array_filter(array_diff($known, $sees), fn (string $id) => ! isset($gone[$shop][$id])));
                    $back = array_values(array_filter($sees, fn (string $id) => isset($gone[$shop][$id])));
                    $tally[$entity]['leave'] += count($leave);
                    $tally[$entity]['back'] += count($back);

                    if ($dryRun) {
                        continue;
                    }

                    if ($leave !== []) {
                        $at = now('UTC')->format('Y-m-d H:i:s');
                        DB::table(BranchDepartures::TABLE)->upsert(
                            array_map(fn (string $id) => ['company_id' => $companyId, 'entity' => $entity, 'entity_id' => $id, 'branch_id' => $shop, 'from_branch_id' => '', 'hub_version' => null, 'departed_at' => $at], $leave),
                            ['entity', 'entity_id', 'branch_id'],
                            ['company_id', 'from_branch_id', 'hub_version', 'departed_at'],
                        );
                    }

                    if ($back !== []) {
                        DB::table(BranchDepartures::TABLE)->where('entity', $entity)->whereIn('entity_id', $back)->where('branch_id', $shop)->delete();
                        DB::table($table)->where('company_id', $companyId)->whereIn('id', $back)->update(['hub_version' => null]);
                        DB::table($table)->where('company_id', $companyId)->whereIn('id', $back)->where('origin_branch_id', $shop)->update(['origin_branch_id' => null]);
                    }
                }
            }
        }

        return $tally;
    }

    /** Whether the business limits any product to some shops (if not, every shop sees every department, as before). */
    public static function used(string $companyId): bool
    {
        return DB::table(ProductShops::TABLE)->where('company_id', $companyId)->exists();
    }
}
