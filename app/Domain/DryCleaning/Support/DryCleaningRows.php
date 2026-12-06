<?php

namespace App\Domain\DryCleaning\Support;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\TillData\Models\DryCleanAlteration;
use App\Domain\TillData\Models\DryCleanClaim;
use App\Domain\TillData\Models\DryCleanDisposal;
use App\Domain\TillData\Models\DryCleanNotice;
use App\Domain\TillData\Models\DryCleanPiece;
use Illuminate\Database\Eloquent\Model;

/**
 * Dry cleaning rows as the screens show them (D2): the till's values, blanks as null, money as strings, times as UTC
 * ISO instants (shown in UK time). Shared by the ticket page and the lists.
 */
final class DryCleaningRows
{
    public static function text(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : null;
    }

    /** A list value exactly as the till sent it (the enum cast turns a value we do not know yet into null). */
    public static function value(Model $row, string $column): ?string
    {
        return self::text($row->getRawOriginal($column));
    }

    public static function at(Model $row, string $column): ?string
    {
        return CashLookup::iso($row->getRawOriginal($column));
    }

    /**
     * @return array<string, mixed>
     */
    public static function piece(DryCleanPiece $p): array
    {
        return [
            'id' => (string) $p->id,
            'pieceNo' => (int) $p->piece_no,
            'itemNo' => (int) $p->item_no,
            'pieceInItem' => (int) $p->piece_in_item,
            'piecesInItem' => (int) $p->pieces_in_item,
            'description' => (string) $p->description,
            'service' => self::value($p, 'service'),
            'measure' => $p->measure !== null && (float) $p->measure > 0 ? (string) $p->measure : null,
            'colour' => self::text($p->colour),
            'pattern' => self::text($p->pattern),
            'brand' => self::text($p->brand),
            'chips' => array_values(array_filter(array_map('trim', explode('|', (string) $p->chips)), fn (string $c) => $c !== '')),
            'stainWhere' => self::text($p->stain_where),
            'note' => self::text($p->note),
            'upcharges' => self::text($p->upcharges_text),
            'price' => CashLookup::money($p->price) ?? '0.00',
            'declaredValue' => $p->declared_value !== null && (float) $p->declared_value > 0 ? CashLookup::money($p->declared_value) : null,
            'riskNote' => self::text($p->risk_note),
            'isExpress' => (bool) $p->is_express,
            'stage' => self::value($p, 'stage'),
            'stageAt' => self::at($p, 'stage_at'),
            'stageBy' => self::text($p->stage_by_name),
            'rackSlot' => self::text($p->rack_slot),
            'tagBarcode' => self::text($p->tag_barcode),
            'collectedAt' => self::at($p, 'collected_at'),
            'collectedSaleId' => self::text($p->collected_sale_id),
            'disposedAt' => self::at($p, 'disposed_at'),
        ];
    }

    /**
     * @param  array<string, string>  $tailors  id => name
     * @return array<string, mixed>
     */
    public static function alteration(DryCleanAlteration $a, array $tailors): array
    {
        return [
            'id' => (string) $a->id,
            'ticketId' => (string) $a->ticket_id,
            'pieceId' => self::text($a->piece_id),
            'kind' => self::value($a, 'kind'),
            'detail' => self::text($a->detail),
            'measurement' => $a->measurement !== null && (float) $a->measurement !== 0.0 ? rtrim(rtrim((string) $a->measurement, '0'), '.') : null,
            'unit' => self::value($a, 'unit'),
            'pinned' => (bool) $a->pinned,
            'tailor' => $tailors[(string) $a->tailor_id] ?? null,
            'fittingAt' => self::at($a, 'fitting_at'),
            'status' => self::value($a, 'status'),
            'price' => CashLookup::money($a->price),
            'notes' => self::text($a->notes),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function claim(DryCleanClaim $c): array
    {
        return [
            'id' => (string) $c->id,
            'ticketId' => (string) $c->ticket_id,
            'pieceId' => self::text($c->piece_id),
            'kind' => self::value($c, 'kind'),
            'openedAt' => self::at($c, 'opened_at'),
            'description' => self::text($c->description),
            'customerWants' => self::text($c->customer_wants),
            'declaredValue' => CashLookup::money($c->declared_value),
            'itemAgeMonths' => $c->item_age_months !== null ? (int) $c->item_age_months : null,
            'remedy' => self::value($c, 'remedy'),
            'amount' => CashLookup::money($c->amount),
            'status' => self::value($c, 'status'),
            'deadlineAt' => self::at($c, 'deadline_at'),
            'closedAt' => self::at($c, 'closed_at'),
            'recleanTicketId' => self::text($c->reclean_ticket_id),
            'refundSaleId' => self::text($c->refund_sale_id),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function disposal(DryCleanDisposal $d): array
    {
        return [
            'id' => (string) $d->id,
            'ticketId' => (string) $d->ticket_id,
            'kind' => self::value($d, 'kind'),
            'at' => self::at($d, 'at'),
            'pieces' => count(array_filter(explode(',', (string) $d->piece_ids), fn (string $id) => trim($id) !== '')),
            'proceeds' => CashLookup::money($d->proceeds) ?? '0.00',
            'costs' => CashLookup::money($d->costs) ?? '0.00',
            'owedByCustomer' => CashLookup::money($d->amount_owed_by_customer) ?? '0.00',
            'owedToCustomer' => CashLookup::money($d->owed_to_customer) ?? '0.00',
            'paidOutAt' => self::at($d, 'paid_out_at'),
            'note' => self::text($d->note),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function notice(DryCleanNotice $n): array
    {
        return [
            'id' => (string) $n->id,
            'kind' => self::value($n, 'kind'),
            'method' => self::value($n, 'method'),
            'sentAt' => self::at($n, 'sent_at'),
            'trackingNo' => self::text($n->tracking_no),
            'saleDate' => substr((string) $n->getRawOriginal('sale_date'), 0, 10) ?: null,
            'amountOwed' => CashLookup::money($n->amount_owed),
            'address' => self::text($n->address_snapshot),
            'body' => self::text($n->body_snapshot),
            // D5e: when the letter was made (a posted date cannot be before it); `sentAt` null = not given yet.
            'createdAt' => self::at($n, 'created_at'),
        ];
    }
}
