# Requests (b) — plants and tailors

Built on the till (2026-12-02). Rules and common codes: `../REQUESTS.md`. Samples: `../samples/requests/b-plants-tailors.json`.
Plants are the cleaning works pieces are sent out to (Production → Send to plant); tailors do the shop's alterations
(Alterations → Tailors). Both are the shop's own rows (`DryCleanPlant`, `DryCleanTailor`, branch-owned): the portal changes
them only through these requests. A named till user needs the right shown.

| `action` | `targetId` | `payloadJson` | Right | The till does (same as the shop's screen) | Its own refusals |
|---|---|---|---|---|---|
| `plantSave` | empty = add; else the `DryCleanPlant` id | `{"name":"…","address":"…","phone":"…"}` (≤ 120 / 500 / 40); a field left out keeps its value; `name` needed to add | `drycleaner.production` | Adds the plant (`resultId` = its new id) or changes it | `drycleaner.request.plants.name_taken`, `drycleaner.plant_name`, `drycleaner.plant_name_long`, `drycleaner.plant_address_long`, `drycleaner.plant_phone_long`, `drycleaner.plant_not_found` |
| `plantArchive` | the `DryCleanPlant` id | `{"archived":true}` (or `{}`); `false` brings it back | `drycleaner.production` | Archived: kept on old send-outs, no longer offered for new ones | `drycleaner.request.plants.name_taken` (bringing back), `drycleaner.plant_not_found` |
| `tailorSave` | empty = add; else the `DryCleanTailor` id | `{"name":"…","phone":"…","isExternal":true}` (≤ 120 / 40); a field left out keeps its value; `name` needed to add | `drycleaner.settings` | Adds the tailor (`resultId` = its new id) or changes it | `drycleaner.request.tailors.name_taken`, `drycleaner.tailor_name`, `drycleaner.tailor_name_long`, `drycleaner.tailor_phone`, `drycleaner.tailor_not_found` |
| `tailorArchive` | the `DryCleanTailor` id | `{"archived":true}` (or `{}`); `false` brings it back | `drycleaner.settings` | Archived: stays on the alterations that name them, no longer offered; the till's AuditLog row `DryCleanTailorArchived` | `drycleaner.request.tailors.name_taken` (bringing back), `drycleaner.tailor_not_found` |

- **Names:** two **active** plants (or two active tailors) of one shop never share a name (spaces and capitals ignored),
  so a repeated add is refused `…name_taken` instead of making a second row. An archived one's name is free.
- Send `basedOnRowVersion` with a change or an archive to have it refused `drycleaner.request.stale` when the shop changed
  the row since your user looked.
- The changed row comes back in the next push as usual (`DryCleanPlant` / `DryCleanTailor`, `isActive`).

Any of them may also answer the channel's codes (`not_found`, `stale`, `bad_payload`, `not_allowed`, …).
