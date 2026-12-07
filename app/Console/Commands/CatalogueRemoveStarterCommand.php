<?php

namespace App\Console\Commands;

use App\Domain\MasterCatalogue\Actions\RemoveStarterSet;
use Illuminate\Console\Command;

/**
 * Takes the starter set's demo lines out of the master catalogue (see RemoveStarterSet). Rows an admin or an import
 * changed stay, and businesses' own products are never touched. `--dry-run` counts and changes nothing.
 */
class CatalogueRemoveStarterCommand extends Command
{
    protected $signature = 'catalogue:remove-starter {--dry-run : Count what would be removed, change nothing}';

    protected $description = 'Remove the starter set (demo lines) from the SSPOS master catalogue';

    public function handle(RemoveStarterSet $remove): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $counts = $remove->handle($dryRun);

        if ($counts['removed'] === 0 && $counts['kept'] === 0) {
            $this->info('The master catalogue has no starter set rows. Nothing to remove.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            '%s %d starter set row%s from the master catalogue.%s',
            $dryRun ? 'Would remove' : 'Removed',
            $counts['removed'],
            $counts['removed'] === 1 ? '' : 's',
            $counts['kept'] > 0 ? " Kept {$counts['kept']}: another product was merged into them or a review decision names them." : '',
        ));

        if ($dryRun) {
            $this->line('Nothing was changed. Run it without --dry-run to remove them.');
        }

        return self::SUCCESS;
    }
}
