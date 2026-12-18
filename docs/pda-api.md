# Handheld (PDA) API — phase 1 and the portal part of phase 2 (for the EPOS Android team)

The new Switch & Save portal offers the legacy portal's PDA API (`/Applications/MAMP/htdocs/retail-backoffice/docs/PDA_APP_API.md`)
under the **same paths, field names and reply shapes** where the new system allows it, so the Android PDA app can
point at the new portal with few changes. Differences are listed in [Differences from the legacy API](#differences-from-the-legacy-api).

**Phase 2 (2026-10-22), the portal part** of `PDA_API_PHASE2_REQUEST.md`: this shop's own price (§2.1), unit prices
(§2.2), the cost (§2.3), the `can_change_cost` and `can_adjust_stock` permissions, `client_reference` on purchase
order creates (§3), decimal kg quantities on orders, the `tenants` list on `409 TENANT_REQUIRED`, and which 403s
mean "sign out". Stock adjustments, stock takes, goods-in, purchase returns and stock locations need the till contract
first: see [Stock documents](#stock-documents) — built on the portal and **available when `PDA_STOCK_DRAFTS` is on,
after the till supports contract proposal `pda-stock-drafts`** (until then they answer `501 NOT_AVAILABLE_YET`).

- **Base URLs:** UK `https://retail-v2-portal.sspos.co.uk` · Pakistan `https://pak-pos.sspos.co.uk` (same API on both).
- **Format:** JSON (`Content-Type: application/json`, `Accept: application/json`). HTTPS only.
- **Auth:** `POST /api/pda/login` returns a bearer token. Send it on every other call as
  `Authorization: Bearer <token>`. A token in the query string is never read.
- **Shop scoping:** each handheld user belongs to one shop of one business. Everything the app reads or creates is
  for that shop; the app never sends a shop id. Another business's (or shop's) record answers 404.
- **Ids:** every id is a **26-character ULID string** (`"01K5T0Q8C4000000000000P001"`), never an integer. Put the
  ids from the lists straight into create/edit bodies.
- **Money and quantities:** decimal **strings** — prices 2 dp (`"1.45"`), costs and quantities 4 dp (`"0.9800"`,
  `"24.0000"`). Requests may send numbers or strings.
- **Times:** ISO-8601 UTC with `Z` (`"2026-10-20T09:00:00Z"`); dates `YYYY-MM-DD`.
- **Handheld users** are created on the portal by the business owner: **Settings → Handheld (PDA) users** (name,
  email, shop, password, and three permissions, all off by default: "can change selling prices", "can change cost
  prices", "can adjust stock"). They are not till users and are never sent to a till.
- **Writes** answer `{ success, message, type, data }` with the document or change in `data`.
- **Plans:** the handheld app is only for businesses on a monthly (or yearly) plan (owner, 2026-10-21). A business
  whose plan does not include it gets `403 PLAN_NOT_INCLUDED` at login and on every call. Its users and tokens are
  kept: the same token works again as soon as the business moves to a plan that includes the app (no new login).

## Errors

Every error has `success: false`, the legacy top-level `code` (UPPER_SNAKE, branch on it) and the portal's API
envelope:

```json
{ "success": false, "code": "PRICE_CHANGE_NOT_ALLOWED", "message": "This handheld account may not change prices. Ask your manager to allow it on the portal.",
  "traceId": "01K7Z3M9Q4H2R8T6V0W1X2Y3Z4", "retryAfterSeconds": null, "rejectedKey": null }
```

Validation errors are **422** `VALIDATION_FAILED` with `errors` (field → messages, using the app's field names, e.g.
`items.0.product_id`). `traceId` is also in the `X-Trace-Id` header: quote it when reporting a problem.

| Status | `code` | When |
|---|---|---|
| 401 | `INVALID_CREDENTIALS` | Wrong email or password (same answer for an unknown email) |
| 401 | `UNAUTHENTICATED` | No token, malformed, unknown or revoked token (logout, password reset, "sign out devices", switched off) |
| 403 | `ACCOUNT_INACTIVE` | The handheld user is switched off on the portal |
| 403 | `SHOP_CLOSED` | The user's shop is closed |
| 403 | `BUSINESS_SUSPENDED` / `BUSINESS_CANCELLED` | The business's account is on hold / closed |
| 403 | `PLAN_NOT_INCLUDED` | The business's plan does not include the handheld app (monthly plans do). Message: "The handheld app is part of the monthly plans. Ask Switch & Save to upgrade." Show it and stop; keep the token |
| 403 | `PRICE_CHANGE_NOT_ALLOWED` | Business, shop or unit price change by a user without "can change selling prices" |
| 403 | `COST_CHANGE_NOT_ALLOWED` | Cost change by a user without "can change cost prices" |
| 403 | `FORBIDDEN` | Any other refusal (not used today) |
| 404 | `NOT_FOUND` | Unknown id, or another shop's / business's record; unknown path |
| 405 | `METHOD_NOT_ALLOWED` | Wrong HTTP method |
| 409 | `TENANT_REQUIRED` | The email + password open switched-on accounts in two or more businesses: the reply lists them in `tenants`; log in again with `tenant_id` |
| 409 | `PO_OWNED_BY_TILL` | The shop's till owns the order now (sent/cancelled/received on the till, or the till's own order) |
| 409 | `PO_CANCELLED` | The order is cancelled: it cannot be edited or re-opened |
| 422 | `VALIDATION_FAILED` | Body or query not valid (`errors` lists the fields) |
| 422 | `PRODUCT_ARCHIVED` | Price, cost, stock or details change on an archived product |
| 403 | `PRODUCT_CHANGE_NOT_ALLOWED` | Add, edit, archive or restore a product by a user without "can add and edit products" (§2.4) |
| 403 | `STOCK_CHANGE_NOT_ALLOWED` | A stock write (adjustment, stock take, receiving, return) by a user without "can adjust stock" (stock documents) |
| 403 | `FEATURE_NOT_INCLUDED` | Every stock call (adjustments, stock takes, receiving, receipts, returnable, returns) for a shop whose till licence leaves out the **Purchasing** feature (the shop's main till's licence; every live till's when none is marked main; a shop with no live licence too). Checked once `PDA_STOCK_DRAFTS` is on, before the till-version check (owner 2026-11-04). Show "Not in licence"; keep the session |
| 409 | `ADJUSTMENT_OWNED_BY_TILL` / `STOCK_TAKE_OWNED_BY_TILL` / `RETURN_OWNED_BY_TILL` | Edit or cancel after the shop's till took the document (stock documents) |
| 409 | `ADJUSTMENT_CANCELLED` / `STOCK_TAKE_CANCELLED` / `RETURN_CANCELLED` | Edit or cancel a cancelled document (stock documents) |
| 409 | `PO_NOT_RECEIVABLE` | Receiving against an order still in `draft` (not placed) (stock documents) |
| 422 | `NOT_STOCK_TRACKED` / `OVER_RECEIPT` / `OVER_RETURN` | Product does not track stock / more than is outstanding / more than can be returned; the field is named in `errors` (stock documents) |
| 429 | `RATE_LIMITED` | Too many requests; wait `retryAfterSeconds` (also `Retry-After`) |
| 501 | `NOT_AVAILABLE_YET` | A stock call while the stock documents are switched off (stock adjustments, stock takes, receiving, returns) |
| 500 / 503 | `SERVER_ERROR` / `SERVER_BUSY` | Our side; retry later |

**Rate limits:** login 10 a minute per email + IP (60 per IP); every other call 240 a minute per token.

### Which 403s mean "sign out" (clarification 3)

| Do | Codes | Why |
|---|---|---|
| **Sign out** (drop the token, show the message on the sign-in screen) | `401 UNAUTHENTICATED`, `403 ACCOUNT_INACTIVE`, `SHOP_CLOSED`, `BUSINESS_SUSPENDED`, `BUSINESS_CANCELLED` | This account cannot work until the owner fixes it on the portal (or Switch & Save does). Signing in again answers the same 403 until then. Switching a user off also revokes its tokens, so the next call is 401 anyway |
| **Show the message, keep the session** | `403 PLAN_NOT_INCLUDED`, `FEATURE_NOT_INCLUDED`, `PRICE_CHANGE_NOT_ALLOWED`, `COST_CHANGE_NOT_ALLOWED`, `FORBIDDEN` (and `STOCK_CHANGE_NOT_ALLOWED` when stock comes) | Only this feature (or, for the plan, the app) is not allowed; the token stays valid and works again as soon as the plan or the permission changes. For `PLAN_NOT_INCLUDED` stop and show the message |

There are no other 403 codes. New ones will be added to this table first.

---

## 1. Authentication

### `POST /api/pda/login` (public)

```json
{ "email": "stock1@kirkgate.co.uk", "password": "••••••••••", "device_name": "Zebra TC21 #3" }
```
`device_name` is optional (shown to the owner under "devices"). `tenant_id` (the business id) is only needed when
the reply was `409 TENANT_REQUIRED`.

`200`:
```json
{
  "success": true,
  "token": "pda_Q7k2…(52 characters)",
  "token_type": "Bearer",
  "user": { "id": "01K7Z2…", "name": "Stock room 1", "email": "stock1@kirkgate.co.uk", "shop_id": "01K5VB…",
            "shop_name": "Leeds Kirkgate", "shop_code": "LDS", "can_change_prices": false, "can_change_cost": false,
            "can_adjust_stock": false, "can_manage_products": false, "last_login_at": "2026-10-20T09:00:00Z" },
  "tenant": { "id": "01K5VA…", "name": "Kirkgate Stores" }
}
```
Store the token; it is shown once (the portal keeps only a hash). Each login makes a new token (one per device);
tokens do not expire on their own — they end at logout, a password reset, "sign out devices" or when the user is
switched off. Use `can_change_prices` to show or hide the price editors (business, shop and unit prices),
`can_change_cost` for the cost editor, `can_adjust_stock` for the stock screens (501 until the stock documents are switched on, see [Stock documents](#stock-documents))
and `can_manage_products` for adding, editing and archiving products (§2.4).

**`409 TENANT_REQUIRED` (clarification 2):** when the email **and** the password open switched-on handheld accounts
in more than one business, the reply lists exactly those businesses, by name:
```json
{ "success": false, "code": "TENANT_REQUIRED", "message": "This email signs in to more than one business. Choose the business, or ask your manager for a separate email.",
  "traceId": "01K7Z3…", "retryAfterSeconds": null, "rejectedKey": null,
  "tenants": [ { "id": "01K5VA…", "name": "Aire Valley Foods" }, { "id": "01K5VB…", "name": "Kirkgate Stores" } ] }
```
Show the list, then log in again with the chosen `tenant_id`. A business is never listed for a wrong password (that is
always `401 INVALID_CREDENTIALS`, with no list), and a switched-off account never counts: if only one of the matching
accounts is switched on the login simply signs in to it; if none is, `403 ACCOUNT_INACTIVE`.

### `GET /api/pda/me`
Same `user` and `tenant` blocks as the login (no token), permissions included. Use it to check a stored token. A user moved to another
shop on the portal gets the new `shop_id` here (and every call follows it at once).

### `POST /api/pda/logout`
Revokes the token of this call (other devices stay signed in). `200 { "success": true, "message": "Signed out." }`

---

## 2. Reference lookups

Lists are paginated: `?page=` and `?per_page=` (default 25, max 100). Reply:
`{ "success": true, "data": { "data": [ … ], "current_page": 1, "last_page": 3, "per_page": 25, "total": 61 } }`.

### `GET /api/pda/products?search=&barcode=&archived=&per_page=`
The business's active products **this shop sells** with **this shop's** price and stock. The catalogue is one per
business, but the owner may limit a product to some shops on the portal (2026-12-18): a product limited to other
shops is not listed here and its barcode does not resolve (`resolve-barcode` answers `matches: []`).
`archived=1` lists the archived products instead (to restore one, §2.4).
`barcode` = exact match on any of the product's barcodes (a scan); `search` = part of the name, SKU or a barcode.
```json
{ "success": true, "data": { "data": [
  { "id": "01K5T0Q8C4000000000000P002", "product_name": "Coca-Cola 500ml", "barcode": "5449000000996", "product_code": "COLA-500",
    "cost": "0.9800", "retail": "1.35", "business_retail": "1.45", "has_shop_price": true, "unit_type": "pcs", "unit_code": "PCS",
    "vat_rate_id": "01K5T0Q8C4000000000000V001", "stock_on_hand": "36.0000", "is_active": true }
], "current_page": 1, "last_page": 1, "per_page": 25, "total": 1 } }
```
- `retail` = the price this shop sells at: its own live shop price if it has one, else the business price
  (`business_retail`). `has_shop_price` says which.
- `barcode` = the primary barcode (else the first). `unit_type`: `pcs` | `kg` | `open`.
- `stock_on_hand` = base units as the shop's till last reported them; `null` when the till has not reported stock
  for this product yet.

### `GET /api/pda/resolve-barcode?barcode=`  (multi-unit)
```json
{ "success": true, "matches": [
  { "product_id": "01K5T0Q8C4000000000000P002", "product_name": "Coca-Cola 500ml",
    "product_unit_id": "01K7Z5…", "selected_unit_id": "01K7Z4…", "selected_unit_code": "CASE", "selected_unit_name": "Case",
    "conversion_to_base": "24.0000", "retail_price": "30.00", "purchase_cost": "18.7200",
    "is_base_unit": false, "allow_decimal": false, "decimal_places": 0, "matched_barcode": "5449000054227", "is_primary": false } ] }
```
The new catalogue has real multi-unit data, mapped like the legacy shape:
- a barcode of an extra unit (CASE, BOX…) → that unit (`product_unit_id` set, its conversion and prices);
- a pack barcode of the base unit (`pack_qty` > 1, no unit) → `product_unit_id: null`, `selected_unit_name: "Pack of 6"`,
  `conversion_to_base: "6.0000"`, prices = 6 × the base unit's;
- any other barcode → the base unit: `product_unit_id: null`, conversion `"1.0000"`, `is_base_unit: true`.

`matches` is an array (a barcode may be on more than one product); `[]` when nothing matches. Prices are this shop's
(its own unit price if set, else the business price).

### `GET /api/pda/products/{id}/units`
The base unit first (`product_unit_id: null`, conversion 1), then the product's extra units, same fields as
above (no `matched_barcode`). `{ "success": true, "data": [ … ] }`.

### `GET /api/pda/suppliers?search=&per_page=`
Active suppliers of the business: `{ id, supplier_name, supplier_code, contact_name, phone_number, email, lead_days }`.

### `PUT /api/pda/products/{id}/price`
Only for a user with **can change selling prices** (else `403 PRICE_CHANGE_NOT_ALLOWED`).
```json
{ "retail": "2.49" }
```
`200`:
```json
{ "success": true, "message": "Price updated — syncing to the tills.",
  "data": { "id": "01K5T0Q8C4000000000000P002", "product_name": "Coca-Cola 500ml", "barcode": "5449000000996",
            "previous_retail": "1.45", "retail": "2.49", "shop_retail": "2.49", "has_shop_price": false, "changed": true, "is_synced": false } }
```
- Changes the **business price** of the base unit (`Product.sellPrice`), exactly as the portal's product form does:
  every shop's till picks it up at its next sync pull. Unit prices (CASE, BOX…) and the cost are not changed.
- **Shop prices:** a shop with its own live price keeps selling at it. The reply's `shop_retail` / `has_shop_price`
  show what this shop actually charges (and the message says so). Use §2.1 to change this shop's own price.
- Price format as the product form: up to 2 decimal places, at most **99,999.99** (UK) / **9,999,999.99** (Pakistan);
  no exponents. Else `422 VALIDATION_FAILED` (`errors.retail`).
- `404` for another business's product, `422 PRODUCT_ARCHIVED` for an archived one.

### 2.1 `PUT /api/pda/products/{id}/shop-price` — this shop's own price (phase 2)
Only for **can change selling prices** (else `403 PRICE_CHANGE_NOT_ALLOWED`).
```json
{ "retail": "1.35" }      // or { "retail": null } to go back to the business price
```
`200`:
```json
{ "success": true, "message": "Shop price saved — this shop’s till gets it at its next sync.", "type": "shop_price",
  "data": { "id": "01K5T0Q8C4000000000000P002", "product_name": "Coca-Cola 500ml", "previous_shop_retail": "1.45",
            "shop_retail": "1.35", "business_retail": "1.45", "has_shop_price": true, "changed": true, "is_synced": false } }
```
- The same path as the portal's **Prices** screen for one shop: a new shop price row (`BranchPrice`) that only this
  shop's till pulls at its next sync; other shops and the business price are untouched. `null` ends this shop's own
  price now (also one its till set), so it sells at the business price again.
- `previous_shop_retail` / `shop_retail` are what this shop charges before / after (its own price, else the business
  price); `has_shop_price` says whether it now has its own. `changed: false` when nothing needed writing (the same
  price again, or `null` with no own price): retries are safe.
- Same price rules as `…/price` (`errors.retail`); `retail` must be sent (a number, a string or `null`).
- `404` for another business's product, `422 PRODUCT_ARCHIVED` for an archived one.

### 2.2 `PUT /api/pda/products/{id}/units/{product_unit_id}/price` — case / pack prices (phase 2)
Only for **can change selling prices**. `product_unit_id` is an extra unit from `…/units` or `resolve-barcode` (the
base unit has none: use `…/price` or `…/shop-price`).
```json
{ "retail_price": "30.00", "scope": "business" }
```
`200`:
```json
{ "success": true, "message": "Unit price updated — syncing to the tills.", "type": "unit_price",
  "data": { "id": "01K5T0Q8C4000000000000P002", "product_name": "Coca-Cola 500ml", "product_unit_id": "01K7Z5…",
            "unit_code": "CASE", "unit_name": "Case", "conversion_to_base": "24.0000", "scope": "business",
            "previous_retail_price": "30.00", "retail_price": "28.50", "business_retail_price": "28.50",
            "has_shop_price": false, "changed": true, "is_synced": false } }
```
- `scope: business` (default): the unit's own price for every shop (`ProductUnit.sellPriceIncVat`), through the
  product form's save: every till pulls it. A shop with its own price for that unit keeps it.
- `scope: shop`: **supported** — this shop's own price for that unit (a `BranchPrice` for the unit, as the portal's
  Prices screen sets it), pulled by this shop only. `retail_price: null` with `scope: shop` removes it.
  (`SHOP_UNIT_PRICE_NOT_SUPPORTED` is therefore never answered.)
- `previous_retail_price` / `retail_price` are what this shop charges for the unit before / after;
  `business_retail_price` is the unit's price for every shop.
- Price rules as above (`errors.retail_price`); `scope` other than business/shop → 422 (`errors.scope`). `404` for
  another business's product or a unit of another product.

### 2.3 `PUT /api/pda/products/{id}/cost` — cost price (phase 2)
Only for **can change cost prices** (a separate permission; else `403 COST_CHANGE_NOT_ALLOWED`).
```json
{ "cost": "0.9800" }
```
`200`:
```json
{ "success": true, "message": "Cost updated — syncing to the tills.", "type": "product_cost",
  "data": { "id": "01K5T0Q8C4000000000000P002", "product_name": "Coca-Cola 500ml", "previous_cost": "0.9800",
            "cost": "0.9125", "changed": true, "is_synced": false } }
```
- The product's cost per base unit, ex VAT (`Product.costPrice`), through the product form's save: every till pulls
  it. Unit costs are not changed.
- Up to 4 decimal places and 8 whole digits, no exponents (`errors.cost`). `404` / `422 PRODUCT_ARCHIVED` as above.

### 2.4 Add, edit, archive and restore a product (owner 2026-12-16)
Every write needs **"can add and edit products"** (`user.can_manage_products`, set per handheld user on the portal;
else `403 PRODUCT_CHANGE_NOT_ALLOWED`). The pick lists and `GET /products/{id}` are open to every handheld user. The
products are the business's (shared by all its shops): every till gets a change at its next sync, and the portal's
audit log names the handheld user. Another business's id is `404`. If the business has chosen on the portal that new
products added on a till stay in that shop, a product added here is sold only in this handheld's shop (2026-12-18);
otherwise in every shop. Adding a barcode another shop's product already has fails with that product's name: ask the
owner to tick this shop for it on the portal instead.

#### `GET /api/pda/catalogue-options` — the form's pick lists
```json
{ "success": true, "data": {
  "departments": [ { "id": "01K5T0Q8C4000000000000D001", "name": "Bakery", "default_vat_rate_id": null } ],
  "categories": [ { "id": "01K5T0Q8C4000000000000E001", "name": "Bread", "department_id": "01K5T0Q8C4000000000000D001",
                    "parent_id": null, "default_vat_rate_id": null, "age_rule_default": "none" } ],
  "vat_rates": [ { "id": "01K5T0Q8C4000000000000V001", "name": "Standard", "percentage": "20.00", "is_default": true } ],
  "age_rules": [ { "value": "none", "label": "No age check" }, { "value": "over18", "label": "18 or over" } ] } }
```
Active departments and categories only. A category with `parent_id` is a sub-category of that category. Small enough
to keep for the day.

#### `GET /api/pda/products/{id}` — one product, for the edit form
The list row (above) plus `brand`, `department_id` / `department_name`, `category_id` / `category_name`,
`sub_category_id` / `sub_category_name`, `is_weighed`, `age_rule`, `track_stock`, `archived_at` and every barcode:
```json
"barcodes": [ { "barcode": "5449000000996", "pack_qty": 1, "is_primary": true, "unit_code": null },
              { "barcode": "5449000000910", "pack_qty": 24, "is_primary": false, "unit_code": "CS" } ]
```
`unit_code` set = a case / pack barcode of one of the product's units. Archived products are shown too.

#### `POST /api/pda/products` — add
```json
{ "product_name": "Walkers Ready Salted 32.5g", "department_id": "01K5T0…D001", "category_id": "01K5T0…E001",
  "retail": "0.95", "cost": "0.41", "barcodes": ["5000328000012"], "product_code": "WRS-325" }
```
Required: `product_name`, `department_id`, `category_id`, `retail`. Optional, with the portal's defaults:

| Member | Default |
|---|---|
| `sub_category_id` | none |
| `vat_rate_id` | the category's, else the department's, else the business's default rate |
| `unit_type` (`pcs` / `kg` / `open`) | `pcs` |
| `unit_code` | `KG` for `kg`, else `PCS` |
| `is_weighed` | `true` for `kg` |
| `age_rule` | the category's `age_rule_default`, else `none` |
| `track_stock` | `true` |
| `cost` | `0` |
| `barcodes` | none; the first one is the main barcode |
| `product_code`, `brand` | none |

`201` `{ "success": true, "message": "… added — the tills get it at their next sync.", "type": "product_created",
"data": { …as GET /products/{id}…, "changed": true, "is_synced": false } }`.

Checked as on the portal's product form (`422 VALIDATION_FAILED`, `errors` keyed by these names): the department and
category exist in this business and the category is the department's; the sub-category is the category's; the VAT
rate exists; a barcode is on no other product (`errors["barcodes.0"]`: "Barcode … is already on …"); a product code
is used once; `retail` as in §2.1; `cost` as in §2.3; barcodes are letters, digits and dashes, at most 50 characters,
at most 20.

**Retrying an add:** a repeated add with the same barcode is refused (`422`, the barcode is on the product just
made), so after a timeout look the barcode up (`GET /products?barcode=`) before adding again. An add with no
barcode cannot tell a retry from a second product.

#### `PUT /api/pda/products/{id}` — edit the details
Send only what changes: `product_name`, `product_code`, `brand`, `department_id`, `category_id`, `sub_category_id`,
`vat_rate_id`, `unit_type`, `unit_code`, `is_weighed`, `age_rule`, `track_stock`, and the barcodes:
```json
{ "product_name": "Coke 500ml", "add_barcodes": ["5449000000033"], "remove_barcodes": ["5449000000996"] }
```
- Prices are **not** sent here (`422` on `retail` / `cost`): use §2 price, §2.1 shop price, §2.3 cost — each keeps
  its own permission.
- Barcodes change one by one: `add_barcodes` adds (one already on the product is ignored), `remove_barcodes` removes
  (`422` `errors["remove_barcodes.0"]` when it is not on the product). The others stay as they are, case and pack
  barcodes included. When the main barcode is removed, the first single-item barcode becomes the main one.
- Changing `unit_type` alone also sets `unit_code` (`KG` for `kg`) and `is_weighed`, unless they are sent.
- An archived product is `422 PRODUCT_ARCHIVED` (restore it first).
- `200` `type: "product_updated"`, `data` as `GET /products/{id}` with `changed` (false when nothing changed).

#### `POST /api/pda/products/{id}/archive` and `/restore` — "delete" and bring back
Archive is the handheld's delete: the product is never removed, because past sales, stock and orders still point at
it. Tills stop offering it at their next sync, it leaves the product list (it shows with `?archived=1`) and restore
brings it back. `200` `type: "product_archived"` / `"product_restored"`, `data` as `GET /products/{id}`;
`changed: false` when it was already archived (or already active).

---

## 3. Purchase orders

Purchase orders made from the handheld are **head-office orders** for the user's shop, the same as orders drafted
on the portal: numbered `HO-<shop code>-000001`, sent to that shop's till at its next sync, and editable here only
while the portal still owns them.

Order fields:
```json
{ "id": "01K7Z6…", "reference": "HO-LDS-000001", "order_no": "HO-000001", "origin": "headOffice", "status": "draft",
  "portal_state": "pending", "editable": true, "locked_reason": null,
  "supplier_id": "01K5T0Q8C4000000000000S001", "supplier_name": "Aire Valley Cash & Carry",
  "expected_delivery_date": "2026-10-25", "notes": "Weekly top-up",
  "net_total": "60.96", "vat_total": "7.49", "gross_total": "68.45",
  "total_ordered": "72.0000", "total_received": "0.0000", "total_returned": null, "total_remaining": "72.0000",
  "sent_at": null, "cancelled_at": null, "cancel_reason": null, "created_at": "2026-10-20T09:00:00Z", "updated_at": "2026-10-20T09:00:00Z",
  "items": [
    { "id": "01K7Z7…", "product_id": "01K5T0Q8C4000000000000P001", "product_name": "Warburtons Toastie White Bread 800g", "barcode": "5010044000701",
      "quantity_ordered": "24.0000", "cases_ordered": 2, "case_qty": 12, "quantity_received": "0.0000", "quantity_returned": null,
      "quantity_remaining": "24.0000", "unit_cost": "0.9800", "vat_percentage": "0.0000", "line_net": "23.52" } ] }
```
- `origin`: `headOffice` (drafted on the portal or the handheld) or `branch` (the till's own order).
- `status`: `draft` (the shop sees it but cannot receive it yet), `sent` (placed: receivable on the till),
  `partReceived`, `received`, `invoiced`, `paid`, `cancelled`. Never match statuses by substring.
- `portal_state`: `pending` = the portal still owns it (editable here), `confirmed` = the shop's till owns it (read only
  here), `cancelled`. `editable` / `locked_reason` say whether and why not.
- Quantities are **base units**: `quantity_ordered` = `cases_ordered` × `case_qty` (+ loose kg on a weighed line, where
  `cases_ordered` is 0 and `case_qty` 1). `unit_cost` is per base unit, ex VAT.
  `quantity_returned` / `total_returned` are `null` while the stock documents are off; when on they count returns, and
  each line also has `quantity_pending` (handheld deliveries the till has not booked yet, included in `quantity_received`).
- `client_reference`: the app's UUID when the order was created from the handheld with one, else `null`.

### `GET /api/pda/purchase-orders?status=&search=&client_reference=&page=&per_page=`
This shop's orders (head-office and the till's own), newest first, with their items. `status` filters on one status;
`search` on the reference / order number; `client_reference` finds the order created with that UUID in this shop.

### `GET /api/pda/purchase-orders/{id}`
One order. `404` for another shop's or business's order.

### `POST /api/pda/purchase-orders`
```json
{
  "client_reference": "3f2c9a5e-5b1d-4d0e-9a51-3c2f9e8b7a10",
  "supplier_id": "01K5T0Q8C4000000000000S001",
  "expected_delivery_date": "2026-10-25",
  "notes": "Weekly top-up",
  "status": "draft",
  "items": [
    { "product_id": "01K5T0Q8C4000000000000P001", "quantity_ordered": 2, "unit_cost": "11.76", "conversion_factor": 12 },
    { "product_id": "01K5T0Q8C4000000000000P002", "quantity_ordered": 48, "unit_cost": "0.78" }
  ]
}
```
- `quantity_ordered`: whole units of the line's unit (≥ 1). **Weighed (kg) products** may send up to 3 decimals
  (`2.5`, clarification 1) in the product's own unit: leave `conversion_factor` at 1 (else `422`
  `errors.items.N.conversion_factor`). The line is stored as the till stores its own orders: `cases_ordered` 0,
  `case_qty` 1, `quantity_ordered` `"2.5000"` (contract: `orderedUnits` is a decimal, `orderedCases` whole). A decimal
  for a `pcs` / `open` product, more than 3 decimals or 0 → `422 VALIDATION_FAILED` (`errors.items.N.quantity_ordered`).
  `conversion_factor`: base units per unit (a case of 12 → 12; default 1). `unit_cost`: cost of one of those units, ex VAT; the portal stores the cost per base unit
  (`unit_cost` ÷ `conversion_factor`, 4 dp) — or send `base_unit_cost` to give it exactly. No cost → the product's
  cost price.
- `status`: `draft` (default) or `sent` (placed with the supplier). VAT comes from each product's VAT rate; totals are
  worked out by the portal. A product may be on the order once. Up to 500 lines.
- `201 { "success": true, "message": "Created as a draft — the shop’s till gets it at its next sync.", "type": "purchase_order", "data": { …order… } }`
- **Idempotency (`client_reference`, optional, clarification 4):** a UUID the app makes per create. The portal keeps it
  per shop (unique per business + shop). A create that repeats a reference already stored for this shop drafts
  nothing and answers **`200`** with the order made the first time, as it is now (edited, sent or cancelled since), with
  the message "Already saved — …"; the body of the repeat is not applied. Safe under parallel retries (a unique index
  decides; the loser answers the winner's order). A create refused with 4xx keeps no reference, so it can be retried
  with the same UUID. Not a UUID → `422` (`errors.client_reference`). `PUT` ignores it.

### `PUT /api/pda/purchase-orders/{id}`
Same body as create; `items` replaces the lines (lines left out are removed on the till too). Without `status` the
order keeps its status. `409 PO_OWNED_BY_TILL` once the till owns it, `409 PO_CANCELLED` for a cancelled order.

### `POST /api/pda/purchase-orders/{id}/cancel`
`{ "reason": "Supplier out of stock" }` (optional). Cancels it while the portal owns it; the till pulls the
cancellation. Same 409s as edit (cancel a till-owned order on the till).

---

## Stock documents

> **Available when `PDA_STOCK_DRAFTS` is on, after the till supports contract proposal `pda-stock-drafts`**
> (`docs/contracts/proposals/pda-stock-drafts`). Until then every call below answers **`501 NOT_AVAILABLE_YET`**
> (for a signed-in user; `401` without a token), exactly as before, and the app keeps "Do this on the till for now".
> `PDA_STOCK_DRAFTS_COMPANIES` (comma-separated business ids) switches it on for those businesses only; any other
> business keeps `501` (before the licence check). The shop's main till counts as new enough once it reports
> `PDA_STOCK_DRAFTS_MIN_TILL` on its licence check-in **or** on its sync calls (`X-SSPOS-App-Version`). The till
> shows "Head office (handheld)" with the user's name as who entered a document.

In contract v1.4.1 the shop's till is the only writer of stock. So each call below makes a **draft** for the user's
shop that its till pulls at its next sync, applies against its own stock at that moment, and answers: `confirmed`
(with what it booked) or `rejected` (with `reject_reason`). Same lifecycle for every document:

| `status` | `portal_state` | `editable` | Meaning |
|---|---|---|---|
| `pending` | `pending` | true | Saved on the portal; the till has not pulled it yet. Edit and cancel work |
| `withTill` | `pending` | false | Sent to the shop's till; it applies it at its sync. `409 …_OWNED_BY_TILL` to edit or cancel |
| `confirmed` | `confirmed` | false | The till applied it (`confirmed_at`); stock moves (`stock_on_hand` follows when the till reports stock) |
| `rejected` | `rejected` | false | The till refused it; `reject_reason` says why. Make a new one |
| `cancelled` | `cancelled` | false | Cancelled before the till got it (`cancelled_at`, `cancel_reason`). `409 …_CANCELLED` |

- **Permission:** every write needs **"can adjust stock"** (`user.can_adjust_stock`; else `403 STOCK_CHANGE_NOT_ALLOWED`),
  receiving and returns included. Lists and reads do not.
- **Products:** a product of the business (`422 VALIDATION_FAILED` naming the field), not archived (`422 PRODUCT_ARCHIVED`),
  tracking stock (`422 NOT_STOCK_TRACKED`); both name the field in `errors`.
- **Quantities** are base units, up to 4 dp (`"24.0000"`).
- **`client_reference`** (a UUID, optional, every create): unique per shop and document type. A create that repeats one
  makes nothing and answers **`200`** with the document made the first time, as it is now (the body is not applied);
  safe under parallel retries. Not a UUID → `422`. `PUT` ignores it. Lists filter on it: `?client_reference=`.
- **Writes** answer `{ success, message, type, data }`; `201` when made, `200` for a repeat or a change.

### Stock adjustments (`type: stock_adjustment`)

`POST /api/pda/stock-adjustments`
```json
{ "client_reference": "3f2c9a5e-5b1d-4d0e-9a51-3c2f9e8b7a10", "product_id": "01K5T0Q8C4000000000000P002",
  "adjustment_type": "stockDecrease", "quantity": "2.0000", "unit_cost": null, "reason": "Damaged",
  "product_unit_id": null, "entered_quantity": null, "conversion_to_base": null, "entered_at": "2026-10-22T08:58:12Z" }
```
- `adjustment_type`: `stockIncrease`, `stockDecrease`, `openingStock`, `stockCount` (else 422; `locationMove` /
  `branchTransferOut` are not offered).
- `quantity`: the change, > 0. **`stockCount`: the counted quantity on the shelf (≥ 0)** — the till books the difference
  against its own stock when it applies it, so sales between the scan and the sync are not lost.
- `unit_cost`: per base unit ex VAT, for `stockIncrease` / `openingStock` (the product's cost when left out); ignored
  otherwise.
- `reason`: required for `stockDecrease`, ≤ 255. "Damaged", "Expired", "Theft", "Count correction", "Other" (any case)
  are the fixed codes; any other text is kept as it is (code `other`).
- `product_unit_id` / `entered_quantity` / `conversion_to_base`: display only ("2 × Case of 12" = `quantity` 24); the
  unit must be the product's (`422 errors.product_unit_id`).
- `entered_at` (optional, ISO 8601): when it was really keyed on the handheld. The till books "this is the count"
  against its stock at that moment, so send it whenever the app knows it (a count saved offline and sent later).
  Left out (on a `PUT` too): the time the portal receives it. More than 5 minutes ahead or more than 7 days ago →
  `422 errors.entered_at`. Returned as `entered_at`.

`201`:
```json
{ "success": true, "message": "Saved — the shop’s till applies it at its next sync.", "type": "stock_adjustment",
  "data": { "id": "01K80A0J000000000000SA0001", "client_reference": "3f2c9a5e-…", "product_id": "01K5T0Q8C4000000000000P002",
    "product_name": "Coca-Cola 500ml", "adjustment_type": "stockDecrease", "quantity": "2.0000", "unit_cost": null,
    "reason": "Damaged", "reason_code": "damaged", "product_unit_id": null, "entered_quantity": null, "conversion_to_base": null,
    "stock_on_hand_before": "36.0000", "entered_at": "2026-10-22T08:58:12Z", "status": "pending", "portal_state": "pending", "editable": true, "locked_reason": null,
    "reject_reason": null, "confirmed_at": null, "quantity_before": null, "quantity_change": null, "quantity_after": null,
    "cancelled_at": null, "cancel_reason": null, "created_at": "2026-10-22T09:00:00Z", "updated_at": "2026-10-22T09:00:00Z" } }
```
`stock_on_hand_before` is what the till last reported (null when unknown). After the till confirms:
`quantity_before`, `quantity_change`, `quantity_after` are what it booked.

| Call | Behaviour |
|---|---|
| `GET /api/pda/stock-adjustments?page=&per_page=&product_id=&client_reference=` | This shop's adjustments, newest first |
| `PUT /api/pda/stock-adjustments/{id}` | Same body as create; while `pending`. `409 ADJUSTMENT_OWNED_BY_TILL` / `ADJUSTMENT_CANCELLED` |
| `POST /api/pda/stock-adjustments/{id}/cancel` | `{ "reason": "…" }` (optional); same 409s |

### Stock takes (`type: stock_take`)

`POST /api/pda/stock-takes`
```json
{ "client_reference": "7a1f…", "name": "Aisle 3 — soft drinks", "note": "Morning count",
  "lines": [ { "product_id": "01K5T0Q8C4000000000000P002", "counted_quantity": "34.0000" },
             { "product_id": "01K5T0Q8C4000000000000P001", "counted_quantity": "0.0000" } ] }
```
A product once per stock take (`422 errors.lines.N.product_id`), up to 500 lines, counts ≥ 0. Optional
`counted_at` (ISO 8601): when it was really counted. The till works the variance out against its stock at that moment,
so a count saved offline and sent later still compares with the right stock. Send it whenever the app knows it. Left
out (on a `PUT` too): the time the portal receives it. More than 5 minutes ahead or more than 7 days ago →
`422 errors.counted_at`. The document:
`{ id, client_reference, reference ("HS-LDS-000001"), name, note, counted_at, status, portal_state, editable,
locked_reason, reject_reason, confirmed_at, till_status, waiting_at_till, cancelled_at, cancel_reason, created_at,
updated_at, lines: [{ id, product_id, product_name, counted_quantity, expected_quantity, variance }] }`.
`expected_quantity` (the till's stock when the line was counted) and `variance` (counted − expected) are filled once
the till confirms. Normally the till approves a handheld count straight away. A shop with "Manager approves handheld
counts" on (till setting `stock.handheld_take_needs_manager`) holds it first: `waiting_at_till: true` (show "Waiting
at the till"; `status` stays `withTill`, `portal_state` `pending`) until a manager approves it (`confirmed`) or
cancels it (`rejected` with the reason). `till_status` is the till's own status once it has sent the take back
(`review`, `approved`, `cancelled`), else `null`.

`GET /api/pda/stock-takes?client_reference=&page=&per_page=`, `GET …/{id}`, `PUT …/{id}` (replaces the lines while
pending), `POST …/{id}/cancel`; `409 STOCK_TAKE_OWNED_BY_TILL` / `STOCK_TAKE_CANCELLED`.

### Receiving against a purchase order

`POST /api/pda/purchase-orders/{id}/receive`
```json
{ "client_reference": "9b1e…", "reference_no": "GRN-20261022-001", "received_at": "2026-10-22T09:15:00Z",
  "note": "2 of 3 pallets",
  "items": [ { "purchase_order_item_id": "01K7Z7LINE00000000000000L1", "quantity_received": "12.0000" } ] }
```
- **`quantity_received` is a delta**: what arrived in *this* delivery (base units, > 0). Name the line by
  `purchase_order_item_id` (or `product_id`). Leave `items` out to receive everything still outstanding.
- Outstanding = ordered − booked by the till − handheld deliveries it has not booked yet. More →
  `422 OVER_RECEIPT` with `errors: { "items.0.quantity_received": ["Only 12.0000 left to receive on this line."] }`.
- `409 PO_CANCELLED` for a cancelled order, `409 PO_NOT_RECEIVABLE` for an order still in `draft` (place it first).
  Any order of the shop (head-office or the till's own); another shop's → 404.
- `201` (`200` on a repeated `client_reference`): `type: purchase_order`, `data` = the order (each line's
  `quantity_received` includes this delivery, `quantity_pending` = the part the till has not booked yet,
  `quantity_remaining`), and `receipt` = the delivery (as in `receipts`). The order's `status` moves to `partReceived` /
  `received` when the till books it. While a handheld delivery waits for the till, a head-office order can no longer be
  edited or cancelled (`409 PO_OWNED_BY_TILL`).

| Call | Returns |
|---|---|
| `GET /api/pda/purchase-orders/{id}/receipts` | One row per delivery, newest first — handheld ones and the till's own goods-in: `{ id, reference_no, received_at, received_by, note, client_reference, status, portal_state, editable, locked_reason, reject_reason, confirmed_at, items: [{ purchase_order_item_id, product_id, product_name, quantity_received }] }` |
| `GET /api/pda/purchase-orders/{id}/returnable` | Per line: `{ purchase_order_item_id, product_id, product_name, unit_cost, quantity_received, quantity_returned, quantity_returnable }` |

### Purchase returns (`type: purchase_return`)

`POST /api/pda/purchase-returns`
```json
{ "client_reference": "c4d2…", "supplier_id": "01K5T0Q8C4000000000000S001", "purchase_order_id": "01K7Z6ORDER0000000000000O1",
  "reference_no": "RET-1001", "return_reason": "Damaged in transit",
  "items": [ { "product_id": "01K5T0Q8C4000000000000P001", "purchase_order_item_id": "01K7Z7LINE00000000000000L1",
               "quantity": "2.0000", "cost_price": "0.9800", "reason": "Crushed" } ] }
```
- `purchase_order_id` (an order of this shop from that supplier) and `purchase_order_item_id` (a line of it, for that
  product) are optional; without them it is a plain supplier return. Against a line, more than received − returned →
  `422 OVER_RETURN` naming `items.N.quantity`.
- `cost_price`: per base unit ex VAT (else the order line's, else the product's). VAT from the product.
- Line `reason`: "Damaged", "Wrong item", "Expired", "Recalled", "Other" are codes; other text is kept (code `other`).
- The document: `{ id, client_reference, reference, portal_reference ("HR-LDS-000001"), till_reference, supplier_id,
  supplier_name, purchase_order_id, reference_no, return_reason, status, portal_state, editable, locked_reason,
  reject_reason, confirmed_at, net_total, vat_total, gross_total, cancelled_at, cancel_reason, created_at, updated_at,
  items: [{ id, product_id, product_name, purchase_order_item_id, quantity, cost_price, vat_percentage, reason,
  reason_code, line_net }] }`.
- The till numbers the return itself (`PR-{shop}-00012`). `reference` is that number once the till has sent it back
  (also in `till_reference`), else ours; `portal_reference` is always ours (`HR-…`). Show `reference`.

`GET /api/pda/purchase-returns?purchase_order_id=&client_reference=&page=&per_page=` (the returns made from the portal
or the handheld), `PUT …/{id}`, `POST …/{id}/cancel`; `409 RETURN_OWNED_BY_TILL` / `RETURN_CANCELLED`. Orders then
show `quantity_returned` / `total_returned`.

### Not offered

Stock locations, location moves and branch transfers: `GET /api/pda/stock-locations` is 404 (the till's model has
only the product's `bin_location` text).

## Differences from the legacy API

| Area | Legacy | New portal |
|---|---|---|
| Ids | integers | ULID strings (26 characters) everywhere: `user.id`, `shop_id`, `product_id`, `supplier_id`, order and line ids |
| Money / quantities | JSON numbers (`1.25`) | decimal strings (`"1.25"`, `"0.9800"`); requests accept numbers or strings |
| Errors | `{success:false, code, message}` | same keys + `traceId`, `retryAfterSeconds`, `rejectedKey`; validation is 422 `VALIDATION_FAILED` with `errors`; 401 is `INVALID_CREDENTIALS` / `UNAUTHENTICATED` |
| Login | email + password | same; optional `device_name`; `tenant_id` only on `409 TENANT_REQUIRED` (emails are unique per business, not globally); `user` adds `shop_name`, `shop_code`, `can_change_prices`, `can_change_cost`, `can_adjust_stock`; `409 TENANT_REQUIRED` lists `tenants` |
| Products | `cost`, `retail` numbers | strings; `retail` is the shop's price; adds `business_retail`, `has_shop_price`, `stock_on_hand`, `unit_code`, `vat_rate_id`; `unit_type` is `pcs`/`kg`/`open` (not "Pcs"); archived products are not listed |
| Multi-unit | `product_unit_id` always an id | the base unit has `product_unit_id: null` (it has no unit row); pack barcodes come back as "Pack of N" |
| Price change | allowed for every PDA user | only users with "can change selling prices" (else 403 `PRICE_CHANGE_NOT_ALLOWED`); reply adds `shop_retail`, `has_shop_price`, `changed`; shop and unit prices too (§2.1, §2.2); the cost needs "can change cost prices" (§2.3) |
| Purchase orders | drafts that the POS confirms or rejects; `portal_state` pending/confirmed/rejected | head-office orders; `portal_state` pending/confirmed/cancelled (no "rejected": the till takes the order on, then it is read only here); `status` draft/sent/…; lines are whole units with `conversion_factor`; `quantity_returned` null for now; edit/cancel only while the portal owns the order (409 after) |
| Edit/receive/cancel any shop PO | yes | edit/cancel only head-office orders the portal still owns; receiving needs the till contract |
| Returns, adjustments, stock takes, receiving, stock locations | available, applied at once | drafts the shop's till applies at its next sync (`portal_state`), only when the stock documents are on (else 501); stock locations not offered |
| Users | `php artisan pda:create-user` or the admin | the business owner, on the portal (Settings → Handheld (PDA) users) |
