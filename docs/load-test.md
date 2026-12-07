# The load-test kit (module 7.6, step 1)

Three artisan commands to measure how many shops one server carries (`docs/scale-plan.md`). **Test servers only.**
The kit does nothing unless `LOADTEST_ENABLED=true`, and it refuses the live portals (`retail-v2-portal`, `pak-pos`,
`portal` .sspos.co.uk) whatever that switch says, both as this install's `APP_URL` and as a run's `--url`.

| Command | What it does |
|---|---|
| `loadtest:seed --shops=100 --max-tills=3` | Adds synthetic businesses named `Load test 0001`…, each with one shop, 1–3 tills and a sync key. Run it again to add more (100 → 500 → 1,000). Writes `storage/app/private/loadtest/tills.json` (the sync keys, owner-readable only) |
| `loadtest:run --minutes=10 --every=30` | Every seeded till pushes a sale (the pack's sample push: 9 changes) every 30 s, spread evenly. Prints p50/p95/p99 reply times, errors and pushes a second; writes each push to `run-<time>.csv`. `--shops=N` uses the first N shops only; `--url` pushes to another server |
| `loadtest:report` | Row-lock waits (MySQL counters), the queue (jobs waiting, the oldest, failed jobs) and the push tables' sizes, with the change since the last report. Run it before and after each run |

## Step 2 on the test server

1. A VPS like the live one (4 cores, 15 GB). Deploy the portal as normal, with a queue worker and the scheduler,
   and `LOADTEST_ENABLED=true` in `.env`. Optionally load a copy of the live database first, for realistic table sizes.
2. `php artisan loadtest:seed --shops=100`, then `loadtest:report`, `loadtest:run --minutes=15`, `loadtest:report`.
3. Repeat with `loadtest:seed --shops=400` (500 in all) and `--shops=500` (1,000 in all).
4. Targets: push p95 under 1 s, no lock wait over 1 s, the queue keeps up (jobs waiting does not grow run to run).
5. If `loadtest:run` warns that it ran late, the generator itself was the limit: raise `--concurrency`, or run it
   from a second machine with `--url` (copy `tills.json` there).

## What a run pushes

Each push is a new sale from that till (`App\Domain\LoadTest\PushTemplate`): fresh row ids, the shop's own company,
branch and till ids, receipt `LT-<till>-<number>`, and the sample's times moved to now. A shop's tills share one seq
counter, because the portal's push ledger is keyed by (branch, seq), and each run starts it at the clock, so a later
run is never taken for a retry. On a local smoke run (10 shops, 19 tills, a push every 5 s, SQLite) all 114 pushes
were accepted, with p95 75 ms. Each push queued one job.
