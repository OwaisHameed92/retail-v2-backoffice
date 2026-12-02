<?php

namespace App\Domain\TillData\Actions;

use App\Domain\Shared\Support\Redactor;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\EntityRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use stdClass;

/**
 * Stores the rows a till pushed before the portal knew their entity (kept raw in `till_unknown_rows` by
 * UnknownEntityRows, contract §18.8, §21.1), now that it does: D1, a dry cleaner's DryClean* rows sent by tills
 * 0.1.89+ before the dry cleaner pack was built.
 *
 * Each sending shop's parked rows of a known entity go through ApplySyncChanges as that shop's push, as pull-shaped
 * changes (seq 0: not recorded in the push ledger, whose seqs the first push already holds), oldest first, under the
 * shop's push lock. So they are checked, mapped, owned and versioned exactly like a live push: a row the store already
 * holds at that version or later stays as it is. A stored (or stale) row leaves `till_unknown_rows`; a rejected one
 * stays there and is logged. A row whose payload was redacted when parked (a secret-looking member) is never adopted:
 * it stays parked, for the shop's till to send again.
 *
 *     app(AdoptParkedTillRows::class)->handle(entities: ['DryCleanTicket', ...]);
 */
final class AdoptParkedTillRows
{
    public function __construct(private readonly ApplySyncChanges $apply) {}

    /**
     * @param  list<string>|null  $entities  only these (null = every parked entity the portal now stores)
     * @return array{adopted: int, rejected: int, redacted: int, shops: int}
     */
    public function handle(?string $companyId = null, ?array $entities = null, bool $dryRun = false): array
    {
        $known = array_values(array_filter($entities ?? $this->parkedEntities($companyId), fn (string $e) => EntityRegistry::has($e)));
        $totals = ['adopted' => 0, 'rejected' => 0, 'redacted' => 0, 'shops' => 0];

        if ($known === []) {
            return $totals;
        }

        $shops = DB::table('till_unknown_rows')->whereIn('entity', $known)
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->select('company_id', 'branch_id')->distinct()->orderBy('company_id')->orderBy('branch_id')->get();

        foreach ($shops as $shop) {
            foreach ($this->shop((string) $shop->company_id, (string) $shop->branch_id, $known, $dryRun) as $what => $count) {
                $totals[$what] += $count;
            }
        }

        return $totals;
    }

    /**
     * @param  list<string>  $entities
     * @return array{adopted: int, rejected: int, redacted: int, shops: int}
     */
    private function shop(string $companyId, string $branchId, array $entities, bool $dryRun): array
    {
        $company = Company::query()->find($companyId);
        $branch = Branch::withoutCompanyScope()->where('company_id', $companyId)->find($branchId);

        if ($company === null || $branch === null) {
            Log::warning('Parked till rows of a business or shop the portal no longer has were left parked.', ['company_id' => $companyId, 'branch_id' => $branchId]);

            return ['adopted' => 0, 'rejected' => 0, 'redacted' => 0, 'shops' => 0];
        }

        $rows = $this->parked($companyId, $branchId, $entities);
        [$redacted, $rows] = $rows->partition(fn (stdClass $row) => str_contains((string) $row->payload, '"'.Redactor::REDACTED.'"'));

        if ($dryRun || $rows->isEmpty()) {
            return ['adopted' => $rows->count(), 'rejected' => 0, 'redacted' => $redacted->count(), 'shops' => 1];
        }

        $lock = Cache::lock('sync-push:branch:'.$branchId, max(10, (int) config('sync.push.lock_seconds', 120)));

        try {
            $lock->block(max(1, (int) config('sync.push.lock_wait_seconds', 10)));
        } catch (LockTimeoutException) {
            throw new RuntimeException("Shop {$branchId} is pushing right now; run the adoption again in a minute.");
        }

        $refused = [];
        $adopted = collect();

        try {
            $result = $this->apply->handle($company, $branch, $rows->map(fn (stdClass $row) => $this->envelope($row))->values()->all());

            foreach ($result->rejected as $rejection) {
                $refused[$rejection->entity."\0".$rejection->entityId] = true;
                Log::warning('A parked till row was refused when adopted; it stays parked.', [
                    'company_id' => $companyId, 'branch_id' => $branchId, 'entity' => $rejection->entity,
                    'entity_id' => $rejection->entityId, 'code' => $rejection->code, 'message' => $rejection->message,
                ]);
            }

            $adopted = $rows->reject(fn (stdClass $row) => isset($refused[$row->entity."\0".$row->entity_id]));
            DB::table('till_unknown_rows')->whereIn('id', $adopted->pluck('id')->all())->delete();
        } finally {
            $lock->release();
        }

        return ['adopted' => $adopted->count(), 'rejected' => count($refused), 'redacted' => $redacted->count(), 'shops' => 1];
    }

    /**
     * @param  list<string>  $entities
     * @return Collection<int, stdClass>
     */
    private function parked(string $companyId, string $branchId, array $entities): Collection
    {
        return DB::table('till_unknown_rows')->where('company_id', $companyId)->where('branch_id', $branchId)
            ->whereIn('entity', $entities)->orderBy('seq')->orderBy('id')->get();
    }

    /**
     * The parked row as the envelope its shop pushed (pull-shaped: seq 0).
     *
     * @return array<string, mixed>
     */
    private function envelope(stdClass $row): array
    {
        $payload = $row->payload === null ? null : json_decode((string) $row->payload, true, 512, JSON_THROW_ON_ERROR);

        return [
            'seq' => 0,
            'entity' => (string) $row->entity,
            'entityId' => (string) $row->entity_id,
            'op' => (string) $row->op,
            'version' => (int) $row->version,
            'companyId' => (string) $row->company_id,
            'branchId' => (string) $row->branch_id,
            'registerId' => (string) ($row->register_id ?? ''),
            'at' => CarbonImmutable::parse((string) $row->at, 'UTC')->format('Y-m-d\TH:i:s\Z'),
            'payload' => $payload,
            'key' => "adopt:{$row->entity}:{$row->entity_id}:{$row->version}",
        ];
    }

    /**
     * @return list<string>
     */
    private function parkedEntities(?string $companyId): array
    {
        return DB::table('till_unknown_rows')->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->distinct()->orderBy('entity')->pluck('entity')->map(fn ($e) => (string) $e)->all();
    }
}
