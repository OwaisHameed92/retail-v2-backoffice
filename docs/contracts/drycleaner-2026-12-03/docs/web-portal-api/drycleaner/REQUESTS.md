# Web portal → Dry Cleaner till: changes through requests

| | |
|---|---|
| For | The web portal developer |
| Updated | 2 December 2026 |
| Status | Till side: channel and all six groups (a)–(f) built on `main` (not released yet); each group in its own file below |
| Contract | `X-SSPOS-Contract: 1` — additive: one new hub-owned row, no new call |
| Samples | `samples/entities/DryCleanPortalRequest.json`, `samples/requests/channel.json`, `samples/requests/<group>.json` (generated from the till's code) |

Owner, 2 December 2026: **everything both ways.** Master data (price list, upcharges, settings, rights, accounts and
their prices, compensation table, customer preferences) the portal already edits directly (`README.md` §3a). Everything
else — tickets, pieces, production, claims, invoices, uncollected goods, alterations, plants, tailors — carries money,
prints or the uncollected-goods law, so the portal never writes those rows. It writes a **request**; the shop's main
till does the work with the same rules and screens' commands staff use, and answers on the request. The changed rows come
up in the same push, as if staff had done it.

## 1. The row: `DryCleanPortalRequest`

Hub-owned (you create it), one shop's (`branchId` set; envelope `branchId` the same). Schema
`../schemas/entities/DryCleanPortalRequest.schema.json`. Send it in the shop's **pull** like any hub-owned row.

| Field | Who writes | Meaning |
|---|---|---|
| `id` | portal | your ULID; never reused |
| `reference` | portal | your reference shown to staff, e.g. `PR-000123` (≤ 30) |
| `action` | portal | what to do — §4 and `samples/requests/channel.json` (camelCase) |
| `targetId` | portal | the row it is about (ticket, piece, plant, tailor, invoice, claim, alteration, send-out); empty for a new one |
| `payloadJson` | portal | the action's own fields, as a JSON **string** (≤ 4000), camelCase, UTC times `…Z` |
| `basedOnRowVersion` | portal | the target's `rowVersion` your user was looking at; the till refuses the request `stale` if the row has changed since. `null` = no check |
| `requestedBy` | portal | your user as staff should see them ("Head office", a manager's name) (≤ 120) |
| `requestedByUserId` | portal, optional | the till `User` id your user is. Then that user must be active and their role must hold the action's right on the till. Leave it null when your user is not a till user: you checked your own copy of the same rights |
| `requestedAt` | portal | UTC; requests are done oldest first |
| `status` | portal: `pending`, `cancelled`; **till only**: `applied`, `refused` | §2 |
| `resultCode`, `resultMessage`, `resultId`, `appliedAt` | **till only** | empty code when applied; the refusal's code and words otherwise; a row the till made (e.g. a new claim); when |

## 2. Rules

- **Pull, then push.** The main till answers within about 10–30 seconds of the pull (only the main or single till, only
  with cloud sync on). The answer comes back as a `U` of the same row with a higher `rowVersion`, **with the rows it
  changed in the same push**. Take the till's version; never send it back changed.
- **Withdraw** a request by sending it again with `status: cancelled` while it is still `pending`.
- **No silent merge.** Once the till has answered, your later change to that request is refused and flagged on the
  shop's Sync status screen (once per version). To ask again, send a **new** request.
- **Idempotent.** The same request twice does the work once (its `id` is the till command's idempotency key).
- **The till decides.** Its own rules apply exactly as at the counter: a refusal carries that rule's code and words
  (e.g. `drycleaner.not_in_progress`), so show `resultMessage` as it is.
- **Not a dry cleaner** (`vertical.drycleaner` not `"true"`): the row is refused by the till and logged. Never send it.
- **Who it was.** The till does it as your user: the stage history says "From the portal by <requestedBy>", the
  AuditLog has `DryCleanPortalRequestApplied` / `DryCleanPortalRequestRefused` naming them and the request, and the
  till's Orders screen shows the newest change on the ticket. A refusal is also written to the till's log.
- **Never automate the law.** A request is a person's action on the portal; never send one by a timer.
- **Counter only, never a request:** taking garments in (tags print at the counter), handing them back and taking the
  money, the rack audit (scanning the rail), intake photos.

## 3. Codes every request may answer

From `samples/requests/channel.json` (`DryCleanPortalCodes` on the till):

| Code | Means |
|---|---|
| `drycleaner.request.not_supported` | This till version cannot do that action yet: update the till, then send a new request |
| `drycleaner.request.bad_payload` | `payloadJson` unreadable or a needed field missing |
| `drycleaner.request.not_found` | `targetId` is not in this shop |
| `drycleaner.request.stale` | The row changed in the shop after your user looked (`basedOnRowVersion` older) |
| `drycleaner.request.not_allowed` | `requestedByUserId`'s role lacks the action's right |
| `drycleaner.request.unknown_user` | `requestedByUserId` is not an active user of this shop |
| `drycleaner.request.failed` | Something went wrong on the till (logged there); nothing changed; send a new request |
| `drycleaner.request.counter_only` | Reserved: that is done at the counter only |

Plus each till rule's own code, listed per action in the group files.

## 4. Actions, by group

| Group | Actions (`action`) | File |
|---|---|---|
| (a) Ticket — **built** | `ticketCollectionDate`, `ticketNote`, `pieceNote`, `ticketReady`, `pieceStage`, `ticketRackSlot`, `ticketResendReady`, `ticketDispute` | `requests/a-tickets.md` |
| (b) Plants and tailors — **built** | `plantSave`, `plantArchive`, `tailorSave`, `tailorArchive` | `requests/b-plants-tailors.md` |
| (c) Account invoices — **built** | `invoiceMake`, `invoiceIssue`, `invoiceEmail`, `invoiceVoid`, `invoicePaid` | `requests/c-invoices.md` |
| (d) Claims — **built** | `claimOpen`, `claimStep`, `claimOffer`, `claimClose` | `requests/d-claims.md` |
| (e) Uncollected — **built** | `uncollectedContact`, `uncollectedNotice`, `uncollectedDispose` | `requests/e-uncollected.md` |
| (f) Alterations and send-out — **built** | `alterationStatus`, `alterationTailor`, `alterationFitting`, `sendOutCreate`, `sendOutReceive` | `requests/f-alterations-send-out.md` |

Every action name is reserved now, so a till that has not got a group yet answers `not_supported`, never guesses.
