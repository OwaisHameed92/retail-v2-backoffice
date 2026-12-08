# PDA app: stock screens go-live (for the PDA app team)

**Date:** 8 December 2026
**Portal:** https://retail-v2-portal.sspos.co.uk
**Full API reference:** `docs/pda-api.md`, section "Stock documents"
**Screens:** Adjust Stock, Stock Take, Upload New Stock (goods in), Returns to supplier

## Summary

The till team has built their side of the stock screens. The first till version that books handheld documents comes
after 0.1.99; they will confirm the number when they release. The portal side is ready on a branch and will go live
next. Each step needs the owner's yes:

1. Deploy the portal.
2. Switch on for **one test business**.
3. Run the joint tests (below).
4. Switch on for everyone.

**Nothing breaks if the app changes nothing.** The endpoints, request bodies and `status` values are unchanged. Every
new field is an addition, and every new request field is optional. Four small app changes make the screens right
(section 2), and we need four answers from you (section 4).

## 1. When the screens open

| What the app gets | When | Show |
|---|---|---|
| `501 NOT_AVAILABLE_YET` | Switched off, or switched on but not for this business yet, or the shop's main till is older than the minimum version | "Coming soon" (as today) |
| `403 FEATURE_NOT_INCLUDED` | Switched on, but the shop's till licence leaves out **Purchasing** | "Not in licence" |
| Normal replies | Switched on for the business, licence includes Purchasing, main till updated | The screens |

- **The test period is one business only.** Every other business keeps getting `501` "Coming soon". That is
  expected, not a bug.
- **A shop opens on its own once its main till is updated.** The portal sees the new version on the till's next
  sync or licence check-in (usually within minutes), and the next call opens the screens. The app needs no restart
  or new login.

## 2. App changes

### 2.1 Stock take: "Waiting at the till" (new fields)

Normally the till approves a handheld count straight away, and it comes back **Confirmed** with the variance per line.

A shop can turn on **"Manager approves handheld counts"** on its till. The till then holds the count until a manager
approves or cancels it. During that time:

```json
{ "status": "withTill", "portal_state": "pending", "till_status": "review", "waiting_at_till": true }
```

- When `waiting_at_till` is `true`, show **"Waiting at the till"** instead of "Sent to the till".
- `status` and `portal_state` do not change: there are no new status values.
- `till_status` is the till's own status once it has sent the count back: `review`, `approved` or `cancelled`.
  Before that it is `null`. It's there for information only; use `waiting_at_till` for the screen.
- After that, the take ends as usual: **Confirmed**, with `expected_quantity` and `variance` per line, or
  **Rejected**, with `reject_reason`.

### 2.2 Purchase return: show the till's number

The till numbers a return itself, for example `PR-LDS-00012`. Once the till sends it back:

```json
{ "reference": "PR-LDS-00012", "portal_reference": "HR-LDS-000001", "till_reference": "PR-LDS-00012" }
```

- **Always show `reference`.** It is our number (`HR-…`) until the till has numbered the return, then the till's
  (`PR-…`). The shop's paperwork and the supplier use the till's number.
- `portal_reference` is always our number. `till_reference` is the till's number, or `null` until it comes back.

### 2.3 Send the real time of counting (new optional request fields)

The till compares a count with its stock **at the moment it was counted**, so sales made after the count stay sold.
Please send the time the user counted or entered it on the handheld, not the upload time. This matters most when a
document is saved offline and uploaded later.

| Call | New field | Example |
|---|---|---|
| `POST` / `PUT /api/pda/stock-takes` | `counted_at` | `"2026-12-08T10:15:00Z"` |
| `POST` / `PUT /api/pda/stock-adjustments` | `entered_at` | `"2026-12-08T10:15:00Z"` |

- ISO 8601. UTC is preferred; an offset is accepted and converted.
- If the field is left out, the portal uses the time it receives the call. This applies on a `PUT` too, so send the
  field again on every `PUT`.
- A time more than **5 minutes ahead** (check the handheld's clock) or more than **7 days old** gets
  `422 VALIDATION_FAILED` with `errors.counted_at` / `errors.entered_at`. Show the message and let the user count
  again.
- Replies show it back: a stock take's `counted_at`, and an adjustment's new `entered_at`.

### 2.4 "Entered by"

The till now shows the user's **name only**, plus its own label "Head office (handheld)". The " (handheld)" suffix we
used to add is gone. A delivery's `received_by` is the name only too. No app change is needed unless the app adds
its own suffix.

## 3. Reminders (unchanged, from the till team)

- **After saving**, show "Sent to the till". The outcome usually comes back in about 30 seconds. If the shop's till is
  off, it waits until the till syncs.
- **Outcomes:**
  - **Confirmed**: an adjustment shows `quantity_before` → `quantity_after`; a stock take shows the variance per line.
  - **Rejected**: show `reject_reason` as text. To retry, the user makes a new document.
- **Stock decrease** needs a reason: Damaged, Expired, Theft, Count correction or Other.
- **Products:**
  - quantities in base units, up to 4 decimals;
  - for sizes and colours, pick the size or colour itself, not the parent product;
  - archived products and products that don't keep stock are refused (`422`).
- **Goods in:** only against the shop's placed orders (`sent` or `partReceived`). Receiving more than is still
  outstanding gets `422 OVER_RECEIPT`.
- **`client_reference`:** send a new UUID on every create. A retry with the same UUID answers `200` with the first
  document and makes nothing.
- **Status lifecycle:**

| `status` | `portal_state` | `editable` | Show |
|---|---|---|---|
| `pending` | `pending` | true | Saved, not sent yet; edit and cancel work |
| `withTill` | `pending` | false | "Sent to the till", or "Waiting at the till" when `waiting_at_till` is true |
| `confirmed` | `confirmed` | false | Confirmed (`confirmed_at`) |
| `rejected` | `rejected` | false | Rejected: `reject_reason` |
| `cancelled` | `cancelled` | false | Cancelled before the till got it |

## 4. What we need from you

1. **Confirm the fields.** Will the app read `waiting_at_till` (2.1) and show `reference` (2.2)?
2. **`counted_at` / `entered_at`.** Can the app send them? From which build?
3. **Test setup.** Which business and shop do you want to test with, and which app build (with its version and code)?
4. **Test day.** A day when the app, till and portal teams can all test together.

## 5. Joint test (one test business)

| # | Do on the PDA | Expect |
|---|---|---|
| 1 | Open the stock screens in the test shop before its main till is updated | "Coming soon" |
| 2 | Update the main till; open again | The screens open |
| 3 | Stock increase, 5, with `entered_at` | "Sent to the till", then **Confirmed**, with before → after |
| 4 | Stock decrease, with reason Damaged | **Confirmed**; the till shows the reason |
| 5 | Decrease more than in stock, in a shop whose till blocks negative stock | **Rejected**, with the till's reason |
| 6 | Stock take of 3 products, with `counted_at` | **Confirmed**, with expected and variance per line |
| 7 | Same, with "Manager approves handheld counts" on at the till | "Waiting at the till", then Confirmed when the manager approves, or Rejected with the reason when cancelled |
| 8 | Goods in against a placed order, part of the order | **Confirmed**; the order shows the part received |
| 9 | Goods in for more than is outstanding | `422 OVER_RECEIPT` |
| 10 | Return to supplier of 2 items | Shows `HR-…` first, then the till's `PR-…` number, then Confirmed |
| 11 | Save the same document twice (same `client_reference`) | One document only |
| 12 | Edit or cancel a document after the till has it | `409 …_OWNED_BY_TILL` |
| 13 | A different business | Still "Coming soon" |

Send screenshots of each step, or say which step failed and what the app showed.
