<?php

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\TillData\Models\DryCleanAccount;
use App\Domain\TillData\Models\DryCleanAccountPrice;
use App\Domain\TillData\Models\DryCleanAccountPriceList;
use App\Domain\TillData\Models\Product;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\DryCleaning\DryCleaningFixtures as F;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Support\ContractSchema;

/*
 * Dry Cleaner D3 (PORTAL-ADMIN §3.6): business accounts and their price lists (company-wide, hub-owned, pulled by the
 * dry cleaner's till), and the account invoices read only with what the ledger says was paid.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(F::NOW);
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->sync->push([Rows::switchOn(1)])->assertOk();
    $this->owner = F::member($this->company, CompanyRole::Owner);
    $this->as = fn ($user = null) => $this->flushSession()->actingAs($user ?? $this->owner);
    $this->customer = '01KBDA0000000000000000C001';
    Pull::portalCreate($this->company, 'Customer', Pull::payload('Customer', $this->customer, ['name' => 'Grand Hotel', 'creditLimit' => 500]));
    $this->account = ['customerId' => $this->customer, 'kind' => 'hotel', 'priceListId' => null, 'invoiceDayOfMonth' => 1, 'paymentTermsDays' => 30, 'agentCommissionPercent' => '10', 'poRequired' => true, 'contactName' => 'Linen manager', 'invoiceEmail' => 'accounts@grand.test', 'isActive' => true];
    // Two price-list items, made the way the portal makes them.
    DB::table('vat_rates')->insert(['id' => '01KBDA0000000000000000V001', 'company_id' => $this->company->id, 'name' => 'Standard', 'code' => 'A', 'percentage' => '20', 'treatment' => 'apply', 'is_default' => true, 'is_zero_valued' => false, 'effective_from' => '2020-01-01 00:00:00', 'row_version' => 1, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);
    foreach (['Suit' => 'dryClean', 'Duvet' => 'household'] as $name => $service) {
        ($this->as)()->post('/app/dry-cleaning/price-list/items', ['name' => $name, 'service' => $service, 'piecesPerItem' => 1, 'price' => '12.00', 'turnaroundDays' => 2, 'pricedBy' => 'piece'])->assertSessionHasNoErrors();
    }
    $this->items = Product::withoutCompanyScope()->pluck('id', 'name')->all();
});

test('an account is one per customer, takes a commission only as an agent, and reaches the dry cleaner\'s till', function () {
    ($this->as)()->post('/app/dry-cleaning/accounts', $this->account)->assertRedirect()->assertSessionHasNoErrors();
    ($this->as)()->post('/app/dry-cleaning/accounts', $this->account)->assertSessionHasErrors(['customerId' => 'Grand Hotel already has an account.']);

    $row = DryCleanAccount::withoutCompanyScope()->firstOrFail();
    expect([$row->getAttribute('kind')->value, (string) $row->agent_commission_percent, (bool) $row->po_required, $row->invoice_day_of_month])->toBe(['hotel', '0.0000', true, 1]);

    ($this->as)()->put("/app/dry-cleaning/accounts/{$row->id}", [...$this->account, 'kind' => 'agent', 'agentCommissionPercent' => '12.5'])->assertSessionHasNoErrors();
    expect([(string) $row->refresh()->agent_commission_percent, $row->row_version])->toBe(['12.5000', 2]);

    $reply = $this->sync->pull(0)->assertOk();
    expect(ContractSchema::pullErrors($reply->json()))->toBe([])
        ->and(array_column(Pull::changes($reply), 'entity'))->toContain('DryCleanAccount')
        ->and(array_column(Pull::changes($this->sync->pull(0, bradford: true)), 'entity'))->not->toContain('DryCleanAccount');
});

test('the till\'s limits and the customer are checked', function () {
    ($this->as)()->post('/app/dry-cleaning/accounts', [...$this->account, 'invoiceDayOfMonth' => 29, 'paymentTermsDays' => 121, 'agentCommissionPercent' => '101', 'invoiceEmail' => 'not-an-email', 'kind' => 'friend'])
        ->assertSessionHasErrors(['invoiceDayOfMonth', 'paymentTermsDays', 'agentCommissionPercent', 'invoiceEmail', 'kind']);
    ($this->as)()->post('/app/dry-cleaning/accounts', [...$this->account, 'customerId' => '01KBDA0000000000000000C999'])->assertSessionHasErrors('customerId');
    ($this->as)()->post('/app/dry-cleaning/accounts', [...$this->account, 'priceListId' => '01KBDA0000000000000000L999'])->assertSessionHasErrors('priceListId');

    expect(DryCleanAccount::withoutCompanyScope()->count())->toBe(0);
});

test('a price list keeps one price per item; a price taken off is removed on the tills too', function () {
    ($this->as)()->post('/app/dry-cleaning/account-price-lists', ['name' => 'Hotels', 'notes' => 'Trade rates', 'isActive' => true, 'prices' => [
        ['productId' => $this->items['Suit'], 'price' => '9.00', 'expressPrice' => '12.00'],
        ['productId' => $this->items['Duvet'], 'price' => '15.00', 'expressPrice' => null],
    ]])->assertSessionHasNoErrors();
    $list = DryCleanAccountPriceList::withoutCompanyScope()->firstOrFail();
    $since = (int) collect(Pull::changes($this->sync->pull(0)))->max('version');

    ($this->as)()->put("/app/dry-cleaning/account-price-lists/{$list->id}", ['name' => 'Hotels', 'notes' => 'Trade rates', 'isActive' => true, 'prices' => [
        ['productId' => $this->items['Suit'], 'price' => '9.50', 'expressPrice' => '12.00'],
    ]])->assertSessionHasNoErrors();

    expect(DryCleanAccountPrice::withoutCompanyScope()->pluck('price', 'product_id')->all())->toBe([$this->items['Suit'] => '9.50'])
        ->and(DryCleanAccountPrice::withoutCompanyScope()->onlyTrashed()->pluck('product_id')->all())->toBe([$this->items['Duvet']]);

    $changes = Pull::changes($this->sync->pull($since));
    $prices = collect($changes)->where('entity', 'DryCleanAccountPrice');
    expect($prices->firstWhere('entityId', DryCleanAccountPrice::withoutCompanyScope()->onlyTrashed()->value('id'))['op'])->toBe('D')
        ->and($prices->first(fn ($c) => $c['op'] !== 'D')['payload']['price'])->toEqual(9.5);

    ($this->as)()->put("/app/dry-cleaning/account-price-lists/{$list->id}", ['name' => 'Hotels', 'prices' => [
        ['productId' => $this->items['Suit'], 'price' => '9.50'], ['productId' => $this->items['Suit'], 'price' => '9.00'],
    ]])->assertSessionHasErrors('prices.1.productId');
});

test('invoices are the shops\' own, with what the ledger says was paid', function () {
    F::row('dry_clean_account_invoices', $this->company, $this->sync->leeds, ['customer_id' => $this->customer, 'number' => 'INV-LDS-0001', 'issued_at' => '2026-12-01 09:00:00', 'net' => '100.00', 'vat' => '20.00', 'gross' => '120.00', 'status' => 'issued']);
    F::row('customer_transactions', $this->company, $this->sync->leeds, ['customer_id' => $this->customer, 'type' => 'payment', 'amount' => '-50.00', 'note' => 'INV-LDS-0001', 'at' => '2026-12-01 12:00:00']);
    F::row('customer_transactions', $this->company, $this->sync->leeds, ['customer_id' => $this->customer, 'type' => 'payment', 'amount' => '-5.00', 'note' => 'Something else', 'at' => '2026-12-01 12:00:00']);

    ($this->as)()->get('/app/dry-cleaning/accounts')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('app/drycleaning/accounts')
        ->where('invoices.data.0.number', 'INV-LDS-0001')
        ->where('invoices.data.0.paid', '50.00')
        ->where('invoices.data.0.customerName', 'Grand Hotel'));
});

test('a one-shop manager and staff may not change accounts', function () {
    ($this->as)(F::member($this->company, CompanyRole::Manager, $this->sync->leeds))->post('/app/dry-cleaning/accounts', $this->account)->assertForbidden();
    ($this->as)(F::member($this->company, CompanyRole::Staff))->get('/app/dry-cleaning/accounts')->assertForbidden();

    expect(DryCleanAccount::withoutCompanyScope()->count())->toBe(0);
});
