<?php

namespace App\Domain\LoadTest;

/**
 * Module 7.6: the load-test kit's safety catch. Every loadtest command asks it first: the kit is off unless
 * LOADTEST_ENABLED=true, and it never runs on (or pushes to) a live portal, whatever the switch says.
 */
final class LoadTestGuard
{
    /**
     * Why the kit may not run here, or null when it may. `$target` is the portal a run pushes to.
     */
    public static function refusal(?string $target = null): ?string
    {
        if (! config('loadtest.enabled')) {
            return 'The load-test kit is off. Set LOADTEST_ENABLED=true in .env, on a test server only.';
        }

        foreach (array_filter([config('app.url'), $target]) as $url) {
            $host = self::host((string) $url);

            if (in_array($host, (array) config('loadtest.refuse_hosts'), true)) {
                return "Refused: {$host} is a live portal. The load test runs on a test server only.";
            }
        }

        return null;
    }

    private static function host(string $url): string
    {
        $host = parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST);

        return strtolower(rtrim(is_string($host) ? $host : '', '.'));
    }
}
