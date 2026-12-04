# Requests (a) — a ticket

Built on the till (2026-12-02). Rules and common codes: `../REQUESTS.md`. Samples: `../samples/requests/a-tickets.json`.
`targetId` is the `DryCleanTicket` id (for `pieceNote`: the `DryCleanPiece` id). A named till user needs the right shown.

| `action` | `payloadJson` | Right | The till does (same as the counter) | Its own refusals |
|---|---|---|---|---|
| `ticketCollectionDate` | `{"readyAt":"2026-12-05T16:00:00Z","reason":"…","notify":true}` | `drycleaner.production` | Moves the collection (ready) time **later**; tells the customer when `notify` (the "delayed" message); reason in the AuditLog | `drycleaner.msg.not_later`, `drycleaner.msg.in_the_past`, `drycleaner.msg.not_in_progress` |
| `ticketNote` | `{"note":"…"}` (≤ 1000; empty clears) | `drycleaner.counter` | The ticket's note | `drycleaner.note_too_long` |
| `pieceNote` | `{"note":"…"}` (≤ 500) | `drycleaner.counter` | One piece's note | `drycleaner.piece_not_found`, `drycleaner.note_too_long` |
| `ticketReady` | `{"rackSlot":"B12","overrideReason":"","notify":true}` | `drycleaner.production` | Puts it on the rail; every piece still in goes to Ready; the ready message by the shop's own rules | `drycleaner.not_in_progress`, `drycleaner.pieces_not_in` (send `overrideReason`), `drycleaner.itemise_first` |
| `pieceStage` | `{"stage":"cleaning","pieceIds":["…"]}` (empty list = every piece still in) | `drycleaner.production` | Moves pieces to a stage (`received` … `qualityCheck`, `ready`); history note "From the portal by …" | `drycleaner.move_collected` |
| `ticketRackSlot` | `{"rackSlot":"D4"}` (≤ 20) | `drycleaner.production` | Moves a ticket on the rail to another slot | `drycleaner.not_on_rail`, `drycleaner.rack_slot_too_long` |
| `ticketResendReady` | `{}` | `drycleaner.counter` | Queues the ready message again | `drycleaner.msg.not_ready`, `drycleaner.msg.no_contact` |
| `ticketDispute` | `{"isDisputed":true,"note":"…"}` | `drycleaner.uncollected` | Marks disputed (note needed: no letters, sale or reminders while set) or clears it | `drycleaner.dispute_note` |

Any of them may also answer `drycleaner.ticket_not_found` (the ticket left this shop) and the channel's codes.
