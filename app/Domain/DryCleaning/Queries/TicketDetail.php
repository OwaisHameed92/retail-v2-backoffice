<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Support\DryCleaningRows as Rows;
use App\Domain\DryCleaning\Support\DryCleanRequestRights;
use App\Domain\DryCleaning\Support\TicketSql;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Domain\TillData\Models\CustomerOrderPayment;
use App\Domain\TillData\Models\DryCleanAlteration;
use App\Domain\TillData\Models\DryCleanClaim;
use App\Domain\TillData\Models\DryCleanClaimEvent;
use App\Domain\TillData\Models\DryCleanDisposal;
use App\Domain\TillData\Models\DryCleanFitting;
use App\Domain\TillData\Models\DryCleanMessage;
use App\Domain\TillData\Models\DryCleanNotice;
use App\Domain\TillData\Models\DryCleanPhoto;
use App\Domain\TillData\Models\DryCleanPiece;
use App\Domain\TillData\Models\DryCleanPieceEvent;
use App\Domain\TillData\Models\DryCleanTailor;
use App\Domain\TillData\Models\DryCleanTicket;
use App\Domain\TillData\Models\DryCleanTraceEntry;
use App\Domain\TillData\Models\Sale;
use Carbon\CarbonImmutable;

/**
 * One ticket (D2, PORTAL-ADMIN §3.4 "Ticket detail"), as the till sent it (changes go as requests, D5b): its pieces, stage history, payments and collection
 * sales, messages, alterations and fittings, claims and their history, letters and contact attempts, disposals, and
 * the photos the main till holds (listed only: the pictures never leave it, §6 item 1). 404 for another business's
 * ticket or, for a one-shop user, another shop's.
 */
final class TicketDetail
{
    /**
     * @return array<string, mixed>
     */
    public static function for(DryCleaningFilters $filters, string $id, ?CurrentCompany $tenancy = null): array
    {
        $ticket = TicketSql::withMoney($filters->scope(DryCleanTicket::query())->select('dry_clean_tickets.*'))->whereKey($id)->firstOrFail();
        $pieces = DryCleanPiece::query()->where('ticket_id', $ticket->id)->orderBy('piece_no')->get();
        $pieceNo = $pieces->mapWithKeys(fn (DryCleanPiece $p) => [(string) $p->id => (int) $p->piece_no])->all();
        $claims = DryCleanClaim::query()->where('ticket_id', $ticket->id)->orderByDesc('opened_at')->get();
        $alterations = DryCleanAlteration::query()->where('ticket_id', $ticket->id)->orderBy('created_at')->get();
        $tailors = DryCleanTailor::query()->whereKey($alterations->pluck('tailor_id')->filter()->unique()->values())->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        $payments = CustomerOrderPayment::query()->where('order_id', $ticket->customer_order_id)->orderBy('at')->get();
        $saleIds = $pieces->pluck('collected_sale_id')->merge($payments->pluck('sale_id'))->filter()->unique()->values();

        return [
            'ticket' => [
                ...TicketList::row($ticket, $filters, CarbonImmutable::now('UTC')),
                'piecesReady' => $pieces->filter(fn (DryCleanPiece $p) => $p->getRawOriginal('stage') === 'ready')->count(),
                'piecesCollected' => $pieces->filter(fn (DryCleanPiece $p) => $p->getRawOriginal('stage') === 'collected' || $p->getRawOriginal('collected_at') !== null)->count(),
                'readyOverrideReason' => Rows::text($ticket->ready_override_reason),
                'quickDropCount' => (int) $ticket->quick_drop_count,
                'preferences' => Rows::text($ticket->preferences_text),
                'ticketCharges' => CashLookup::money($ticket->ticket_charges),
                'ticketChargesText' => Rows::text($ticket->ticket_charges_text),
                'depositApplied' => CashLookup::money($ticket->deposit_applied),
                'notes' => Rows::text($ticket->notes),
                'disputedAt' => Rows::at($ticket, 'disputed_at'),
                'disputeNote' => Rows::text($ticket->dispute_note),
                'poNumber' => Rows::text($ticket->po_number),
                'lastReminderAt' => Rows::at($ticket, 'last_reminder_at'),
                'rowVersion' => (int) $ticket->row_version,
            ],
            'pieces' => $pieces->map(fn (DryCleanPiece $p) => [...Rows::piece($p), 'rowVersion' => (int) $p->row_version])->values()->all(),
            // D5b: what the portal asked the till to do with this ticket or its pieces, and who may ask.
            'requests' => TicketRequests::for($ticket, $pieces, $pieceNo),
            'canRequest' => $tenancy !== null && DryCleanRequestRights::may($tenancy, (string) $ticket->branch_id, DryCleanPortalAction::TicketNote),
            'canDispose' => $tenancy !== null && DryCleanRequestRights::may($tenancy, (string) $ticket->branch_id, DryCleanPortalAction::UncollectedDispose),
            'events' => DryCleanPieceEvent::query()->where('ticket_id', $ticket->id)->orderByDesc('at')->orderByDesc('id')->limit(200)->get()
                ->map(fn (DryCleanPieceEvent $e) => [
                    'id' => (string) $e->id, 'at' => Rows::at($e, 'at'), 'pieceNo' => $pieceNo[(string) $e->piece_id] ?? null,
                    'from' => Rows::value($e, 'from_stage'), 'to' => Rows::value($e, 'to_stage'), 'by' => Rows::text($e->user_name), 'note' => Rows::text($e->note),
                ])->values()->all(),
            'payments' => $payments->map(fn (CustomerOrderPayment $p) => [
                'id' => (string) $p->id, 'kind' => Rows::value($p, 'kind'), 'amount' => CashLookup::money($p->amount) ?? '0.00',
                'at' => Rows::at($p, 'at'), 'saleId' => Rows::text($p->sale_id),
            ])->values()->all(),
            'sales' => Sale::query()->whereKey($saleIds)->orderBy('completed_at')->get(['id', 'receipt_number', 'type', 'total', 'completed_at'])
                ->map(fn (Sale $s) => [
                    'id' => (string) $s->id, 'receipt' => Rows::text($s->receipt_number), 'type' => Rows::value($s, 'type'),
                    'total' => CashLookup::money($s->total) ?? '0.00', 'at' => Rows::at($s, 'completed_at'),
                ])->values()->all(),
            'messages' => DryCleanMessage::query()->where('ticket_id', $ticket->id)->orderByDesc('due_at')->get()
                ->map(fn (DryCleanMessage $m) => [
                    'id' => (string) $m->id, 'channel' => Rows::value($m, 'channel'), 'status' => Rows::value($m, 'status'), 'template' => Rows::text($m->template),
                    'to' => Rows::text($m->to_phone) ?? Rows::text($m->to_email), 'subject' => Rows::text($m->subject), 'body' => Rows::text($m->body),
                    'dueAt' => Rows::at($m, 'due_at'), 'sentAt' => Rows::at($m, 'sent_at'), 'error' => Rows::text($m->error), 'attempts' => (int) $m->attempts,
                ])->values()->all(),
            'alterations' => $alterations->map(fn (DryCleanAlteration $a) => [
                ...Rows::alteration($a, $tailors),
                'pieceNo' => $pieceNo[(string) $a->piece_id] ?? null,
                'fittings' => DryCleanFitting::query()->where('alteration_id', $a->id)->orderBy('at')->get()
                    ->map(fn (DryCleanFitting $f) => ['id' => (string) $f->id, 'at' => Rows::at($f, 'at'), 'outcome' => Rows::value($f, 'outcome'), 'note' => Rows::text($f->note)])->values()->all(),
            ])->values()->all(),
            'claims' => $claims->map(fn (DryCleanClaim $c) => [
                ...Rows::claim($c),
                'pieceNo' => $pieceNo[(string) $c->piece_id] ?? null,
                'events' => DryCleanClaimEvent::query()->where('claim_id', $c->id)->orderBy('at')->get()
                    ->map(fn (DryCleanClaimEvent $e) => ['id' => (string) $e->id, 'at' => Rows::at($e, 'at'), 'kind' => Rows::value($e, 'kind'), 'note' => Rows::text($e->note), 'amount' => CashLookup::money($e->amount), 'by' => Rows::text($e->user_name)])->values()->all(),
            ])->values()->all(),
            'notices' => DryCleanNotice::query()->where('ticket_id', $ticket->id)->orderBy('created_at')->get()->map(fn (DryCleanNotice $n) => Rows::notice($n))->values()->all(),
            'contacts' => DryCleanTraceEntry::query()->where('ticket_id', $ticket->id)->orderByDesc('at')->get()
                ->map(fn (DryCleanTraceEntry $e) => ['id' => (string) $e->id, 'at' => Rows::at($e, 'at'), 'kind' => Rows::value($e, 'kind'), 'note' => Rows::text($e->note), 'by' => Rows::text($e->user_name)])->values()->all(),
            'disposals' => DryCleanDisposal::query()->where('ticket_id', $ticket->id)->orderBy('at')->get()->map(fn (DryCleanDisposal $d) => Rows::disposal($d))->values()->all(),
            'photos' => DryCleanPhoto::query()->where('ticket_id', $ticket->id)->orderBy('taken_at')->get()
                ->map(fn (DryCleanPhoto $p) => ['id' => (string) $p->id, 'kind' => Rows::value($p, 'kind'), 'pieceNo' => $pieceNo[(string) $p->piece_id] ?? null, 'takenAt' => Rows::at($p, 'taken_at')])->values()->all(),
        ];
    }
}
