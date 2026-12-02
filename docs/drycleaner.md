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

## What comes next (EPOS answers of 2026-12-02)

| # | Module | Notes |
|---|---|---|
| D2 | Read-only screens | Tickets, Production, Alterations, Uncollected, Claims, the customer card's dry cleaning group (PORTAL-ADMIN §3.4–§3.9), per shop with an all-shops view |
| D3 | Editable master data | Price list items (with their Product, department "Dry cleaning", a category per service) and upcharges (one express), the UK starter list, settings from the pack's `samples/settings.json`, rights, accounts and their price lists, compensation table (no overlapping ages), customer preferences; the §2 hidden list per shop |
| D4 | Reports | The 11 `drycleaner.*` reports of `samples/reports.json` |
| D5 | Ticket requests | **Changed by EPOS 2026-12-02:** tickets, claims, invoices, uncollected, alterations, plant send-out and plants / tailors become changeable from the portal through a new request row (like SalonOnlineBooking): the portal writes a request, the till applies it by its own rules and answers applied / refused with a reason; the portal never changes a ticket's rows itself. Counter-only: taking garments in and tags, handing back and taking the money, rack audit, intake photos. Spec, schema and samples come in a new pack; nothing is built until it arrives |
