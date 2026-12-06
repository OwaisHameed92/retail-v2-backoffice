<?php

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\TillData\Models\DryCleanPortalRequest;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\DryCleaning\DryCleaningFixtures as F;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;
use Tests\Support\ContractSchema;

/*
 * Dry cleaner D5d (drycleaner/requests/c-invoices.md and d-claims.md): from the Accounts screen the portal asks a
 * shop's till to make, issue, e-mail, void or check an account invoice; from a ticket it asks to open a claim, and from
 * the Claims screen to record an offer, the customer's answer, a note, a rejection, closing or reopening. Each is a
 * DryCleanPortalRequest with the pack's payload, checked first against the till's rules the portal can see. Nothing
 * here moves money.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(F::NOW);   // 2026-12-02 10:00 UTC
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->sync->push([Rows::switchOn(1)])->assertOk();   // Leeds is a dry cleaner
    $this->sync->push([Rows::switchOn(1, TillFixtures::BRADFORD)], bradford: true)->assertOk();
    $this->owner = F::member($this->company, CompanyRole::Owner);
    [$c, $l] = [$this->company, $this->sync->leeds];

    $this->customer = '01KBDA0000000000000000C001';
    // Hub rows every shop pulls: made as the portal makes them, so the pull stays a whole till row.
    Pull::portalCreate($c, 'Customer', Pull::payload('Customer', $this->customer, ['name' => 'Grand Hotel']));
    $this->account = '01KBDA0000000000000000A001';
    Pull::portalCreate($c, 'DryCleanAccount', Pull::payload('DryCleanAccount', $this->account, ['customerId' => $this->customer, 'kind' => 'hotel', 'invoiceDayOfMonth' => 1,
        'paymentTermsDays' => 30, 'invoiceEmail' => 'accounts@grand.test', 'isActive' => true]), ['row_version' => 4]);
    $invoice = fn (string $status, array $more = []) => F::row('dry_clean_account_invoices', $c, $l, ['customer_id' => $this->customer, 'number' => $status === 'draft' ? '' : 'INV-LDS-'.$status,
        'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'net' => '40.00', 'vat' => '8.00', 'gross' => '48.00', 'status' => $status, ...$more]);
    $this->draft = $invoice('draft', ['row_version' => 2, 'note' => 'Old bank details']);
    F::row('dry_clean_account_invoice_lines', $c, $l, ['invoice_id' => $this->draft, 'description' => 'Ticket 1001', 'pieces' => 3, 'net' => '40.00', 'gross' => '48.00']);
    $this->issued = $invoice('issued', ['row_version' => 3]);
    $this->paid = $invoice('paid');
    $this->void = $invoice('void');
    $this->empty = $invoice('draft');

    $this->ticket = F::ticket($c, $l, 1042, ['row_version' => 4]);
    $this->piece = F::piece($c, $l, $this->ticket, 1, ['price' => '12.00']);
    Pull::portalCreate($c, 'DryCleanCompensationBand', Pull::payload('DryCleanCompensationBand', '01KBDA0000000000000000B001', ['ageFromMonths' => 0, 'ageToMonths' => 24, 'percent' => 60, 'isExample' => false]));
    $claim = fn (array $columns) => F::row('dry_clean_claims', $c, $l, ['ticket_id' => $this->ticket, 'piece_id' => $this->piece, 'kind' => 'damage', 'opened_at' => '2026-12-01 10:00:00',
        'declared_value' => '120.00', 'item_age_months' => 18, 'status' => 'open', ...$columns]);
    $this->claim = $claim(['row_version' => 3]);
    $this->offered = $claim(['status' => 'offered', 'remedy' => 'priceReduction', 'amount' => '2.00']);
    $this->accepted = $claim(['status' => 'accepted']);
    $this->closed = $claim(['status' => 'closed']);
    $this->notDone = $claim(['kind' => 'notDone']);

    // Datasets name the rows made here in capitals.
    $this->ask = function (array $data, $user = null) {
        $names = ['ACCOUNT' => $this->account, 'DRAFT' => $this->draft, 'ISSUED' => $this->issued, 'PAID' => $this->paid, 'VOID' => $this->void, 'EMPTY' => $this->empty,
            'TICKET' => $this->ticket, 'PIECE' => $this->piece, 'CLAIM' => $this->claim, 'OFFERED' => $this->offered, 'ACCEPTED' => $this->accepted, 'CLOSED' => $this->closed,
            'NOT_DONE' => $this->notDone, 'LEEDS' => $this->sync->leeds->id];

        return $this->flushSession()->actingAs($user ?? $this->owner)->from('/app/dry-cleaning/claims')
            ->post('/app/dry-cleaning/requests', json_decode(strtr(json_encode($data), collect($names)->mapWithKeys(fn ($id, $k) => ["\"{$k}\"" => json_encode($id)])->all()), true));
    };
    $this->last = fn () => DryCleanPortalRequest::withoutCompanyScope()->orderByDesc('reference')->first();
    $this->id = fn (string $name) => ['ACCOUNT' => $this->account, 'DRAFT' => $this->draft, 'ISSUED' => $this->issued, 'PAID' => $this->paid, 'TICKET' => $this->ticket,
        'CLAIM' => $this->claim, 'OFFERED' => $this->offered, 'ACCEPTED' => $this->accepted, 'CLOSED' => $this->closed, 'NOT_DONE' => $this->notDone][$name];
});

it('sends each invoice and claim action with the pack\'s payload, in that shop\'s pull only', function (array $form, string $target, array $payload, ?int $basedOn) {
    ($this->ask)($form)->assertRedirect('/app/dry-cleaning/claims')
        ->assertSessionHas('success', 'PR-000001 sent to '.$this->sync->leeds->name.". The shop's till does it at its next sync; its answer shows under Requests.");

    $request = ($this->last)();
    $payload = json_decode(strtr(json_encode($payload), ['"PIECE"' => json_encode($this->piece)]), true);
    expect($request->action->value)->toBe($form['action'])
        ->and((string) $request->target_id)->toBe(($this->id)($target))
        ->and(json_decode($request->payload_json, true))->toBe($payload)
        ->and($request->based_on_row_version)->toBe($basedOn)
        ->and([$request->requested_by, $request->branch_id, $request->status->value])->toBe([$this->owner->name, $this->sync->leeds->id, 'pending']);

    $reply = $this->sync->pull(0)->assertOk();
    expect(ContractSchema::pullErrors($reply->json()))->toBe([])
        ->and(collect(Pull::changes($reply))->where('entity', 'DryCleanPortalRequest')->pluck('entityId')->all())->toBe([$request->id])
        ->and(collect(Pull::changes($this->sync->pull(0, bradford: true)))->where('entity', 'DryCleanPortalRequest')->all())->toBe([]);
})->with([
    'make an invoice' => [['action' => 'invoiceMake', 'accountId' => 'ACCOUNT', 'shop' => 'LEEDS', 'periodFrom' => '2026-11-01', 'periodTo' => '2026-11-30'], 'ACCOUNT', ['periodFrom' => '2026-11-01', 'periodTo' => '2026-11-30'], 4],
    'issue with payment details' => [['action' => 'invoiceIssue', 'invoiceId' => 'DRAFT', 'rowVersion' => 2, 'note' => ' Sort code 00-00-00, account 12345678 '], 'DRAFT', ['note' => 'Sort code 00-00-00, account 12345678'], 2],
    'issue keeping the draft\'s details' => [['action' => 'invoiceIssue', 'invoiceId' => 'DRAFT', 'note' => ''], 'DRAFT', ['note' => null], 2],
    'e-mail to the account\'s address' => [['action' => 'invoiceEmail', 'invoiceId' => 'ISSUED', 'address' => ''], 'ISSUED', ['address' => ''], null],
    'e-mail a paid one elsewhere' => [['action' => 'invoiceEmail', 'invoiceId' => 'PAID', 'address' => 'finance@grand.test'], 'PAID', ['address' => 'finance@grand.test'], null],
    'void an issued invoice' => [['action' => 'invoiceVoid', 'invoiceId' => 'ISSUED', 'rowVersion' => 3, 'reason' => 'Wrong room numbers'], 'ISSUED', ['reason' => 'Wrong room numbers'], 3],
    'check it is paid' => [['action' => 'invoicePaid', 'invoiceId' => 'ISSUED'], 'ISSUED', [], null],
    'open a claim on a piece' => [
        ['action' => 'claimOpen', 'ticketId' => 'TICKET', 'rowVersion' => 4, 'pieceId' => 'PIECE', 'kind' => 'damage', 'description' => 'Seam split on the left sleeve',
            'customerWants' => 'Repair or money back', 'declaredValue' => '120.00', 'itemAgeMonths' => '18', 'deadlineAt' => ''],
        'TICKET', ['pieceId' => 'PIECE', 'kind' => 'damage', 'description' => 'Seam split on the left sleeve', 'customerWants' => 'Repair or money back',
            'declaredValue' => 120.0, 'itemAgeMonths' => 18, 'deadlineAt' => null], 4,
    ],
    'open a whole-ticket claim, deadline UK to UTC' => [
        ['action' => 'claimOpen', 'ticketId' => 'TICKET', 'pieceId' => '', 'kind' => 'loss', 'description' => 'A tie is missing', 'deadlineAt' => '2026-12-10T17:00'],
        'TICKET', ['pieceId' => null, 'kind' => 'loss', 'description' => 'A tie is missing', 'customerWants' => '', 'declaredValue' => null, 'itemAgeMonths' => null,
            'deadlineAt' => '2026-12-10T17:00:00Z'], 4,
    ],
    'a note' => [['action' => 'claimStep', 'claimId' => 'CLAIM', 'rowVersion' => 3, 'step' => 'note', 'reason' => 'Inspected: the seam thread gave way'], 'CLAIM', ['step' => 'note', 'reason' => 'Inspected: the seam thread gave way'], 3],
    'the customer accepted' => [['action' => 'claimStep', 'claimId' => 'OFFERED', 'step' => 'accepted'], 'OFFERED', ['step' => 'accepted', 'reason' => ''], 1],
    'reopen a closed claim' => [['action' => 'claimStep', 'claimId' => 'CLOSED', 'step' => 'reopen', 'reason' => 'The customer came back'], 'CLOSED', ['step' => 'reopen', 'reason' => 'The customer came back'], 1],
    'a price reduction' => [
        ['action' => 'claimOffer', 'claimId' => 'CLAIM', 'remedy' => 'priceReduction', 'amount' => '2', 'reason' => ''],
        'CLAIM', ['remedy' => 'priceReduction', 'amount' => 2.0, 'includePriceBack' => false, 'reason' => '', 'whyNoReclean' => ''], 3,
    ],
    'compensation at the table\'s figure, with the price back' => [
        ['action' => 'claimOffer', 'claimId' => 'CLAIM', 'remedy' => 'compensation', 'amount' => '72.00', 'includePriceBack' => true],
        'CLAIM', ['remedy' => 'compensation', 'amount' => 72.0, 'includePriceBack' => true, 'reason' => '', 'whyNoReclean' => ''], 3,
    ],
    'compensation off the table, with why' => [
        ['action' => 'claimOffer', 'claimId' => 'CLAIM', 'remedy' => 'compensation', 'amount' => '90', 'reason' => 'Designer label'],
        'CLAIM', ['remedy' => 'compensation', 'amount' => 90.0, 'includePriceBack' => false, 'reason' => 'Designer label', 'whyNoReclean' => ''], 3,
    ],
    'work not done, refund with why no re-clean' => [
        ['action' => 'claimOffer', 'claimId' => 'NOT_DONE', 'remedy' => 'refund', 'amount' => '12.00', 'whyNoReclean' => 'The customer needs it tonight'],
        'NOT_DONE', ['remedy' => 'refund', 'amount' => 12.0, 'includePriceBack' => false, 'reason' => '', 'whyNoReclean' => 'The customer needs it tonight'], 1,
    ],
    'close with a reason' => [['action' => 'claimClose', 'claimId' => 'CLAIM', 'reason' => 'Settled with the customer'], 'CLAIM', ['reason' => 'Settled with the customer'], 3],
    'close after the customer accepted' => [['action' => 'claimClose', 'claimId' => 'ACCEPTED'], 'ACCEPTED', ['reason' => ''], 1],
]);

it('refuses what the till would refuse, before sending anything', function (array $form, string $field, string $message, ?Closure $before = null) {
    $before?->call($this);
    ($this->ask)($form)->assertSessionHasErrors([$field => $message]);
    expect(DB::table('dry_clean_portal_requests')->count())->toBe(0);
})->with([
    'no account' => [['action' => 'invoiceMake', 'shop' => 'LEEDS', 'periodFrom' => '2026-11-01', 'periodTo' => '2026-11-30'], 'accountId', 'Pick the account.'],
    'no shop' => [['action' => 'invoiceMake', 'accountId' => 'ACCOUNT', 'shop' => 'nowhere', 'periodFrom' => '2026-11-01', 'periodTo' => '2026-11-30'], 'shop', 'Pick the shop.'],
    'period backwards' => [['action' => 'invoiceMake', 'accountId' => 'ACCOUNT', 'shop' => 'LEEDS', 'periodFrom' => '2026-11-30', 'periodTo' => '2026-11-01'], 'periodTo', 'The last day cannot be before the first.'],
    'period over a year' => [['action' => 'invoiceMake', 'accountId' => 'ACCOUNT', 'shop' => 'LEEDS', 'periodFrom' => '2025-11-01', 'periodTo' => '2026-11-01'], 'periodTo', 'An invoice covers a year at most.'],
    'date unreadable' => [['action' => 'invoiceMake', 'accountId' => 'ACCOUNT', 'shop' => 'LEEDS', 'periodFrom' => '2026-02-30', 'periodTo' => '2026-11-01'], 'periodFrom', 'Pick the first day.'],
    'issue an issued one' => [['action' => 'invoiceIssue', 'invoiceId' => 'ISSUED'], 'action', 'Only a draft invoice can be issued.'],
    'issue an empty draft' => [['action' => 'invoiceIssue', 'invoiceId' => 'EMPTY'], 'action', 'This invoice has no tickets on it.'],
    'issue note too long' => [['action' => 'invoiceIssue', 'invoiceId' => 'DRAFT', 'note' => str_repeat('n', 501)], 'note', 'At most 500 characters.'],
    'e-mail a draft' => [['action' => 'invoiceEmail', 'invoiceId' => 'DRAFT'], 'action', 'Issue the invoice before sending it; a void invoice is never sent.'],
    'e-mail a void one' => [['action' => 'invoiceEmail', 'invoiceId' => 'VOID'], 'action', 'Issue the invoice before sending it; a void invoice is never sent.'],
    'e-mail a bad address' => [['action' => 'invoiceEmail', 'invoiceId' => 'ISSUED', 'address' => 'not an address'], 'address', 'Enter a valid e-mail address.'],
    'e-mail with nowhere to send' => [['action' => 'invoiceEmail', 'invoiceId' => 'ISSUED', 'address' => ''], 'address', 'The account has no invoice e-mail: enter the address to send it to.',
        fn () => DB::table('dry_clean_accounts')->update(['invoice_email' => null])],
    'void a paid one' => [['action' => 'invoiceVoid', 'invoiceId' => 'PAID', 'reason' => 'Mistake'], 'action', 'A paid or already void invoice cannot be voided.'],
    'void without why' => [['action' => 'invoiceVoid', 'invoiceId' => 'ISSUED', 'reason' => 'no'], 'reason', 'Say why it is void (at least 3 characters).'],
    'paid on a draft' => [['action' => 'invoicePaid', 'invoiceId' => 'DRAFT'], 'action', 'Only an issued invoice can be marked paid.'],
    'unknown invoice' => [['action' => 'invoicePaid', 'invoiceId' => '01KBDA0000000000000000NONE'], 'invoiceId', "This invoice is not one of your shops'."],
    'claim piece of another ticket' => [['action' => 'claimOpen', 'ticketId' => 'TICKET', 'pieceId' => '01KBDA0000000000000000NONE', 'kind' => 'damage', 'description' => 'x'], 'pieceId', 'That piece is not on this ticket.'],
    'claim of no kind' => [['action' => 'claimOpen', 'ticketId' => 'TICKET', 'kind' => 'stain', 'description' => 'x'], 'kind', 'Pick what the claim is about.'],
    'claim with no description' => [['action' => 'claimOpen', 'ticketId' => 'TICKET', 'kind' => 'damage', 'description' => ' '], 'description', 'Describe what went wrong.'],
    'claim value unreadable' => [['action' => 'claimOpen', 'ticketId' => 'TICKET', 'kind' => 'damage', 'description' => 'x', 'declaredValue' => '12.345'], 'declaredValue', 'Enter the value in pounds, e.g. 120.00.'],
    'claim item too old' => [['action' => 'claimOpen', 'ticketId' => 'TICKET', 'kind' => 'damage', 'description' => 'x', 'itemAgeMonths' => '601'], 'itemAgeMonths', 'The item\'s age is 0 to 600 months.'],
    'claim deadline past' => [['action' => 'claimOpen', 'ticketId' => 'TICKET', 'kind' => 'damage', 'description' => 'x', 'deadlineAt' => '2026-12-01T10:00'], 'deadlineAt', 'The deadline must be in the future.'],
    'step paying is the counter\'s' => [['action' => 'claimStep', 'claimId' => 'CLAIM', 'step' => 'pay', 'reason' => 'x'], 'step', 'Pick what happened.'],
    'accepted with no offer' => [['action' => 'claimStep', 'claimId' => 'CLAIM', 'step' => 'accepted'], 'action', 'There is no offer waiting for the customer\'s answer.'],
    'note on a closed claim' => [['action' => 'claimStep', 'claimId' => 'CLOSED', 'step' => 'note', 'reason' => 'x'], 'action', 'This claim is closed. Reopen it first.'],
    'reopen an open claim' => [['action' => 'claimStep', 'claimId' => 'CLAIM', 'step' => 'reopen', 'reason' => 'x'], 'action', 'Only a closed or rejected claim can be reopened.'],
    'reject without why' => [['action' => 'claimStep', 'claimId' => 'CLAIM', 'step' => 'reject'], 'reason', 'Say why.'],
    're-clean is the counter\'s' => [['action' => 'claimOffer', 'claimId' => 'CLAIM', 'remedy' => 'reclean', 'amount' => '1'], 'remedy', 'Offer a price reduction, a refund or compensation.'],
    'no amount' => [['action' => 'claimOffer', 'claimId' => 'CLAIM', 'remedy' => 'priceReduction', 'amount' => '0'], 'amount', 'Enter the amount, more than £0.00.'],
    'compensation for work not done' => [['action' => 'claimOffer', 'claimId' => 'NOT_DONE', 'remedy' => 'compensation', 'amount' => '5'], 'remedy',
        'Compensation is for an item damaged, lost or given to someone else. For work not done, re-clean or reduce the price.'],
    'work not done, no re-clean and no why' => [['action' => 'claimOffer', 'claimId' => 'NOT_DONE', 'remedy' => 'priceReduction', 'amount' => '3'], 'whyNoReclean',
        'Offer the free re-clean first (at the counter), or say why it is not possible.'],
    'compensation off the table without why' => [['action' => 'claimOffer', 'claimId' => 'CLAIM', 'remedy' => 'compensation', 'amount' => '90'], 'reason',
        'That is not the figure from your compensation table (£72.00): say why.'],
    'offer on a closed claim' => [['action' => 'claimOffer', 'claimId' => 'CLOSED', 'remedy' => 'refund', 'amount' => '12'], 'action', 'This claim is closed. Reopen it first.'],
    'close without why' => [['action' => 'claimClose', 'claimId' => 'CLAIM', 'reason' => ''], 'reason', 'Say why.'],
    'close a closed claim' => [['action' => 'claimClose', 'claimId' => 'CLOSED', 'reason' => 'x'], 'action', 'This claim is closed. Reopen it first.'],
]);

it('lets only owners and managers ask, a one-shop manager only for their shop', function () {
    $bradfordInvoice = F::row('dry_clean_account_invoices', $this->company, $this->sync->bradford, ['customer_id' => $this->customer, 'number' => 'INV-BRD-0001', 'status' => 'issued']);
    $leedsManager = F::member($this->company, CompanyRole::Manager, $this->sync->leeds);
    $paid = fn (string $invoice) => ['action' => 'invoicePaid', 'invoiceId' => $invoice];

    ($this->ask)($paid($this->issued), F::member($this->company, CompanyRole::Accountant))->assertForbidden();
    ($this->ask)($paid($this->issued), F::member($this->company, CompanyRole::Staff))->assertForbidden();
    ($this->ask)($paid($bradfordInvoice), $leedsManager)->assertSessionHasErrors(['invoiceId' => "This invoice is not one of your shops'."]);
    ($this->ask)(['action' => 'invoiceMake', 'accountId' => $this->account, 'shop' => $this->sync->bradford->id, 'periodFrom' => '2026-11-01', 'periodTo' => '2026-11-30'], $leedsManager)
        ->assertSessionHasErrors(['shop' => 'Pick the shop.']);
    ($this->ask)($paid($this->issued), $leedsManager)->assertSessionHasNoErrors();
    ($this->ask)($paid($bradfordInvoice), F::member($this->company, CompanyRole::Manager))->assertSessionHasNoErrors();

    expect(DryCleanPortalRequest::withoutCompanyScope()->pluck('branch_id')->all())->toEqualCanonicalizing([$this->sync->leeds->id, $this->sync->bradford->id]);
});

it('gives the Accounts and Claims screens what the request forms need', function () {
    $this->actingAs($this->owner)->get('/app/dry-cleaning/accounts?invoiceStatus=draft&sort=due_at')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('canRequest', true)
        ->where('invoices.data', fn ($rows) => collect($rows)->map(fn ($r) => [$r['id'], $r['rowVersion'], $r['lines'], $r['note'], $r['accountEmail'], $r['shopId']])->sortBy(0)->values()->all()
            === collect([[$this->draft, 2, 1, 'Old bank details', 'accounts@grand.test', $this->sync->leeds->id], [$this->empty, 1, 0, null, 'accounts@grand.test', $this->sync->leeds->id]])->sortBy(0)->values()->all()));

    $this->actingAs($this->owner)->get('/app/dry-cleaning/claims?group=all')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->where('canRequest', true)
        ->where('claims.data', fn ($rows) => collect($rows)->firstWhere('id', $this->claim) === null
            ? false
            : collect(collect($rows)->firstWhere('id', $this->claim))->only(['shopId', 'rowVersion', 'charged', 'tableFigure'])->sortKeys()->all()
                === ['charged' => '12.00', 'rowVersion' => 3, 'shopId' => $this->sync->leeds->id, 'tableFigure' => '72.00']));
});
