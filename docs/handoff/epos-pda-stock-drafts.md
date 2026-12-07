# Handheld (PDA) stock screens: what the till needs (for the EPOS team)

**Date:** 7 December 2026
**Portal:** https://retail-v2-portal.sspos.co.uk
**Contract proposal:** `pda-stock-drafts`, the folder sent with this note (`README.md`, `schemas/`, `samples/`,
`ownership.additions.json`, `enums.additions.json`). The full details are in its README; this note is the summary.

## Summary

The PDA app's stock screens (**Adjust Stock**, **Stock Take**, **Upload New Stock** (goods in) and **returns to the
supplier**) show "Coming soon" in every shop today. That is correct: the portal answers their calls with
`501 NOT_AVAILABLE_YET`, because **no till can book these documents yet**.

- **Portal side:** built, tested and switched off (`PDA_STOCK_DRAFTS=false`).
- **Till side:** not built. Till 0.1.99 (6 December) takes only purchase orders from the portal. In the 0.1.85 pack,
  `hubDrafted` covers `PurchaseOrder` only.
- **The proposal still fits the current pack.** The seven tables it uses (`StockTake`, `GoodsReceipt`,
  `PurchaseReturn` and their lines, plus `StockMovement`) are the same in 0.1.85 as in v1.4.1. It is additive only:
  `X-SSPOS-Contract` stays `1`, and nothing is removed or renamed.

**The rule that does not change:** the portal never writes stock. The till stays the only writer of stock and of its
stock ledger.

## How it works (six steps)

1. The handheld sends a stock document to the portal. The portal saves it as a **draft for one shop**, with an id
   it makes (a ULID) and `rowVersion` 0.
2. The draft goes down **only in that shop's pull**, like a head-office purchase order today (§10.6, `hubDrafted`).
3. The till **applies it when it pulls it**, in one local transaction, against its own stock at that moment.
4. Once the portal has sent it, the draft is **the shop's**: the portal never sends it again or changes it.
5. The till pushes **the same row** with the outcome (confirmed, or rejected with a reason), with its usual rows
   (`StockMovement`, the order's `receivedQty` …).
6. The portal reads the outcome from that push and shows it on the handheld. Nothing is echoed back.

This is the head-office purchase order path the till already has, used for four more documents.

## The four documents

| Handheld screen | Contract entity | Outcome the till pushes on the same row |
|---|---|---|
| Adjust Stock (+/−, damaged, opening stock, "this is the count") | **`StockAdjustmentDraft`** (new table, branch-owned) | `confirmed` (with `qtyBefore` / `qtyDelta` / `qtyAfter` and the `stockMovementId`) or `rejected` (with `rejectReason`) |
| Stock Take (many products) | `StockTake` + `StockTakeLine`, `origin: headOffice` | `approved` (variance worked out at apply) or `cancelled` + `cancelReason` |
| Upload New Stock (goods in against a purchase order, partial deliveries allowed) | `GoodsReceipt` + `GoodsReceiptLine`, `origin: headOffice` | `posted` or `cancelled` + `cancelReason` |
| Return to supplier (optionally against an order line) | `PurchaseReturn` + `PurchaseReturnLine`, `origin: headOffice` | `sent` or `cancelled` + `cancelReason` |

**Why `StockAdjustmentDraft` is a new table.** `StockMovement` is the till's append-only ledger: it needs `qtyBefore`
and `qtyAfter`, which only the till knows when it applies the change, and it has no "refused" state. A count ("34
on the shelf") is not a movement until the till works out the difference. The other three reuse the till's own
tables and posting code.

## What the till team builds (README §10)

1. **New table** `StockAdjustmentDraft` (README §5.1): branch-owned and `hubDrafted`.
2. **New members:**
   - `StockTake.origin`, `StockTake.cancelReason`;
   - `GoodsReceipt.origin`;
   - `PurchaseReturn.origin`, `PurchaseReturn.cancelReason`;
   - `PurchaseReturnLine.purchaseOrderLineId`;
   - the enums in `enums.additions.json`.
3. **Apply `hubDrafted` rows for the seven tables**, reusing the head-office order path:
   - only rows for this shop, with `origin: headOffice` (every `StockAdjustmentDraft`);
   - lines after their header;
   - a changed row for an id already applied is refused and recorded as a `SyncConflict`.
4. **Apply at pull** (README §6, §7):
   - an adjustment becomes one `StockMovement` (the type table is in §7);
   - a stock take is approved, with the variance against the stock at apply;
   - a goods receipt is posted as normal goods in;
   - a return is booked as `sent`.

   Each document is one transaction. A failed check (§8) means the document is rejected with a reason, never a 4xx
   on the pull.
5. **Push the outcome rows** as the shop's own changes. The pulled row itself is written without a ChangeLog entry.
6. **Screens:** these documents show "From head office / handheld" and are read-only at the till, like head-office
   orders.
7. **Tell us the first till version** that has all this.

Samples: `samples/pull-reply.stock-drafts.json` (what the till pulls) and
`samples/push-request.stock-drafts-outcome.json` (what it pushes back). The schemas are in `schemas/`.

## Questions for the EPOS team (README §11), with our proposal

| # | Question | Our proposal |
|---|---|---|
| Q1 | Apply a draft without a person at the till? A stock take over the till's approval thresholds, and a return (`draft` → `sent`)? | Apply at pull, no manager step. If you want a manager for stock takes over the threshold, leave it in `review`; the portal will show "waiting at the till" |
| Q2 | A decrease or return that takes stock below zero | Follow the product's `negativeStockMode` (`block` → reject) |
| Q3 | A count with no difference | Confirm with `qtyDelta` 0 and no movement |
| Q4 | User ids (`startedByUserId`, `receivedByUserId` …) | We send `""`, as on head-office orders, plus `enteredBy` text on adjustments. Or give us a fixed "head office" user id |
| Q5 | Numbers `HS-{shop}-000001` (stock takes) and `HR-{shop}-000001` (returns) | Our per-shop numbers, like `HO-`. Tell us if your unique indexes need you to number them yourselves |
| Q6 | More delivered than is outstanding on the line, at apply | Reject (the portal already refuses `OVER_RECEIPT` when it can see it) |
| Q7 | Reject reason | Free text is enough for the handheld; add a code if you have one |
| Q8 | Adjustment reasons | The fixed list `damaged`, `expired`, `theft`, `countCorrection`, `other`. Or tell us to send a `reasonId` from your `Reason` rows |
| Q9 | Stock take variance | Against the till's stock **when it applies the count**, so sales between the count and the sync are not lost |
| Q10 | Return against an order | `PurchaseReturnLine.purchaseOrderLineId` (new). Or tell us you prefer `goodsReceiptLineId` |
| Q11 | A draft dated in a locked day or closed period | Your call: reject, or book it today |
| Q12 | How the portal knows a till supports it | The first version number. The portal compares `X-SSPOS-App-Version`. A capability in `hello` is welcome if you prefer |

## Switching it on (after your release)

1. **You:** a till release with the above. Please tell us its version and the date.
2. **Joint test** on a test-only shop with that till (below).
3. **The portal (with the owner's yes):**
   - `PDA_STOCK_DRAFTS=true`;
   - `PDA_STOCK_DRAFTS_MIN_TILL` = your version.
4. **Per shop:** once its **main till** is on that version, the screens open in the PDA app by themselves.
   - A shop on an older till keeps "Coming soon" (501).
   - A shop whose till licence lacks the `purchasing` feature sees "Not in licence" (403 `FEATURE_NOT_INCLUDED`).

## Joint end-to-end test

On a test-only shop with the new till, from the PDA app:

| Check | Expected at the till | Expected on the PDA |
|---|---|---|
| Adjust +5 and −2 (damaged) | Two `StockMovement` rows (`adjustment`, `damaged`); stock +3 | Confirmed, with before / after |
| "This is the count": 34 | One `stockTake` movement for the difference (none if 0) | Confirmed |
| Stock take of 3 products | Approved; variance against stock at apply | Approved, with the variances |
| Goods in: part of an order, then the rest | Two posted receipts; order `partReceived` → `received` | Each delivery posted; nothing outstanding |
| Return 1 item against an order line | Return `sent`; `supplierReturn` movement | Sent |
| Rejections: archived product, product not stock-tracked, receiving more than outstanding | Rejected with a reason, nothing booked | The till's reason shown |
| Same draft pulled twice | Applied once | One document |

## Tested on the portal side

- **33 stock-draft tests (598 checks), inside the full suite of 4,289 tests:**
  - switch off: every stock call gets a 501 and the pull is byte-identical;
  - the minimum till version;
  - each document's create, repeat, edit, cancel and the 409s;
  - one shop never sees another's drafts;
  - every pulled draft is valid against the proposal schemas;
  - a simulated till push gives the right outcome, and a draft is never sent again.
- **Not tested yet:** a real till. No till has pulled a draft yet.

## What we need from the EPOS team

1. Answers to **Q1–Q12** (or "agreed" for our proposals).
2. **Which till version** will carry this, and roughly when.
3. A **joint test** once a test till has that build.
