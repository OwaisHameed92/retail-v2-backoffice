# Requests (c) — account invoices

Built on the till (2026-12-02). Rules and common codes: `../REQUESTS.md`. Samples: `../samples/requests/c-invoices.json`.
`targetId` is the `DryCleanAccount` id for `invoiceMake` (the new draft's id comes back in `resultId`), and the
`DryCleanAccountInvoice` id for the others. A named till user needs `drycleaner.accounts`.

| `action` | `payloadJson` | Right | The till does (same as the Accounts tab) | Its own refusals |
|---|---|---|---|---|
| `invoiceMake` | `{"periodFrom":"2026-11-01","periodTo":"2026-11-30"}` (shop dates, a year at most) | `drycleaner.accounts` | Makes (or makes again) the account's one **draft** for the period: its tickets on account collected in it and on no other invoice, one line per ticket. Nothing numbered or posted | `drycleaner.invoice_nothing`, `drycleaner.invoice_period`, `drycleaner.account_not_found` |
| `invoiceIssue` | `{"note":"Sort code 00-00-00, account 12345678"}` (≤ 500; omit or null keeps the draft's payment details) | `drycleaner.accounts` | Numbers it (`INV-{branch code}-0001`, never reused), dates it, sets the due date by the account's terms | `drycleaner.invoice_not_draft`, `drycleaner.invoice_empty`, `drycleaner.invoice_note` |
| `invoiceEmail` | `{"address":""}` (empty = the account's invoice e-mail) | `drycleaner.accounts` | E-mails the issued invoice as its PDF through the shop's own e-mail and notes when it went | `drycleaner.invoice_not_issued`, `drycleaner.invoice_address`, the shop's e-mail errors |
| `invoiceVoid` | `{"reason":"Wrong room numbers"}` (3–200) | `drycleaner.accounts` | Voids a draft or an issued, unpaid invoice: kept with its number, marked VOID with the reason, its tickets free for a new invoice. Moves no money | `drycleaner.invoice_void_reason`, `drycleaner.invoice_cannot_void` |
| `invoicePaid` | `{}` | `drycleaner.accounts` | **Takes no money.** Reads the till's own ledger: when the account's payments cover the invoice it is marked **Paid** | `drycleaner.request.invoices.pay_at_till`, `drycleaner.request.invoices.not_issued` |

**Paying an invoice.** The money for an account invoice is taken on the till, through the shared account payment (cash
or card, into that till's shift and its Z): Dry cleaning → Accounts → Invoices → the invoice → **Take payment**. The till
then marks the invoice Paid by itself. `invoicePaid` is for the portal to ask for that check (for example after a
payment taken on another till); while the account still owes on it the answer is
`drycleaner.request.invoices.pay_at_till`. The portal never books a payment, and a bank transfer has no till tender yet:
take it on the till as the shop does today.

Group (c)'s own codes (`Application/DryCleaning/Portal/Invoices/DryCleanPortalInvoiceCodes`):

| Code | When |
|---|---|
| `drycleaner.request.invoices.pay_at_till` | `invoicePaid` while the account still owes on the invoice |
| `drycleaner.request.invoices.not_issued` | `invoicePaid` on a draft or a void invoice |

Any of them may also answer `drycleaner.invoice_not_found` (the invoice left this shop) and the channel's codes.
