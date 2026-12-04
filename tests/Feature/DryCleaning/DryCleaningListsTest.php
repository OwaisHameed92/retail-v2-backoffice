<?php

use App\Domain\Tenancy\Enums\CompanyRole;
use App\Domain\TillData\Models\DryCleanCompensationBand;
use App\Domain\TillData\Models\DryCleanCustomerPrefs;
use Illuminate\Support\Facades\DB;
use Tests\Feature\DryCleaning\DryCleaningFixtures as F;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Support\ContractSchema;

/*
 * Dry Cleaner D3 (PORTAL-ADMIN §3.8, §3.9): the compensation table (no overlapping ages, saving confirms examples) and a
 * customer's standing preferences, both hub-owned and pulled by the dry cleaner's till.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(F::NOW);
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->sync->push([Rows::switchOn(1)])->assertOk();
    $this->owner = F::member($this->company, CompanyRole::Owner);
    $this->as = fn ($user = null) => $this->flushSession()->actingAs($user ?? $this->owner);
});

test('the compensation table is saved whole: examples confirmed, a removed row taken off the tills', function () {
    // The till's "Load example values" pushed two rows.
    $this->sync->push([
        Rows::envelope('DryCleanCompensationBand', Rows::id('DryCleanCompensationBand', 1), 2, ['ageFromMonths' => 0, 'ageToMonths' => 12, 'percent' => 80, 'isExample' => true]),
        Rows::envelope('DryCleanCompensationBand', Rows::id('DryCleanCompensationBand', 2), 3, ['ageFromMonths' => 12, 'ageToMonths' => 24, 'percent' => 60, 'isExample' => true]),
    ])->assertOk();
    $since = (int) collect(Pull::changes($this->sync->pull(0)))->max('version');

    ($this->as)()->put('/app/dry-cleaning/compensation', ['bands' => [
        ['id' => Rows::id('DryCleanCompensationBand', 1), 'from' => 0, 'to' => 12, 'percent' => '75', 'note' => 'First year'],
        ['id' => null, 'from' => 12, 'to' => 36, 'percent' => '40', 'note' => ''],
    ]])->assertRedirect()->assertSessionHas('success');

    expect(DryCleanCompensationBand::withoutCompanyScope()->orderBy('age_from_months')->get()->map(fn ($b) => [$b->age_from_months, $b->age_to_months, (string) $b->percent, (bool) $b->is_example])->all())
        ->toBe([[0, 12, '75.0000', false], [12, 36, '40.0000', false]])
        ->and(DryCleanCompensationBand::withoutCompanyScope()->onlyTrashed()->pluck('id')->all())->toBe([Rows::id('DryCleanCompensationBand', 2)]);

    $reply = $this->sync->pull($since);
    expect(ContractSchema::pullErrors($reply->json()))->toBe([])
        ->and(collect(Pull::changes($reply))->where('entity', 'DryCleanCompensationBand')->pluck('op')->sort()->values()->all())->toContain('D');
});

test('two rows may touch but never cover the same age', function () {
    ($this->as)()->put('/app/dry-cleaning/compensation', ['bands' => [
        ['from' => 0, 'to' => 12, 'percent' => '80'], ['from' => 6, 'to' => 18, 'percent' => '50'],
    ]])->assertSessionHasErrors('bands');
    ($this->as)()->put('/app/dry-cleaning/compensation', ['bands' => [['from' => 12, 'to' => 12, 'percent' => '80']]])->assertSessionHasErrors('bands.0.to');
    ($this->as)()->put('/app/dry-cleaning/compensation', ['bands' => [['from' => 0, 'to' => 12, 'percent' => '101']]])->assertSessionHasErrors('bands.0.percent');

    expect(DryCleanCompensationBand::withoutCompanyScope()->count())->toBe(0);
});

test('a customer\'s preferences are saved once per customer and reach the dry cleaner\'s till', function () {
    $customer = '01KBDA0000000000000000C001';
    Pull::portalCreate($this->company, 'Customer', Pull::payload('Customer', $customer, ['name' => 'Grand Hotel']));

    ($this->as)()->put("/app/dry-cleaning/customers/{$customer}/preferences", ['starch' => 'light', 'finish' => 'hanger', 'crease' => 'noCrease', 'note' => 'Back entrance'])->assertSessionHas('success');
    ($this->as)()->put("/app/dry-cleaning/customers/{$customer}/preferences", ['starch' => 'heavy', 'finish' => 'hanger', 'crease' => 'noCrease', 'note' => 'Back entrance'])->assertSessionHas('success');
    ($this->as)()->put("/app/dry-cleaning/customers/{$customer}/preferences", ['starch' => 'extra', 'finish' => 'box', 'crease' => 'x'])->assertSessionHasErrors(['starch', 'finish', 'crease']);

    $prefs = DryCleanCustomerPrefs::withoutCompanyScope()->get();
    expect($prefs)->toHaveCount(1)
        ->and([$prefs[0]->getAttribute('starch')->value, $prefs[0]->standing_note, $prefs[0]->row_version])->toBe(['heavy', 'Back entrance', 2]);

    $reply = $this->sync->pull(0);
    expect(ContractSchema::pullErrors($reply->json()))->toBe([])
        ->and(array_column(Pull::changes($reply), 'entity'))->toContain('DryCleanCustomerPrefs')
        ->and(array_column(Pull::changes($this->sync->pull(0, bradford: true)), 'entity'))->not->toContain('DryCleanCustomerPrefs');

    // A one-shop manager looks, never changes a company-wide row.
    ($this->as)(F::member($this->company, CompanyRole::Manager, $this->sync->leeds))->put("/app/dry-cleaning/customers/{$customer}/preferences", ['starch' => 'none', 'finish' => 'folded', 'crease' => 'crease'])->assertForbidden();
    expect(DB::table('dry_clean_customer_prefs')->value('starch'))->toBe('heavy');
});
