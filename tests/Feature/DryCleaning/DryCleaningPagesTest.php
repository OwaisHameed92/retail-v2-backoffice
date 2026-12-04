<?php

use App\Domain\PortalUsers\Support\RoleMatrix;
use App\Domain\Tenancy\Enums\BusinessType;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\DryCleaning\DryCleaningFixtures as F;
use Tests\Feature\Tenants\TenantTestHelpers;

uses(TenantTestHelpers::class);

/*
 * Dry Cleaner D2 (docs/drycleaner.md, PORTAL-ADMIN §3.4–§3.9): the read-only Dry cleaning pages (`drycleaning.view`:
 * owner and manager), only for a business with a dry cleaner shop, a one-shop user pinned to theirs, and the customer
 * card's Dry cleaning tab. Every row is the till's: the portal never writes one. "Now" is 2 Dec 2026 10:00 UTC.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(F::NOW);
    [$this->company, $this->leeds, $this->york, $this->bradford] = F::business();
    $this->owner = F::member($this->company, CompanyRole::Owner);
    // A fresh session per call: a user of another business must not inherit the last one's current company.
    $this->props = fn (string $url, $user = null) => $this->flushSession()->actingAs($user ?? $this->owner)->get($url)->assertOk()->viewData('page')['props'];
});

test('owners and managers see the pages and the menu item; staff and accountants get 403; guests sign in', function () {
    $this->get('/app/dry-cleaning')->assertRedirect('/login');

    foreach ([CompanyRole::Staff, CompanyRole::Accountant] as $role) {
        $user = F::member($this->company, $role);
        $this->actingAs($user)->get('/app/dry-cleaning')->assertForbidden();
        $this->actingAs($user)->get('/app/dry-cleaning/claims')->assertForbidden();
    }

    foreach ([CompanyRole::Owner, CompanyRole::Manager] as $role) {
        $user = F::member($this->company, $role);
        foreach (['', '/production', '/alterations', '/uncollected', '/claims'] as $path) {
            $this->actingAs($user)->get('/app/dry-cleaning'.$path)->assertOk();
        }
        $this->actingAs($user)->get('/app')->assertOk()->assertInertia(fn (Assert $page) => $page->where('abilities', fn ($a) => collect($a)->contains('drycleaning.view')));
    }

    expect(collect(RoleMatrix::rows($this->company))->firstWhere('key', 'drycleaning.view'))
        ->toMatchArray(['roles' => ['owner' => true, 'manager' => true, 'accountant' => false, 'staff' => false]]);
});

test('a business without a switched-on shop sees nothing of dry cleaning, whatever its type says', function () {
    $other = Company::factory()->create(['business_type' => BusinessType::DryCleaner]);
    $shop = Branch::factory()->forCompany($other)->create(['code' => 'OTH']);
    F::setting($other, $shop, 'setup.business_type', 'DryCleaner');   // set up before the switch existed, not turned on
    $owner = F::member($other, CompanyRole::Owner);

    $this->actingAs($owner)->get('/app/dry-cleaning')->assertNotFound();
    $this->actingAs($owner)->get('/app')->assertOk()->assertInertia(fn (Assert $page) => $page->where('abilities', fn ($a) => ! collect($a)->contains('drycleaning.view')));

    expect(collect(RoleMatrix::rows($other))->pluck('key'))->not->toContain('drycleaning.view');
});

test('the ticket counts follow the till: open, promised today, overdue only in progress, not paid only open', function () {
    $c = $this->company;
    F::ticket($c, $this->leeds, 1001, ['ready_at' => '2026-12-01 17:00:00']);                                   // overdue
    F::ticket($c, $this->leeds, 1002, ['status' => 'ready', 'ready_at' => '2026-12-01 17:00:00'], paid: '20.00'); // on the rail: never overdue
    F::ticket($c, $this->leeds, 1003, ['ready_at' => '2026-12-02 16:00:00'], paid: '20.00');                     // promised today
    F::ticket($c, $this->york, 1004, ['status' => 'collected', 'collected_at' => '2026-12-01 12:00:00'], paid: '20.00');
    F::ticket($c, $this->york, 1005, ['status' => 'disposed']);                                                   // owes on paper, but closed
    F::ticket($c, $this->bradford, 1006);                                                                         // not a dry cleaner shop

    $props = ($this->props)('/app/dry-cleaning?shop=all');

    expect($props['counts'])->toBe(['open' => 3, 'inProgress' => 2, 'dueToday' => 1, 'overdue' => 1, 'notPaid' => 1])
        ->and(array_column($props['tickets']['data'], 'ticketNo'))->toBe([1001, 1002, 1003])
        ->and(collect($props['tickets']['data'])->firstWhere('ticketNo', 1001))->toMatchArray(['overdue' => true, 'balance' => '20.00', 'shop' => 'Leeds'])
        ->and(collect($props['tickets']['data'])->firstWhere('ticketNo', 1002)['overdue'])->toBeFalse()
        ->and(array_column(($this->props)('/app/dry-cleaning?shop=all&status=overdue')['tickets']['data'], 'ticketNo'))->toBe([1001])
        ->and(array_column(($this->props)('/app/dry-cleaning?shop=all&owes=1')['tickets']['data'], 'ticketNo'))->toBe([1001])
        ->and(array_column(($this->props)('/app/dry-cleaning?shop=all&status=every')['tickets']['data'], 'ticketNo'))->toEqualCanonicalizing([1001, 1002, 1003, 1004, 1005])
        ->and(array_column(($this->props)("/app/dry-cleaning?shop={$this->york->id}&status=every")['tickets']['data'], 'ticketNo'))->toEqualCanonicalizing([1004, 1005])
        ->and(collect($props['filters']['shops'])->pluck('label')->all())->toBe(['Leeds', 'York']);
});

test('search finds a ticket by number, customer, phone, barcode or a piece\'s tag', function () {
    $t = F::ticket($this->company, $this->leeds, 1042, ['customer_name' => 'Ayesha Khan', 'customer_phone' => '07700 111222']);
    F::ticket($this->company, $this->leeds, 1043);
    F::piece($this->company, $this->leeds, $t, 1, ['tag_barcode' => 'DCLDS1042-1']);

    foreach (['1042', 'Ayesha', '111222', 'DCLDS1042-1'] as $term) {
        expect(array_column(($this->props)("/app/dry-cleaning?shop=all&search={$term}")['tickets']['data'], 'ticketNo'))->toBe([1042], $term);
    }
});

test('another business\'s ticket is never shown; a one-shop manager sees only their shop', function () {
    [$other, $otherShop] = F::business('Other Cleaners');
    $foreign = F::ticket($other, $otherShop, 2001);
    $york = F::ticket($this->company, $this->york, 1010);
    $leeds = F::ticket($this->company, $this->leeds, 1011);

    $this->actingAs($this->owner)->get("/app/dry-cleaning/tickets/{$foreign}")->assertNotFound();
    expect(array_column(($this->props)('/app/dry-cleaning?shop=all&status=every')['tickets']['data'], 'ticketNo'))->not->toContain(2001);

    $manager = F::member($this->company, CompanyRole::Manager, $this->leeds);
    $props = ($this->props)("/app/dry-cleaning?shop={$this->york->id}", $manager);
    expect(array_column($props['tickets']['data'], 'ticketNo'))->toBe([1011])
        ->and($props['filters'])->toMatchArray(['shop' => $this->leeds->id, 'shopLocked' => true]);
    $this->actingAs($manager)->get("/app/dry-cleaning/tickets/{$york}")->assertNotFound();
    $this->actingAs($manager)->get("/app/dry-cleaning/tickets/{$leeds}")->assertOk();

    // A one-shop manager of the grocery: no dry cleaning there.
    $this->actingAs(F::member($this->company, CompanyRole::Manager, $this->bradford))->get('/app/dry-cleaning')->assertNotFound();
});

test('a ticket page shows its pieces, history, payments, alterations, claims, letters, disposals and photos', function () {
    $c = $this->company;
    $l = $this->leeds;
    $t = F::ticket($c, $l, 1042, ['pieces_count' => 2, 'status' => 'ready', 'ready_stamped_at' => '2026-12-01 15:00:00'], '15.00', '5.00');
    $suit = F::piece($c, $l, $t, 1, ['description' => '2-piece suit', 'price' => '15.00', 'stage' => 'ready', 'chips' => 'Missing button|Loose seam']);
    F::piece($c, $l, $t, 2, ['description' => '2-piece suit', 'price' => '0', 'stage' => 'ready']);
    F::row('dry_clean_piece_events', $c, $l, ['ticket_id' => $t, 'piece_id' => $suit, 'from_stage' => 'received', 'to_stage' => 'ready', 'at' => '2026-12-01 15:00:00', 'user_name' => 'Sam', 'note' => 'Marked ready']);
    F::row('customer_order_payments', $c, $l, ['order_id' => $t, 'kind' => 'partPayment', 'amount' => '5.00', 'at' => '2026-11-30 09:01:00']);
    $tailor = F::row('dry_clean_tailors', $c, $l, ['name' => 'Mr Patel', 'is_external' => true, 'is_active' => true]);
    $alteration = F::row('dry_clean_alterations', $c, $l, ['ticket_id' => $t, 'piece_id' => $suit, 'kind' => 'hem', 'measurement' => '1.5', 'unit' => 'in', 'tailor_id' => $tailor, 'status' => 'withTailor']);
    F::row('dry_clean_fittings', $c, $l, ['alteration_id' => $alteration, 'at' => '2026-12-01 11:00:00', 'outcome' => 'reAlter']);
    $claim = F::row('dry_clean_claims', $c, $l, ['ticket_id' => $t, 'piece_id' => $suit, 'kind' => 'damage', 'status' => 'open', 'opened_at' => '2026-12-01 16:00:00', 'description' => 'Shine on the lapel']);
    F::row('dry_clean_claim_events', $c, $l, ['claim_id' => $claim, 'kind' => 'opened', 'at' => '2026-12-01 16:00:00']);
    F::row('dry_clean_notices', $c, $l, ['ticket_id' => $t, 'kind' => 'noticeToCollect', 'method' => 'post', 'sent_at' => '2026-12-01 17:00:00', 'body_snapshot' => 'Please collect']);
    F::row('dry_clean_photos', $c, $l, ['ticket_id' => $t, 'piece_id' => $suit, 'kind' => 'intake', 'file_path' => 'drycleaner-photos/x.jpg', 'sha256' => 'abc', 'taken_at' => '2026-11-30 09:00:00']);

    $props = ($this->props)("/app/dry-cleaning/tickets/{$t}");

    expect($props['ticket'])->toMatchArray(['ticketNo' => 1042, 'status' => 'ready', 'total' => '15.00', 'paid' => '5.00', 'balance' => '10.00', 'piecesReady' => 2])
        ->and(array_column($props['pieces'], 'pieceNo'))->toBe([1, 2])
        ->and($props['pieces'][0]['chips'])->toBe(['Missing button', 'Loose seam'])
        ->and($props['events'][0])->toMatchArray(['pieceNo' => 1, 'from' => 'received', 'to' => 'ready', 'by' => 'Sam'])
        ->and($props['payments'][0])->toMatchArray(['kind' => 'partPayment', 'amount' => '5.00'])
        ->and($props['alterations'][0])->toMatchArray(['kind' => 'hem', 'measurement' => '1.5', 'tailor' => 'Mr Patel', 'pieceNo' => 1])
        ->and($props['alterations'][0]['fittings'][0]['outcome'])->toBe('reAlter')
        ->and($props['claims'][0])->toMatchArray(['kind' => 'damage', 'status' => 'open', 'pieceNo' => 1])
        ->and($props['claims'][0]['events'][0]['kind'])->toBe('opened')
        ->and($props['notices'][0])->toMatchArray(['kind' => 'noticeToCollect', 'body' => 'Please collect'])
        ->and($props['photos'][0])->toMatchArray(['kind' => 'intake', 'pieceNo' => 1])
        ->and((string) json_encode($props['photos']))->not->toContain('drycleaner-photos');
});

test('production counts the pieces still in the shop, by stage', function () {
    $t = F::ticket($this->company, $this->leeds, 1001);
    F::piece($this->company, $this->leeds, $t, 1, ['stage' => 'cleaning']);
    F::piece($this->company, $this->leeds, $t, 2, ['stage' => 'atPlant']);
    F::piece($this->company, $this->leeds, $t, 3, ['stage' => 'collected', 'collected_at' => '2026-12-01 10:00:00']);
    F::piece($this->company, $this->leeds, $t, 4, ['stage' => 'ready', 'disposed_at' => '2026-12-01 10:00:00']);

    $props = ($this->props)('/app/dry-cleaning/production?shop=all');

    expect(collect($props['stages'])->pluck('count', 'stage')->all())->toMatchArray(['cleaning' => 1, 'atPlant' => 1, 'ready' => 0, 'received' => 0])
        ->and($props['pieces']['meta']['total'])->toBe(2)
        ->and(array_column(($this->props)('/app/dry-cleaning/production?shop=all&stage=atPlant')['pieces']['data'], 'pieceNo'))->toBe([2]);
});

test('uncollected ages run from the day the work was finished, not the promised day', function () {
    F::ticket($this->company, $this->leeds, 1, ['status' => 'ready', 'ready_at' => '2026-08-01 17:00:00', 'ready_stamped_at' => '2026-11-25 10:00:00']);
    F::ticket($this->company, $this->leeds, 2, ['status' => 'ready', 'ready_stamped_at' => '2026-10-20 10:00:00'], '30.00', '10.00');
    F::ticket($this->company, $this->leeds, 3, ['status' => 'ready', 'ready_stamped_at' => '2026-08-01 10:00:00'], '12.00', '12.00');
    F::ticket($this->company, $this->leeds, 4, ['status' => 'disposed', 'ready_stamped_at' => '2026-06-01 10:00:00']);

    $props = ($this->props)('/app/dry-cleaning/uncollected?shop=all');

    expect($props['waiting'])->toBe(3)
        ->and(collect($props['buckets'])->map(fn ($b) => [$b['days'], $b['tickets'], $b['owed']])->all())
        ->toBe([[14, 2, '20.00'], [30, 2, '20.00'], [60, 1, '0.00'], [90, 1, '0.00']])
        ->and(collect($props['tickets']['data'])->firstWhere('ticketNo', 1)['days'])->toBe(7)
        ->and(array_column(($this->props)('/app/dry-cleaning/uncollected?shop=all&age=90')['tickets']['data'], 'ticketNo'))->toBe([3]);
});

test('claims are grouped open, offered and closed, beside the compensation table', function () {
    $t = F::ticket($this->company, $this->leeds, 1);
    foreach (['open', 'offered', 'accepted', 'rejected', 'closed'] as $status) {
        F::row('dry_clean_claims', $this->company, $this->leeds, ['ticket_id' => $t, 'kind' => 'loss', 'status' => $status, 'opened_at' => '2026-12-01 10:00:00']);
    }
    DB::table('dry_clean_compensation_bands')->insert(['id' => '01KBDA0000000000000000B001', 'company_id' => $this->company->id, 'age_from_months' => 0, 'age_to_months' => 12, 'percent' => '80', 'is_example' => true, 'row_version' => 1]);

    $props = ($this->props)('/app/dry-cleaning/claims?shop=all');

    expect($props['counts'])->toBe(['open' => 1, 'offered' => 2, 'closed' => 2])
        ->and($props['claims']['meta']['total'])->toBe(1)
        ->and(($this->props)('/app/dry-cleaning/claims?shop=all&group=offered')['claims']['meta']['total'])->toBe(2)
        ->and($props['bands'][0])->toMatchArray(['from' => 0, 'to' => 12, 'percent' => '80', 'isExample' => true]);
});

test('alterations show the unfinished ones first, with the tailor and the last fitting', function () {
    $t = F::ticket($this->company, $this->leeds, 1);
    F::row('dry_clean_alterations', $this->company, $this->leeds, ['ticket_id' => $t, 'kind' => 'hem', 'status' => 'withTailor']);
    F::row('dry_clean_alterations', $this->company, $this->leeds, ['ticket_id' => $t, 'kind' => 'zip', 'status' => 'done']);

    $props = ($this->props)('/app/dry-cleaning/alterations?shop=all');

    expect(array_column($props['alterations']['data'], 'kind'))->toBe(['hem'])
        ->and(collect($props['counts'])->pluck('count', 'status')->all())->toMatchArray(['withTailor' => 1, 'done' => 1])
        ->and(($this->props)('/app/dry-cleaning/alterations?shop=all&status=every')['alterations']['meta']['total'])->toBe(2);
});

test('the customer card has a Dry cleaning tab for a dry cleaner business only', function () {
    $customer = '01KBDA0000000000000000C001';
    DB::table('customers')->insert(['id' => $customer, 'company_id' => $this->company->id, 'name' => 'Grand Hotel', 'row_version' => 1]);
    DB::table('dry_clean_customer_prefs')->insert(['id' => '01KBDA0000000000000000P001', 'company_id' => $this->company->id, 'customer_id' => $customer, 'starch' => 'light', 'finish' => 'hanger', 'crease' => 'crease', 'row_version' => 1]);
    DB::table('dry_clean_accounts')->insert(['id' => '01KBDA0000000000000000A001', 'company_id' => $this->company->id, 'customer_id' => $customer, 'kind' => 'hotel', 'invoice_day_of_month' => 1, 'payment_terms_days' => 30, 'is_active' => true, 'row_version' => 1]);
    F::ticket($this->company, $this->leeds, 1001, ['customer_id' => $customer]);

    $props = ($this->props)("/app/customers/{$customer}");
    expect($props['dryCleaning'])->toMatchArray(['openTickets' => 1, 'ticketCount' => 1])
        ->and($props['dryCleaning']['preferences'])->toMatchArray(['starch' => 'light', 'finish' => 'hanger'])
        ->and($props['dryCleaning']['account'])->toMatchArray(['kind' => 'hotel', 'invoiceDay' => 1, 'paymentTermsDays' => 30]);

    // Staff may see customers but not dry cleaning: no tab.
    expect(($this->props)("/app/customers/{$customer}", F::member($this->company, CompanyRole::Staff))['dryCleaning'])->toBeNull();

    // A business with no dry cleaner shop: no tab.
    $grocery = $this->tenant('Corner Shop');
    $theirs = '01KBDA0000000000000000C002';
    DB::table('customers')->insert(['id' => $theirs, 'company_id' => $grocery->id, 'name' => 'Regular', 'row_version' => 1]);
    expect(($this->props)("/app/customers/{$theirs}", $this->ownerOf($grocery))['dryCleaning'])->toBeNull();
});

test('the till\'s own rows are only read: every write route is a company-wide list or a request, and needs drycleaning.manage', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'app/dry-cleaning'));
    $writes = $routes->filter(fn ($r) => array_diff($r->methods(), ['GET', 'HEAD']) !== []);

    // Tickets, production, alterations, uncollected goods and claims: read only (D2); a change to one goes as a request
    // the shop's till does (D5, DryCleanPortalRequest), never as a write of the till's row.
    expect($routes->filter(fn ($r) => preg_match('#^app/dry-cleaning(/tickets/\{ticket\}|/production|/alterations|/uncollected|/claims)?$#', $r->uri()) === 1)->flatMap(fn ($r) => $r->methods())->unique()->sort()->values()->all())
        ->toBe(['GET', 'HEAD'])
        ->and($writes->every(fn ($r) => in_array('company.can:drycleaning.manage', $r->gatherMiddleware(), true)))->toBeTrue()
        ->and($writes->every(fn ($r) => preg_match('#^app/dry-cleaning/(price-list|settings|accounts|account-price-lists|compensation|customers/\{customer\}/preferences|requests|tickets/\{ticket\}/requests$)#', $r->uri()) === 1))->toBeTrue();
    $this->actingAs($this->owner)->post('/app/dry-cleaning')->assertMethodNotAllowed();
});
