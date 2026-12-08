<?php

namespace App\Domain\Sync\Actions;

use App\Domain\Shared\Exceptions\ApiException;
use App\Domain\StockDrafts\Support\StockDraftFeed;
use App\Domain\StockDrafts\Support\StockDraftSwitch;
use App\Domain\Sync\Data\SyncCaller;
use App\Domain\Sync\Support\PullEnvelopes;
use App\Domain\Sync\Support\PullFeed;
use App\Domain\Sync\Support\PullPayload;
use App\Domain\Sync\Support\ShopVerticals;
use App\Domain\Sync\Support\SyncApiErrors;
use App\Domain\Sync\Support\SyncStatusRecorder;
use App\Domain\TillData\EntityRegistry;
use App\Domain\TillData\Sync\HubVersions;
use App\Domain\Workshop\Support\WorkshopOrderFeed;
use Illuminate\Support\Facades\DB;

/**
 * `GET /api/v1/sync/pull?since={version}&max={n}` (module 2.5, contract v1.4.1 §4, §5, §8, §10, §11, §19.2,
 * schemas/pull-reply.schema.json): the portal's changes the calling branch has not applied yet.
 *
 * 1. Stamps the company's unstamped hub-owned rows (HubVersions::stampPending): rows accepted from a till since the
 *    last pull, and any portal change whose after-commit stamp did not run.
 * 2. Reads, in one transaction (a consistent snapshot), up to `max` (≤ 5,000) rows with `version > since` visible to
 *    the branch (PullFeed, PullVisibility): hub-owned rows, settings and role permissions (§10.3), other branches'
 *    relayed transfers, receipts and ledger rows (§10.2), head-office orders drafted for this branch (§10.6) and
 *    portal edits of its Company / Branch (§6.1); company-wide or addressed to this branch, never a row whose
 *    current content this branch pushed; and a `D` for each shop row moved away from this branch (ANSWERS-b A.3).
 *    Oldest first.
 * 3. Envelopes in the till's shape with the till's own ids (PullEnvelopes). `highestVersion` = the page's last
 *    version (`since` when nothing is new, as samples/pull-reply.empty.json); `hasMore` when rows are still waiting.
 * 4. Records the pull in `sync_branch_status`.
 *
 * Salon / Barber (W2, SalonPull): a shop that is not a salon gets no Salon* row, `salon.*` setting or right. Dry Cleaner
 * (D1, DryCleanerPull): a shop that is not a dry cleaner gets no DryClean* row, `drycleaner.*` setting or right.
 *
 * Contract proposal pda-stock-drafts (handheld stock drafts, StockDraftFeed): only while `PDA_STOCK_DRAFTS` is on
 * and the till is new enough (StockDraftSwitch) the page also carries this branch's open stock drafts, which are
 * then the till's. Off (the default): none of it runs and the reply is exactly as before.
 *
 * W5 (contract proposal workshop-order, WorkshopOrderFeed): only while `WORKSHOP_CONNECTOR` is on and the shop's
 * BikeBook connection carries traffic, the page also carries the shop's BikeBook orders as `WorkshopOrder` rows.
 * Off (the default): no workshop table is read and the reply is exactly as before.
 */
final class PullChanges
{
    public const MAX_ROWS = 5000;

    public function __construct(
        private readonly HubVersions $versions,
        private readonly PullFeed $feed,
        private readonly SyncStatusRecorder $status,
        private readonly StockDraftFeed $drafts,
        private readonly WorkshopOrderFeed $workshop,
    ) {}

    /**
     * @return array{changes: list<array<string, mixed>>, highestVersion: int, hasMore: bool}
     *
     * @throws ApiException
     */
    public function handle(SyncCaller $caller, mixed $since, mixed $max, string $appVersion, string $tillRegisterId): array
    {
        try {
            $since = $this->since($since);
            $max = $this->max($max);
        } catch (ApiException $e) {
            $this->status->failed($caller, $e, $appVersion, $tillRegisterId);

            throw $e;
        }

        $companyId = $caller->company->id;
        $this->versions->stampPending($companyId);
        $withDrafts = StockDraftSwitch::servesTill($companyId, $appVersion);

        if ($withDrafts) {
            $this->drafts->prepare($companyId);
        }

        $withWorkshop = $this->workshop->serves($companyId, $caller->branch->id, $appVersion);

        if ($withWorkshop) {
            $this->workshop->prepare($companyId, $caller->branch->id);
        }

        $reply = DB::transaction(function () use ($caller, $companyId, $since, $max, $withDrafts, $withWorkshop): array {
            // Shop-type rows, settings and rights only to a shop of that type (W2 SalonPull, D1 DryCleanerPull).
            $shop = ShopVerticals::for($companyId, $caller->branch->id);
            $extra = $withDrafts ? $this->drafts->sources($companyId, $caller->branch->id, $since) : [];
            $extra = $withWorkshop ? [...$extra, ...$this->workshop->sources($companyId, $caller->branch->id, $since)] : $extra;
            $page = $this->feed->page($companyId, $caller->branch->id, $since, $max + 1, $extra, $shop);
            $hasMore = count($page) > $max;
            $page = array_slice($page, 0, $max);
            $envelopes = new PullEnvelopes($caller->ids, $caller->branch->id, $since, $shop);
            $drafted = $withDrafts ? $this->drafts->envelopes(new PullPayload($caller->ids, $caller->branch->id, $since), $companyId, $caller->branch->id, $page) : [];
            $workshopRows = $withWorkshop ? $this->workshop->envelopes(new PullPayload($caller->ids, $caller->branch->id, $since), $companyId, $caller->branch->id, $page) : [];
            $rows = [];

            foreach ($this->byEntity($page) as $entity => $ids) {
                $rows[$entity] = $this->feed->rows(EntityRegistry::get($entity), $companyId, $ids);
            }

            $changes = [];

            foreach ($page as [$entity, $id, $version, $departure]) {
                if (StockDraftFeed::owns($entity)) {
                    if (isset($drafted["{$entity}:{$id}"])) {
                        $changes[] = $drafted["{$entity}:{$id}"];
                    }

                    continue;
                }

                if (WorkshopOrderFeed::owns($entity)) {
                    if (isset($workshopRows["{$entity}:{$id}"])) {
                        $changes[] = $workshopRows["{$entity}:{$id}"];
                    }

                    continue;
                }

                $row = $rows[$entity][$id] ?? null;

                // A shop row moved away from this branch: a `D` (ANSWERS-2026-09-29-b A.3), whatever the row is now.
                if ($row !== null && $departure !== null) {
                    $changes[] = $envelopes->departure(EntityRegistry::get($entity), $row, $version, ...$departure);

                    continue;
                }

                // Changed since the page was read (not possible inside the snapshot, kept for READ COMMITTED
                // servers): its newer version comes in a later pull.
                if ($row !== null && (int) $row['hub_version'] === $version) {
                    $envelope = $envelopes->for(EntityRegistry::get($entity), $row, $version);

                    if ($envelope !== null) {
                        $changes[] = $envelope;
                    }
                }
            }

            return [
                'changes' => $changes,
                'highestVersion' => $page === [] ? $since : $page[count($page) - 1][2],
                'hasMore' => $hasMore,
            ];
        });

        $this->status->pulled($caller, $since, $reply['highestVersion'], count($reply['changes']), $appVersion, $tillRegisterId);

        return $reply;
    }

    /**
     * @param  list<array{0: string, 1: string, 2: int, 3: array{0: string, 1: string}|null}>  $page
     * @return array<string, list<string>>
     */
    private function byEntity(array $page): array
    {
        $ids = [];

        foreach ($page as [$entity, $id]) {
            if (! StockDraftFeed::owns($entity) && ! WorkshopOrderFeed::owns($entity)) {
                $ids[$entity][] = $id;
            }
        }

        return $ids;
    }

    /**
     * @throws ApiException
     */
    private function since(mixed $since): int
    {
        if (! is_string($since) || preg_match('/^\d{1,18}$/', $since) !== 1) {
            throw SyncApiErrors::invalid('since must be the highest pull version the till has applied (0 the first time).');
        }

        return (int) $since;
    }

    /**
     * @throws ApiException
     */
    private function max(mixed $max): int
    {
        if ($max === null || $max === '') {
            return self::MAX_ROWS;
        }

        if (! is_string($max) || preg_match('/^\d{1,9}$/', $max) !== 1 || (int) $max < 1) {
            throw SyncApiErrors::invalid('max must be a whole number from 1 to '.self::MAX_ROWS.'.');
        }

        return min((int) $max, self::MAX_ROWS);
    }
}
