<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\EntityRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Removes the old copy of a business's till settings (owner 2026-12-16). A till set up from scratch creates its own
 * VAT rates, payment types, reasons, roles, units, the "Manager" user and so on with new ids and sends them; the
 * portal still has the old copy, so every setting shows twice (One Stop, Al Yasmeen, Asian Supermarket after their
 * tills were set up again).
 *
 * In each table below, live rows with the same key (the name, code, …; case and spaces ignored) are one setting. The
 * newest row of each is kept (the till's current copy). An older one is removed only when nothing points at it: every
 * `*_id` column and every JSON column of the business's tables is searched (logs left out), and a pointer from a row that goes too does not
 * count, so an old role goes with the old user and its permissions. Anything in use is kept and listed.
 *
 * Removal is the portal's own soft delete on the model (as "Delete" on the setup screens): every till gets the delete
 * at its next pull, and the rows stay in the database (deleted_at set) should one be wanted back. Audited once as
 * `company.duplicate_settings_removed`.
 */
final class RemoveDuplicateSettings
{
    /** Table => the columns that make two rows the same setting. */
    public const TABLES = [
        'vat_rates' => ['name', 'percentage'],
        'payment_types' => ['name'],
        'reasons' => ['type', 'text'],
        'till_roles' => ['name'],
        'units' => ['code'],
        'ledger_accounts' => ['code'],
        'fixed_asset_categories' => ['name'],
        'diary_check_definitions' => ['branch_id', 'name'],
        'temperature_units' => ['branch_id', 'name'],
        'layout_profiles' => ['branch_id', 'name'],
        'wage_rates' => ['branch_id', 'label', 'effective_from'],
        'till_users' => ['name'],
    ];

    /** Rows that go with their parent: table => [child table, column naming the parent]. */
    private const CHILDREN = ['till_roles' => ['till_role_permissions', 'role_id']];

    /** History, not use: an id named there does not keep a row. */
    private const NOT_USE = ['audit_logs', 'till_audit_logs', 'sync_applied_changes', 'id_map', 'email_logs', 'held_emails', 'exception_logs'];

    /** Columns that never name a setting. */
    private const NOT_POINTERS = ['id', 'company_id', 'branch_id', 'register_id', 'origin_branch_id'];

    public function __construct(private readonly CurrentCompany $tenancy, private readonly RecordAudit $audit) {}

    /**
     * Every setting that shows more than once, each row with what happens to it, and how many rows each table loses
     * (a role's permissions included).
     *
     * @return array{rows: list<array{table: string, key: string, id: string, created_at: string|null, action: string}>, remove: array<string, int>}
     */
    public function plan(Company $company): array
    {
        [$rows, $remove, $usedBy] = $this->work($company);

        $list = array_map(fn (array $row) => [
            'table' => $row['table'],
            'key' => $row['key'],
            'id' => $row['id'],
            'created_at' => $row['created_at'],
            'action' => match (true) {
                isset($remove[$row['table']][$row['id']]) => 'remove',
                $row['keep'] => 'keep (newest)',
                default => 'keep (in use: '.($usedBy[$row['id']] ?? '?').')',
            },
        ], $rows);

        return ['rows' => $list, 'remove' => array_map('count', $remove)];
    }

    /**
     * @return array<string, int> table => rows removed
     */
    public function handle(Company $company): array
    {
        [, $remove] = $this->work($company);
        $models = $this->models();
        $removed = [];

        $this->tenancy->runAs($company, function () use ($remove, $models, &$removed): void {
            DB::transaction(function () use ($remove, $models, &$removed): void {
                // Children first (a role's permissions before the role).
                foreach ([...array_column(self::CHILDREN, 0), ...array_keys(self::TABLES)] as $table) {
                    $ids = array_keys($remove[$table] ?? []);

                    if ($ids === []) {
                        continue;
                    }

                    $model = $models[$table] ?? throw new RuntimeException("No model for {$table}.");

                    foreach (array_chunk($ids, 500) as $chunk) {
                        $model::query()->whereKey($chunk)->get()->each(fn (Model $row) => $row->delete());
                    }

                    $removed[$table] = count($ids);
                }
            });
        });

        if ($removed !== []) {
            $this->audit->handle('company.duplicate_settings_removed', $company, null, null, ['removed' => $removed], companyId: $company->id);
        }

        return $removed;
    }

    /**
     * The rows of settings that show more than once, and which of them can go.
     *
     * @return array{0: list<array{table: string, key: string, id: string, created_at: string|null, keep: bool}>, 1: array<string, array<string, true>>, 2: array<string, string>}
     */
    private function work(Company $company): array
    {
        $rows = [];
        $candidates = [];   // table => id => true

        foreach (self::TABLES as $table => $keyColumns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $groups = DB::table($table)->where('company_id', $company->id)->whereNull('deleted_at')
                ->orderBy('created_at')->orderBy('id')->get(['id', 'created_at', ...$keyColumns])
                ->groupBy(fn (object $row) => $this->key($row, $keyColumns))
                ->filter(fn ($group) => $group->count() > 1);

            foreach ($groups as $key => $group) {
                $newest = $group->last()->id;

                foreach ($group as $row) {
                    $rows[] = ['table' => $table, 'key' => (string) $key, 'id' => $row->id, 'created_at' => $row->created_at, 'keep' => $row->id === $newest];

                    if ($row->id !== $newest) {
                        $candidates[$table][$row->id] = true;
                    }
                }
            }
        }

        foreach (self::CHILDREN as $parent => [$child, $column]) {
            foreach (array_chunk(array_keys($candidates[$parent] ?? []), 500) as $chunk) {
                foreach (DB::table($child)->where('company_id', $company->id)->whereNull('deleted_at')->whereIn($column, $chunk)->pluck('id') as $id) {
                    $candidates[$child][(string) $id] = true;
                }
            }
        }

        $pointers = $this->pointers($company, $candidates);

        // A pointer keeps its target unless the row pointing goes too; repeat until nothing more is kept.
        $remove = $candidates;
        $usedBy = [];

        do {
            $kept = false;

            foreach ($pointers as [$target, $table, $column, $source]) {
                foreach ($remove as $candidateTable => $ids) {
                    if (! isset($ids[$target]) || ($source !== null && isset($remove[$table][$source]))) {
                        continue;
                    }

                    unset($remove[$candidateTable][$target]);
                    $usedBy[$target] = "{$table}.{$column}";
                    $kept = true;
                }
            }
        } while ($kept);

        foreach (self::CHILDREN as $parent => [$child, $column]) {   // a kept role keeps its permissions
            $gone = array_keys($remove[$child] ?? []);

            if ($gone !== []) {
                foreach (DB::table($child)->whereIn('id', $gone)->get(['id', $column]) as $row) {
                    if (! isset($remove[$parent][$row->{$column}])) {
                        unset($remove[$child][$row->id]);
                    }
                }
            }
        }

        return [$rows, array_filter($remove), $usedBy];
    }

    /**
     * Every pointer at a candidate: [target id, table, column, id of the row pointing (null when it has none)].
     *
     * @param  array<string, array<string, true>>  $candidates
     * @return list<array{0: string, 1: string, 2: string, 3: string|null}>
     */
    private function pointers(Company $company, array $candidates): array
    {
        $ids = array_keys(array_merge(...array_values($candidates ?: [[]])));

        if ($ids === []) {
            return [];
        }

        $found = [];
        $tables = array_column(Schema::getTables(Schema::getCurrentSchemaName()), 'name');

        foreach ($tables as $table) {
            if (in_array($table, self::NOT_USE, true) || ! Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            $hasId = Schema::hasColumn($table, 'id');

            foreach (Schema::getColumns($table) as $column) {
                $name = (string) $column['name'];
                $type = (string) $column['type_name'];

                if (str_ends_with($name, '_id') && ! in_array($name, self::NOT_POINTERS, true) && preg_match('/char|text|string/i', $type)) {
                    foreach (array_chunk($ids, 500) as $chunk) {
                        $query = DB::table($table)->where('company_id', $company->id)->whereIn($name, $chunk);

                        foreach ($query->get($hasId ? ['id', $name] : [$name]) as $row) {
                            $found[] = [(string) $row->{$name}, $table, $name, $hasId ? (string) $row->id : null];
                        }
                    }
                } elseif (preg_match('/json/i', $type) || preg_match('/_(json|ids)$/', $name)) {
                    // An id inside a JSON document (a held cart, an order's lines, a z-report's totals…).
                    foreach (array_chunk($ids, 200) as $chunk) {
                        $query = DB::table($table)->where('company_id', $company->id)
                            ->where(fn ($q) => array_map(fn (string $id) => $q->orWhere($name, 'like', "%{$id}%"), $chunk));

                        foreach ($query->get($hasId ? ['id', $name] : [$name]) as $row) {
                            foreach ($chunk as $id) {
                                if (str_contains((string) $row->{$name}, $id)) {
                                    $found[] = [$id, $table, $name, $hasId ? (string) $row->id : null];
                                }
                            }
                        }
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $columns
     */
    private function key(object $row, array $columns): string
    {
        return implode(' · ', array_map(function (string $column) use ($row) {
            $value = $row->{$column};

            return is_numeric($value) && str_contains((string) $value, '.')
                ? rtrim(rtrim((string) $value, '0'), '.')
                : mb_strtolower(trim((string) $value));
        }, $columns));
    }

    /**
     * @return array<string, class-string<Model>>
     */
    private function models(): array
    {
        $models = [];

        foreach (EntityRegistry::ENTITIES as $definition) {
            $models[$definition['table']] = $definition['model'];
        }

        return $models;
    }
}
