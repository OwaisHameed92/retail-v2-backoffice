<?php

namespace App\Console\Commands;

use App\Domain\TillData\Actions\AdoptParkedTillRows;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Stores the rows tills pushed before the portal knew their entity (kept raw in `till_unknown_rows`), once a contract
 * pack adds those tables (D1: the dry cleaner's DryClean* rows). Run after the migrations of that release. Without
 * --run it only counts what would be adopted. Safe to run again: an adopted row leaves `till_unknown_rows`, and a row
 * the store already holds at that version or later is left as it is.
 *
 *     php artisan till:unknown:adopt --entity=DryClean%            # count
 *     php artisan till:unknown:adopt --entity=DryClean% --run      # store
 */
class TillUnknownAdoptCommand extends Command
{
    protected $signature = 'till:unknown:adopt
        {--entity=* : Entities to adopt (a trailing % matches a prefix, e.g. DryClean%); default every one the portal now stores}
        {--company= : Only this business (company id)}
        {--run : Store the rows (without it, only count them)}';

    protected $description = 'Store parked till rows of entities the portal now knows (till_unknown_rows)';

    public function handle(AdoptParkedTillRows $adopt): int
    {
        $run = (bool) $this->option('run');
        $company = $this->option('company');
        $entities = $this->entities($company === null ? null : (string) $company);
        $result = $adopt->handle($company === null ? null : (string) $company, $entities, dryRun: ! $run);

        $this->info(sprintf(
            '%s %d row(s) from %d shop(s); %d refused (left parked, see the log); %d left parked because a member was redacted.',
            $run ? 'Adopted' : 'Would adopt',
            $result['adopted'], $result['shops'], $result['rejected'], $result['redacted'],
        ));

        if (! $run && $result['adopted'] > 0) {
            $this->line('Nothing was written. Run again with --run to store them.');
        }

        return $result['rejected'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string>|null
     */
    private function entities(?string $company): ?array
    {
        $asked = array_values(array_filter(array_map('strval', (array) $this->option('entity'))));

        if ($asked === []) {
            return null;
        }

        $parked = DB::table('till_unknown_rows')->when($company !== null, fn ($q) => $q->where('company_id', $company))
            ->distinct()->pluck('entity')->map(fn ($e) => (string) $e)->all();

        return array_values(array_filter($parked, function (string $entity) use ($asked): bool {
            foreach ($asked as $pattern) {
                if (str_ends_with($pattern, '%') ? str_starts_with($entity, rtrim($pattern, '%')) : $entity === $pattern) {
                    return true;
                }
            }

            return false;
        }));
    }
}
