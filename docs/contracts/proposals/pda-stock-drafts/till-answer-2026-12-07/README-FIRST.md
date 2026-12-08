# pda-stock-drafts — the till team's answer (read this first)

Built on SSPOS main, **not released yet**. The first till version with it is the next main release after 0.1.99
(we confirm the number at release). Full contract: `web-portal-api-section-10.8.md`. Answers to Q1–Q12 and the
joint test: `PDA-STOCK-DRAFTS.md`. Schemas and samples: `schemas/`, `samples/`.

## For the portal (sync API)

1. Use this pack: section 10.8, `PDA-STOCK-DRAFTS.md`, `schemas/entities/*`, `samples/enums.json`,
   `samples/ownership.json` (`hubDrafted` lists the seven tables), `samples/pull-reply.handheld-stock.json`,
   `samples/entities/*`.
2. Write each document **and all its lines in one transaction**, document first, its lines right after. The till
   books only after a pull that returns `hasMore: false`; a document whose lines have not arrived yet waits.
3. `StockTake`, `GoodsReceipt` and `PurchaseReturn` must have `origin: "headOffice"`; every `StockAdjustmentDraft`
   is taken. The envelope `branchId` must be the shop.
4. Send the till's own columns empty (`status`, `snapshotQty`, `unitCost` on stock-take lines, `recountRequired`,
   the outcome fields, a return's `number` / `reference`). The till never reads them from a pull.
5. **Stock take:** `scope: productList`, `countUncountedAsZero: false`, `isHighValueCount: false`, 1–500 lines,
   every line counted with **`countedAt`**.
   - **Default:** the till approves it straight away as head office and pushes `approved` (one push).
   - If the shop turned on **"Manager approves handheld counts"** (Settings → Stock take,
     `stock.handheld_take_needs_manager`, off by default): first `review` ("waiting at the till"), then `approved`
     or `cancelled`. A take the till could not approve by itself (a locked day, say) also waits in `review`.
   - A refused take comes back `cancelled` with `cancelReason`.
6. **Variance:** a stock take against the till's stock at each line's `countedAt`; "this is the count" against the
   stock at `enteredAt` — both booked onto the stock as it is now, so sales after the count stay sold.
7. **Returns:** the till numbers them (`PR-{shop}-00012`) and does not read your `HR-` number; show the till's
   `reference` once it comes back.
8. **Movement types:** increase / decrease → `adjustment` with the till's reason; "this is the count" →
   `adjustment`, reason "Stock count correction"; opening stock → `openingStock`; an approved stock take →
   `stockTake`; a delivery → `received`; a return → `supplierReturn`.
9. **Below zero:** the shop's own rule (`stock.negative_policy`); `Block` → rejected with the reason.
10. **Locked days:** an adjustment is booked today (refused only if today is locked); a delivery is checked on
    `receivedDate`, a return on `returnDate`.
11. **Never send a document again or change it once sent.** A changed copy is refused and shown on the shop's Sync
    status screen as a conflict.
12. **Version gate:** compare `X-SSPOS-App-Version` with the release number we give you; no `hello` capability.

## For the PDA app (screens)

1. After saving: "Sent to the till". When the outcome comes back: **Confirmed** (with stock before → after) or
   **Rejected** (the till's reason as text). Usually about 30 seconds; if the shop's till is off, it waits until
   the till syncs.
2. "This is the count" and every stock-take line carry the **real time of counting** (`enteredAt` / `countedAt`,
   UTC), not the upload time.
3. A stock decrease needs a reason: damaged, expired, theft, countCorrection or other.
4. Products: quantities in base units, at most 4 decimals; for sizes / colours pick the size or colour itself, not
   the parent product; archived products and products that don't keep stock are rejected.
5. Goods in: only against the shop's head-office orders that are `sent` or `partReceived`; every line needs
   `purchaseOrderLineId`; more than is still outstanding is rejected.
6. Stock take: normally comes back **approved** with the variances. Show "Waiting at the till" while `review`
   (shop has manager approval on), the reason when `cancelled`.
7. Return: show the till's `PR-` reference once it has been sent.
