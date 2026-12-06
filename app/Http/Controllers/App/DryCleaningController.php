<?php

namespace App\Http\Controllers\App;

use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Queries\AlterationList;
use App\Domain\DryCleaning\Queries\ClaimList;
use App\Domain\DryCleaning\Queries\ProductionBoard;
use App\Domain\DryCleaning\Queries\TicketDetail;
use App\Domain\DryCleaning\Queries\TicketList;
use App\Domain\DryCleaning\Queries\UncollectedList;
use App\Domain\DryCleaning\Support\DryCleaningAccess;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Enums\Ability;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dry cleaning on the tenant portal (D2, docs/drycleaner.md, PORTAL-ADMIN §3.4–§3.8; `company.can:drycleaning.view`),
 * read only: every row here is the shop's till's (branch-owned), so the portal shows it and never writes it. Only for a
 * business with a dry cleaner shop (the till's `vertical.drycleaner` switch), else 404; a one-shop user only for their
 * shop, and only when it is a dry cleaner.
 */
class DryCleaningController extends Controller
{
    public function __construct(private readonly CurrentCompany $tenancy) {}

    public function tickets(DryCleaningRequest $request): Response
    {
        $filters = $this->filters($request);

        return $this->page('tickets', $filters, TicketList::for($request, $filters));
    }

    public function ticket(DryCleaningRequest $request, string $ticket): Response
    {
        $filters = $this->filters($request, pinned: false);

        return Inertia::render('app/drycleaning/ticket', [...TicketDetail::for($filters, $ticket, $this->tenancy), 'filters' => $filters->toArray()]);
    }

    public function production(DryCleaningRequest $request): Response
    {
        $filters = $this->filters($request);

        return $this->page('production', $filters, ProductionBoard::for($request, $filters));
    }

    public function alterations(DryCleaningRequest $request): Response
    {
        $filters = $this->filters($request);

        return $this->page('alterations', $filters, AlterationList::for($request, $filters));
    }

    public function uncollected(DryCleaningRequest $request): Response
    {
        $filters = $this->filters($request);

        // D5e: disposing of uncollected goods is the owner's alone (DryCleanRequestActions::OWNER_ONLY).
        return $this->page('uncollected', $filters, [...UncollectedList::for($request, $filters), 'canDispose' => $this->tenancy->role() === CompanyRole::Owner]);
    }

    public function claims(DryCleaningRequest $request): Response
    {
        $filters = $this->filters($request);

        return $this->page('claims', $filters, ClaimList::for($request, $filters));
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function page(string $page, DryCleaningFilters $filters, array $props): Response
    {
        return Inertia::render("app/drycleaning/{$page}", [
            ...$props, 'filters' => $filters->toArray(), 'canEditLists' => DryCleaningAccess::canEditLists($this->tenancy),
            // D5c: may send requests from Production and Alterations (a one-shop manager sees only their shop's rows).
            'canRequest' => $this->tenancy->can(Ability::DryCleaningManage),
        ]);
    }

    /**
     * The shops this user may see. `pinned` false: every one of them (a ticket page finds its ticket in any of them).
     */
    private function filters(DryCleaningRequest $request, bool $pinned = true): DryCleaningFilters
    {
        DryCleaningAccess::ensure($this->tenancy);

        return $pinned ? $request->filters() : DryCleaningFilters::everyShop($this->tenancy);
    }
}
