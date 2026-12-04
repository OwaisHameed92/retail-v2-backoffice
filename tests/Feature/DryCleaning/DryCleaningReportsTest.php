<?php

use App\Domain\Reporting\Reports\ReportKind;
use App\Domain\Shared\Support\Ulid;
use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\DryCleaning\DryCleaningFixtures as F;

/*
 * Dry Cleaner D4 (PORTAL-ADMIN §3.10, samples/reports.json): the eleven Dry cleaning reports, built from the rows, listed
 * only for a business with a dry cleaner shop (a one-shop user only when theirs is one), the dry cleaning ones behind a
 * dry cleaning right only with `drycleaning.view`. They read the dry cleaner shops only. "Now" is 2 Dec 2026 10:00 UTC.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(F::NOW);
    [$this->company, $this->leeds, $this->york, $this->bradford] = F::business();
    $this->owner = F::member($this->company, CompanyRole::Owner);
    $this->props = fn (string $url, $user = null) => $this->flushSession()->actingAs($user ?? $this->owner)->get($url)->assertOk()->viewData('page')['props'];
    $this->figure = fn (array $props, string $key) => collect($props['result']['summary'])->firstWhere('key', $key)['value'] ?? null;
    $this->table = fn (array $props, string $key) => collect($props['result']['tables'])->firstWhere('key', $key);
    $c = $this->company;

    // Staff at the counter.
    $this->sam = Ulid::new();
    DB::table('till_users')->insert(['id' => $this->sam, 'company_id' => $c->id, 'name' => 'Sam', 'row_version' => 1]);

    // Leeds 1: in progress, promised yesterday (overdue), £30 with £10 paid up front; two pieces in the shop.
    $this->t1 = F::ticket($c, $this->leeds, 1, ['ready_at' => '2026-12-01 17:00:00', 'pieces_count' => 2, 'created_by_user_id' => $this->sam, 'dropped_at' => '2026-12-01 09:00:00'], '30.00', '10.00');
    F::row('customer_order_payments', $c, $this->leeds, ['order_id' => $this->t1, 'kind' => 'partPayment', 'amount' => '10.00', 'at' => '2026-12-01 09:00:00']);
    F::piece($c, $this->leeds, $this->t1, 1, ['service' => 'dryClean', 'stage' => 'cleaning', 'is_express' => true, 'price' => '20.00']);
    F::piece($c, $this->leeds, $this->t1, 2, ['service' => 'laundry', 'stage' => 'received', 'price' => '10.00']);

    // Leeds 2: in progress, promised for 5 pm today; one piece at the plant.
    $this->t2 = F::ticket($c, $this->leeds, 2, ['ready_at' => '2026-12-02 17:00:00', 'created_by_user_id' => $this->sam, 'dropped_at' => '2026-12-02 08:30:00'], '20.00');
    F::piece($c, $this->leeds, $this->t2, 1, ['service' => 'dryClean', 'stage' => 'atPlant', 'price' => '20.00']);

    // York 3: ready since 1 Nov (31 days), £15 owed, one letter sent.
    $this->t3 = F::ticket($c, $this->york, 3, ['status' => 'ready', 'ready_stamped_at' => '2026-11-01 10:00:00'], '15.00');
    F::piece($c, $this->york, $this->t3, 1, ['stage' => 'ready', 'price' => '15.00']);
    F::row('dry_clean_notices', $c, $this->york, ['ticket_id' => $this->t3, 'kind' => 'noticeToCollect', 'method' => 'post', 'sent_at' => '2026-11-20 10:00:00']);

    // York 4: collected yesterday: a sale of a priced item (Dry clean) and a ticket charge.
    $product = Ulid::new();
    DB::table('products')->insert(['id' => $product, 'company_id' => $c->id, 'name' => 'Suit (2 piece)', 'sell_price' => '18.00', 'is_active' => true, 'row_version' => 1]);
    DB::table('dry_clean_item_details')->insert(['id' => Ulid::new(), 'company_id' => $c->id, 'product_id' => $product, 'service' => 'dryClean', 'pieces_per_item' => 2, 'turnaround_days' => 3, 'priced_by' => 'piece', 'row_version' => 1]);
    $sale = F::row('sales', $c, $this->york, ['number' => 'S1', 'type' => 'sale', 'status' => 'completed', 'completed_at' => '2026-12-01 15:00:00', 'total' => '22.00']);
    F::row('sale_lines', $c, $this->york, ['sale_id' => $sale, 'product_id' => $product, 'position' => 1, 'name' => 'Suit (2 piece)', 'qty' => 1, 'base_qty' => 1, 'unit_price' => '18.00', 'goods_total' => '18.00', 'line_total' => '18.00', 'vat_amount' => '3.00']);
    F::row('sale_lines', $c, $this->york, ['sale_id' => $sale, 'position' => 2, 'name' => 'Express', 'qty' => 1, 'base_qty' => 1, 'unit_price' => '4.00', 'goods_total' => '4.00', 'line_total' => '4.00', 'vat_amount' => '0.67']);
    $this->t4 = F::ticket($c, $this->york, 4, ['status' => 'collected', 'collected_at' => '2026-12-01 15:00:00', 'dropped_at' => '2026-11-28 09:00:00'], '22.00', '22.00');
    F::piece($c, $this->york, $this->t4, 1, ['stage' => 'collected', 'collected_at' => '2026-12-01 15:00:00', 'collected_sale_id' => $sale, 'is_collected' => true]);

    // A grocery's sale in Bradford: never a dry cleaning figure.
    F::row('sales', $c, $this->bradford, ['number' => 'B1', 'type' => 'sale', 'status' => 'completed', 'completed_at' => '2026-12-01 12:00:00', 'total' => '5.00']);

    // Production moves yesterday, a disposal, a claim and an account invoice.
    F::row('dry_clean_piece_events', $c, $this->leeds, ['ticket_id' => $this->t1, 'piece_id' => Ulid::new(), 'from_stage' => 'received', 'to_stage' => 'cleaning', 'at' => '2026-12-01 11:00:00', 'user_id' => $this->sam, 'user_name' => 'Sam']);
    F::row('dry_clean_piece_events', $c, $this->york, ['ticket_id' => $this->t3, 'piece_id' => Ulid::new(), 'from_stage' => 'qualityCheck', 'to_stage' => 'ready', 'at' => '2026-12-01 12:00:00', 'user_name' => 'Jo']);
    F::row('dry_clean_disposals', $c, $this->york, ['ticket_id' => $this->t3, 'piece_ids' => 'a,b', 'kind' => 'sold', 'at' => '2026-12-01 13:00:00', 'proceeds' => '40.00', 'costs' => '5.00', 'amount_owed_by_customer' => '15.00', 'owed_to_customer' => '20.00']);
    F::row('dry_clean_claims', $c, $this->leeds, ['ticket_id' => $this->t1, 'kind' => 'damage', 'opened_at' => '2026-12-01 14:00:00', 'status' => 'closed', 'remedy' => 'compensation', 'amount' => '25.00', 'declared_value' => '100.00']);
    $hotel = Ulid::new();
    DB::table('customers')->insert(['id' => $hotel, 'company_id' => $c->id, 'name' => 'Grand Hotel', 'row_version' => 1]);
    F::row('dry_clean_account_invoices', $c, $this->leeds, ['customer_id' => $hotel, 'number' => 'INV-7', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'issued_at' => '2026-12-01 09:00:00', 'due_at' => '2026-12-31 00:00:00', 'net' => '100.00', 'vat' => '20.00', 'gross' => '120.00', 'status' => 'issued']);
    F::row('dry_clean_account_invoices', $c, $this->leeds, ['customer_id' => $hotel, 'number' => 'INV-6', 'issued_at' => '2026-12-01 08:00:00', 'net' => '50.00', 'vat' => '10.00', 'gross' => '60.00', 'status' => 'void']);

    // An upcharge for the price list.
    DB::table('dry_clean_upcharges')->insert(['id' => Ulid::new(), 'company_id' => $c->id, 'name' => 'Express', 'kind' => 'perTicket', 'amount' => '4.00', 'services' => 'DryClean,Laundry', 'is_express' => true, 'is_active' => true, 'sort_order' => 1, 'row_version' => 1]);
});

test('the Dry cleaning area is listed and opens only where there is dry cleaning, and only for the right people', function () {
    $other = Company::factory()->create();   // a business with no dry cleaner shop (made before any request sets a company)
    Branch::factory()->forCompany($other)->create(['code' => 'ZZZ']);
    $dc = array_values(array_filter(ReportKind::cases(), fn (ReportKind $k) => $k->isDryCleaning()));
    $listed = fn ($user) => collect(($this->props)('/app/reports', $user)['reports'])->where('section', 'Dry cleaning')->pluck('value')->all();

    expect($dc)->toHaveCount(11)
        ->and(array_map(fn (ReportKind $k) => $k->tillKey(), $dc))->toBe(array_column(json_decode((string) file_get_contents(base_path('docs/contracts/drycleaner-2026-12-02/docs/web-portal-api/drycleaner/samples/reports.json')), true), 'key'))
        ->and($listed($this->owner))->toHaveCount(11)
        ->and($listed(F::member($this->company, CompanyRole::Manager, $this->leeds)))->toHaveCount(11);

    // An accountant reads reports but not the dry cleaning rows the till puts behind a right.
    $accountant = F::member($this->company, CompanyRole::Accountant);
    expect($listed($accountant))->toHaveCount(8)->not->toContain('drycleaner-claims');
    $this->flushSession()->actingAs($accountant)->get('/app/reports/drycleaner-claims')->assertNotFound();
    $this->flushSession()->actingAs($accountant)->get('/app/reports/drycleaner-price-list')->assertOk();

    // A one-shop manager of the grocery, and a business with no dry cleaner shop: nothing of it.
    $grocer = F::member($this->company, CompanyRole::Manager, $this->bradford);
    expect($listed($grocer))->toBe([]);
    $this->flushSession()->actingAs($grocer)->get('/app/reports/drycleaner-pieces-in-store')->assertNotFound();

    $owner = F::member($other, CompanyRole::Owner);
    expect($listed($owner))->toBe([]);
    $this->flushSession()->actingAs($owner)->get('/app/reports/drycleaner-price-list/export')->assertNotFound();
});

test('every Dry cleaning report opens on screen, prints and exports, without a till', function () {
    foreach (ReportKind::cases() as $kind) {
        if (! $kind->isDryCleaning()) {
            continue;
        }

        $props = ($this->props)("/app/reports/{$kind->value}?period=yesterday");
        expect($props['report']['usesTill'])->toBeFalse()
            ->and($props['report']['section'])->toBe('Dry cleaning')
            ->and($props['result']['available'])->toBeTrue()
            ->and($props['freshness'])->toBeNull();

        $this->flushSession()->actingAs($this->owner)->get("/app/reports/{$kind->value}/print?period=yesterday")->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('heading.Shop', 'All dry cleaner shops')->missing('heading.Till'));
        expect($this->flushSession()->actingAs($this->owner)->get("/app/reports/{$kind->value}/export?period=yesterday")->assertOk()->streamedContent())
            ->toContain($kind->label());
    }
});

test('what is in the shop now: pieces by stage, due and overdue, deposits held, uncollected by age', function () {
    $pieces = ($this->props)('/app/reports/drycleaner-pieces-in-store');
    expect(($this->figure)($pieces, 'pieces'))->toBe(4)
        ->and(($this->figure)($pieces, 'tickets'))->toBe(3)
        ->and(($this->figure)($pieces, 'express'))->toBe(1)
        ->and(($this->figure)($pieces, 'value'))->toBe('65.00')
        ->and(array_column(($this->table)($pieces, 'stages')['rows'], 'stage'))->toBe(['Received', 'At plant', 'Cleaning', 'Ready'])
        ->and(array_column(($this->table)($pieces, 'shops')['rows'], 'pieces', 'shop'))->toBe(['Leeds' => 3, 'York' => 1]);

    $due = ($this->props)('/app/reports/drycleaner-due-and-overdue');
    $rows = ($this->table)($due, 'tickets')['rows'];
    expect([($this->figure)($due, 'overdue'), ($this->figure)($due, 'today'), ($this->figure)($due, 'owed')])->toBe([1, 1, '40.00'])
        ->and(array_column($rows, 'ticketNo'))->toBe([1, 2])
        ->and(array_column($rows, 'overdue'))->toBe([true, false])
        ->and($rows[0]['balance'])->toBe('20.00');

    $deposits = ($this->props)('/app/reports/drycleaner-deposits-held');
    expect(($this->figure)($deposits, 'held'))->toBe('10.00')
        ->and(($this->table)($deposits, 'tickets')['rows'])->toHaveCount(1)
        ->and(($this->table)($deposits, 'tickets')['rows'][0])->toMatchArray(['ticketNo' => 1, 'total' => '30.00', 'held' => '10.00', 'balance' => '20.00']);

    $aging = ($this->props)('/app/reports/drycleaner-uncollected-aging');
    expect(($this->figure)($aging, 'waiting'))->toBe(1)
        ->and(($this->figure)($aging, 'over14'))->toBe(1)
        ->and(($this->table)($aging, 'ages')['rows'][2])->toMatchArray(['age' => '30 to 59 days', 'tickets' => 1, 'owed' => '15.00'])
        ->and(($this->table)($aging, 'tickets')['rows'][0])->toMatchArray(['ticketNo' => 3, 'days' => 31, 'letters' => 1, 'balance' => '15.00']);
});

test('the dates: production, takings with deposits apart, disposals, claims, invoices and tickets by staff', function () {
    $production = ($this->props)('/app/reports/drycleaner-production?period=yesterday');
    expect([($this->figure)($production, 'moves'), ($this->figure)($production, 'ready')])->toBe([2, 1])
        ->and(array_column(($this->table)($production, 'staff')['rows'], 'staff'))->toEqualCanonicalizing(['Sam', 'Jo']);

    // Collections are sales by service; the grocery's sale is not; the deposit is shown apart.
    $takings = ($this->props)('/app/reports/drycleaner-takings-by-service?period=yesterday');
    expect([($this->figure)($takings, 'gross'), ($this->figure)($takings, 'net'), ($this->figure)($takings, 'sales'), ($this->figure)($takings, 'deposits')])
        ->toBe(['22.00', '18.33', 1, '10.00'])
        ->and(array_column(($this->table)($takings, 'services')['rows'], 'gross', 'service'))->toBe(['Dry clean' => '18.00', 'Other charges' => '4.00']);

    $disposals = ($this->props)('/app/reports/drycleaner-disposals?period=yesterday');
    expect([($this->figure)($disposals, 'disposals'), ($this->figure)($disposals, 'proceeds'), ($this->figure)($disposals, 'unpaid')])->toBe([1, '40.00', '20.00'])
        ->and(($this->table)($disposals, 'disposals')['rows'][0])->toMatchArray(['ticketNo' => 3, 'kind' => 'Sold', 'pieces' => 2]);

    $claims = ($this->props)('/app/reports/drycleaner-claims?period=yesterday');
    expect([($this->figure)($claims, 'claims'), ($this->figure)($claims, 'open'), ($this->figure)($claims, 'paid')])->toBe([1, 0, '25.00']);

    $invoices = ($this->props)('/app/reports/drycleaner-account-invoices?period=yesterday');
    expect([($this->figure)($invoices, 'invoices'), ($this->figure)($invoices, 'gross'), ($this->figure)($invoices, 'unpaid')])->toBe([1, '120.00', '120.00'])
        ->and(array_column(($this->table)($invoices, 'invoices')['rows'], 'status'))->toBe(['Issued', 'Void'])
        ->and(($this->table)($invoices, 'invoices')['rows'][0])->toMatchArray(['customer' => 'Grand Hotel', 'period' => '1 Nov 2026 – 30 Nov 2026']);

    $staff = ($this->props)('/app/reports/drycleaner-tickets-by-staff?period=custom&from=2026-12-01&to=2026-12-02');
    expect([($this->figure)($staff, 'tickets'), ($this->figure)($staff, 'pieces'), ($this->figure)($staff, 'value')])->toBe([2, 3, '50.00'])
        ->and(($this->table)($staff, 'staff')['rows'][0])->toMatchArray(['staff' => 'Sam', 'shop' => 'Leeds', 'tickets' => 2]);

    $list = ($this->props)('/app/reports/drycleaner-price-list');
    expect(($this->table)($list, 'items')['rows'][0])->toMatchArray(['service' => 'Dry clean', 'item' => 'Suit (2 piece)', 'pieces' => 2, 'price' => '18.00', 'readyIn' => '3 days'])
        ->and(($this->table)($list, 'upcharges')['rows'][0])->toMatchArray(['amount' => '£4.00', 'services' => 'Dry clean, Laundry', 'express' => true])
        ->and($list['result']['notes'][0])->toContain('DMCC Act 2024');
});

test('one shop at a time: a dry cleaner shows its own rows; the grocery shows none and says why', function () {
    $this->flushSession()->actingAs($this->owner)->post(route('app.branch.switch'), ['branch_id' => $this->leeds->id]);
    $leeds = $this->actingAs($this->owner)->get('/app/reports/drycleaner-pieces-in-store')->assertOk()->viewData('page')['props'];
    expect(($this->figure)($leeds, 'pieces'))->toBe(3)->and(($this->table)($leeds, 'shops'))->toBeNull();

    $this->actingAs($this->owner)->post(route('app.branch.switch'), ['branch_id' => $this->bradford->id]);
    $grocery = $this->actingAs($this->owner)->get('/app/reports/drycleaner-takings-by-service?period=yesterday')->assertOk()->viewData('page')['props'];
    expect($grocery['result'])->toMatchArray(['available' => false, 'unavailableTitle' => 'Not a dry cleaner shop', 'summary' => [], 'tables' => []])
        ->and($grocery['result']['notes'][0])->toContain('Bradford is not a dry cleaner shop');
});
