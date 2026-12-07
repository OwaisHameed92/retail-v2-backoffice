<?php

namespace App\Domain\MasterCatalogue\Actions;

use App\Domain\MasterCatalogue\Enums\MasterSource;
use App\Domain\MasterCatalogue\Models\CatalogueContribution;
use App\Domain\MasterCatalogue\Models\MasterProduct;
use App\Domain\Shared\Actions\RecordAudit;
use Illuminate\Support\Facades\DB;

/**
 * Takes the starter set (LoadStarterSet: demo lines, mostly made-up barcodes) out of the master catalogue, for a live
 * instance waiting for a licensed product file. Only rows still marked `starter` go: a row an admin edited or an import
 * updated is no longer a starter row and stays.
 *
 * A starter row something still points to stays too: one another (non-starter) row was merged into, so that row's
 * barcode keeps finding a product, and one a review-queue decision names. Businesses' own products are never touched:
 * a product a business added from the catalogue is its own copy.
 *
 * `php artisan catalogue:remove-starter` (with `--dry-run` to count first). The set can be loaded again with
 * `catalogue:starter` or the button on /admin/catalogue.
 */
final class RemoveStarterSet
{
    private const CHUNK = 500;

    public function __construct(private readonly RecordAudit $audit) {}

    /**
     * @return array{removed: int, kept: int}
     */
    public function handle(bool $dryRun = false): array
    {
        $ids = $this->removable();
        $kept = MasterProduct::query()->where('source', MasterSource::Starter)->count() - count($ids);

        if (! $dryRun && $ids !== []) {
            DB::transaction(function () use ($ids) {
                foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                    MasterProduct::query()->whereIn('id', $chunk)->delete();
                }
            });

            $this->audit->handle('master_catalogue.starter_removed', null, null, ['removed' => count($ids), 'kept' => $kept]);
        }

        return ['removed' => count($ids), 'kept' => $kept];
    }

    /**
     * @return list<string> ids of the starter rows nothing else needs
     */
    private function removable(): array
    {
        $mergedInto = MasterProduct::query()->where('source', '!=', MasterSource::Starter)->whereNotNull('merged_into_id')->select('merged_into_id');
        $reviewed = CatalogueContribution::query()->whereNotNull('master_product_id')->select('master_product_id');

        /** @var list<string> */
        return MasterProduct::query()
            ->where('source', MasterSource::Starter)
            ->whereNotIn('id', $mergedInto)
            ->whereNotIn('id', $reviewed)
            ->pluck('id')
            ->all();
    }
}
