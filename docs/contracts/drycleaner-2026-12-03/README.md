# Dry Cleaner contract pack (2026-12-03): changes through requests — till side NOT released yet

The EPOS team's dry cleaner pack, as sent on 3 December 2026 (its `web-portal-api/` folder; the files say "Updated
2 December 2026"). Line endings made LF; three files that belong to other, older packs left out
(`README-PHARMACY-BIKEBOOK-SALON.md`, `samples/entities/CustomerOrder.json`, `samples/settings-local-only.json`).

It holds every file of `docs/contracts/drycleaner-2026-12-02/` plus the **request row**:

- `schemas/entities/DryCleanPortalRequest.schema.json` — one new hub-owned table, one shop's (`branchId`);
- `samples/ownership.json` — `"DryCleanPortalRequest": "hub"` added;
- `drycleaner/REQUESTS.md` (the rules) and `drycleaner/requests/a…f-*.md` (each group's actions, payloads, answers);
- `drycleaner/samples/requests/` (`channel.json` and one file per group) and `drycleaner/samples/entities/DryCleanPortalRequest.json`;
- `drycleaner/samples/enums.json` — `DryCleanPortalAction` (29 actions) and `DryCleanPortalRequestStatus` added;
- `README.md`, `UPCOMING-CHANGES.md`, `drycleaner/README.md`, `drycleaner/PORTAL-ADMIN.md` — updated for requests.

No existing table, field or list value changes. The till side (all six groups) is built on the till's `main`, not
released: until a shop's till has it, its requests stay `pending` (an older till keeps the row raw and does nothing).

It is the third overlay (`app/Domain/TillData/definitions.php` `overlays`, after the 2026-12-02 pack, whose copies it
repeats); tests read it as `TillFixtures::DRYCLEANER` and `ContractSchema::DRYCLEANER`. What the portal built from it:
`docs/drycleaner.md` "D5".
