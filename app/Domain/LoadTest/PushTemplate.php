<?php

namespace App\Domain\LoadTest;

use App\Domain\Shared\Support\Ulid;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Module 7.6: a realistic push batch for the load test, made from the contract pack's sample push (a sale with two
 * lines, its payment, VAT and stock movements, and a customer order: 9 changes).
 *
 * Each body() is a new sale from one till: every row id (and idempotency key and shift) is a fresh ULID, the
 * sample's company, branch and till ids are swapped for the seeded shop's, seqs run on from `$firstSeq`, and the
 * sample's times move to now. Products, VAT rates, users and payment types keep the sample's ids, as in the sync
 * tests: the portal stores what a till sends without checking those exist.
 */
final class PushTemplate
{
    public const SAMPLE = 'docs/contracts/portal-api-0.1.85/docs/web-portal-api/samples/push-request.json';

    private const COMPANY = '01K5T0Q8C4000000000000C001';

    private const BRANCH = '01K5T0Q8C4000000000000B001';

    private const REGISTER = '01K5T0Q8C4000000000000R001';

    /** Payload members that are the sale's own new ids, besides each row's entityId. */
    private const OWN_IDS = ['idempotencyKey', 'shiftId'];

    /** @var list<array<string, mixed>> */
    private array $changes;

    /** @var list<string> ids a new sale gets fresh */
    private array $fresh;

    private CarbonImmutable $sampleAt;

    /**
     * @param  list<array<string, mixed>>  $changes
     */
    public function __construct(array $changes)
    {
        if ($changes === []) {
            throw new RuntimeException('The sample push has no changes.');
        }

        $this->changes = $changes;
        $fresh = [];

        foreach ($changes as $change) {
            $fresh[] = (string) $change['entityId'];

            foreach (self::OWN_IDS as $member) {
                if (is_string($change['payload'][$member] ?? null)) {
                    $fresh[] = $change['payload'][$member];
                }
            }
        }

        $this->fresh = array_values(array_unique($fresh));
        $this->sampleAt = CarbonImmutable::parse((string) $changes[0]['at']);
    }

    public static function fromSample(?string $path = null): self
    {
        $json = file_get_contents($path ?? base_path(self::SAMPLE));

        if ($json === false) {
            throw new RuntimeException('Cannot read the sample push '.($path ?? self::SAMPLE).'.');
        }

        /** @var list<array<string, mixed>> $changes */
        $changes = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return new self($changes);
    }

    /** Changes (and so seqs) in one batch. */
    public function size(): int
    {
        return count($this->changes);
    }

    /**
     * One batch as the JSON a till sends (before gzip).
     *
     * @param  int  $number  the sale's number on this till (receipt LT-<till>-<number>)
     */
    public function body(string $companyId, string $branchId, string $registerId, string $registerCode, int $firstSeq, int $number, ?CarbonImmutable $now = null): string
    {
        return json_encode($this->changes($companyId, $branchId, $registerId, $registerCode, $firstSeq, $number, $now), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function changes(string $companyId, string $branchId, string $registerId, string $registerCode, int $firstSeq, int $number, ?CarbonImmutable $now = null): array
    {
        $ids = [self::COMPANY => $companyId, self::BRANCH => $branchId, self::REGISTER => $registerId];

        foreach ($this->fresh as $id) {
            $ids[$id] = Ulid::new();
        }

        // Ids also sit inside strings (each change's `key`, an order's linesJson), so swap them in the text.
        /** @var list<array<string, mixed>> $changes */
        $changes = json_decode(strtr(json_encode($this->changes, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), $ids), true, 512, JSON_THROW_ON_ERROR);
        $shift = (int) $this->sampleAt->diffInSeconds($now ?? CarbonImmutable::now('UTC'), false);

        foreach ($changes as $i => &$change) {
            $change['seq'] = $firstSeq + $i;
            $change = self::moveTimes($change, $shift);

            if ($change['entity'] === 'Sale') {
                $change['payload']['number'] = $number;
                $change['payload']['receiptNumber'] = sprintf('LT-%s-%06d', $registerCode, $number);
            }

            if ($change['entity'] === 'CustomerOrder') {
                $change['payload']['reference'] = sprintf('LT-%s-%06d', $registerCode, $number);
            }
        }

        return $changes;
    }

    /**
     * Every date-time (2026-09-23T09:41:12Z) in the change, moved by `$seconds`, so the batch happened now.
     *
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function moveTimes(array $value, int $seconds): array
    {
        array_walk_recursive($value, function (mixed &$item) use ($seconds) {
            if (is_string($item) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $item) === 1) {
                $item = CarbonImmutable::parse($item)->addSeconds($seconds)->utc()->format('Y-m-d\TH:i:s\Z');
            }
        });

        return $value;
    }
}
