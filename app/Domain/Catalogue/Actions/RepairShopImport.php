<?php

namespace App\Domain\Catalogue\Actions;

use App\Domain\Catalogue\Models\ProductImport;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Actions\PublishHubChange;
use App\Domain\TillData\Actions\SetBranchPrice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

/**
 * Undoes what a CSV import "for chosen shops" did to the products the rest of the business already had (Asian
 * Supermarket, 2026-12-18): the import was meant for one shop, but every row whose barcode or code was already a
 * product updated that product for every shop that sells it (price, name, department, archived…).
 *
 * For each such product (created before the import started, changed since), from a copy of the products table taken
 * before the import (a nightly backup, loaded with loadBackup()):
 *  - the columns a CSV row can change go back to the copy's values, and the tills get the product again;
 *  - if the file had it active, the import's shops now sell it too (with the other shops), and where the file's sell
 *    price differs, that becomes the import shops' own price (BranchPrice), so the other shops keep theirs;
 *  - if the file had it archived, it stays with the shops that sold it.
 * Optionally the import's new products that the file had archived are made active.
 *
 * plan() reads only; handle() writes, as the business.
 */
final class RepairShopImport
{
    /** Product columns a CSV import row can change (ImportColumns → SaveProduct). */
    public const COLUMNS = [
        'name', 'short_name', 'sku', 'brand', 'description', 'department_id', 'category_id', 'sub_category_id', 'vat_rate_id',
        'cost_price', 'sell_price', 'unit_code', 'track_stock', 'min_stock_qty', 'reorder_qty', 'age_rule', 'is_active',
    ];

    public function __construct(
        private readonly CurrentCompany $tenancy,
        private readonly SetProductShops $shops,
        private readonly SetBranchPrice $prices,
        private readonly PublishHubChange $publish,
        private readonly RecordAudit $audit,
    ) {}

    /**
     * Loads the `products` table of a mysqldump (.sql or .sql.gz) into $table, keeping one business's rows. MySQL only.
     *
     * @return int rows kept
     */
    public function loadBackup(string $dumpPath, string $table, string $companyId): int
    {
        if (preg_match('/^[a-z0-9_]{1,60}$/', $table) !== 1) {
            throw new InvalidArgumentException('Table names are lower case letters, digits and _.');
        }

        $handle = str_ends_with($dumpPath, '.gz') ? gzopen($dumpPath, 'rb') : fopen($dumpPath, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Cannot read {$dumpPath}.");
        }

        $read = str_ends_with($dumpPath, '.gz') ? fn () => gzgets($handle) : fn () => fgets($handle);
        $inside = false;
        $create = null;
        $inserts = 0;

        DB::statement("DROP TABLE IF EXISTS `{$table}`");

        while (($line = $read()) !== false) {
            if (str_starts_with($line, '-- Table structure for table ')) {
                if ($inside) {
                    break;
                }

                $inside = trim($line) === '-- Table structure for table `products`';

                continue;
            }

            if (! $inside) {
                continue;
            }

            if ($create !== null) {
                // Inside CREATE TABLE: constraint names are per database, so the copy goes without them.
                if (! str_contains($line, 'CONSTRAINT ')) {
                    $create .= $line;
                }

                if (str_starts_with(trim($line), ') ENGINE=') || trim($line) === ');') {
                    DB::statement((string) preg_replace('/,\s*\)\s*ENGINE=/', "\n) ENGINE=", rtrim($create, ";\n ")));
                    $create = null;
                }

                continue;
            }

            if (str_starts_with($line, 'CREATE TABLE `products` (')) {
                $create = "CREATE TABLE `{$table}` (\n";
            } elseif (str_starts_with($line, 'INSERT INTO `products` VALUES ')) {
                DB::unprepared('INSERT INTO `'.$table.'` VALUES '.substr($line, strlen('INSERT INTO `products` VALUES ')));
                $inserts++;
            }
        }

        is_resource($handle) && (str_ends_with($dumpPath, '.gz') ? gzclose($handle) : fclose($handle));

        if (! Schema::hasTable($table)) {
            throw new RuntimeException('The dump has no `products` table.');
        }

        DB::table($table)->where('company_id', '!=', $companyId)->delete();

        return DB::table($table)->count();
    }

    /**
     * @return array{changed: list<string>, missing: list<string>, restore: array<string, array<string, mixed>>, columns: array<string, int>, share: list<string>, keep: list<string>, prices: array<string, string>, activate: list<string>, barcodes: int, shopIds: list<string>, otherIds: list<string>}
     */
    public function plan(ProductImport $import, string $backupTable, bool $activateNew): array
    {
        if ($import->shop_ids === null || $import->started_at === null) {
            throw new InvalidArgumentException('That import was for every shop or never started: nothing to repair.');
        }

        $companyId = $import->company_id;
        $started = $import->started_at->utc()->format('Y-m-d H:i:s');
        $columns = array_values(array_intersect(self::COLUMNS, Schema::getColumnListing('products'), Schema::getColumnListing($backupTable)));
        $current = DB::table('products')->where('company_id', $companyId)->where('created_at', '<', $started)->where('updated_at', '>=', $started)
            ->get(['id', ...$columns])->keyBy('id');
        $changed = array_map('strval', $current->keys()->all());
        $backup = collect();

        foreach (array_chunk($changed, 1000) as $chunk) {
            $backup = $backup->merge(DB::table($backupTable)->where('company_id', $companyId)->whereIn('id', $chunk)->get(['id', ...$columns])->keyBy('id'));
        }

        $plan = ['changed' => $changed, 'missing' => [], 'restore' => [], 'columns' => array_fill_keys($columns, 0), 'share' => [], 'keep' => [], 'prices' => [], 'activate' => [], 'barcodes' => 0];

        foreach ($current as $id => $now) {
            $id = (string) $id;
            $old = $backup->get($id);

            if ($old === null) {
                $plan['missing'][] = $id;

                continue;
            }

            $diff = [];

            foreach ($columns as $column) {
                if (! self::same($old->{$column}, $now->{$column})) {
                    $diff[$column] = $old->{$column};
                    $plan['columns'][$column]++;
                }
            }

            if ($diff !== []) {
                $plan['restore'][$id] = $diff;
            }

            if ((bool) $now->is_active) {
                $plan['share'][] = $id;

                if ($now->sell_price !== null && ! self::same($old->sell_price, $now->sell_price)) {
                    $plan['prices'][$id] = (string) $now->sell_price;
                }
            } else {
                $plan['keep'][] = $id;
            }
        }

        if ($activateNew) {
            $plan['activate'] = DB::table('products')->where('company_id', $companyId)->where('created_at', '>=', $started)
                ->where('is_active', false)->pluck('id')->map(fn ($id) => (string) $id)->all();
        }

        foreach (array_chunk($changed, 1000) as $chunk) {
            $plan['barcodes'] += DB::table('product_barcodes')->whereIn('product_id', $chunk)->where('created_at', '>=', $started)->count();
        }

        $plan['shopIds'] = array_map('strval', $import->shop_ids);
        $plan['otherIds'] = Branch::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereNull('deleted_at')
            ->whereNotIn('id', $plan['shopIds'])->pluck('id')->map(fn ($id) => (string) $id)->all();

        return $plan;
    }

    /**
     * @param  array{changed: list<string>, missing: list<string>, restore: array<string, array<string, mixed>>, columns: array<string, int>, share: list<string>, keep: list<string>, prices: array<string, string>, activate: list<string>, barcodes: int, shopIds: list<string>, otherIds: list<string>}  $plan
     * @return array{restored: int, shared: int, prices: int, activated: int}
     */
    public function handle(Company $company, ProductImport $import, array $plan): array
    {
        return $this->tenancy->runAs($company, function () use ($company, $import, $plan): array {
            $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');

            foreach (array_chunk($plan['restore'], 500, true) as $chunk) {
                DB::transaction(function () use ($company, $chunk, $now): void {
                    foreach ($chunk as $id => $values) {
                        DB::table('products')->where('company_id', $company->id)->where('id', $id)->update([...$values, 'updated_at' => $now]);
                    }

                    $this->publish->handle((string) $company->id, 'Product', array_map('strval', array_keys($chunk)));
                });
            }

            foreach (array_chunk($plan['activate'], 500) as $chunk) {
                DB::transaction(function () use ($company, $chunk, $now): void {
                    DB::table('products')->where('company_id', $company->id)->whereIn('id', $chunk)->update(['is_active' => true, 'updated_at' => $now]);
                    $this->publish->handle((string) $company->id, 'Product', $chunk);
                });
            }

            // Sold in the import's shops and the shops that already sold it (every open shop of the business).
            $shared = $plan['share'] === [] ? 0 : $this->shops->many((string) $company->id, $plan['share'], [...$plan['otherIds'], ...$plan['shopIds']]);
            $prices = 0;

            foreach (Branch::query()->whereIn('id', $plan['shopIds'])->get() as $shop) {
                foreach ($plan['prices'] as $productId => $price) {
                    DB::transaction(fn () => $this->prices->handle($shop, $productId, null, $price));
                    $prices++;
                }
            }

            $this->audit->handle('product_import.repaired', $import, null, [
                'restored' => count($plan['restore']), 'shared' => count($plan['share']), 'kept' => count($plan['keep']),
                'shop_prices' => $prices, 'activated' => count($plan['activate']),
            ], ['file' => $import->file_name]);

            return ['restored' => count($plan['restore']), 'shared' => $shared, 'prices' => $prices, 'activated' => count($plan['activate'])];
        });
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        if (is_numeric($a) && is_numeric($b)) {
            return abs((float) $a - (float) $b) < 0.00001;
        }

        return (string) $a === (string) $b;
    }
}
