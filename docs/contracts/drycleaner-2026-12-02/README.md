# Dry Cleaner contract pack (2026-12-02) — RELEASED on the till

The EPOS team's dry cleaner pack, copied as sent from `dry-cleaner-portal-pack-2026-12-02.zip` (its `web-portal-api/`
folder). The till side is released: hidden in 0.1.89, named from 0.1.90, live in shops on 0.1.96–0.1.98. Until the
portal knew these tables, a dry cleaner's rows were kept raw in `till_unknown_rows`.

It is an **overlay** on the released 0.1.85 contract (`docs/contracts/portal-api-0.1.85/`) and the salon pack
(`docs/contracts/salon-barber-2026-11-08/`), not a full contract. It holds only:

- `schemas/entities/DryClean*.schema.json` — the 28 new tables (7 hub-owned, 21 branch-owned); no existing entity changes;
- `samples/ownership.json` — a superset of the salon pack's (the 28 tables, plus `SalonCampaign` (branch, no schema in
  any pack yet), `UiTextOverride` (local) and `WorkshopOrder` as `hub` with a `hubSent` note);
- `drycleaner/` — `README.md` (the data), `PORTAL-ADMIN.md` (the admin to build), and `samples/` (one row of each table,
  a drop-off push, a price-list pull, settings, rights, reports, the dry cleaning lists in `enums.json`, the UK starter
  price list, what a dry cleaner hides);
- `README.md`, `DASHBOARD.md`, `SHOP-OR-EVERY-SHOP.md`, `UPCOMING-CHANGES.md` — the till team's current copies, for
  reference (the root `README.md` is still the v1.4 start page).

It has no `samples/enums.json` or `samples/settings-local-only.json` of its own: those are read from the salon pack and
0.1.85. The dry cleaning lists are in `drycleaner/samples/enums.json`; the generator names them from it
(`definitions-drycleaner.php` `enumNames`).

The entity store generator reads the overlays in order, the later one winning (`app/Domain/TillData/definitions.php`
`overlays`, `Generator\ContractFiles`). Two pins in `definitions.php` keep what this pack does not decide for us:
`WorkshopOrder` stays `local` in the generated store (the Workshop module owns it on its own tables and sends it with
`WorkshopOrderFeed`; this pack's `hub` is the BikeBook connector's `hubSent` row). Tests read it as
`TillFixtures::DRYCLEANER` and `ContractSchema::DRYCLEANER`. What the portal built from it: `docs/drycleaner.md`.

When the EPOS team sends a full contract folder for a till release that includes the dry cleaner, copy it as a new
`portal-api-<version>` pack, point `contract` at it and drop the overlays it covers.
