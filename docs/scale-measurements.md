# Scale, step 0: the live database measured (2026-12-07)

Module 7.6, step 0 of `docs/scale-plan.md`. These measurements are **read-only**: `php artisan db:show --counts` and
`COUNT(*)` grouped by month, run through Laravel on the live server. The script was deleted afterwards and nothing was
changed. Row counts from `db:show` are MySQL estimates, and sizes include indexes.

## The server and the database today

| | |
|---|---|
| Server | Shared VPS: 4 cores, 15 GB RAM, 193 GB disk (139 GB free). It also runs the old portal and pak-pos |
| Database | MySQL 8.0.46; 325 tables; **5.5 GB** for this portal (`/var/lib/mysql` holds 16 GB in all) |
| Businesses | 39 businesses, 41 shops |
| Active in the last 30 days | 24 shops in 23 businesses pushed; 19 shops had sales |

## The biggest tables

| Table | Rows | Size | What it is |
|---|---|---|---|
| `sync_applied_changes` | 4.76 M | 1.76 GB | The push ledger: one row per accepted pushed change, for de-duplicating retries |
| `products` | 0.94 M | 1.07 GB | Each business's own catalogue |
| `price_histories` | 0.96 M | 0.65 GB | Price changes, about one per product so far |
| `product_barcodes` | 0.94 M | 0.59 GB | Barcodes |
| `sales` | 50 k | 0.25 GB | Sales, about 5 KB a row |
| `stock_movements` | 175 k | 0.22 GB | |
| `till_audit_logs` | 208 k | 0.18 GB | |
| `journal_lines` / `sale_lines` | 128 k / 119 k | 0.11 GB each | |

## Growth

| Per month | Oct | Nov | Dec (1–7) |
|---|---|---|---|
| `sync_applied_changes` | 1.56 M | 2.54 M | 0.66 M |
| `sales` | 10 k | 30 k | 9 k |
| `products` (new businesses' catalogues) | 348 k | 466 k | 130 k |

Each active shop adds, per month:

| Table | Rows | Size |
|---|---|---|
| `sync_applied_changes` | about 100,000 (the busiest shop: 375,000) | **about 37 MB** (389 bytes a row) |
| `sales` | about 1,900 | about 9.5 MB |
| `sale_lines` | about 4,400 | about 4 MB |
| A new business's catalogue (once, not monthly) | about 24,000 products, the largest 98,000 | about 59 MB |

## What this means

1. **`sync_applied_changes` is the main cost: two thirds of the monthly growth, and nothing prunes it.**
   - It grows with pushed changes, not with sales.
   - It only needs recent rows: a till retries a recent `seq`, and an initial upload is checked while it is open
     (`ChangeLedger`, `CloudUploads`).
   - Pruning rows older than a safe window, once confirmed with the EPOS team, would hold it at a few months' worth.
     That is a far smaller change than partitioning.
2. **Roughly 55 MB per active shop per month in all.**

   | Active shops | Growth per month | 139 GB free lasts |
   |---|---|---|
   | 100 | about 5.5 GB | about 2 years |
   | 1,000 | about 55 GB | **under 3 months** |

   Pruning the ledger takes off about 37 MB of each 55 MB.
3. **Catalogues are the second biggest cost: about 59 MB per business, once.** At 1,000 businesses that is about
   60 GB, from `products`, `price_histories` and `product_barcodes`. Partitioning would not help these (they are not
   dated); it is a question of row size and disk.
4. **`sales` rows are wide (about 5 KB).** At 1,000 shops that is about 9.5 GB a month. They are worth looking at in
   step 3 (which columns hold the bulk), before any partitioning.
5. **`scheduled_task_runs` is fine:** pruned nightly (30 days kept), steady at about 220,000 rows.

## Next

- **Step 1** (load-test kit) and **step 2** (the run on a test VPS) measure push speed and lock waits at 100, 500 and
  1,000 shops.
- **Step 3** candidates from these numbers:
  - a safe pruning window for `sync_applied_changes` (to agree with the EPOS team: how far back can a till retry?);
  - why `sales` rows are about 5 KB.
- Partitioning is not needed at today's size (5.5 GB). Reconsider it after step 2.
