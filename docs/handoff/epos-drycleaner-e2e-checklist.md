# Dry cleaner requests: test day checklist (portal and EPOS team)

**For:** the joint end-to-end test of portal requests on **till 0.1.99** (PHASES 7.5)
**Portal:** https://retail-v2-portal.sspos.co.uk → Dry cleaning
**Contract pack:** `drycleaner-2026-12-03` (`REQUESTS.md`, `requests/a…f`)

On test day, work down the tables and tick each row: §3–§5 are the requests, §6 the master data and money
checks the pack asks for before a real dry cleaner is connected. For each request, write its reference (`PR-…`) in the Ref
column, so that both sides look at the same request.

## 1. Before the day

### EPOS team: the test shop

- [ ] A **test-only Dry Cleaner shop** on till **0.1.99**: a main till with **cloud sync on**, and the dry cleaner
      switch on. Its licence is made on the portal for testing only, never a live shop's.
- [ ] Send the portal side the shop's **business id** and **branch id**.
- [ ] Test data on the till, synced up before the day:

| Name used below | What it is |
|---|---|
| **T1** | A ticket **in progress** with at least 2 pieces; its customer has a mobile number |
| **T2** | A ticket **ready, on the rail** (rack slot set); its customer has a mobile number |
| **T3** | A ticket **ready** with **no phone and no e-mail** on its customer |
| **T4** | A ticket **ready for some weeks**; its customer has a postal address; no dispute, no open claim |
| **T5** | A ticket **ready**, with a **notice of intention to sell already given and its sale date passed**. The law's gap is 3 months, so set this up on the test till's data; it cannot be done in a day |
| **T6** | A ticket with an **alteration** (pinned, not yet with a tailor) |
| **ACC** | An **account customer** (hotel or business) with tickets on account collected in **each of the last two months**; the account has an invoice e-mail |
| **P1 / TL1** | One active **plant** and one active **tailor** |
| **G1** | A **second shop of the same business that is not a dry cleaner** (e.g. a grocery), syncing on any till version. Used in §6 to check that nothing of dry cleaning reaches it |

### Portal side

- [ ] Test logins on the portal for that business: one **owner** and one **manager**. Disposal is owner only.
- [ ] Check that the test shop shows under Dry cleaning (Tickets lists T1 to T6).
- [ ] Check that Dry cleaning › Requests opens, and is empty for this shop.

## 2. How to check each request

| Side | Check |
|---|---|
| **Portal** | Dry cleaning › **Requests**: the status goes from **Waiting for the shop** to **Done** or **Refused**, with the till's message, the `resultCode` on a refusal, and the time. The ticket page lists the request too. |
| **Till** | The change on screen; the AuditLog row `DryCleanPortalRequestApplied` or `DryCleanPortalRequestRefused` naming the request and the portal user; a refusal is also in the till's log. |

The till answers about 10 to 30 seconds after its next pull. Reload the portal page to see the answer.

## 3. Requests that should be done (applied)

### (a) Tickets, from the ticket page, "Ask the shop"

| # | Ticket | On the portal | Expected on the till | Ref | ✓ |
|---|---|---|---|---|---|
| a1 | T1 | **Move collection date** to a later time, reason "Test", notify on | The collection time moves later; the customer gets the "delayed" message | | |
| a2 | T1 | **Ticket note** "Portal test note" | The ticket shows the note | | |
| a3 | T1 | **Garment note** on piece 1 | Only piece 1 shows the note | | |
| a4 | T1 | **Move pieces to a stage**: piece 1 to Cleaning | Piece 1 is at Cleaning, with the history note "From the portal by …" | | |
| a5 | T1 | **Mark ready**, rack slot "A1", notify on | The ticket is on the rail at A1; its pieces are Ready; the ready message goes out | | |
| a6 | T2 | **Rail slot** to "B2" | The ticket moves to B2 | | |
| a7 | T2 | **Resend ready message** | The ready message is queued again | | |
| a8 | T2 | **Dispute** on, note "Test dispute"; then send again with dispute off | Disputed, then cleared | | |

### (b) Plants and tailors, on Production and Alterations

| # | On the portal | Expected on the till | Ref | ✓ |
|---|---|---|---|---|
| b1 | Production › Plants: **Add** "Test Plant 2" | The new plant is listed; `resultId` is its id | | |
| b2 | ⋯ **Change** its phone | The phone is changed | | |
| b3 | ⋯ **Archive**, then **Bring back** | Archived, then active again | | |
| b4 | Alterations › Tailors: **Add** "Test Tailor 2", external | The new tailor is listed | | |
| b5 | ⋯ **Archive** | No longer offered for new alterations | | |

### (c) Account invoices, on Accounts › Invoices

| # | On the portal | Expected on the till | Ref | ✓ |
|---|---|---|---|---|
| c1 | **Make an invoice** for ACC for last month | A **draft** with ACC's tickets on account for that month | | |
| c2 | That draft: ⋯ **Issue**, note "Test bank details" | Numbered `INV-{branch}-0001`, dated, with a due date | | |
| c3 | ⋯ **E-mail**, address left empty | Sent to the account's invoice e-mail as a PDF | | |
| c4 | **Make an invoice** for ACC for the month before, then that draft: ⋯ **Void**, reason "Test void" | Marked VOID with the reason; its tickets are free again | | |

### (d) Claims, from the ticket page and Claims

| # | On the portal | Expected on the till | Ref | ✓ |
|---|---|---|---|---|
| d1 | T2's page: **Open a claim**, damage, piece 1, declared value £50, age 12 months | A new open claim; `resultId` is the claim id | | |
| d2 | Claims › that claim: ⋯ **Add a note** | The note is on the claim | | |
| d3 | ⋯ **Make an offer**: price reduction £2.00 | The offer is recorded; the claim is "offered" | | |
| d4 | ⋯ **Customer accepted** | The claim is accepted | | |
| d5 | ⋯ **Close** | The claim is closed. Any money is paid at the till, never from the portal | | |

### (e) Uncollected goods, on Uncollected and the ticket page

| # | Ticket | On the portal | Expected on the till | Ref | ✓ |
|---|---|---|---|---|---|
| e1 | T4 | Uncollected ⋯ **Log a contact**: Call, "No answer" | One line in the ticket's contact log | | |
| e2 | T4 | ⋯ **Make a notice to collect** | A letter is made (not given yet); the portal's ticket page shows it under Letters as "not given yet" | | |
| e3 | T4 | Ticket page › Letters: **Print** | The browser prints the till's letter text with the customer's address | | |
| e4 | T4 | Letters › **Record as given**: by post, date empty, text the customer on | The letter is marked given today; the customer gets the message | | |
| e5 | T4 | Letters › **E-mail a copy** | The customer is e-mailed a copy. It does **not** count as giving the letter | | |
| e6 | T4 | ⋯ **Make a notice of intention to sell**, sale date empty | A letter with a sale date 3 months and 7 days on | | |
| e7 | T5 | Owner login: ⋯ **Dispose of the goods**: Sold, raised £20, costs £2 | The ticket is disposed; what is owed back to the customer is held at the till | | |

### (f) Alterations and the send-out, on Alterations and Production

| # | On the portal | Expected on the till | Ref | ✓ |
|---|---|---|---|---|
| f1 | Alterations › T6: ⋯ **Hand to a tailor** TL1 | With tailor | | |
| f2 | ⋯ **Book or move the fitting**: tomorrow 11:00 | The fitting is booked | | |
| f3 | ⋯ **Back from the tailor** | Back from the tailor | | |
| f4 | ⋯ **Fitted** | Fitted | | |
| f5 | Production: **Send to the plant** P1, one piece of T1 | A new send-out `SO-0000x`; the piece is out | | |
| f6 | That send-out: **Receive** the piece | The piece is back; the send-out closes itself | | |

## 4. Requests the till should refuse

The portal already refuses what it can see (a disputed ticket, a disposal before the intention to sell, a wrong
status). Those **never reach the till**, so they test the portal only. To test the till's own refusals, use cases
the portal cannot see:

| # | How | Expected | Ref | ✓ |
|---|---|---|---|---|
| r1 | Open T1's page on the portal. At the till, change T1 (for example add a note). Then, **without reloading the portal**, send a **Ticket note** from the portal | **Refused** `drycleaner.request.stale` | | |
| r2 | T3: **Resend ready message** (its customer has no phone or e-mail) | **Refused** `drycleaner.msg.no_contact` | | |
| r3 | ACC's issued invoice (c2), not yet paid at the till: ⋯ **Check it is paid** | **Refused** `drycleaner.request.invoices.pay_at_till`; no money moves | | |
| r4 | Take ACC's payment at the till, sync, then ⋯ **Check it is paid** again | **Done**: the invoice is Paid | | |

### Checked on the portal only (nothing is sent)

| # | How | Expected on the portal | ✓ |
|---|---|---|---|
| p1 | T2 is disputed (a8, before clearing it): Uncollected ⋯ **Make a notice to collect** | "The bill or the work is disputed…"; nothing is sent | |
| p2 | T4: ⋯ **Dispose of the goods** (no intention to sell given yet) | "Record the notice of intention to sell as posted first."; nothing is sent | |
| p3 | Manager login: open Uncollected ⋯ | No **Dispose of the goods** in the menu (owner only) | |

## 5. Cancel

| # | How | Expected | Ref | ✓ |
|---|---|---|---|---|
| x1 | Turn the test till's cloud sync **off**. On the portal send a **Ticket note** for T2, then **Cancel** it under Requests. Turn sync back **on** | The request is **Cancelled**; the till never does it (no note, no AuditLog row) | | |

## 6. Master data and money (the pack's README §9 and PORTAL-ADMIN §8)

These are not requests. The portal changes master data directly, and the till applies it at its next pull. The
portal's automated tests already cover each one; this checks them on a real till. Unless a row says otherwise, use the
owner login.

### Master data from the portal reaches the till

| # | On the portal | Expected on the till | ✓ |
|---|---|---|---|
| m1 | Dry cleaning › **Price list** › Items: **Add** "Test Coat", Dry clean, £12.00, 2 pieces, ready in 3 days | The till's Price list shows it, under the department "Dry cleaning", category "Dry clean". A new ticket with it prices **£12.00**, makes 2 tags and is ready in 3 working days | |
| m2 | Edit "Test Coat": price £13.50, ready in 4 days | The next new ticket prices £13.50 and is ready in 4 working days | |
| m3 | **Archive** "Test Coat" | No longer offered on a new ticket; the old tickets keep it | |
| m4 | Price list › **Upcharges**: add "Test Express" £5.00 a ticket and set it as **Express** | It is the only express charge, **on the portal and on the till**: the old express upcharge is no longer express on either | |
| m5 | Change an upcharge's amount (e.g. "Test Express" to £6.00) | A new express ticket at the till adds £6.00 | |
| m6 | Dry cleaning › **Settings** for the test shop: **Ready time** 17:30 | A new ticket at the till uses 17:30. **Only that shop** gets it: the other shop (G1 in §1) is unchanged | |
| m7 | Settings: try a value outside its limits, e.g. **Tags per piece** 5 (allowed 1–3) | **Refused on the portal**, with a message; nothing is sent | |
| m8 | Staff › **Roles**: give the **Manager** role the right "Dispose of uncollected goods" (`drycleaner.dispose`) | A manager signed in at the till can dispose. Take the right away again: it is greyed out on the till | |
| m9 | A customer's card › **Dry cleaning** tab: starch heavy, folded, note "Portal test" | The next new ticket for that customer at the till prints these preferences | |
| m10 | Dry cleaning › **Accounts** › Price lists: give ACC's price list a price for one item; make sure ACC's account uses that list | A new ticket for ACC at the till prices that item at the account price | |
| m11 | Dry cleaning › **Claims** › Compensation table: save a band (e.g. 0–12 months, 80 %) | The till's compensation table shows the band, no longer marked as an example | |

### Shops that are not dry cleaners

| # | Check | Expected | ✓ |
|---|---|---|---|
| s1 | The other shop G1 (not a dry cleaner) syncs after m1–m11 | Its till shows nothing of dry cleaning, and its log has no refused `DryClean*` row, `drycleaner.*` setting or right: the portal never sends one there | |
| s2 | On the portal, pick G1 in the shop picker | No Dry cleaning screens or reports for it | |

### Money and uncollected days

| # | At the till, then on the portal | Expected | ✓ |
|---|---|---|---|
| k1 | At the till: a drop-off with a £5.00 deposit, and the collection of another ticket paying its balance. Run the **Z** for the day. On the portal, open that day's takings and Reports › Dry cleaning › **Deposits held** | The portal's takings equal the Z's. The collection is a sale; the £5.00 deposit is **not** a sale and is not counted twice; it shows under Deposits held | |
| k2 | Compare one ticket on Uncollected (portal) with the till's Uncollected tab | The same number of days, counted from the day it was marked ready | |
| k3 | Look at the portal after all of the above | Nothing on the portal closed, expired or disposed of a ticket by itself | |

## 7. After the test

- [ ] Every row ticked, or written down with what went wrong (portal or till).
- [ ] Dry cleaning › Requests on the portal: nothing left "Waiting for the shop" except what was meant to wait.
- [ ] The till's Sync status screen: no flagged requests.
- [ ] Write down anything to change, on either side, before go-live.

## 8. Go-live checklist (after a clean test day)

- [ ] Live shops that will use requests are on till **0.1.99 or later**, with cloud sync on at the main till.
- [ ] Each live shop has the dry cleaner switch on, and shows under Dry cleaning on the portal.
- [ ] The business's owner and managers have portal logins with their own names. A disposal needs a person's name.
- [ ] Staff know: requests are done by the shop's main till at its next sync, and the answer shows under Requests.
      Money (claims, invoices, a sale's proceeds) is always paid at the till.
- [ ] Portal health check: https://retail-v2-portal.sspos.co.uk/up returns 200, and CI is green on the deployed commit.
- [ ] Admin › Sync & jobs shows no backlog for the live shops.
