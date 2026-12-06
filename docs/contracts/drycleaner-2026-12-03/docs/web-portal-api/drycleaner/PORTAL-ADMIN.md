# Web portal — the admin for a Dry Cleaner shop (what to build)

| | |
|---|---|
| For | The web portal developer |
| Updated | 2 December 2026 |
| Till side | Released: hidden in 0.1.89 (15 November 2026), named from 0.1.90 (16 November 2026, the easy till-first flow), live in shops on 0.1.96–0.1.98 |
| Contract | `X-SSPOS-Contract: 1` — nothing new to call; additive only (rows, settings, rights already in the pack) |
| Read with | `README.md` (this folder: every table, field and rule on the wire), `samples/` (this folder: generated from the till's code) |

The portal already handles retail shops. This page says what the **admin and business panels** must add so a Dry Cleaner
is fully supported: when the shop type is Dry Cleaner, which menus and options appear, which are hidden, what each screen
shows, where its data comes from and what the portal may change. Everything here is already sent by Dry Cleaner tills
today.

## 1. Is this shop a Dry Cleaner?

| What the portal reads | Then |
|---|---|
| `Setting` `vertical.drycleaner` = `"true"` (scope `branch`, scopeId = that branch) | That branch is a Dry Cleaner: show the Dry cleaning menu (§3) and hide the retail-only options (§2) |
| `setup.business_type` = `DryCleaner` but `vertical.drycleaner` not `"true"` | Set up before the switch existed and not turned on: show nothing of dry cleaning (the till shows nothing either) |
| Anything else | **No** dry-cleaning menu, page, column, filter, report, right, setting, empty table or word. Never send that shop a `DryClean*` row, `drycleaner.*` setting or `drycleaner.*` right (its till refuses and logs it) |

- `vertical.drycleaner` is written by the till only (the setup wizard, or the owner's one-off "Turn on dry cleaning"). Show
  it read-only. The portal cannot make a shop a Dry Cleaner (see §6, item 9).
- The switch is per branch; price list, upcharges, accounts and customer preferences are company-wide rows. Show the
  company-wide Dry cleaning pages when at least one branch of the business is a Dry Cleaner (question in §7).
- One shop type per shop: a Dry Cleaner is never also a salon.

## 2. What a Dry Cleaner hides

The till hides these in a Dry Cleaner; the portal hides the same. The exact list, generated from the till, is
`samples/hidden-in-a-dry-cleaner.json`. **Hidden is never switched off:** keep every stored value as it is, never
reset it, and keep a hidden right on a role that already holds it.

| Kind | Hidden in a Dry Cleaner |
|---|---|
| Settings | `labels.scale_barcode_prefix`, `labels.show_pmp`, `labels.show_drs`, `receipt.show_drs_lines`, `compliance.energy_drink_age_gate`, `compliance.generational_tobacco_cutoff`, `compliance.generational_rule_starts`, `compliance.food_safety_enabled`, `compliance.nicotine_products_gated`, `customers.loyalty_points_on_tobacco`, `customers.loyalty_points_on_lottery`, `stock.date_check_window_days`, the scale's price-in-barcode keys `till.read_kg_from_barcode`, `till.scale_label_mode`, `till.scale_barcode_start_code`, `till.scale_barcode_item_digits`, `till.scale_barcode_price_digits`, `till.scale_barcode_check_digit` |
| Off in a Dry Cleaner whatever is stored | `import.old_system_enabled` (Old System import) and `till.shared_barcode_on_tiles`: do not offer them |
| Settings pages | System → Modules (News, Parcels); Devices → Label scale (Dibal); Compliance → Pricing rules (MUP, PMP, HFSS, vape duty, DRS); System → Integrations (the BikeBook Workshop card); Devices → Shelf labels (ESL) |
| Menus | Date checks, News, Parcels |
| Rights | `parcel.manage`, `sale.alcohol_hours_override` |
| Reports | `news.voucher_redemptions`, `compliance.food_safety_weekly_record`, `stock.near_expiry_value`, `sales.coupon_reclaim`, `stock.consignment_settlement`, `catalogue.stale_shelf_labels` |
| Product form | Tobacco (`isTobacco`), Alcohol and ABV (`isAlcohol`, `abvPercent`), Lottery (`isLottery`), Knife (`isKnife`), HFSS (`isHfss`), Deposit item / DRS (`isDepositItem`, `depositAmount`), Vape duty (`vapeDutyApplies`), Commodity code (`commodityCode`), PMP price (`pmpPrice`); the Products list's PMP / DRS filter chips; Goods in's expiry date |
| Age rule choices | Hide `tobaccoGenerational`, `nicotine`, `lottery18`, `energyDrink16`, `paracetamol16`, `fireworks18`. Keep `none`, `over16`, `over18`, `knives18`, `solvents18` |
| Compliance register | Food safety tab; licences: premises, personal, tobacco / vape, food registration, food hygiene, lottery; training topics: tobacco and vapes, alcohol, food hygiene, allergens, lottery; Settings → Compliance: regulation dates and licensed hours cards |
| Only in a Dry Cleaner | Compliance licence "Environmental permit (solvents)" and training topic "COSHH" |

Kept in a Dry Cleaner (unlike a salon): the weighing scale (laundry priced by the kg) and "Weighed (kg)" in Sold by,
Collections with its payment-reminder settings (hotel and business accounts pay on account), and the Recalled stock
report.

## 3. The Dry cleaning menu, screen by screen

The till's back office has one **Dry cleaning** section with these tabs, each behind its own right (§3.11). Give the
portal the same menu, in this order. Daily counter work (drop-off, collect, payment) happens on the till only.

| Tab | Right that opens it | Portal |
|---|---|---|
| Tickets | `drycleaner.counter` or `drycleaner.collect` | Changes through requests (`REQUESTS.md`) |
| Production | `drycleaner.production` | Changes through requests (`REQUESTS.md`) |
| Alterations | `drycleaner.counter` | Changes through requests (`REQUESTS.md`) |
| Uncollected | `drycleaner.uncollected` | Changes through requests (`REQUESTS.md`) |
| Claims | `drycleaner.claims` | Changes through requests (`REQUESTS.md`); compensation table editable |
| Price list (Items · Upcharges) | `drycleaner.price_list` | **Editable** |
| Accounts (Accounts · Price lists · Invoices) | `drycleaner.accounts` | **Editable**; invoices through requests |
| Dry cleaning settings | `drycleaner.settings` | **Editable** |

Plus, outside the menu: a **Dry cleaning** group on the customer card (§3.9), a **Dry cleaning** area in Reports (§3.10),
the nine rights on the Roles screen (§3.11) and the dry-cleaning AuditLog actions in the audit viewer (§3.12).

"Editable" means the portal sends that row in a pull and the Dry Cleaner's till applies it (hub-owned rows, `Setting`,
`RolePermission`). **Owner, 2 December 2026: everything works both ways.** The other rows are branch-owned: they carry
money, prints and the uncollected-goods law, so the portal changes them only by sending a **request**
(`DryCleanPortalRequest`, `REQUESTS.md`) that the till does with its own rules and answers. The rows themselves: the
till writes them and wins every clash; a portal write is never
sent (`README.md` §2–§3).

### 3.1 Price list → Items (editable)

A price-list item is an ordinary **`Product`** plus one **`DryCleanItemDetail`** (`productId` = the product's id).

| Column (as on the till) | From |
|---|---|
| Name | `Product.name` (1–120 characters) |
| Service | `DryCleanItemDetail.service`: dryClean, laundry, pressOnly, wetClean, household, bridal, alteration, repair, shoeRepair, other |
| Pieces | `piecesPerItem` (1–20): tags per item, e.g. suit 2, 3-piece suit 3, pair of curtains 2 |
| Price | `Product.sellPrice` inc VAT, £0.00 or more; "not priced yet" when 0 |
| Express price | `expressPrice` (empty = the express upcharge applies) |
| Ready in | `turnaroundDays` (0–60 working days; 0 = "Same day") |
| Express ready in | `expressTurnaroundDays` (0–30; empty = the shop's express default) |
| Priced by | `pricedBy`: piece, kg (price is per kg) or measure (per unit measured) |
| Heat seal / Photo | `needsHeatSeal`, `needsPhoto` (the till asks for a tag seal / an intake photo) |
| VAT | `Product.vatRateId` |
| Status | `Product.isActive` (Archive = `isActive` false; never delete the product or its detail) |

Filters: Find (name), Service, Not priced only, Show archived. Keys: Add item, Edit, Archive / Restore, Add UK starter
list, Print price list, Counter card (the last two are the till's report `drycleaner.price_list`).

**Adding an item from the portal** — do what the till does:
1. The department **"Dry cleaning"** (`isVisibleOnTill` false — items are sold through tickets, never from the tiles;
   colour `#1F7A8C`): use the one the price list already uses (find it from an existing item's product), else a live
   department of that name, else create it.
2. A category for the service inside it, named as the till names services: "Dry clean", "Laundry", "Press only",
   "Wet clean", "Household", "Bridal", "Alterations", "Repairs", "Shoe repair", "Other". Create it when missing.
3. The `Product`: that department and category, `trackStock` false, unit `pcs`, VAT rate = the department's default,
   else the shop's default rate, else code A.
4. The `DryCleanItemDetail` for it.

Send the product before its detail in the same pull (a child that arrives first waits on the till).
`samples/pull-reply.price-list.json` is a real example. Price-list items also show in the ordinary Products list (they
are ordinary products); edit their dry-cleaning fields only here.

**Add UK starter list:** `samples/starter-price-list.json` is the till's own list (items and upcharges). The till offers
it with the example prices or with every price at £0.00 ("not priced yet"), and skips any name already on the list, so
pressing it twice adds nothing. Do the same if the portal offers it.

**Prices up front (DMCC Act 2024):** every price and extra charge a Dry Cleaner uses must be shown before the customer
commits. Show the note the till shows: "Every price and extra charge here prints on the price list and shows in the
live total on the till, so customers see the full price up front (DMCC Act 2024)."

### 3.2 Price list → Upcharges (editable)

Rows: **`DryCleanUpcharge`** (company-wide).

| Field | Rule |
|---|---|
| Name | 1–80 characters |
| Kind | `perPiece` (£ a piece), `perTicket` (£ once a ticket), `percent` (% of the line, up to 1000) |
| Amount | 0 or more (£, or % for percent) |
| Applies to | `services`: comma-separated service names as stored (`DryClean,Laundry`); empty = every service |
| Express | `isExpress`: **only one** upcharge is the express charge. When the portal sets it on one, send the old one with `isExpress` false in the same pull (the till does the same) |
| Active, Sort order | `isActive`, `sortOrder` |

How a ticket is priced (so the portal can show the same figure; `Domain/DryCleaning/DryCleanPricing`): the item's price
— an account customer's own price list (§3.6) first, else this shop's own price (`BranchPrice`, `../SHOP-OR-EVERY-SHOP.md`),
else `Product.sellPrice` — × kg or measure when priced so; when express, the item's express price, else the express
upcharge; then the line's per-piece (£) and percent (% of the line's base) upcharges; per-ticket upcharges once a ticket.
Each step is rounded to the penny, half away from zero.

### 3.3 Dry cleaning settings (editable)

`Setting` rows, scope `branch` (each shop of the business has its own hours, numbers and terms). Every key with its
title, help, type, default and limits is in `samples/settings.json` — build the form from it. Group them as the till does:

| Group | Keys (`drycleaner.`…) |
|---|---|
| Turnaround | `turnaround_days`, `express_turnaround_days`, `service_turnaround_days` (`DryClean=2,Laundry=1,…`, 0–60 each) |
| Same day and ready times | `same_day`, `same_day_cutoff`, `same_day_ready_time`, `ready_time` (times `HH:mm`, UK shop time) |
| Closed days | `closed_days` (`Mon,Tue,Wed,Thu,Fri,Sat,Sun` comma-separated; at least one open day), `closed_bank_holidays` |
| Tickets and tags | `first_ticket_number` (1–999999; ticket numbers only go up and are never used twice — a lower number never takes effect), `tag_copies` (1–3), `print_shop_copy`, `declared_value_prompt` (£), `alterations_pay_in_full` |
| Uncollected goods | `uncollected_days` (14–365; printed on every ticket), `reminder_days` (comma-separated days after ready) |
| Production | `stages_plant` (At plant / Back from plant stages), `stages_qc` (Quality check stage) |
| Ticket terms | `terms.general`, `terms.uncollected` (keep `{0}`: the uncollected days), `terms.lost_ticket`, `terms.alterations`, `terms.shoe_repair` — printed on tickets, so kept in English |

Send only values inside these limits. `vertical.drycleaner` is shown read-only, never sent. The receipt, message
channel and printer settings a Dry Cleaner uses are the ordinary ones (printers are per till and never leave it).

### 3.4 Tickets (changes through requests, group a)

One row per **`DryCleanTicket`**, with its **`CustomerOrder`** (same id) for money. Mirror the till's Orders screen:

- Count tiles: Total · In progress · Ready today · Overdue · Not paid.
- Search: ticket number, customer, phone, barcode (`DC…`, tag `DC…-n`). Filters: collection date From / To, Ready only,
  Not paid only, Show collected.
- Columns: ticket no., customer, phone, dropped (`droppedAt`), collection date (`readyAt`), status, pieces ready /
  collected, rail slot, total (`CustomerOrder.goodsTotal`), paid (`paidTotal`), balance (`balanceDue`), Express / Quick
  drop / On account / Disputed flags.
- **Overdue** = `status` inProgress and `readyAt` passed (a ticket on the rail is never overdue). **Not paid** =
  `balanceDue` > 0 on an open ticket.
- Ticket detail: its pieces (`DryCleanPiece`: description, colour, pattern, brand, chips, stain and where, note,
  upcharges, price, stage, tag barcode, collected), the stage history (`DryCleanPieceEvent`), payments
  (`CustomerOrderPayment`) and collection sales (`Sale`), messages (`DryCleanMessage`), alterations, claims, photos (list
  only, §6 item 1).
- Status `disposed`: the shared `CustomerOrder` stays `ready` with its balance — treat it as closed (`README.md` §4).

Collection date, notes, mark ready, a piece's stage, rail slot, resend the ready message and dispute: send a request
(`requests/a-tickets.md`). Handing back and taking the money, and printing tags, stay at the counter.

### 3.5 Production, Alterations (changes through requests, groups a and f)

- **Production:** open pieces by `stage` (received → atPlant → backFromPlant → cleaning → qualityCheck → ready →
  collected; the plant and QC stages only when their settings are on); **Send to plant**: `DryCleanPlant`,
  `DryCleanSendOut` (number `SO-00001` per branch) and its lines (sent / received); **Rack audit**: `DryCleanRackAudit`
  and its lines (found / missing, missing value).
- **Alterations:** `DryCleanAlteration` by `status` (pinned → withTailor → readyForFitting → fitted / done; reAlter back
  to withTailor), kind, measurement and unit, tailor (`DryCleanTailor`), fitting date and outcomes (`DryCleanFitting`).
- Plants and tailors are the branch's rows: show them, do not edit (§6 item 4).

### 3.6 Accounts (editable; invoices through requests, group c)

For hotels, businesses and agents that pay monthly.

- **Accounts** (`DryCleanAccount`, company-wide): customer, kind (hotel / corporate / agent / other), price list, invoice
  day (1–28), payment terms (0–120 days), agent commission (0–100 %, agents only), PO required, contact name (≤120),
  invoice e-mail (valid address), active. The credit limit is the customer's ordinary `creditLimit`.
- **Price lists** (`DryCleanAccountPriceList`: name ≤80, notes ≤500, active) and their prices (`DryCleanAccountPrice`:
  item, price, express price, both £0.00 or more). A price taken off a list is sent as a soft delete (`deletedAt`).
- **Invoices** (`DryCleanAccountInvoice` and its lines, branch-owned): number `INV-{branch code}-0001`, period, issued,
  due, net / VAT / gross, agent commission (a printed figure, not posted), status draft / issued / paid / void, sent.
  **Paid** is read from the customer ledger (`CustomerTransaction` rows of type `payment` whose `note` is the invoice
  number). Making, issuing, e-mailing, voiding and marking paid: send a request (`requests/c-invoices.md`).

### 3.7 Uncollected (changes through requests, group e)

Ready tickets not collected, by days since `readyStampedAt` (14+ / 30+ / 60+ / 90+), with the amount owed; the letters
(`DryCleanNotice`: kind, method, tracking no., address and letter as sent), contact attempts (`DryCleanTraceEntry`),
disputes (`DryCleanTicket.disputedAt`, `disputeNote`) and disposals (`DryCleanDisposal`: sold / donated / destroyed /
returned late, proceeds, costs, owed back and how it was paid out). **Never automate the law:** the portal must not
send letters, expire, close or dispose of a ticket; each step is a person's action on the till.

### 3.8 Claims (changes through requests, group d; compensation table editable)

- Claims list Open · Offered · Closed from `DryCleanClaim` (kind, remedy, status, amount offered, deadline, re-clean
  ticket, refund sale) and `DryCleanClaimEvent` (its history). Money moves only through the till's own refund / paid out.
- **Compensation table** (`DryCleanCompensationBand`, company-wide, editable): rows of item age from / to (months)
  and percent of the declared value, with a note. Two rows must never cover the same age. The till ships it empty; rows its "Load
  example values" made carry `isExample` true until the owner saves — the portal writes `isExample` false.

### 3.9 Customer card → Dry cleaning (editable)

Only in a Dry Cleaner: the customer's standing preferences, **`DryCleanCustomerPrefs`** (one per customer): starch
(none / light / medium / heavy), finish (hanger / folded), crease (no preference / crease / no crease) and a standing
note. The till prints them on every new ticket. A business customer's account (§3.6) can be opened from here too.

### 3.10 Reports → Dry cleaning

A report area "Dry cleaning", listed only in a Dry Cleaner. `samples/reports.json` has each key, title, right and
filters. Build each from the rows:

| Key | Title | Built from |
|---|---|---|
| `drycleaner.pieces_in_store` | Pieces in store | Open tickets' pieces by stage, as it stands |
| `drycleaner.due_and_overdue` | Due today and overdue | Open tickets by `readyAt` (overdue as in §3.4) |
| `drycleaner.production` | Production | `DryCleanPieceEvent` moves in the dates |
| `drycleaner.takings_by_service` | Takings by service and garment | Collection sales by the pieces' service and item; deposits shown apart, never as sales |
| `drycleaner.deposits_held` | Deposits held | Open tickets' `CustomerOrderPayment` deposits, as it stands |
| `drycleaner.uncollected_aging` | Uncollected (by age) | As §3.7 |
| `drycleaner.disposals` | Disposals | `DryCleanDisposal` in the dates (also needs `drycleaner.uncollected` + `drycleaner.dispose`) |
| `drycleaner.claims` | Claims | `DryCleanClaim` in the dates (needs `drycleaner.claims`) |
| `drycleaner.account_invoices` | Account invoices | `DryCleanAccountInvoice` in the dates (needs `drycleaner.accounts`) |
| `drycleaner.tickets_by_staff` | Tickets by staff | Tickets and pieces taken in, by the user who made them |
| `drycleaner.price_list` | Price list | Items and upcharges as §3.1–§3.2 (the printed price list / counter card) |

Takings on every dashboard stay as they are: collections are sales, deposits are money held for the customer (not
sales, not VAT), as the till's X / Z (`README.md` §4, `../DASHBOARD.md`). The till's X / Z also print a "Dry cleaning"
block (ticket deposits, tickets collected, pieces in store) in a Dry Cleaner only.

### 3.11 Roles → the nine dry-cleaning rights

Show these on the Roles screen of a Dry Cleaner only (`samples/rights.json`), as `RolePermission` rows:

| Right | What it allows | Held by default |
|---|---|---|
| `drycleaner.counter` | Take garments in and write tickets | Owner, Manager, Supervisor, Cashier |
| `drycleaner.collect` | Hand garments back and take the money | Owner, Manager, Supervisor, Cashier |
| `drycleaner.production` | Move pieces through stages, send out, rack slots | Owner, Manager, Supervisor, Cashier |
| `drycleaner.uncollected` | Uncollected list, reminders, notices | Owner, Manager, Supervisor |
| `drycleaner.dispose` | Sell, give away or destroy uncollected goods after the notices | Owner only (others only when the owner grants it) |
| `drycleaner.claims` | Damage / loss / not-done claims | Owner, Manager |
| `drycleaner.price_list` | Price list, upcharges, express prices | Owner, Manager |
| `drycleaner.accounts` | Hotel / business / agent accounts and invoices | Owner, Manager |
| `drycleaner.settings` | The dry cleaner's own settings | Owner, Manager |

The portal may grant or take away these rights (`samples/pull-reply.price-list.json` grants `drycleaner.dispose` to a
Manager role). Never send one to a shop that is not a Dry Cleaner.

### 3.12 Audit log

Dry Cleaner tills write the AuditLog actions listed in `README.md` §5 (`DryCleaningTurnedOn`, `DryCleanReadyOverride`,
`DryCleanNoTicketRelease`, `DryCleanGoodsDisposed`, `DryCleanClaimPaid`, `DryCleanInvoiceVoided`, …). Show them with
readable names in the audit viewer, filtered like any other action.

## 4. What the portal may write — and never

| The portal may send (the Dry Cleaner's till applies it) | The portal never sends |
|---|---|
| `Product`, `Department`, `Category` of the price list | Any branch-owned `DryClean*` row (tickets, pieces, events, messages, notices, disposals, claims and their events, photos, invoices and lines, tailors, alterations, fittings, plants, send-outs, rack audits, the ticket counter) |
| `DryCleanItemDetail`, `DryCleanUpcharge` | `vertical.drycleaner`, `setup.business_type` |
| `DryCleanCustomerPrefs` | Anything dry-cleaning to a shop that is not a Dry Cleaner |
| `DryCleanAccount`, `DryCleanAccountPriceList`, `DryCleanAccountPrice` | A status change that closes, expires or disposes of a ticket |
| `DryCleanCompensationBand` | |
| `Setting` `drycleaner.*` (branch scope), `RolePermission` `drycleaner.*` | |
| `DryCleanPortalRequest` — a change to any branch-owned row above, which the till does and answers (`REQUESTS.md`) | |

## 5. Samples (generated — never edit by hand)

All under `samples/` in this folder, written by the till's contract test (`PortalDryCleanPack`) from the till's own
types, so they always match what a Dry Cleaner's till sends and accepts. Made-up shop and people only.

| File | What it is |
|---|---|
| `entities/DryClean*.json` | One row of each of the 28 tables, as it appears in a push or pull `payload` |
| `push-request.drop-off.json` | A drop-off as the main till pushes it: `CustomerOrder`, `DryCleanTicket`, three `DryCleanPiece` rows (a 2-piece suit priced on its first piece, a shirt) and `DryCleanTicketCounter` |
| `pull-reply.price-list.json` | What the portal sends after a price-list edit: department, category, the suit's new price (`Product`), its `DryCleanItemDetail`, a new "Same day" upcharge, a customer's preferences, a later ready time (`Setting`) and the Dispose right for a Manager role (`RolePermission`) |
| `settings.json` | Every dry-cleaning setting: key, title, help, type, scope, default, min / max, who writes it |
| `rights.json` | The nine rights and the roles that hold each by default |
| `reports.json` | The eleven report keys: title, area, right, extra rights, filters |
| `enums.json` | Every list value a dry-cleaning row stores (camelCase on the wire) |
| `starter-price-list.json` | The till's UK starter price list (items and upcharges, with example prices) |
| `hidden-in-a-dry-cleaner.json` | What a Dry Cleaner hides (§2), by the till's own ids |

Schemas: `../schemas/entities/DryClean*.schema.json`; ownership: `../samples/ownership.json`.

## 6. What the till has but does not send yet (needs till work first)

Not bugs: each is by design today. Each would need till work (and new contract lines) before the portal can offer it.

1. **Garment photos** — `DryCleanPhoto` carries only `filePath` and `sha256`; the picture stays on the main till. The
   portal can list that a photo exists, not show it.
2. **Printed papers** — the customer ticket, shop copy, garment tags, bag tag, A4 claim form, account invoice print and
   alteration job sheet are drawn on the till when printed; none is uploaded, so the portal cannot reprint them. (The
   uncollected letters' text is sent: `DryCleanNotice.bodySnapshot`.)
3. **An express piece's own ready day** — an express piece on a standard ticket prints its own earlier day on its tags;
   that day is not stored (the ticket keeps the latest, `readyAt`).
4. **Plants and tailors** — now changed through requests (group b, `requests/b-plants-tailors.md`).
5. **Ticket actions** — now through requests (`REQUESTS.md`, groups a–f). Only collecting (handing back and taking the
   money), taking garments in and the rack audit stay at the counter; there is no portal-to-till
   command for them.
6. **Which printer prints tickets and tags** — printer and label-printer choices are per-till device settings, never
   sent (`devices.*`, local-only).
7. **Report outputs** — the till's reports are not uploaded; the portal builds its own from the rows (§3.10).
8. **Message channel set-up** (SMS / WhatsApp / e-mail accounts) — secrets, never sent; the portal sees only the
   `DryCleanMessage` outbox rows.
9. **Making a shop a Dry Cleaner from the portal** — only the till's setup wizard (or Turn on) writes
   `vertical.drycleaner`; a licence or sign-up on the portal cannot set the shop type today.

## 7. Decisions (were the questions for the portal developer)

Decided (owner, 2 December 2026):

1. Company-wide Dry cleaning pages (price list, upcharges, accounts, compensation table) show only when at least one
   branch has `vertical.drycleaner` = "true". **Agreed.**
2. **Everything both ways**: no page is read-only for a Dry Cleaner. Master data is edited directly (§4); every other
   change goes as a request (`REQUESTS.md`). All six groups (a–f) are built; a till too old for an action answers
   `drycleaner.request.not_supported`.
3. The portal reads `samples/settings.json` (title, help, type, limits) from the pack directly; no copy of its own.
4. The Dry Cleaner comes with the **normal licence** (as the salon): no licence feature name. `vertical.drycleaner` is
   enough to show or hide the Dry cleaning menu.

## 8. Before a real Dry Cleaner uses the portal

As `README.md` §9, plus:

- [ ] A Dry Cleaner branch shows the Dry cleaning menu (§3) and hides every item of §2; a Grocery, Salon or Pharmacy
      shows nothing of dry cleaning and is never sent a dry-cleaning row, setting or right.
- [ ] A price-list item added on the portal (department, category, product, detail) appears on the Dry Cleaner's till
      Price list and prices a new ticket the same; archiving it hides it from new tickets.
- [ ] Setting one upcharge as Express clears the old one on the portal and on the till.
- [ ] A Dry cleaning setting changed on the portal reaches that branch only; a value outside its limits is refused on
      the portal before it is sent.
- [ ] A Manager granted `drycleaner.dispose` on the portal can dispose on the till; taking it away greys it again.
- [ ] A change on a ticket, piece, invoice or claim page goes as a request and shows the till's answer; nothing on the portal
      closes, expires or disposes of a ticket by itself.
