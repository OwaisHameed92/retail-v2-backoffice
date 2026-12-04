<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Support\DryCleaningRows as Rows;
use App\Domain\Shared\Support\TableQuery;
use App\Domain\TillData\Models\DryCleanPiece;
use App\Domain\TillData\Models\DryCleanPlant;
use App\Domain\TillData\Models\DryCleanRackAudit;
use App\Domain\TillData\Models\DryCleanSendOut;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The Production screen (D2, PORTAL-ADMIN §3.5), read only: pieces in store by stage (received → at plant → back from
 * plant → cleaning → quality check → ready), the pieces themselves, plant send-outs (manifests sent and received back),
 * rack audits (rail checks: found / missing) and the shop's plants. All branch-owned: moving a piece, sending out and
 * auditing the rail happen on the till.
 */
final class ProductionBoard
{
    /** Stages of a piece still in the shop's hands, in order (`collected` is gone). */
    public const STAGES = ['received', 'atPlant', 'backFromPlant', 'cleaning', 'qualityCheck', 'ready'];

    /**
     * @return array<string, mixed>
     */
    public static function for(DryCleaningRequest $request, DryCleaningFilters $filters): array
    {
        $inStore = fn () => $filters->scope(DryCleanPiece::query())->whereIn('dry_clean_pieces.stage', self::STAGES)
            ->whereNull('dry_clean_pieces.collected_at')->whereNull('dry_clean_pieces.disposed_at');
        $stage = $request->choice('stage', self::STAGES);
        $counts = $inStore()->toBase()->selectRaw('stage, count(*) as n')->groupBy('stage')->pluck('n', 'stage');

        $pieces = $inStore()->select('dry_clean_pieces.*')
            ->selectSub(self::ticket('ticket_no'), 'ticket_no')
            ->selectSub(self::ticket('customer_name'), 'ticket_customer')
            ->selectSub(self::ticket('ready_at'), 'ticket_ready_at')
            ->when($stage !== null, fn (Builder $q) => $q->where('dry_clean_pieces.stage', $stage))
            ->when(TableQuery::from($request)->search(), fn (Builder $q, string $term) => $q->where(fn (Builder $w) => $w
                ->where('dry_clean_pieces.tag_barcode', 'like', "%{$term}%")
                ->orWhere('dry_clean_pieces.description', 'like', "%{$term}%")
                ->orWhere('dry_clean_pieces.rack_slot', 'like', "%{$term}%")));

        $sendOuts = $filters->scope(DryCleanSendOut::query())->orderByDesc('sent_at')->limit(20)->get();
        $plants = $filters->scope(DryCleanPlant::query())->orderBy('name')->get();
        $plantNames = $plants->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        $lines = DB::table('dry_clean_send_out_lines')->whereIn('send_out_id', $sendOuts->pluck('id'))->whereNull('deleted_at')
            ->selectRaw('send_out_id, count(*) as sent, sum(case when received_at is not null then 1 else 0 end) as received')
            ->groupBy('send_out_id')->get()->keyBy('send_out_id');

        return [
            'stages' => array_map(fn (string $s) => ['stage' => $s, 'count' => (int) ($counts[$s] ?? 0)], self::STAGES),
            'stage' => $stage,
            'pieces' => TableQuery::from($request)->sortable(['stage_at', 'rack_slot'])->defaultSort('stage_at', 'asc')->defaultPerPage(25)
                ->paginate($pieces, fn (DryCleanPiece $p) => [
                    ...Rows::piece($p),
                    'ticketId' => (string) $p->ticket_id,
                    'ticketNo' => $p->getAttribute('ticket_no') !== null ? (int) $p->getAttribute('ticket_no') : null,
                    'customerName' => Rows::text($p->getAttribute('ticket_customer')),
                    'readyAt' => CashLookup::iso($p->getAttribute('ticket_ready_at')),
                    'shop' => $filters->shopName($p->branch_id),
                ]),
            'sendOuts' => $sendOuts->map(fn (DryCleanSendOut $s) => [
                'id' => (string) $s->id, 'number' => (string) $s->number, 'plant' => $plantNames[(string) $s->plant_id] ?? null,
                'shop' => $filters->shopName($s->branch_id), 'sentAt' => Rows::at($s, 'sent_at'), 'receivedAt' => Rows::at($s, 'received_at'),
                'pieces' => (int) ($lines[$s->id]->sent ?? 0), 'piecesBack' => (int) ($lines[$s->id]->received ?? 0), 'note' => Rows::text($s->note),
            ])->values()->all(),
            'rackAudits' => $filters->scope(DryCleanRackAudit::query())->orderByDesc('at')->limit(10)->get()->map(fn (DryCleanRackAudit $a) => [
                'id' => (string) $a->id, 'at' => Rows::at($a, 'at'), 'shop' => $filters->shopName($a->branch_id),
                'scanned' => (int) $a->scanned_count, 'missing' => (int) $a->missing_count,
                'missingValue' => CashLookup::money($a->missing_value) ?? '0.00', 'note' => Rows::text($a->note),
            ])->values()->all(),
            'plants' => $plants->map(fn (DryCleanPlant $p) => [
                'id' => (string) $p->id, 'name' => (string) $p->name, 'address' => Rows::text($p->address), 'phone' => Rows::text($p->phone),
                'isActive' => (bool) $p->is_active, 'shop' => $filters->shopName($p->branch_id),
            ])->values()->all(),
        ];
    }

    private static function ticket(string $column): \Illuminate\Database\Query\Builder
    {
        return DB::table('dry_clean_tickets')->select($column)
            ->whereColumn('dry_clean_tickets.id', 'dry_clean_pieces.ticket_id')
            ->whereColumn('dry_clean_tickets.company_id', 'dry_clean_pieces.company_id')
            ->limit(1);
    }
}
