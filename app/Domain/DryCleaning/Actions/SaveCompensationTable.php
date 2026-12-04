<?php

namespace App\Domain\DryCleaning\Actions;

use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Models\DryCleanCompensationBand;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the compensation table as a whole (D3, PORTAL-ADMIN §3.8): rows of item age from / to (months) and the percent
 * of the declared value paid, with a note. Company-wide, hub-owned, pulled by every dry cleaner's till. Two rows never
 * cover the same age (from < to; ranges may touch, never overlap). Saving confirms the table: every row is written with
 * `isExample` false (rows the till's "Load example values" made carry true until the owner saves). A row left out is
 * removed (pulled as `D`). Audited.
 *
 * `$bands`: list of {id (null = new), from, to, percent, note}.
 */
final class SaveCompensationTable
{
    public function __construct(private readonly RecordAudit $audit, private readonly CurrentCompany $tenancy) {}

    /**
     * @param  list<array<string, mixed>>  $bands
     */
    public function handle(Company $company, array $bands): int
    {
        $rows = self::check($bands);

        return $this->tenancy->runAs($company, fn (): int => DB::transaction(function () use ($rows): int {
            $existing = DryCleanCompensationBand::query()->get()->keyBy('id');
            $changed = 0;

            foreach ($rows as $band) {
                $row = $band['id'] !== null ? ($existing[$band['id']] ?? null) : null;
                $row ??= new DryCleanCompensationBand;
                $row->forceFill(['age_from_months' => $band['from'], 'age_to_months' => $band['to'], 'percent' => $band['percent'], 'note' => $band['note'], 'is_example' => false]);

                if (! $row->exists || $row->isDirty()) {
                    if ($row->exists) {
                        $row->row_version = (int) $row->row_version + 1;
                    }

                    $row->save();
                    $changed++;
                }
            }

            $kept = array_filter(array_column($rows, 'id'));

            foreach ($existing as $id => $row) {
                if (! in_array($id, $kept, true)) {
                    $row->delete();
                    $changed++;
                }
            }

            if ($changed > 0) {
                $this->audit->handle('drycleaning.compensation_table_saved', null, null, ['bands' => array_map(fn (array $b) => "{$b['from']}–{$b['to']} months: {$b['percent']}%", $rows)]);
            }

            return $changed;
        }));
    }

    /**
     * @param  list<array<string, mixed>>  $bands
     * @return list<array{id: string|null, from: int, to: int, percent: string, note: string}>
     */
    private static function check(array $bands): array
    {
        $rows = [];
        $errors = [];

        foreach ($bands as $i => $b) {
            $from = (int) $b['from'];
            $to = (int) $b['to'];

            if ($to <= $from) {
                $errors["bands.{$i}.to"] = 'The age "to" must be after "from".';
            }

            $rows[] = ['id' => ($b['id'] ?? null) ?: null, 'from' => $from, 'to' => $to, 'percent' => (string) $b['percent'], 'note' => trim((string) ($b['note'] ?? ''))];
        }

        $sorted = $rows;
        usort($sorted, fn (array $a, array $b) => $a['from'] <=> $b['from']);

        for ($n = 1; $n < count($sorted); $n++) {
            if ($sorted[$n]['from'] < $sorted[$n - 1]['to']) {
                $errors['bands'] = "Two rows cover the same age ({$sorted[$n - 1]['from']}–{$sorted[$n - 1]['to']} and {$sorted[$n]['from']}–{$sorted[$n]['to']} months).";

                break;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $sorted;
    }
}
