# Handheld stock documents (`pda-stock-drafts`) — the till team's answers

**For:** the portal team, in answer to the `pda-stock-drafts` proposal (README.md, HANDOFF.md).
**From:** the SSPOS till team, 2026-12-07. **Status:** built on `main`, not released yet. The contract is
`docs/web-portal-api.md` **§10.8**; schemas, samples and `samples/ownership.json` are regenerated.

## 1. In short

The plan is agreed: the portal drafts a document for one shop, the till books it and pushes the outcome on the same
row. Four things to note — please change them on your side (section 3):

1. **A stock take is approved by the till straight after the pull — by default.** The till fills in the expected
   quantities from its own stock and approves it as head office: one push, `approved`. A shop can turn on **"Manager
   approves handheld counts"** (Settings → Stock take, setting `stock.handheld_take_needs_manager`, off by default);
   then the take waits in `review` until a manager approves or cancels it on the till. Show "waiting at the till"
   while it is `review` (also when the till could not approve it by itself, e.g. a locked day).
2. **A count's variance is against the till's stock when the line was counted** (`countedAt`), not when the till
   applies it — then booked onto the stock as it is now. That is what keeps the sales made between the count and the
   sync (your stated aim): measured "at apply", a sale after the count would be counted as missing.
3. **A return takes the till's own number** (`PR-{branchCode}-{00000}`); your `HR-` number is not read.
4. **Write a document and all its lines in one transaction**, so a pull never shows a document without its lines.

## 2. Answers to Q1–Q12

| Q | Answer |
|---|---|
| Q1 apply without a person | Yes, booked by the till after the pull, by its own rules — adjustments, deliveries, returns **and stock takes** (approved as head office, by default). Only if the shop turned on "Manager approves handheld counts" does a stock take wait in `review` for a manager on the till's Stock take screen; it then comes up again as `approved` (or `cancelled` with `cancelReason`). |
| Q2 below zero | The shop's own rule (`stock.negative_policy`, the same for every product): `Block` → rejected with the reason; `Warn` / `Allow` → booked. There is no per-product `negativeStockMode` on the till. |
| Q3 count with no difference | Agreed: `confirmed`, `qtyDelta` 0, `stockMovementId` `null`, no movement. |
| Q4 user ids | Agreed: send `""`. The till's history names the actor "Head office (handheld)", with `enteredBy` on an adjustment. |
| Q5 numbers | `HS-` on a stock take is kept as you send it. A return's `number` is unique per shop on the till, so **the till numbers it** (`number`, `reference` `PR-LDS-00012`) and never reads yours; show the till's `reference` once the return comes up. |
| Q6 over-receipt | Agreed: refused (`cancelled`, `cancelReason`), nothing booked. |
| Q7 reject reasons | Free text, as proposed — the product's name and why. No code. |
| Q8 reasons | The fixed list, as proposed. The till maps it to its own reasons (`Damaged`, `Expired`, `Theft/shrinkage`, `Stock count correction`, `Other`). **Movement types differ from your §7 table:** an increase or decrease is type `adjustment` under that reason (as the till's own Adjust stock screen books it), a count is `adjustment` with reason `Stock count correction`, opening stock is `openingStock`. |
| Q9 variance basis | **Changed** — see section 1 point 2. Every line must carry `countedAt`. |
| Q10 return against an order | Agreed: `PurchaseReturnLine.purchaseOrderLineId` (optional). The line must be on the return's order, with the same product. |
| Q11 locked day | An adjustment is booked today: refused only if today is locked. A delivery is checked on its `receivedDate`, a return on its `returnDate` (as at the till): a locked day is refused with the reason. |
| Q12 version | The next main release after 0.1.99; we confirm the number when it is released. Compare `X-SSPOS-App-Version`; no `hello` capability. |

## 3. What the portal changes

- Take the regenerated pack: `samples/ownership.json` (`hubDrafted` now lists the seven tables), the new
  `schemas/entities/StockAdjustmentDraft.schema.json`, the changed `StockTake`, `GoodsReceipt`, `PurchaseReturn`,
  `PurchaseReturnLine` schemas, `samples/enums.json` and the samples `samples/pull-reply.handheld-stock.json` and
  `samples/entities/*.json` for the seven tables.
- **One transaction per document**, document first, its lines straight after it. The till books only after a pull
  that took everything waiting (`hasMore` false); a document with no lines yet waits.
- **Stock take:** `scope` `productList`, `countUncountedAsZero` false, `isHighValueCount` false, 1–500 lines, every
  line counted with `countedAt`. By default expect one push, `approved` (with `snapshotQty`, `unitCost` and the
  till's `productName` on each line). If the shop has "Manager approves handheld counts" on, expect two: `review`
  (with `recountRequired` too), then `approved` or `cancelled`. `status` is never read from a pull, so `review` or
  `draft` there makes no difference.
- **Return:** show the till's `reference` after its push; keep `HR-` only as your own label if you need one.
- Send the till's own columns empty (the list is in §10.8); they are never read from a pull.
- Never send a document again once sent. A different copy of one the till holds is refused and raised on the shop's
  Sync status screen as a conflict; a new line for a document the till has booked is refused the same way.

## 4. Joint test (adjusted)

On a test-only shop with the new till, from the PDA app:

| Check | Expected at the till | Expected on the PDA |
|---|---|---|
| Adjust +5 and −2 (damaged) | Two `adjustment` movements (reasons Other, Damaged); stock +3 | Confirmed, with before / after |
| "This is the count": 34 | One `adjustment` movement (reason Stock count correction) for the difference against the stock at `enteredAt`; none if 0 | Confirmed |
| Stock take of 3 products (setting off — the default) | Approved by itself; variance against the stock at each line's `countedAt` | Approved with the variances |
| Stock take with "Manager approves handheld counts" on | `review` on the Stock take screen; the manager approves | Waiting at the till, then approved |
| Goods in: part of an order, then the rest | Two posted receipts; order `partReceived` → `received` | Each delivery posted; nothing outstanding |
| Return 1 item against an order line | Return `sent`, numbered `PR-…`; `supplierReturn` movement | Sent, with the till's reference |
| Rejections: archived product, product not stock-tracked, more than outstanding, Block and below zero | Rejected / cancelled with a reason, nothing booked | The till's reason shown |
| Same draft pulled twice | Booked once | One document |

## 5. Tested on the till side

Pulls: a draft taken in waiting and the till's columns never read; a line before its take; a document not saying
`headOffice`; the shop's own take and its lines untouched; a changed copy refused and flagged once per version, the
same copy no change; the till's outcome sent back is no change; a late line for a posted delivery refused and
flagged; a line cannot move; a return numbered by the till; another shop's draft not taken; the sample pull applied.
Booking: +5 / −2 damaged; a count against the stock when counted (a sale after it kept); a count with no difference;
opening stock at its cost; one balanced general-ledger entry for each (wastage, shrinkage, opening balances);
archived and untracked products; Block and below zero; a decrease with no reason; a locked day; booked once when run
twice; a stock take approved by itself by default; with the manager setting on, to `review` and approved by a
manager, with a line the portal made before the count; a take with an
uncounted product or "count the rest as zero"; a document whose lines have not arrived; deliveries part then the rest
and an over-receipt; a return against an order line; another shop's draft; cloud sync off; the pass runs only after a
pull that took everything.
