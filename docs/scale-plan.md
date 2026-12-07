# Plan: scale, module 7.6 (for the owner's approval)

**Status:** proposed 2026-12-07, not started. Nothing here changes the live portal until each step is approved.
**Background:** `docs/scaling.md` (the groundwork done in 2.1 and 3.1, and the push path fixed on 2026-09-30).

## Why now, and why not all at once

The portal has been live since October 2026. Before many real shops join, we need to know three things:

- how many shops one server can carry;
- what breaks first;
- how fast the database grows.

Partitioning, archiving and sharding are costly to change on a live database, so each one is done only when
measurements show it is needed, not before.

## Steps

| # | Step | What it gives | Touches the live site? |
|---|---|---|---|
| 0 | **Measure the live database (read-only):** size and rows per big table (`till_sales`, `till_sale_lines`, `till_stock_movements`, `till_applied_changes`, audit), and growth per shop per month | Real numbers to size the rest | No: read-only queries on `information_schema` |
| 1 | **Load-test kit:** an artisan command that makes N synthetic businesses, shops and tills with sync keys on a **test server**, and a load generator that pushes realistic batches (from the pack samples) every 30 s per till; collect push timings, MySQL lock waits, queue lag and database growth | A repeatable test | No |
| 2 | **Run it:** 100, then 500, then 1,000 shops (1–3 tills each). Targets from `docs/scaling.md`: push p95 under 1 s, no lock wait over 1 s, the queue keeps up, growth per shop per month known | A report: what the server carries and where it breaks | No |
| 3 | **Fix what step 2 finds:** for example per-row PHP work in the push, queue workers, MySQL settings, missing indexes. Each fix is its own branch, with a re-run of the test | The portal carries the target load | Yes, as normal changes, one at a time |
| 4 | **Partitioning (only if step 0 or 2 shows it is needed):** monthly RANGE partitions on the biggest tables. The primary key must include the date, so it is a planned migration with a backup and a quiet hour | Fast queries on big tables | Yes: a planned window |
| 5 | **Archiving (later):** keep 24 months hot. With the portal live since October 2026, that is not before late 2028. Write it down now, build it then | Smaller hot tables | Later |
| 6 | **Sharding (later):** only when one server is not enough after steps 3–4 | More than one database server | Later |

## Decisions for the owner

1. **A test server for the load test.** The live VPS also runs the old portal and pak-pos, so load-testing on it
   would slow real shops. We need either a short-lived VPS (paid by the hour or the month) or a time window agreed
   with you. **Recommended:** a short-lived VPS of the same size as the live one, removed after the test.
2. **The targets:** push p95 under 1 s and no lock wait over 1 s at 1,000 shops. Agree, or change them.
3. **Partitioning and archiving:** do them only when the numbers call for it (recommended), or now regardless.

## Estimate

| Steps | Time |
|---|---|
| 0–2 | About 2–3 days of work, once the test server exists |
| 3 | Depends on what step 2 finds |
| 4 | About 1–2 days, if needed |
