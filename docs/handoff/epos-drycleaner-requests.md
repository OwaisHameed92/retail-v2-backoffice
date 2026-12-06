# Dry cleaner: portal requests to the till (for the EPOS team)

**Date:** 6 December 2026
**Portal:** https://retail-v2-portal.sspos.co.uk (Dry cleaning, in the business portal)
**Contract pack:** `drycleaner-2026-12-03` (`docs/web-portal-api/drycleaner/REQUESTS.md` and `requests/a…f`)

## Summary

The portal side of the dry cleaner request pack is **built and live**: all 29 actions of groups (a) to (f).

The portal never writes a till's own rows (tickets, pieces, claims, invoices, letters, alterations, plants, tailors).
It writes one `DryCleanPortalRequest` to one shop. That shop's **main till** carries it out with its own rules and
answers `applied` or `refused`.

**Your side:** until a till release carries the request handling, every request stays "Waiting for the shop" on the
portal. Nothing breaks; it simply waits.

## How a request travels

1. A person clicks a button on the portal. No timer, job or rule ever sends a request.
2. The portal checks its own rights and the till rules it can see (below), then writes the request:
   - `status: pending` and a reference `PR-000001` (per business);
   - `action`, `targetId` and `payloadJson` (a JSON string, at most 4,000 characters);
   - `basedOnRowVersion` (the row version the user was looking at), `requestedBy` (the portal user's name) and
     `requestedAt`;
   - `requestedByUserId` is always `null`.
3. **Pull:** the request goes only to the shop it names, and only to dry cleaner shops.
4. **The till answers** by pushing the same row back, with:
   - `applied` or `refused`;
   - `resultCode`, `resultMessage`, `resultId` and `appliedAt`.

   The till's answer always wins, even over a cancel the portal sent after the till read the request.
5. The portal shows the answer as sent (`resultMessage`, the code and the time) under **Dry cleaning › Requests**, on
   the ticket page, and beside the rows it changed. An answered request never goes back down to the till.
6. **Cancel:** the portal may cancel only while the request is `pending` (same row, `cancelled`, next row version).

## Who may send

- **Owner and manager.** A manager of one shop may send only for that shop.
- **`uncollectedDispose` (disposing of uncollected goods): the owner only.** A manager gets 403 on the portal.
- Because `requestedByUserId` is null, the till does not check its own roles: the portal's check is the only one before
  the till's rules.

## The 29 actions and what the portal checks first

The portal checks each rule it can see, so that a request it knows the till would refuse is never sent. **The till
still decides.** Times are picked in UK time and sent in UTC (`…Z`); dates are sent as `Y-m-d`.

| Group | Actions | Checked on the portal first |
|---|---|---|
| (a) Tickets, on the ticket page | `ticketCollectionDate`, `ticketNote`, `pieceNote`, `ticketReady`, `pieceStage`, `ticketRackSlot`, `ticketResendReady`, `ticketDispute` | The ticket's status; future and later-than-promised dates; lengths; the pieces belong to the ticket; slot ≤ 20 |
| (b) Plants and tailors, on Production and Alterations | `plantSave`, `plantArchive`, `tailorSave`, `tailorArchive` | Name 1–120 and free in the shop (spaces and capitals ignored); address ≤ 500; phone ≤ 40 |
| (c) Account invoices, on Accounts › Invoices | `invoiceMake`, `invoiceIssue`, `invoiceEmail`, `invoiceVoid`, `invoicePaid` | Status (draft / issued / paid / void); a draft has lines; a period of at most a year; a valid address, or the account has one; void reason 3–200 |
| (d) Claims, on Claims and the ticket page | `claimOpen`, `claimStep`, `claimOffer`, `claimClose` | The piece belongs to the ticket; lengths; amounts in £ with 2 decimals; the deadline is to come; the status allows the step; compensation only for damage, loss or wrong item; a compensation figure other than the table's needs a reason |
| (e) Uncollected goods, on Uncollected and the ticket page | `uncollectedContact`, `uncollectedNotice` (`prepare` / `posted` / `email`), `uncollectedDispose` | See below |
| (f) Alterations and the send-out, on Production and Alterations | `alterationTailor`, `alterationStatus`, `alterationFitting`, `sendOutCreate`, `sendOutReceive` | Active plant or tailor of the same shop; pieces still in the shop or still out; fitting times to come; re-alter needs a note; nothing on a collected, cancelled or disposed ticket |

**No money moves from the portal.**

- `invoicePaid` only asks the till to read its ledger.
- Claim payments, re-cleans and what a sale leaves owed to a customer are all paid out at the till.
- `codes` (scanned barcodes) on a send-out are always `[]`: scanning stays at the counter.

### Group (e) in detail (new today)

This is the Torts (Interference with Goods) Act 1977 order: each step is a separate click by a person.

| Action | Payload sent | Portal refuses when |
|---|---|---|
| `uncollectedContact` | `{"kind":"call","note":"…"}` (kinds: call, text, email, letter, visit, other) | There is no note, or the note is over 500 characters |
| `uncollectedNotice` `prepare` | `{"step":"prepare","kind":"noticeToCollect"}`; intention to sell adds `"saleDate":"2027-03-09"`, or `""` for the till's default | Any of the conditions in "Applies to letters and disposal" below; an intention to sell before a notice to collect has been given; a sale date that is not after today |
| `uncollectedNotice` `posted` | `{"step":"posted","noticeId":"…","method":"signedFor","trackingNo":"…","postedOn":"2026-12-02","tellCustomer":true}`; `postedOn: ""` means today; `trackingNo` is `""` for hand or post | The letter is not this ticket's or is already given; the method is wrong for the letter (notice to collect: hand / post; intention to sell: Signed For / Special Delivery); a Signed For or Special Delivery letter has no tracking number; the posted date is in the future or before the letter was made |
| `uncollectedNotice` `email` | `{"step":"email","noticeId":"…"}` | The letter is not this ticket's |
| `uncollectedDispose` (owner only; `basedOnRowVersion` = the ticket's) | `{"kind":"sold","proceeds":100.0,"costs":10.0,"note":"…"}` (kinds: sold, donated, destroyed, returnedLate) | Any of the conditions in "Applies to letters and disposal" below; no intention to sell given yet; its sale date has not come; proceeds above £0 on anything but `sold` |

**Applies to letters and disposal.** The portal refuses a letter (`prepare`) or a disposal when the ticket:

- is not `ready`;
- is collected, cancelled or disposed;
- is disputed; or
- has an open claim (open, offered or accepted).

**Left to the till:**

- the uncollected period;
- the customer's address;
- a sale date that is too soon;
- goods that may not be the customer's.

**Letters.** The portal prints a letter in the browser from the till's `bodySnapshot` and `addressSnapshot`. It never
writes letter wording of its own. A letter that is made but not yet given (`sentAt` null) shows as "made …, not given
yet", and is not counted as sent on the Uncollected list.

## What we need from the EPOS team

1. **Till release:** which till version carries request handling (pull `DryCleanPortalRequest`, apply or refuse, push
   the answer), and when it goes out to shops? The pack says it is built on the till's `main` but not released.
2. **End-to-end test together:** once a test till has that build, we send one request of each group from the portal
   and check:
   - the till applies it, or refuses it with the right `resultCode`;
   - the answer shows on the portal.

   Until then the portal side is tested against the pack's contract, samples and pull/push schema. The real till has
   not answered a request yet.
3. **Please confirm** that a `""` value means "the till's default" in two fields:
   - `saleDate`: 3 months and 7 days;
   - `postedOn`: today.

   This is how we read `e-uncollected.md`.
4. **Please confirm** that the till's `resultMessage` is written for a person: the portal shows it word for word.

## Tested on the portal side

- **Automated:** 4,275 automated tests pass, on SQLite and MySQL; these include the 220 dry cleaning tests.
- **Contract and permissions:** every payload is checked against the pack's samples, the pull reply schema, and rules
  that each shop sees only its own requests and only the owner can dispose of goods.
- **Browser, on a local copy:** a contact, a notice, a letter recorded as given, Print, and the refusals (disputed
  ticket, disposal before the intention to sell).

## After the EPOS team's reply (6 December 2026)

- **Till release:** 0.1.99, published 6 December. Requests to shops on older tills stay waiting.
- **Confirmed:** `""` / `null` / no field means the till's default for `saleDate` and `postedOn`; `resultMessage` is
  shown word for word and any logic uses `resultCode`; `appliedAt` is set on refusals too.
- **Changed on the portal:** a disposal is never sent without a person's name in `requestedBy` (the till would refuse
  it with `drycleaner.request.uncollected.person_needed`).
- **Not used:** `method: "recorded"` (accepted by the till, not in the pack's list).
- **Next:** the joint end-to-end test on a test-only dry cleaner shop on till 0.1.99. Its licence is made on the
  portal for testing only; the EPOS team gets its business and branch ids.
