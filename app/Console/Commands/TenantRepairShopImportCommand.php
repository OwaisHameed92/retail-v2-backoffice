<?php

namespace App\Console\Commands;

use App\Domain\Catalogue\Actions\RepairShopImport;
use App\Domain\Catalogue\Models\ProductImport;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Repairs the products a "chosen shops" CSV import changed for the rest of the business (RepairShopImport): their
 * values come back from a backup taken before the import, and the import's shops sell them too, at the file's price.
 * Without --yes it only shows what would change.
 */
class TenantRepairShopImportCommand extends Command
{
    protected $signature = 'tenant:repair-shop-import
        {import : Product import id}
        {--dump= : Nightly backup (.sql.gz) taken before the import: its products are loaded into the backup table}
        {--table=products_before_import : Table holding the products as they were before the import}
        {--activate-new : Also make active the import\'s new products the file had archived}
        {--yes : Repair (without it, only shows what would change)}';

    protected $description = 'Undo what a CSV import for chosen shops changed on products the other shops sell (dry run unless --yes)';

    public function handle(RepairShopImport $repair): int
    {
        $import = ProductImport::query()->withoutGlobalScopes()->find(strtolower(trim((string) $this->argument('import'))));

        if ($import === null) {
            $this->error('No import has that id.');

            return self::FAILURE;
        }

        $company = Company::query()->findOrFail($import->company_id);
        $table = (string) $this->option('table');
        $this->line("<info>{$company->name}</info>: {$import->file_name} (started {$import->started_at?->toDateTimeString()} UTC)");

        if (($dump = $this->option('dump')) !== null) {
            $this->line('Reading the products from the backup…');
            $this->line(number_format($repair->loadBackup((string) $dump, $table, (string) $company->id))." of this business's products loaded into {$table}.");
        } elseif (! Schema::hasTable($table)) {
            $this->error("There is no {$table} table yet: pass --dump=<backup .sql.gz> once.");

            return self::FAILURE;
        }

        $plan = $repair->plan($import, $table, (bool) $this->option('activate-new'));

        $this->table(['', 'Products'], [
            ['Older products the import changed', number_format(count($plan['changed']))],
            ['  not in the backup (left as they are)', number_format(count($plan['missing']))],
            ['  values put back as in the backup', number_format(count($plan['restore']))],
            ['  the import\'s shops sell them too (file had them active)', number_format(count($plan['share']))],
            ['  of those, the file\'s price becomes the import shops\' own price', number_format(count($plan['prices']))],
            ['  stay with the shops that sold them (file had them archived)', number_format(count($plan['keep']))],
            ['Barcodes the import added to them (kept)', number_format($plan['barcodes'])],
            ['New products made active', number_format(count($plan['activate']))],
        ]);
        $this->table(['Column put back', 'Products'], collect($plan['columns'])->filter()->map(fn (int $n, string $c) => [$c, number_format($n)])->values()->all());

        if (! $this->option('yes')) {
            $this->line('Dry run: nothing changed. Add --yes to repair.');

            return self::SUCCESS;
        }

        if (trim((string) $this->ask("The tills get these changes at their next sync. Type the business's exact name to go on")) !== $company->name) {
            $this->line('Name does not match. Nothing changed.');

            return self::FAILURE;
        }

        $done = $repair->handle($company, $import, $plan);
        $this->info("Done: {$done['restored']} products put back, {$done['shared']} now sold in the import's shops too, {$done['prices']} shop prices set, {$done['activated']} new products made active.");

        return self::SUCCESS;
    }
}
