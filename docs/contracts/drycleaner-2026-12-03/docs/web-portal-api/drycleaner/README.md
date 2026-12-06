# Web portal — Dry Cleaner shop type (what the portal receives, shows and hides)

| | |
|---|---|
| For | The web portal team |
| Updated | 2 December 2026 |
| Till side | Released: hidden in 0.1.89 (15 November 2026), named from 0.1.90 (16 November 2026, till-first: the Counter page is gone, drop-off is on the till); no table, field or list change since |
| Contract | `X-SSPOS-Contract: 1` — additive only: no new endpoint, no existing entity, field, list value or code changes |
| Model | The salon part of `../README-PHARMACY-BIKEBOOK-SALON.md` |

**Building the portal's admin for a Dry Cleaner? Start with `PORTAL-ADMIN.md` (this folder): the menu, each screen, what to hide and what the portal may write.** This page is the data behind it.

Every part is built and merged into `main` — uncollected goods and messages, claims and photos, accounts and their
invoices, alterations, send-out and rack audit, reports — and every table below is written by a Dry Cleaner's till.
Checked against the till's code and the generated schemas on 13 November 2026 (and again after the follow-up fixes
the same day).

## 1. In short

- A **Dry Cleaner** is a shop type chosen on the till (setup wizard, or the owner's one-off "Turn on dry cleaning" for a
  shop set up as Dry Cleaner earlier). It takes garments in on tickets, tags every piece, scans pieces through
  production and hands them back at the till.
- **Nothing new to call.** Everything travels on the ordinary push and pull: 28 new `DryClean*` tables, new `Setting`
  keys, new `RolePermission` keys and new AuditLog actions. No new tender or payment type, ledger account, posting rule
  or `samples/enums.json` list.
- **Only Dry Cleaner shops send any of it.** Every other shop type sends exactly what it sent before and its till
  refuses any dry-cleaning row, `drycleaner.*` setting or right that a pull brings it.
- **A ticket is an ordinary customer order.** Its money (deposits, collections, refunds) is in the rows the portal
  already reads: `CustomerOrder`, `CustomerOrderPayment`, `Sale`. The `DryClean*` rows describe the garments.
- **Licence:** none of its own; the dry cleaner comes with the normal licence (as the salon). Owner to confirm.

## 2. Which shops — show and hide

| The shop | What the portal does |
|---|---|
| `Setting` `vertical.drycleaner` = `"true"` (Branch scope) | Show the dry-cleaning views below for that branch |
| `setup.business_type` = `DryCleaner` but `vertical.drycleaner` not `"true"` | A shop set up before the switch existed that has not pressed Turn on yet: show nothing of dry cleaning (the till shows nothing either) |
| Any other shop | Show **no** dry-cleaning menu, column, report, filter, empty table or word. Never send it a dry-cleaning row, `drycleaner.*` setting or right (its till refuses and logs it) |

Rules the portal keeps:

- `vertical.drycleaner` and `setup.business_type` are written only by the till. A pulled value is ignored and logged —
  show both read-only.
- **Branch-owned rows are the till's** (table in §3): read them, never write them. A portal write to one is a sync
  conflict on the till.
- **Never automate the law.** The portal must never cancel, expire, dispose of or "close" a ticket. Nothing on the till
  does it automatically either: disposal is a person's action after the uncollected-goods letters.
- **Ages and clocks** run from `DryCleanTicket.readyStampedAt` (the day the work was finished), not from `readyAt` (the
  promised time). All times are UTC on the wire; show them in UK time.
- **Money once.** Takings come from `Sale` as for every shop. `DryCleanPiece.price` is the ticket price of a garment
  line, carried on the line's first piece (the others are 0) — for showing the ticket, never for adding to takings.
  Deposits (`CustomerOrderPayment` kind `partPayment`, with their own `Sale` of `type` `deposit`) are money held for
  the customer, not sales: leave them out of sales and VAT, as the till's X / Z do.
- **Personal data.** Tickets carry the customer's name and phone as taken in; `DryCleanNotice.addressSnapshot` carries
  their postal address. Photos never leave the main till: `DryCleanPhoto` carries only `filePath` and `sha256`. Keep
  uncollected-goods, claim and notice rows **6 years** (limitation period and VAT records); anonymise, never delete sales.
- List values are camelCase strings on the wire, as each schema's `enum` shows (e.g. `inProgress`, `backFromPlant`).

## 3. The tables

Schemas: `../schemas/entities/DryClean*.schema.json` (generated from the till's code — never edit by hand). Ownership:
`../samples/ownership.json`. Every row carries the usual `id`, `companyId`, `createdAt`, `updatedAt`, `rowVersion`,
`deletedAt`, `isDeleted`; branch-owned rows also `branchId`.

### 3a. Hub-owned — company-wide master data (portal may edit; pulled like `Product`) — 7, plus the request row

| Table | Key fields | Lists |
|---|---|---|
| `DryCleanItemDetail` | `productId` (one per price-list `Product`), `piecesPerItem` (tags per item: suit 2), `turnaroundDays`, `expressPrice`, `expressTurnaroundDays`, `needsHeatSeal`, `needsPhoto`, `sortOrder` | `service` dryClean / laundry / pressOnly / wetClean / household / bridal / alteration / repair / shoeRepair / other; `pricedBy` piece / kg / measure |
| `DryCleanUpcharge` | `name`, `amount`, `services` (which services it applies to; empty = all), `isActive`, `isExpress` (one per shop), `sortOrder` | `kind` perPiece / perTicket / percent |
| `DryCleanCustomerPrefs` | `customerId`, `standingNote` | `starch` none / light / medium / heavy; `finish` hanger / folded; `crease` noPreference / crease / noCrease |
| `DryCleanCompensationBand` | `ageFromMonths`, `ageToMonths`, `percent`, `note`, `isExample` (example value not yet confirmed by the shop) | — |
| `DryCleanAccountPriceList` | `name`, `notes`, `isActive` | — |
| `DryCleanAccountPrice` | `priceListId`, `productId`, `price`, `expressPrice` | — |
| `DryCleanAccount` | `customerId`, `priceListId`, `invoiceDayOfMonth`, `paymentTermsDays`, `agentCommissionPercent`, `poRequired`, `contactName`, `invoiceEmail`, `isActive` | `kind` hotel / corporate / agent / other |
| `DryCleanPortalRequest` (2026-12-02) | one shop's (`branchId`): `reference`, `targetId`, `payloadJson`, `basedOnRowVersion`, `requestedBy`, `requestedByUserId`, `requestedAt`; the till writes `resultCode`, `resultMessage`, `resultId`, `appliedAt` | `action` (`REQUESTS.md`); `status` pending / cancelled (portal) · applied / refused (till only) |

The portal changes a branch-owned row below only through a `DryCleanPortalRequest`: the till does it with its own rules
and answers on the request — see `REQUESTS.md`.

### 3b. Branch-owned — the till writes; the portal reads, and changes them through requests (`REQUESTS.md`) — 21

| Table | Key fields | Lists |
|---|---|---|
| `DryCleanTicket` | `customerOrderId` (= its own `id` = the `CustomerOrder` id), `customerId`, `customerName`, `customerPhone`, `ticketNo` (per branch from 1001, never reused), `barcode` (`DC` + branch code + number), `droppedAt`, `readyAt` (promised), `readyOverrideReason`, `readyStampedAt` (work finished), `isExpress`, `isQuickDrop`, `quickDropCount`, `piecesCount`, `rackSlot`, `preferencesText`, `ticketCharges`, `depositApplied`, `collectedAt`, `isOpen`; later `disputedAt`, `disputeNote`, `isOnAccount`, `accountInvoiceId`, `poNumber`, `lastReminderAt` | `status` inProgress / ready / collected / cancelled / disposed — `cancelled` is in the list but the till never sets it (a ticket is collected, or disposed of after the notices) |
| `DryCleanPiece` | `ticketId`, `pieceNo` (n of N), `itemNo`, `pieceInItem`, `piecesInItem`, `productId`, `description`, `measure`, `colour`, `pattern`, `brand`, `chips` ("\|"-separated), `stainWhere`, `note`, `upchargesText`, `basePrice`, `price`, `vatRateId`, `vatPercentage`, `declaredValue`, `riskNote`, `isExpress`, `stageAt`, `stageByName`, `rackSlot`, `tagBarcode` (`…-n`), `collectedAt`, `collectedSaleId`, `disposedAt` | `service` as above; `stage` received / atPlant / backFromPlant / cleaning / qualityCheck / ready / collected |
| `DryCleanPieceEvent` | `ticketId`, `pieceId`, `at`, `userName`, `note` — stage history, written once. Mark ready writes one per piece it puts at Ready (`note` "Marked ready", or "Marked ready: <reason>" when a reason was asked) | `fromStage`, `toStage` as `stage` |
| `DryCleanTicketCounter` | `nextNumber` per branch (the till's; never write it) | — |
| `DryCleanNotice` | `ticketId`, `sentAt`, `trackingNo`, `saleDate`, `amountOwed`, `addressSnapshot`, `bodySnapshot` (the letter as sent) | `kind` noticeToCollect / noticeOfIntentionToSell / reminder; `method` hand / post / recorded / signedFor / specialDelivery / email / sms |
| `DryCleanTraceEntry` | `ticketId`, `at`, `note`, `userName` — calls, texts and letters to find the customer | `kind` call / text / email / letter / visit / other |
| `DryCleanDisposal` | `ticketId`, `pieceIds`, `at`, `proceeds`, `costs`, `amountOwedByCustomer`, `owedToCustomer` (held for them), `paidOutAt`, `paidOutSaleId` — despite its name the `CashMovement` id of the till's Paid out when the money owed went back in cash, null for a bank transfer or cheque (its reference is in `note`); never a `Sale` id — `note` | `kind` sold / donated / destroyed / returnedLate |
| `DryCleanMessage` | outbox: `ticketId`, `customerId`, `toPhone`, `toEmail`, `template`, `subject` (e-mail), `body`, `dueAt`, `sentAt`, `error`, `attempts` | `channel` sms / whatsApp / email; `status` pending / sent / failed / cancelled |
| `DryCleanClaim` | `ticketId`, `pieceId`, `openedAt`, `description`, `customerWants`, `declaredValue`, `itemAgeMonths`, `intakeSnapshot`, `amount`, `deadlineAt`, `recleanTicketId`, `refundSaleId`, `closedAt` | `kind` damage / loss / notDone / wrongItem / other; `remedy` reclean / priceReduction / refund / compensation / rejected; `status` open / offered / accepted / rejected / closed |
| `DryCleanClaimEvent` | `claimId`, `at`, `note`, `amount`, `userName` | `kind` opened / note / offered / accepted / rejected / reclean / refund / compensation / closed / reopened |
| `DryCleanPhoto` | `ticketId`, `pieceId`, `claimId`, `filePath`, `sha256`, `takenAt` — the picture itself stays on the main till | `kind` intake / claim / fitting |
| `DryCleanAccountInvoice` | `customerId`, `number`, `periodFrom`, `periodTo`, `issuedAt`, `dueAt`, `net`, `vat`, `gross`, `agentCommission`, `sentAt`, `paidAt`, `note` (payment details, or why it was voided) | `status` draft / issued / paid / void |
| `DryCleanAccountInvoiceLine` | `invoiceId`, `ticketId`, `supplyDate`, `description`, `pieces`, `net`, `vatRate`, `vat`, `gross` | — |
| `DryCleanTailor` | `name`, `phone`, `isExternal`, `isActive` | — |
| `DryCleanAlteration` | `ticketId`, `pieceId`, `detail`, `measurement`, `pinned`, `tailorId`, `fittingAt`, `price`, `notes` | `kind` hem / takeIn / letOut / sleeves / taper / zip / buttons / patch / lining / darn / other; `unit` in / cm; `status` pinned / withTailor / readyForFitting / fitted / reAlter / done |
| `DryCleanFitting` | `alterationId`, `at`, `note` | `outcome` ok / reAlter / noShow |
| `DryCleanPlant` | `name`, `address`, `phone`, `isActive` | — |
| `DryCleanSendOut` / `DryCleanSendOutLine` | manifest to a plant: `number`, `plantId`, `sentAt`, `receivedAt`, `note`; line `sendOutId`, `pieceId`, `receivedAt` | — |
| `DryCleanRackAudit` / `DryCleanRackAuditLine` | rail check: `at`, `scannedCount`, `missingCount`, `missingValue`, `note`; line `auditId`, `ticketId`, `found` | — |

## 4. A ticket in the rows the portal already knows

| Row | What a dry-clean ticket looks like there |
|---|---|
| `CustomerOrder` (shape unchanged) | One per ticket, same `id` as the `DryCleanTicket`. `reference` = the ticket barcode (`DCMAIN1042`, not `CO-…`), `token` = the ticket number, `source` `till`, `externalProvider` `"drycleaning"`, `externalOrderId` = the ticket id, `externalReference` = the number, `expiresAt` always `null`, `linesJson` one line per garment line at its ticket price, `status` ordered → ready (every piece in) → collected (last piece out) |
| `CustomerOrderPayment` | A deposit or full payment at drop-off: the usual `partPayment` row with its own deposit sale; a collection: a `collection` row for what was taken then |
| `Sale` / `SaleLine` / `SalePayment` | Each collection (and each part collection) is an ordinary sale of the pieces' lines; money paid up front is its "Order deposit" tender; the receipt note says "Dry cleaning ticket 1042 - 3 of 5 pieces". Card, cash, account and voucher as in any shop |
| `CustomerTransaction` / `AccountPayDate` | An account ticket's collection is a sale with the "Account" tender, so it is on the customer's ledger as any Not Paid sale. A payment against a dry-clean invoice is the shared account payment: `CustomerTransaction` rows of `type` `payment` (one per sale paid, `saleId` set, `note` = the invoice number; anything over what is owed an `advance` row). A date the customer promises to pay by is an ordinary `AccountPayDate` row. There is no other payment row: the invoice's Paid is read from this ledger |
| After a disposal | `DryCleanTicket.status` `disposed` and its pieces' `disposedAt` set, but the shared `CustomerOrder` is left as it was (decision Z4): `status` stays `ready` and `balanceDue` stays owed. Treat a `CustomerOrder` whose `DryCleanTicket.status` is `disposed` as closed — not work to do, not money to chase; what the sale raised and what is owed back are in `DryCleanDisposal` |
| `Product` / `Department` / `Category` | Price-list items are ordinary stock-off products in a department "Dry cleaning" (hidden from the till's tiles), one category per service; each has its `DryCleanItemDetail` |
| `VatRate` | A new Dry Cleaner's default rate is A (standard 20%); an existing shop keeps its own |

So the dashboards need nothing new for takings: collections are sales and deposits are not (`docs/web-portal-api/DASHBOARD.md`).

## 5. Settings, rights, audit, codes

**Settings** (Branch scope, Dry Cleaner shops only; the till never takes a pulled `drycleaner.*` value outside a dry
cleaner): `vertical.drycleaner` (Bool, till-written), `drycleaner.turnaround_days`, `drycleaner.express_turnaround_days`,
`drycleaner.service_turnaround_days`, `drycleaner.same_day`, `drycleaner.same_day_cutoff`,
`drycleaner.same_day_ready_time`, `drycleaner.ready_time`, `drycleaner.closed_days`, `drycleaner.closed_bank_holidays`,
`drycleaner.uncollected_days`, `drycleaner.reminder_days`, `drycleaner.first_ticket_number`, `drycleaner.tag_copies`,
`drycleaner.print_shop_copy`, `drycleaner.declared_value_prompt`, `drycleaner.stages_plant`, `drycleaner.stages_qc`,
`drycleaner.terms.general`, `drycleaner.terms.uncollected` (keeps `{0}` = the days), `drycleaner.terms.lost_ticket`,
`drycleaner.terms.alterations`, `drycleaner.terms.shoe_repair`, `drycleaner.alterations_pay_in_full`. Listed in `../samples/settings-local-only.json`
sharedKeys. Clone packs never carry them.

**RolePermission keys** (pushed only from Dry Cleaner shops): `drycleaner.counter`, `drycleaner.collect`,
`drycleaner.production`, `drycleaner.uncollected`, `drycleaner.dispose`, `drycleaner.claims`, `drycleaner.price_list`,
`drycleaner.accounts`, `drycleaner.settings`. Owner: all; Manager: all but `dispose`.

**AuditLog actions** (Dry Cleaner shops only): `DryCleaningTurnedOn` (entity `Setting`), `DryCleaningSettingsSaved`
(`Setting`), `DryCleanReadyDateSet` and `DryCleanReadyOverride` (`DryCleanTicket`; only when Production was in use on the
ticket and a piece was not at Ready — a ticket nobody scanned is marked ready without one), `DryCleanNoTicketRelease`
(`DryCleanTicket`; reason, idChecked, collectedBy, piece numbers), `DryCleanReadyDateMoved` (`DryCleanTicket`; the promise moved later,
with the reason). Uncollected goods: `DryCleanDisputeSet`, `DryCleanDisputeCleared`, `DryCleanNoticePrepared`, `DryCleanNoticeSent`,
`DryCleanNoticeEmailed`, `DryCleanGoodsDisposed`, `DryCleanReturnedLate`, `DryCleanOwedPaidOut`; messages `DryCleanMessageSent`,
`DryCleanMessageFailed`; claims `DryCleanClaimOpened`, `DryCleanClaimUpdated`, `DryCleanClaimOffered`, `DryCleanClaimReclean`,
`DryCleanClaimAccepted`, `DryCleanClaimDeclined`, `DryCleanClaimRejected`, `DryCleanClaimClosed`, `DryCleanClaimReopened`,
`DryCleanClaimPaid`, `DryCleanCompensationTableSaved`, `DryCleanCompensationExamplesLoaded`; photos `DryCleanPhotoRemoved`;
accounts `DryCleanAccountSaved`, `DryCleanAccountPriceListSaved`, `DryCleanInvoiceIssued`, `DryCleanInvoiceSent`, `DryCleanInvoicePaid`,
`DryCleanInvoiceVoided`; alterations `DryCleanAlterationPriceSet`, `DryCleanAlterationReAlter`, `DryCleanTailorArchived`. Exact payloads:
the dated lines in `../UPCOMING-CHANGES.md`.

**Error codes:** `drycleaner.*` codes are shown on the till only and never sent; the portal needs none.

## 6. What the portal should show (Dry Cleaner shops only)

Read-only from branch rows, per branch with an all-branches view:

1. **Tickets** — number, customer, dropped, promised (`readyAt`, the ticket's latest piece; an express piece on a
   standard ticket prints its own earlier day on its tags, which is not stored), status, pieces ready / collected, rail
   slot, balance (`CustomerOrder.balanceDue`), Express / Quick drop / Overdue flags. **Overdue** = `status` inProgress and
   `readyAt` passed, as the till counts it (Tickets → Overdue, Production → Still to do): a ticket on the rail is never
   overdue.
2. **Pieces in store** — open tickets' pieces by `stage`; at the plant (`atPlant`, out on a `DryCleanSendOut` manifest not yet received).
3. **Deposits held** — open tickets' deposits from `CustomerOrderPayment`.
4. **Uncollected** — ready, not collected, by days since `readyStampedAt` (14 / 30 / 60 / 90+) with the amount owed;
   letters and disposals from `DryCleanNotice` / `DryCleanDisposal`.
5. **Claims** (`DryCleanClaim`, `DryCleanClaimEvent`) and **account invoices** (`DryCleanAccountInvoice` and its lines).

Editable (hub rows; the till applies them only in a dry cleaner): the price list's dry-cleaning details with their
`Product`, upcharges, customers' preferences, and later account price lists, accounts and the compensation table.
Ticket-level actions (mark ready, collect, letters, disposal) stay on the till.

## 7. Sample payloads

Generated from the till's code by its contract test (`PortalDryCleanPack`) — never edit by hand; made-up shop and people
only. All in `samples/` (this folder):

- `entities/DryClean*.json` — one row of each of the 28 tables, as the `payload` of a push or pull row.
- `push-request.drop-off.json` — a drop-off as the main till pushes it (`CustomerOrder`, `DryCleanTicket`, its pieces —
  a 2-piece suit priced on its first piece — and `DryCleanTicketCounter`).
- `pull-reply.price-list.json` — a portal price-list edit (department, category, `Product`, `DryCleanItemDetail`, a new
  upcharge, a customer's preferences, a `drycleaner.*` `Setting`, a `drycleaner.*` `RolePermission`).
- `settings.json`, `rights.json`, `reports.json`, `enums.json`, `starter-price-list.json`, `hidden-in-a-dry-cleaner.json`
  — the lists the admin screens are built from (`PORTAL-ADMIN.md` §5).

Schemas: `../schemas/entities/DryClean*.schema.json`; ownership `../samples/ownership.json`; the order shape
`../samples/entities/CustomerOrder.json`; settings policy `../samples/settings-local-only.json`.

## 8. Not in this release

Collecting a ticket at another branch through the portal, branch → central plant manifests between branches, collection
and delivery bookings, a customer "track my order" page, lockers and conveyors — none is built; each would come with its
own contract lines.

## 9. Before a real dry cleaner is connected

- [ ] A Dry Cleaner pushes `DryClean*` rows and the rows in §4; the portal accepts every table and list value in §3.
- [ ] A Grocery, Salon and Pharmacy push no `DryClean*` row, `drycleaner.*` setting or right; their screens show nothing
      of dry cleaning.
- [ ] A dry-cleaning row or `drycleaner.*` setting sent to a non-dry-cleaner is refused by its till (logged), and the
      portal stops sending it.
- [ ] A portal edit to an upcharge or an item's turnaround reaches the dry cleaner's till; a portal write to a
      branch-owned row is never sent — a change to one goes as a `DryCleanPortalRequest` and the till answers it.
- [ ] Takings for a day with a deposit and a collection match the till's Z (deposit not counted as a sale, not twice).
- [ ] Uncollected ages count from `readyStampedAt`; nothing on the portal closes, expires or disposes of a ticket.
