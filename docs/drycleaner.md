# Dry Cleaner on the portal (D1: sync acceptance)

The till's Dry Cleaner shop type is **released** (hidden in 0.1.89, named from 0.1.90, live in shops on 0.1.96–0.1.98).
Its tills already push 28 `DryClean*` tables; until D1 the portal kept those rows raw in `till_unknown_rows`. D1 makes
the ordinary push and pull accept, store and send them, and stores what was parked. No new endpoint and no new page:
the admin screens are D2–D4 (below). Plan: `docs/PHASES.md` "Dry Cleaner". Decisions: `docs/DECISIONS.md` "Dry Cleaner
sync acceptance (D1)".

## The contract pack

`docs/contracts/drycleaner-2026-12-02/docs/web-portal-api/` is the EPOS dry cleaner pack as sent (zip of 2 December
2026). It is the second overlay, after the salon pack, on the released 0.1.85 pack: its files win, the rest is read
from the salon pack, then 0.1.85 (`definitions.php` `overlays`, `Generator\ContractFiles`; tests `TillFixtures::DRYCLEANER`,
`ContractSchema::DRYCLEANER`). Start with its `drycleaner/README.md` (the data) and `drycleaner/PORTAL-ADMIN.md` (the
admin to build). See the pack's own `README.md` for what it holds.

Its `samples/ownership.json` also lists `WorkshopOrder` as `hub` (the BikeBook connector's `hubSent` row). The portal
keeps WorkshopOrder on the Workshop module's tables (W5), so `definitions.php` `ownershipPins` keeps it `local` in the
generated store: nothing about BikeBook changes. `UiTextOverride` (local, never sent) joins `EntityRegistry::LOCAL`;
`SalonCampaign` (branch-owned) has no schema in any pack yet, so a push of one is still kept raw.

## Tables

`php artisan till:entities:generate` (release `drycleaner-2026-12-02`) wrote one additive migration,
`2026_12_21_100000_create_till_drycleaner_2026_12_02_tables.php`: 28 new `dry_clean_*` tables, no column on any
existing table, no new list value on an existing list. Hand-written `2026_12_21_100002_add_drycleaner_pull_feed_indexes.php`
adds `(company_id, hub_version)` on the 7 hub-owned tables. Both run on SQLite and MySQL 8. Overrides:
`app/Domain/TillData/definitions-drycleaner.php` (entities and enum names, merged into `definitions.php`).

| Ownership | Tables | On the portal |
|---|---|---|
| Hub-owned (7, company-wide) | DryCleanItemDetail, DryCleanUpcharge, DryCleanCustomerPrefs, DryCleanCompensationBand, DryCleanAccountPriceList, DryCleanAccountPrice, DryCleanAccount | stored like Product (hub bookkeeping, content hash, conflicts); pulled to dry cleaner shops only, in apply order (an item's detail after its Product, a price list before its prices and the account naming it, preferences and accounts after the Customer) |
| Branch-owned (21) | DryCleanTicket, DryCleanPiece, DryCleanPieceEvent†, DryCleanTicketCounter, DryCleanNotice, DryCleanTraceEntry, DryCleanDisposal, DryCleanMessage, DryCleanClaim, DryCleanClaimEvent, DryCleanPhoto, DryCleanAccountInvoice, DryCleanAccountInvoiceLine, DryCleanTailor, DryCleanAlteration, DryCleanFitting, DryCleanPlant, DryCleanSendOut, DryCleanSendOutLine, DryCleanRackAudit, DryCleanRackAuditLine | stored, read-only, never in any pull. † stage history "written once": historic from the start (a later change is kept out and recorded as a conflict) |

Column rules as ever: ULID ids as sent, money `decimal(12,2)`, a piece's kg / measure and an alteration's measurement
`decimal(14,4)`, an agent's commission and an invoice line's VAT rate `decimal(9,4)`, UTC `dateTime`, letters, message
bodies, snapshots and garment free text in `text`. The 25 lists of `drycleaner/samples/enums.json` are generated enums
under the pack's names (`DryCleanTicketStatus`, `DryCleanStage`, `DryCleanService`…; `definitions-drycleaner.php`
`enumNames`, because the pack has no `samples/enums.json` to match them by value). Indexes by shop and status / time
(tickets, pieces, events, claims, disposals, messages, notices, invoices, alterations, send-outs, rack audits), by
ticket, and by customer (tickets, accounts, preferences).

A ticket's money is in the rows the portal already stores (README §4): `CustomerOrder` (same id as the ticket,
`externalProvider` `drycleaning`), `CustomerOrderPayment`, `Sale`. Nothing changes in takings: collections are sales,
deposits are not (the 0.1.85 rules). `DryCleanPiece.price` is for showing a ticket, never for adding to takings.

## Which shops are dry cleaners

`DryCleaning\Support\DryCleanerShops`: a live till setting `vertical.drycleaner` = `"true"` at **branch** scope for that
shop. Nothing else counts (README §2, confirmed by EPOS 2026-12-02): not the portal's business type, not
`setup.business_type` = `DryCleaner` alone (a shop set up before the switch existed that has not pressed "Turn on dry
cleaning"). `anyDryCleaner()` = at least one shop of the business is one (the company-wide pages of D2–D3 show then).
The licence has no dry cleaning feature: the switch alone decides.

## Pull: dry cleaner shops only

`DryCleaning\Support\DryCleanerPull`, used by `PullFeed`, `PullVisibility` and `PullEnvelopes` next to `SalonPull`; the
pulling shop's types travel as `Sync\Support\ShopVerticals` (salon, dry cleaner). To a shop that is not a dry
cleaner: no DryClean* table in its feed at all, no `drycleaner.*` or `vertical.drycleaner` setting, no `drycleaner.*`
right, no `drycleaner.*` entry in a Role's `permissions`, no dry cleaning departure. A business with no dry cleaner
therefore pulls exactly what it pulled before (a test pulls a grocery before and after the dry cleaner next door sends
hub rows, settings and rights and the portal writes some: byte-identical). Price-list `Product` / `Department` /
`Category` rows are ordinary catalogue rows and go to every shop as before.

## Settings, rights, audit

- `drycleaner.*` settings (23 keys, branch scope) are shared keys: stored on push, and **the portal may change them**
  (`SaveTillSetting`; unlike `salon.*`). `vertical.drycleaner` is the till's only (`vertical.` prefix): shown read-only
  under "Shop type", never written. The dry cleaning settings form is D3 and reads the pack's `samples/settings.json`
  directly (with the pack's version), never a copy.
- Rights: words for the nine `drycleaner.*` rights (`DryCleaning\Support\DryCleanerRights`), grouped "Dry cleaning" in
  the role editor, shown when a till sent them. The portal may grant or take one away (`SetRolePermission`).
- Audit: words for the 38 dry cleaning audit actions (`resources/js/components/app/sales/drycleaner-words.ts`).
- Error codes: `drycleaner.*` codes stay on the till; the portal needs none.

## Rows parked before D1

`php artisan till:unknown:adopt --entity=DryClean%` counts the parked rows; add `--run` to store them
(`TillData\Actions\AdoptParkedTillRows`). Each shop's parked rows go through `ApplySyncChanges` as that shop's push,
seq 0 (not in the push ledger), oldest first, under the shop's push lock: checked, mapped, owned and versioned like a
live push, so a row already stored at that version or later is left as it is. Stored rows leave `till_unknown_rows`; a
refused row stays and is logged; a row whose payload was redacted when parked (a secret-looking member) stays for its
till to send again. Safe to run twice. **Deploy order:** migrate, then run it once per environment (count first).

## Tests

`tests/Feature/Sync/DryCleanerPushTest.php` (every table and every pack sample through `POST sync/push`, schema-checked;
the drop-off replay; stage history historic; every setting and right stored; decimals),
`DryCleanerPullTest.php` (who is a dry cleaner; hub rows to dry cleaners only; settings / rights / role rights; the
portal may change a dry cleaning setting, never the switch; a grocery's pull byte-identical; the price-list pull
sample valid), `tests/Feature/TillData/AdoptParkedTillRowsTest.php`, `tests/Feature/ShopSettings/DryCleanerLabelsTest.php`,
and the generator tests (`EntityStoreGeneratorTest`: 242 schemas, 213 stored, 32 local).

## D2: the Dry cleaning pages (read only)

`/app/dry-cleaning` (`DryCleaningController`, queries in `app/Domain/DryCleaning/Queries`, pages in
`resources/js/pages/app/drycleaning`), PORTAL-ADMIN §3.4–§3.9. Every row is the till's (branch-owned), so the pages only
read: there is no write route under `/app/dry-cleaning` (a test checks it).

- **Who:** portal ability `drycleaning.view` (owner and manager; staff and accountants 403), shared and in the role
  matrix only for a business with a dry cleaner shop (ServiceModules, RoleMatrix), menu item "Dry cleaning" under
  Selling. Any other business: 404. A one-shop user is pinned to their shop, and gets 404 when it is not a dry cleaner.
  Only dry cleaner shops are offered in the shop picker (`DryCleaningFilters`).
- **Tickets:** count tiles (open, promised for today, overdue, not paid), search by ticket number, customer, phone,
  barcode or a piece's tag, status (open by default, in progress, ready, overdue, promised today, collected, disposed,
  every), "still owes", promised From / To. Money is the ticket's CustomerOrder: total `goods_total`, paid
  `paid_total`, owed the difference (`TicketSql`). Overdue = in progress past `readyAt`; a ticket on the rail never is.
  Not paid = an open ticket that still owes; a disposed ticket is closed even though its order shows a balance.
- **Ticket page:** pieces (price on a line's first piece), stage history, payments (deposits are not sales) and the
  till sales (linked when the user may see sales), messages, alterations with fittings, claims with their history,
  letters as sent, contact attempts, disposals, and photos listed only (the pictures stay on the till).
- **Production:** pieces still in the shop by stage (tiles filter the list), plant send-outs with pieces back, the
  latest rail checks, the shop's plants. **Alterations:** unfinished by default, tailor, fitting day and last outcome,
  the tailors. **Uncollected:** ready tickets aged from `readyStampedAt` (14+ / 30+ / 60+ / 90+ with what they owe),
  letters, last contact, disputes, and the disposals. **Claims:** Open · Offered (offered, accepted) · Closed
  (rejected, closed), and the compensation table read only.
- **Customer card:** a "Dry cleaning" tab (preferences, business account, latest tickets) for a dry cleaner business
  and a user with `drycleaning.view`; `dryCleaning` is null otherwise.
- List values show the till's raw value when the portal does not know it yet (the enum cast would turn it into null).

Tests: `tests/Feature/DryCleaning/DryCleaningPagesTest.php` (access and 404s, counts and filters, search by tag,
company and one-shop isolation, every section of a ticket, production, uncollected ages, claims groups, alterations,
the customer tab, no write route). Checked at desktop and 375px, light and dark.

## D3: what the portal may change

Everything here is a company-wide hub row (or a shop's own Setting) that the dry cleaner's tills apply in their next
pull; branch-owned rows stay read only. Changing needs the portal ability `drycleaning.manage` (owner, manager), shared
only for a business with a dry cleaner shop, and never a one-shop user for a company-wide list (CompanyWideWriteRequest);
a one-shop manager may change their own dry cleaner's settings. Every change is audited.

| Screen | Rows | Rules |
|---|---|---|
| Price list → Items (`/app/dry-cleaning/price-list`) | `Product` + `DryCleanItemDetail` (`SavePriceListItem`) | Filed as the till files it (`PriceListCatalogue`): department "Dry cleaning" (hidden from tiles, #1F7A8C; the one in use, else one of that name, else new), a category per service, stock-off, pcs, the department's VAT unless chosen. Name 1–120, pieces 1–20, prices £0.00+, ready in 0–60, express 0–30. A changed service moves the product. Archive / restore, never delete. Product before detail in the pull |
| Price list → Upcharges | `DryCleanUpcharge` (`SaveUpcharge`) | Name 1–80, £ a piece / once a ticket / % up to 1000, services stored as `DryClean,Laundry` (none = all). Only one express: setting one clears the old in the same save. Switched off, never deleted |
| UK starter list | both (`AddStarterPriceList`) | The pack's 66 items and 11 upcharges, with example prices or £0.00; names already on the list are skipped (twice adds nothing); never takes the express charge from one the shop chose |
| Settings (`/app/dry-cleaning/settings`) | branch `Setting` `drycleaner.*` (`SaveDryCleanerSettings`) | The form is the pack's `samples/settings.json`, read directly, with its version shown (`DryCleanerPack::VERSION`). Values checked by type and limits (`DryCleanerSettings`): whole numbers in range, £, `HH:mm`, closed days leaving one open, reminder days 1–365, `Service=days` 0–60 once each, terms ≤ 4000 and uncollected terms keeping `{0}`. Only changed values are written, to that shop only. `vertical.drycleaner` never |
| Accounts (`/app/dry-cleaning/accounts`) | `DryCleanAccount` (`SaveDryCleanAccount`) | One per customer, invoice day 1–28, terms 0–120, commission 0–100 % for agents only, valid e-mail; closed, never deleted. Credit limit is the customer's own |
| Accounts → Price lists | `DryCleanAccountPriceList` + `DryCleanAccountPrice` (`SaveAccountPriceList`) | Saved together; one price per price-list item; a price taken off is soft-deleted (pulled as `D`) |
| Accounts → Invoices | `DryCleanAccountInvoice` (read only) | Paid = the customer's ledger `payment` rows whose note is the invoice number |
| Claims → Compensation table | `DryCleanCompensationBand` (`SaveCompensationTable`) | Saved whole; from < to, ages may touch, never overlap; saving confirms examples (`isExample` false); a row left out is removed |
| Customer → Dry cleaning tab | `DryCleanCustomerPrefs` (`SaveCustomerPrefs`) | One per customer: starch, finish, crease, note ≤ 500 |

**What a dry cleaner hides** (PORTAL-ADMIN §2, the pack's `samples/hidden-in-a-dry-cleaner.json`, `DryCleanerHidden`):
a dry cleaner shop's Till settings page leaves out the retail-only keys; when every shop of the business is a dry
cleaner (`DryCleanerShops::allDryCleaners`, shared as `shopType.dryCleanerOnly`), the product form leaves out tobacco,
alcohol and ABV, lottery, knife, HFSS, deposit item, vape duty, commodity code, the PMP price and six age rules, the
role editor leaves out `parcel.manage` and `sale.alcohol_hours_override`, and the menu leaves out Newspapers and Parcels
(Parcels answers 404). Hidden is never switched off: stored values stay and a role keeps a hidden right it holds
(`SaveRolePermissions`). Not mapped, because the portal has no such screen: the till's own report keys, date checks,
settings pages (label scale, ESL, integrations, modules), and compliance licence kinds and training topics.

Tests: `DryCleaningPriceListTest`, `DryCleaningSettingsTest`, `DryCleaningAccountsTest`, `DryCleaningListsTest`,
`DryCleanerHiddenTest` (and the route check in `DryCleaningPagesTest`: every write route is a company-wide list or the
settings, and needs `drycleaning.manage`). Checked in the browser on a scratch database.

## D4: the Dry cleaning reports

`/app/reports`, area "Dry cleaning" (PORTAL-ADMIN §3.10, `samples/reports.json`): the till's eleven `drycleaner.*`
reports, each a `ReportKind` case (`drycleaner-…`, `tillKey()` gives the till's key) and a builder in
`app/Domain/DryCleaning/Reports`, built from the rows (the till uploads no report output, §6 item 7). On screen, as CSV
and printable, like every report.

| Report | Built from | Dates |
|---|---|---|
| Pieces in store | Pieces of open tickets neither collected nor disposed of, by stage, service and shop | now |
| Due today and overdue | Tickets in progress with `readyAt` before tonight; overdue = passed | now |
| Production | `DryCleanPieceEvent` moves, by stage moved to, staff member and shop | yes |
| Takings by service and garment | Lines of completed collection sales (a piece's `collectedSaleId`) by their item's service (none = "Other charges") and name; gross = `goodsTotal`, net = − `vatAmount`. Deposits and part payments taken are shown apart, never as sales | yes |
| Deposits held | Open tickets' `CustomerOrderPayment` deposits and part payments, less refunds | now |
| Uncollected (by age) | Ready tickets by days since `readyStampedAt` (under 14, 14+, 30+, 60+, 90+), and those waiting 14+ days with letters sent | now |
| Disposals | `DryCleanDisposal` by `at`: raised, costs, owed back, not paid out yet | yes |
| Claims | `DryCleanClaim` by `openedAt`; paid = refund, compensation or price cut, accepted or closed | yes |
| Account invoices | `DryCleanAccountInvoice` by `issuedAt` (a draft by `createdAt`); void listed, left out of totals | yes |
| Tickets by staff | Tickets by `droppedAt` and `createdByUserId` (and shop, across shops); value at the order totals; cancelled apart | yes |
| Price list | Live items by service (list price, express, ready in, priced by) and active upcharges, with the DMCC note | now |

Who and where (`ReportController`): listed and opened only for a business with a dry cleaner shop, a one-shop user only
when theirs is one, else not listed and 404. The three the till puts behind a dry cleaning right as well (disposals,
claims, account invoices: `dataPermissions`) also need `drycleaning.view`, so an accountant sees eight. A report reads the
shop picked in the top bar when it is a dry cleaner, else every dry cleaner shop; a picked shop that is not one shows
"Not a dry cleaner shop" and no figures. The till filter is hidden and ignored (the rows are the shop's); none compares
or groups by period. The till's cashier filter of Tickets by staff is the table itself (a row a staff member).

## D5a: requests to a shop's till

Pack `docs/contracts/drycleaner-2026-12-03/` (`drycleaner/REQUESTS.md`; till side built on the till's `main`, **not
released**: a request stays "Waiting for the shop" until that shop's till has it). Owner, 2 December 2026: everything
both ways. The portal still never writes a till's own row (tickets, pieces, claims, invoices, uncollected goods,
alterations, plants, tailors): it writes a **request**, and the shop's main till does it with its own rules and answers.

| Part | What |
|---|---|
| Table | `dry_clean_portal_requests` (generated, release `drycleaner-2026-12-03`, migration `2026_12_22_100000_…`; hand-written `2026_12_22_100002_…` adds `(company_id, hub_version)`). Hub-owned, one shop's |
| Who writes what | `DryCleanRequestFields`: the portal writes the request (reference, action, targetId, payloadJson, basedOnRowVersion, requestedBy, requestedAt) and `pending` / `cancelled`; only the till writes `applied` / `refused` and resultCode, resultMessage, resultId, appliedAt. `DryCleanPortalRequestRules` (on the model) refuses any other portal save: the till's members, a change to a sent request (cancel it and send a new one), a change once answered or cancelled, a move to another shop, a delete |
| Push | The till's answer always wins (`EntityWriter`, as for a salon booking answer), even over a cancel sent after the till read the request: the work was done and its rows came up in the same push. Anything else from a till follows the hub rules (a conflict is recorded) |
| Pull | Only to the shop it names (`DryCleanerPull::requestsFor`; dry cleaner shops only, as every `DryClean*` row). Once answered it is that shop's content and never goes back |
| Send | `SendDryCleanRequest`: dry cleaner shops only; `reference` the business's next `PR-000001` (company row locked); payload as a JSON string ≤ 4,000; `requestedBy` the portal user's name (≤ 120, "Head office" when blank); `requestedByUserId` always null; `basedOnRowVersion` the row version the user saw. Audited `drycleaning.request_sent`. A person's action only, never a timer or job. The forms that send come with D5b–D5e |
| Cancel | `CancelDryCleanRequest`: only while `pending`; the same row, `cancelled`, next row version. Audited `drycleaning.request_cancelled` |
| Rights | `DryCleanRequestRights`: `drycleaning.manage` (owner, manager); a one-shop manager only for their shop; `uncollectedDispose` only the owner. `requestedByUserId` stays null, so the till does not check its own roles; the portal's check is the only one before the till's rules |
| Screen | Dry cleaning › **Requests** (`/app/dry-cleaning/requests`, `drycleaning.view`): All · Waiting · Answered · Cancelled, newest first; reference, when and who, the action and its ticket, the shop's answer exactly as sent (`resultMessage`, code and time), status; Cancel on a waiting one (`POST …/requests/{id}/cancel`, `drycleaning.manage`) |
| Till's audit | Words for `DryCleanPortalRequestApplied`, `DryCleanPortalRequestRefused`, `DryCleanNoteChanged`, `DryCleanRackSlotChanged` (`drycleaner-words.ts`) |

Tests: `tests/Feature/DryCleaning/DryCleanerRequestsTest.php` (pull to one shop, the answer wins, cancel, model rules,
the page and who may cancel); the push, generator and label tests count the new table and lists.

## D5b: a ticket's requests (group a)

From the ticket page (`/app/dry-cleaning/tickets/{id}`), section **Ask the shop** (`drycleaning.manage`, a one-shop
manager for their shop's tickets): `POST …/tickets/{id}/requests` sends one of the eight actions of
`drycleaner/requests/a-tickets.md`, built by `DryCleaning\Requests\TicketRequestPayload` with the pack's payload.
The buttons follow the ticket: in progress — move collection date, mark ready, move pieces to a stage, notes, dispute;
on the rail — rail slot, resend the ready message, move pieces, notes, dispute; otherwise notes only.

| Action | Target, payload | Checked on the portal first (the till's own rule) |
|---|---|---|
| `ticketCollectionDate` | ticket; `readyAt` (UK time picked, sent UTC `…Z`), `reason`, `notify` | in progress; in the future; later than promised |
| `ticketNote` / `pieceNote` | ticket / the piece; `note` | ≤ 1000 / ≤ 500; a piece of this ticket |
| `ticketReady` | ticket; `rackSlot`, `overrideReason`, `notify` | in progress; not an unlisted quick drop; slot ≤ 20 |
| `pieceStage` | ticket; `stage` (received … quality check, ready), `pieceIds` (none = every piece in) | pieces of this ticket still in the shop |
| `ticketRackSlot` | ticket; `rackSlot` | on the rail; 1–20 characters |
| `ticketResendReady` | ticket; `{}` | on the rail |
| `ticketDispute` | ticket; `isDisputed`, `note` | a note when setting it |

`basedOnRowVersion` is the version of the ticket (or piece) the page showed, so the till refuses `stale` when the shop
changed it since. Whether every piece is in, and whether the customer has a phone or e-mail, only the till knows: it
answers `pieces_not_in` / `msg.no_contact`. The page lists the ticket's and its pieces' requests (newest 20) with the
till's answer. Tests: `DryCleaningTicketRequestsTest`.

## D5c: plants, tailors, alterations and the send-out (groups b and f)

From Production and Alterations (`drycleaning.manage`, a one-shop manager for their shop's rows): `POST
/app/dry-cleaning/requests` sends one of the nine actions of `drycleaner/requests/b-plants-tailors.md` and
`f-alterations-send-out.md`, built by `DryCleaning\Requests\ShopRequestPayload` (shared input helpers in
`RequestInput`). One dialog (`shop-request-dialog.tsx`) serves every action.

| Action | Where | Target, payload | Checked on the portal first (the till's own rule) |
|---|---|---|---|
| `plantSave` / `tailorSave` | Plants / Tailors card: Add, ⋯ Change | none to add (the shop picked) or the row; plant `name`, `address`, `phone`; tailor `name`, `phone`, `isExternal` | name 1–120, free among the shop's active ones (spaces and capitals ignored); address ≤ 500, phone ≤ 40 |
| `plantArchive` / `tailorArchive` | ⋯ Archive / Bring back | the row; `archived` | bringing one back: its name still free |
| `sendOutCreate` | Sent to the plant: Send to the plant | none (the till answers the new id); `plantId`, `pieceIds`, `codes: []`, `note` | an active plant of the shop; pieces of the shop still in it and not out (`sendable`, the 300 lowest tickets listed) |
| `sendOutReceive` | a send-out: Receive | the send-out; `pieceIds`, `codes: []`, `close` | pieces still out on it; pieces or close; close only once |
| `alterationTailor` | an alteration: ⋯ Hand to a tailor | the alteration; `tailorId`, `note`, `printJobSheet` | an active tailor of the same shop |
| `alterationStatus` | ⋯ Back from the tailor / Fitted / Did not come / Re-alter | the alteration; `step`, `note`, `nextFittingAt` (no-show only) | re-alter needs a note; the next fitting still to come |
| `alterationFitting` | ⋯ Book or move the fitting / Record the fitting | the alteration; `fittingAt` (empty takes it off), `outcome` (none, `fitted`, `reAlter`, `noShow`), `note` | still to come; re-alter needs a note |

Every alteration action is refused when its ticket is collected, cancelled or disposed of. Times are picked in UK time
and sent UTC; `basedOnRowVersion` is the row version the page showed (none for an add or a new send-out). The menu
offers what fits the alteration's status (the till still decides: `step_not_allowed`). The answers show under Requests.
Tests: `DryCleaningShopRequestsTest`.

## D5d: account invoices and claims (groups c and d)

Same route as D5c (`POST /app/dry-cleaning/requests`, `drycleaning.manage`, a one-shop manager for their shop's rows);
`DryCleaning\Requests\InvoiceRequestPayload` and `ClaimRequestPayload` build them. **No money moves:** an account
payment is taken on the till (Take payment) and `invoicePaid` only has it read its ledger; an offer is recorded and
the till's own refund pays it at the counter; a re-clean is a new ticket taken in there.

| Action | Where | Target, payload | Checked on the portal first (the till's own rule) |
|---|---|---|---|
| `invoiceMake` | Accounts › Invoices: Make an invoice | the account (basedOn its version); `periodFrom`, `periodTo` (shop dates) | an account; the shop (filter, only shop, or picked); to ≥ from; a year at most |
| `invoiceIssue` | invoice ⋯ Issue | the invoice; `note` (empty sends null: keeps the draft's details) | a draft with lines; note ≤ 500 |
| `invoiceEmail` | ⋯ E-mail | the invoice (no basedOn); `address` (empty = the account's) | issued or paid; a valid address, or the account has one |
| `invoiceVoid` | ⋯ Void | the invoice; `reason` | draft or issued; reason 3–200 |
| `invoicePaid` | ⋯ Check it is paid | the invoice (no basedOn); `{}` | issued |
| `claimOpen` | ticket page: Open a claim | the ticket; `pieceId` (null = whole ticket), `kind`, `description`, `customerWants`, `declaredValue`, `itemAgeMonths`, `deadlineAt` (UK picked, UTC; null = 14 days) | a piece of the ticket; description 1–2000, wants ≤ 500, value in £ (2 dp), age 0–600, deadline to come |
| `claimStep` | claim ⋯ Customer accepted / turned it down, Add a note, Reject, Reopen | the claim; `step`, `reason` | accepted / declined need an offer waiting; reopen a closed or rejected claim; nothing else on a closed one; a reason except for accepted |
| `claimOffer` | ⋯ Make an offer | the claim; `remedy` (price reduction, refund, compensation), `amount`, `includePriceBack`, `reason`, `whyNoReclean` | not closed; amount > £0; compensation only for damage / loss / wrong item; work not done without a re-clean needs why not; compensation other than the table's figure needs a reason |
| `claimClose` | ⋯ Close | the claim; `reason` | not closed; a reason unless the customer accepted |

The Claims list shows each claim's `charged` (the piece's price, or the ticket's total) and the compensation table's
figure (declared value × the band's percent, to the penny) to guide the offer; whether an amount is over what was
charged, and a refund being the whole price, the till answers. Tests: `DryCleaningInvoiceClaimRequestsTest`.

## D5e: uncollected goods (group e)

Same route (`POST /app/dry-cleaning/requests`, `drycleaning.manage`, a one-shop manager for their shop's tickets);
`DryCleaning\Requests\UncollectedRequestPayload` builds them, always aimed at the ticket. From the Uncollected list (row
⋯) and the ticket page ("Ask the shop" while the ticket is ready; its Letters section). **Never automatic** (Torts
(Interference with Goods) Act 1977 Sch.1): each step is one click by a person. **No money moves:** what a sale leaves
owed to the customer is paid out at the till.

| Action | Where | Payload | Checked on the portal first (the till's own rule) |
|---|---|---|---|
| `uncollectedContact` | Log a contact | `kind` (call, text, email, letter, visit, other), `note` | a note (≤ 500) |
| `uncollectedNotice` `prepare` | Make a notice to collect / of intention to sell / a reminder | `step`, `kind`, `saleDate` (intention only; empty = the till's 3 months and 7 days) | ticket ready, not collected / cancelled / disposed, not disputed, no open claim; the intention needs a notice to collect given; a sale date after today |
| `uncollectedNotice` `posted` | ticket page, Letters: Record as given | `step`, `noticeId`, `method`, `trackingNo`, `postedOn` (empty = today), `tellCustomer` | the ticket's letter, not given yet, ticket still held; notice to collect by hand or post, intention Signed For or Special Delivery with a tracking number; posted date not to come nor before the letter was made |
| `uncollectedNotice` `email` | Letters: E-mail a copy | `step`, `noticeId` | the ticket's letter |
| `uncollectedDispose` | Dispose of the goods (owner only; basedOn the ticket's version) | `kind` (sold, donated, destroyed, returnedLate), `proceeds`, `costs`, `note` | as for a letter, plus the intention to sell given and its sale date come; proceeds only for a sale |

A letter is printed in the browser from the till's `bodySnapshot` (Print, under Letters); the portal never writes its
wording. The uncollected period, an address, a sale date too soon and goods that may not be the customer's the till
answers. Tests: `DryCleaningUncollectedRequestsTest`.

**EPOS reply (2026-12-06).** The till side ships in **till 0.1.99** (stable feed, 6 December; each till updates in its
own window, so some shops take a day or more). Only a shop's main till (or its single till) with cloud sync answers,
10–30 seconds after its pull; an older till leaves requests waiting. Confirmed:

- `""`, `null` or leaving the field out mean the till's default: `saleDate` 3 months and 7 days from the day it carries
  the request out, `postedOn` that day (UK shop date). `invoiceMake` dates have no default (the portal requires both).
- `resultMessage` is plain English for shop staff (≤ 500): shown word for word. Any logic goes on `resultCode` only.
- `appliedAt` is filled on a refusal too (the time the till answered). Asking again is always a new request.
- `uncollectedDispose` needs a person's name in `requestedBy` (else `drycleaner.request.uncollected.person_needed`):
  `SendDryCleanRequest` refuses a disposal from a user with no name instead of sending "Head office".
- The till also accepts `method: "recorded"` on `posted`; the portal does not offer it (not in the pack's list).

Next: an end-to-end test with the EPOS team on a test-only dry cleaner shop on till 0.1.99 (PHASES 7.5).

## What comes next (EPOS answers of 2026-12-02)

| # | Module | Notes |
|---|---|---|
| D2 | Read-only screens | Done (above): Tickets, Production, Alterations, Uncollected, Claims, the customer card's Dry cleaning tab |
| D3 | Editable master data | Done (above) |
| D4 | Reports | Done (above, "D4") |
| D5 | Requests | Pack 2026-12-03 arrived. D5a (the request row, sync, the Requests list and cancel), D5b (ticket page), D5c (Production, Alterations), D5d (Accounts invoices, Claims) and D5e (Uncollected, letters, disposal) live: the portal side is complete, the till side ships in till 0.1.99 (6 December; `docs/handoff/epos-drycleaner-requests.md`); an end-to-end test with the EPOS team comes next. Counter-only, never a request: taking garments in and tags, handing back and taking the money, rack audit, intake photos |
