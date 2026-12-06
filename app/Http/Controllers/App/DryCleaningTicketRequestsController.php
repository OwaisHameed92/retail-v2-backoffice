<?php

namespace App\Http\Controllers\App;

use App\Domain\DryCleaning\Actions\SendDryCleanRequest;
use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Requests\TicketRequestPayload;
use App\Domain\DryCleaning\Support\DryCleaningAccess;
use App\Domain\DryCleaning\Support\DryCleanRequestRights;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Domain\TillData\Models\DryCleanPiece;
use App\Domain\TillData\Models\DryCleanTicket;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A ticket's requests to its shop's till (D5b, group (a), drycleaner/requests/a-tickets.md): collection date, ticket and
 * piece notes, mark ready, a piece's stage, rail slot, resend the ready message, dispute. `drycleaning.manage` (route)
 * and DryCleanRequestRights (a one-shop manager: their shop). The till does it and answers on the Requests list.
 */
class DryCleaningTicketRequestsController extends Controller
{
    public function __construct(private readonly CurrentCompany $tenancy) {}

    public function store(Request $request, string $ticket, SendDryCleanRequest $send): RedirectResponse
    {
        DryCleaningAccess::ensure($this->tenancy);
        $filters = DryCleaningFilters::everyShop($this->tenancy);
        $row = $filters->scope(DryCleanTicket::query())->find($ticket);
        abort_if($row === null, 404);

        $action = DryCleanPortalAction::tryFrom((string) $request->input('action'));
        if ($action === null || ! in_array($action, TicketRequestPayload::ACTIONS, true)) {
            throw ValidationException::withMessages(['action' => 'That is not a ticket request.']);
        }

        abort_unless(DryCleanRequestRights::may($this->tenancy, (string) $row->branch_id, $action), 403);

        $pieces = DryCleanPiece::query()->where('ticket_id', $row->id)->orderBy('piece_no')->get();
        $built = TicketRequestPayload::build($action, $request->all(), $row, $pieces, CarbonImmutable::now('UTC'));

        $sent = $send->handle(
            $this->tenancy->require(), (string) $row->branch_id, $action, $built['target'], $built['payload'], $built['basedOn'],
            (string) $request->user()?->name,
        );

        return back()->with('success', "{$sent->reference} sent to {$filters->shopName($row->branch_id)}. The shop's till does it at its next sync and answers below.");
    }
}
