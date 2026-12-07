<?php

namespace App\Domain\LoadTest;

use CurlHandle;
use RuntimeException;
use SplPriorityQueue;

/**
 * Module 7.6: the load generator. Every seeded till pushes one sale (PushTemplate, 9 changes) every `$every`
 * seconds, as a busy real till would. The tills start spread over the first interval, so the load is steady, not in
 * waves. Requests run in parallel (curl_multi, at most `$concurrency` open at once), so a slow portal shows up as
 * slow replies and growing lag, not as a slower test.
 *
 * Per push it records the reply time and the lag (how late it started against its schedule; lag means the
 * generator itself could not keep up, so raise --concurrency or use a bigger machine for the generator).
 *
 * Seqs: the portal keys its ledger by (branch, seq), so all tills of a shop share one counter. A run starts it at
 * the clock (unix time × 100), so a later run never reuses an earlier run's seqs.
 */
final class LoadTestRunner
{
    /** @var list<array{till: string, started: float, ms: float, lagMs: float, status: int, accepted: int, error: string}> */
    private array $results = [];

    /** @var array<string, int> branch id → next seq */
    private array $seq = [];

    /** @var array<string, int> till id → sales pushed */
    private array $number = [];

    /**
     * @param  list<array{companyId: string, branchId: string, key: string, tills: list<array{id: string, code: string}>}>  $shops
     */
    public function __construct(
        private readonly string $url,
        private readonly array $shops,
        private readonly PushTemplate $template,
        private readonly int $every = 30,
        private readonly int $concurrency = 200,
        private readonly int $timeout = 30,
    ) {
        if ($refusal = LoadTestGuard::refusal($url)) {
            throw new RuntimeException($refusal);
        }
    }

    /**
     * Pushes for `$seconds`, then waits for the replies still open. `$tick` is called about once a second with the
     * results so far.
     *
     * @return list<array{till: string, started: float, ms: float, lagMs: float, status: int, accepted: int, error: string}>
     */
    public function run(int $seconds, ?callable $tick = null): array
    {
        $tills = [];

        foreach ($this->shops as $shop) {
            $this->seq[$shop['branchId']] = time() * 100;

            foreach ($shop['tills'] as $till) {
                $tills[] = ['shop' => $shop, 'till' => $till];
            }
        }

        if ($tills === []) {
            throw new RuntimeException('No tills to push from: run loadtest:seed first.');
        }

        $start = microtime(true);
        $end = $start + $seconds;
        $due = new SplPriorityQueue;
        $due->setExtractFlags(SplPriorityQueue::EXTR_BOTH);

        foreach ($tills as $i => $till) {
            $at = $start + $this->every * $i / count($tills);
            $due->insert($i, -$at);
        }

        $multi = curl_multi_init();
        /** @var array<int, array{handle: CurlHandle, till: string, due: float, started: float, size: int}> $open */
        $open = [];
        $lastTick = $start;

        while (true) {
            $now = microtime(true);

            while (! $due->isEmpty() && count($open) < $this->concurrency) {
                /** @var array{data: int, priority: float} $next */
                $next = $due->top();
                $at = -$next['priority'];

                if ($at > $now || $at >= $end) {
                    break;
                }

                $due->extract();
                $i = $next['data'];
                $handle = $this->request($tills[$i]['shop'], $tills[$i]['till']);
                curl_multi_add_handle($multi, $handle);
                $open[spl_object_id($handle)] = ['handle' => $handle, 'till' => $tills[$i]['till']['id'], 'due' => $at, 'started' => microtime(true), 'size' => $this->template->size()];
                $due->insert($i, -($at + $this->every));
            }

            curl_multi_exec($multi, $running);

            while ($done = curl_multi_info_read($multi)) {
                $handle = $done['handle'];
                $request = $open[spl_object_id($handle)];
                unset($open[spl_object_id($handle)]);
                $this->results[] = $this->result($request, $handle, $done['result']);
                curl_multi_remove_handle($multi, $handle);
                curl_close($handle);
            }

            if ($tick !== null && $now - $lastTick >= 1) {
                $lastTick = $now;
                $tick($this->results, count($open));
            }

            if ($open === [] && $now >= $end) {
                break;
            }

            if ($open !== []) {
                curl_multi_select($multi, 0.01);
            } else {
                $wake = min($end, $due->isEmpty() ? $end : -$due->top()['priority']);
                usleep((int) max(1000, min(50000, ($wake - microtime(true)) * 1_000_000)));
            }
        }

        curl_multi_close($multi);

        return $this->results;
    }

    /**
     * @param  array{companyId: string, branchId: string, key: string, tills: list<array{id: string, code: string}>}  $shop
     * @param  array{id: string, code: string}  $till
     */
    private function request(array $shop, array $till): CurlHandle
    {
        $firstSeq = $this->seq[$shop['branchId']];
        $this->seq[$shop['branchId']] += $this->template->size();
        $number = $this->number[$till['id']] = ($this->number[$till['id']] ?? 0) + 1;
        $body = (string) gzencode($this->template->body($shop['companyId'], $shop['branchId'], $till['id'], $till['code'], $firstSeq, $number));

        $handle = curl_init(rtrim($this->url, '/').'/api/v1/sync/push');
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer '.$shop['key'],
                'X-SSPOS-Company-Id: '.$shop['companyId'],
                'X-SSPOS-Branch-Id: '.$shop['branchId'],
                'X-SSPOS-Register-Id: '.$till['id'],
                'X-SSPOS-Contract: 1',
                'X-SSPOS-Store-Protocol: 1',
                'X-SSPOS-App-Version: loadtest',
                'Content-Type: application/json; charset=utf-8',
                'Content-Encoding: gzip',
                'Accept: application/json',
            ],
        ]);

        return $handle;
    }

    /**
     * @param  array{handle: CurlHandle, till: string, due: float, started: float, size: int}  $request
     * @return array{till: string, started: float, ms: float, lagMs: float, status: int, accepted: int, error: string}
     */
    private function result(array $request, CurlHandle $handle, int $curlResult): array
    {
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $reply = json_decode((string) curl_multi_getcontent($handle), true);
        $accepted = is_array($reply) && is_int($reply['accepted'] ?? null) ? $reply['accepted'] : 0;
        $error = match (true) {
            $curlResult !== CURLE_OK => curl_strerror($curlResult),
            $status !== 200 => is_array($reply) && is_string($reply['code'] ?? null) ? $reply['code'] : 'HTTP '.$status,
            $accepted !== $request['size'] => "accepted {$accepted} of {$request['size']}",
            default => '',
        };

        return [
            'till' => $request['till'],
            'started' => $request['started'],
            'ms' => round((microtime(true) - $request['started']) * 1000, 1),
            'lagMs' => round(max(0, $request['started'] - $request['due']) * 1000, 1),
            'status' => $status,
            'accepted' => $accepted,
            'error' => $error,
        ];
    }

    /**
     * p50, p95, p99 and max of the reply times, the error count and the pushes a second.
     *
     * @param  list<array{till: string, started: float, ms: float, lagMs: float, status: int, accepted: int, error: string}>  $results
     * @return array{pushes: int, errors: int, perSecond: float, p50: float, p95: float, p99: float, max: float, maxLagMs: float}
     */
    public static function summary(array $results): array
    {
        $ms = array_column($results, 'ms');
        sort($ms);
        $started = array_column($results, 'started');
        $span = $started === [] ? 0 : max($started) - min($started);
        $at = fn (float $p) => $ms === [] ? 0.0 : (float) $ms[min(count($ms) - 1, (int) ceil($p * count($ms)) - 1)];

        return [
            'pushes' => count($results),
            'errors' => count(array_filter($results, fn (array $result) => $result['error'] !== '')),
            'perSecond' => $span > 0 ? round(count($results) / $span, 1) : (float) count($results),
            'p50' => $at(0.50),
            'p95' => $at(0.95),
            'p99' => $at(0.99),
            'max' => $ms === [] ? 0.0 : (float) end($ms),
            'maxLagMs' => $results === [] ? 0.0 : (float) max(array_column($results, 'lagMs')),
        ];
    }
}
