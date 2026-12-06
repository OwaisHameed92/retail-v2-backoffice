# Requests (d) — a claim

Built on the till (2026-12-02). Rules and common codes: `../REQUESTS.md`. Samples: `../samples/requests/d-claims.json`.
`claimOpen`'s `targetId` is the `DryCleanTicket` id and its answer's `resultId` is the new `DryCleanClaim` id; for the
others `targetId` is the `DryCleanClaim` id. Every action needs `drycleaner.claims` for a named till user. Steps and
remedies are sent **by name**, never by number.

| `action` | `payloadJson` | The till does (same as the Claims page) | Its own refusals |
|---|---|---|---|
| `claimOpen` | `{"pieceId":null,"kind":"damage","description":"…","customerWants":"…","declaredValue":120.00,"itemAgeMonths":18,"deadlineAt":null}` — `kind`: `damage`, `loss`, `notDone`, `wrongItem`, `other`; `pieceId` null = the whole ticket; `deadlineAt` null = 14 days | Opens the claim and keeps the piece's drop-off record with it (chips, notes, declared value, risk) | `drycleaner.claim_piece`, `drycleaner.ticket_not_found`, the validator's `drycleaner.claim_description` (needed, ≤ 2000), `drycleaner.claim_wants` (≤ 500), `drycleaner.claim_value`, `drycleaner.claim_age` (0–600) |
| `claimStep` | `{"step":"note","reason":"…"}` — `step`: `accepted` (the customer took the offer), `declined` (turned it down: open again), `reject` (the shop does not accept the claim), `close`, `reopen`, `note` | Adds the step to the claim's timeline; a reason is needed for all but `accepted` and a `close` after a decision | `drycleaner.claim_reason`, `drycleaner.claim_not_offered`, `drycleaner.claim_closed`, `drycleaner.claim_not_closed` |
| `claimOffer` | `{"remedy":"priceReduction","amount":2.00,"includePriceBack":false,"reason":"","whyNoReclean":""}` — `remedy`: `priceReduction`, `refund` (the whole price), `compensation` | Records the offer in the law's order (Consumer Rights Act 2015 s.54–56). **Nothing is paid**: the till's own refund pays it at the counter | `drycleaner.claim_not_an_offer`, `drycleaner.claim_amount`, `drycleaner.claim_over_price`, `drycleaner.claim_refund_full`, `drycleaner.claim_nothing_charged`, `drycleaner.claim_reclean_first` (work not done: send `whyNoReclean`), `drycleaner.claim_compensation_kind`, `drycleaner.claim_figure_reason`, `drycleaner.claim_closed` |
| `claimClose` | `{"reason":"…"}` | Settled and closed (the same as `claimStep` `close`) | `drycleaner.claim_closed`, `drycleaner.claim_reason` |

**Counter only** (answered `drycleaner.request.counter_only`): a `step` of `pay`, `paid`, `payment`, `refund`, or a
`remedy` of `reclean`. Paying the customer is the till's own refund or paid out; the free re-clean is a new £0.00 ticket
taken in at the counter with its tags, when the garment comes back.

Any of them may also answer `drycleaner.claim_not_found` (the claim left this shop) and the channel's codes.
