# docs/web-portal-api.md — section 10.8 (extract)

### 10.8 The handheld's stock documents — the portal drafts, the till books (revision 1.4, 2026-12-07)

Answers to the portal team's `pda-stock-drafts` proposal: `docs/web-portal-api/PDA-STOCK-DRAFTS.md`. The PDA's
Adjust stock, Stock take, Upload new stock (goods in) and Return to supplier screens never write stock on the portal.
The portal **drafts a document for one shop** and sends it down in that shop's `pull`, the §10.6 way (`hubDrafted`);
the shop's till books it **by its own rules** and pushes the outcome on the same row as its own change. Seven tables
(`samples/ownership.json` `hubDrafted`): `StockAdjustmentDraft` (new, branch-owned), `StockTake` + `StockTakeLine`,
`GoodsReceipt` + `GoodsReceiptLine`, `PurchaseReturn` + `PurchaseReturnLine`. Sample
`samples/pull-reply.handheld-stock.json` (Leeds: a damaged-stock adjustment, a two-product count, a delivery on
`HO-000123`, a return), `samples/entities/{StockAdjustmentDraft,StockTake,StockTakeLine,GoodsReceipt,GoodsReceiptLine,PurchaseReturn,PurchaseReturnLine}.json`;
enums `StockAdjustmentDraftType` (`stockIncrease`, `stockDecrease`, `openingStock`, `stockCount`),
`StockAdjustmentDraftStatus` (`pending`, `confirmed`, `rejected`), `StockAdjustmentReason` (`damaged`, `expired`,
`theft`, `countCorrection`, `other`), `StockTakeOrigin` / `GoodsReceiptOrigin` / `PurchaseReturnOrigin` (`branch`,
`headOffice`) in `samples/enums.json`.

- **What you send.** Every row with envelope `branchId` = the shop. A `StockTake`, `GoodsReceipt` or `PurchaseReturn`
  must say **`origin: "headOffice"`** (anything else is refused); any `StockAdjustmentDraft` is the handheld's.
  Quantities are base units, ≥ 0, at most 4 decimal places. **Write a document and all its lines in one transaction**,
  so no `pull` ever shows the document without all its lines; send the document first and its lines straight after
  it (a line that arrives first waits for its document, §8). A line never moves to another document.
- **When the till books.** After a sync whose `pull` took everything waiting (`hasMore` false), on the shop's main
  (or single) till with cloud sync on — about 30 seconds after you write the rows (`sync.interval_seconds`). Oldest
  first, at most 100 a run; **each document in a transaction of its own** (a fault books nothing of it and it is
  tried again after the next sync). A document whose lines have not arrived yet waits. History and the audit log
  name the actor "Head office (handheld)" (`: {enteredBy}` on an adjustment); send `""` for every user id.
- **Columns the till owns are never read from a pull** — send them empty (zero, `null` or `""`):
  `StockAdjustmentDraft` `status`, `confirmedAt`, `rejectedAt`, `rejectReason`, `qtyBefore`, `qtyDelta`, `qtyAfter`,
  `stockMovementId`; `StockTake` `status`, `approvedByUserId`, `approvedAt`, `cancelledAt`, `cancelReason`, the
  recount / approval thresholds; `StockTakeLine` `snapshotQty`, `unitCost`, `recountRequired`, `productName`;
  `GoodsReceipt` `status`, `postedAt`, `cancelledAt`, `cancelReason`; `GoodsReceiptLine` `isShortOrOver`;
  `PurchaseReturn` `number`, `reference`, `status`, `sentAt`, `sentByUserId`, every credit member, `cancelledAt`,
  `cancelReason`.
- **Adjustment** (`StockAdjustmentDraft`: `productId`, `type`, `quantity`, `unitCost`, `reason`, `note`,
  `enteredAt`, `enteredBy`; `productUnitId` / `enteredQuantity` / `conversionToBase` are shown, `quantity` is what is
  booked). Booked as the till's Adjust stock screen books one: today must not be a locked day (the till's day lock), the
  shop's negative-stock rule (`stock.negative_policy`: Block refuses it), one `StockMovement` (`refType`
  `StockAdjustmentDraft`, `refId` = the draft), the audit row and the general-ledger entry. `stockIncrease` /
  `stockDecrease` → type `adjustment`, `±quantity`, under the till's reason of the same meaning (`Damaged`,
  `Expired`, `Theft/shrinkage`, `Stock count correction`, `Other`; a decrease must give a `reason`);
  `openingStock` → type `openingStock`, `+quantity` at `unitCost` (else the product's cost); `stockCount` = "this is
  what is on the shelf": type `adjustment`, reason `Stock count correction`, **`quantity` − the till's stock at
  `enteredAt`**, booked onto the stock now (a sale after the count stays sold); no difference → confirmed,
  `qtyDelta` 0, `stockMovementId` `null`. Outcome: `status` `confirmed`, `confirmedAt`, `qtyBefore` / `qtyDelta` /
  `qtyAfter`, `stockMovementId` — or `rejected`, `rejectedAt`, `rejectReason`.
- **Stock take** (`origin: headOffice`, `reference` = your `HS-…`, kept as sent; `scope` **`productList`**,
  `countUncountedAsZero` false, `isHighValueCount` false; 1–500 lines, each **counted** with its **`countedAt`**).
  The till fills each line's `snapshotQty` (the till's stock at the count), `unitCost` and `productName`. **By
  default the till approves it straight away as head office** (variance = counted − the till's stock when the line
  was counted, posted onto the stock as it is then, one `stockTake` movement per line with a difference; `status`
  `approved`, `approvedAt`) — one push. **When the shop has turned on "Manager approves handheld counts"** (the
  shop's setting `stock.handheld_take_needs_manager`, Settings → Stock take), the till instead sets the take to
  **`review`** with `recountRequired` on each line — that push means "waiting at the till" — and a manager approves
  it or cancels it (`cancelled`, `cancelledAt`, `cancelReason`) on the till; that comes up as a second push. A take
  the till cannot approve by itself (a locked day, say) also waits in `review` for a manager. A take the till
  refuses is `cancelled` with `cancelReason`.
- **Delivery** (`GoodsReceipt` `origin: headOffice`, `purchaseOrderId` = one of this shop's orders, `sent` or
  `partReceived`; each line's `purchaseOrderLineId` on that order with the same product, `receivedQty` > 0 = what
  arrived in this delivery). Posted as the till's normal goods-in: `receivedDate` must be an open day and not in the
  future, more than is outstanding on a line is refused. Outcome: `posted`, `postedAt`, the `received` movements, the
  order's `status` (`partReceived` / `received`) and lines' `receivedQty` as for any goods-in — or `cancelled`,
  `cancelledAt`, `cancelReason`.
- **Return** (`PurchaseReturn` `origin: headOffice`, `supplierId`, optional `purchaseOrderId` of this shop; lines
  `qty` > 0, optional **`purchaseOrderLineId`** — new — on that order with the same product). The till gives it **the
  shop's next return number** (`number`, `reference` `PR-{branchCode}-{00000}`; your `HR-` number is not read — show
  the till's `reference` once it comes up) and sends it as its normal return: `returnDate` an open day, no more back
  than the order delivered less its other returns, the shop's negative-stock rule. Outcome: `sent`, `sentAt`, the
  `supplierReturn` movements — or `cancelled`, `cancelledAt`, `cancelReason`.
- **Refusals** are free text for the handheld (the product's name and why: archived, does not keep stock, comes in
  sizes / colours, quantity, a locked day, negative stock, over-receipt …). Nothing of a refused document is booked;
  a refusal is acknowledged in the pull like any row (the cursor moves) and the outcome push is what tells you.
- **Sent once.** The same row again (same version, or same content at a newer version) is no change. A **different
  copy of a document or line the till already holds** is refused and flagged on the shop's Sync status screen
  (`SyncConflict`, once per version) — the shop's document stands; draft a new one instead. A new line for a
  document the till has already booked is refused and flagged the same way. An id that is one of the shop's own
  documents (origin `branch`) is never touched, nor are its lines.
- **First till version:** the next main release after 0.1.99 (number confirmed with the release); compare
  `X-SSPOS-App-Version`. No `hello` capability.
