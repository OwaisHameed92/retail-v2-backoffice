<?php

use App\Domain\DryCleaning\Support\DryCleanerSettings;
use App\Domain\Tenancy\Enums\CompanyRole;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\DryCleaning\DryCleaningFixtures as F;
use Tests\Feature\Sync\DryCleanerRows as Rows;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Support\ContractSchema;

/*
 * Dry Cleaner D3 (PORTAL-ADMIN §3.3): each dry cleaner shop's own settings, read from the pack's settings.json, checked
 * against its limits, written at branch scope and pulled by that shop's till only.
 */

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(F::NOW);
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    $this->sync->push([Rows::switchOn(1)])->assertOk();   // Leeds is a dry cleaner; Bradford a grocery
    $this->owner = F::member($this->company, CompanyRole::Owner);
    $this->as = fn ($user = null) => $this->flushSession()->actingAs($user ?? $this->owner);
    $this->stored = fn () => DB::table('till_settings')->where('setting_key', 'like', 'drycleaner.%')->pluck('value', 'setting_key')->all();
});

test('the form is the pack\'s list with its defaults, grouped as the till groups it', function () {
    ($this->as)()->get('/app/dry-cleaning/settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('app/drycleaning/settings')
        ->where('shop', $this->sync->leeds->id)
        ->where('switchedOn', true)
        ->where('packVersion', '2026-12-02')
        ->where('groups', fn ($groups) => collect($groups)->pluck('title')->all() === array_keys(DryCleanerSettings::GROUPS)
            && collect($groups)->flatMap(fn ($g) => $g['settings'])->count() === 23
            && collect($groups)->flatMap(fn ($g) => $g['settings'])->firstWhere('key', 'drycleaner.uncollected_days')['value'] === '90'));
});

test('saving writes only what changed, at the shop\'s scope, and only that shop\'s till pulls it', function () {
    ($this->as)()->put("/app/dry-cleaning/settings/{$this->sync->leeds->id}", ['values' => [
        'drycleaner.uncollected_days' => '120', 'drycleaner.ready_time' => '17:30', 'drycleaner.same_day' => true,
        'drycleaner.closed_days' => 'Sun,Mon', 'drycleaner.reminder_days' => '21, 7,7', 'drycleaner.declared_value_prompt' => '300',
        'drycleaner.turnaround_days' => '2',   // the default: not written
        'drycleaner.service_turnaround_days' => 'Laundry=1,DryClean=3',
    ]])->assertRedirect()->assertSessionHas('success', 'Saved 7 settings. This shop\'s tills get them at their next sync.');

    expect(($this->stored)())->toEqualCanonicalizing([
        'drycleaner.uncollected_days' => '120', 'drycleaner.ready_time' => '17:30', 'drycleaner.same_day' => 'true',
        'drycleaner.closed_days' => 'Mon,Sun', 'drycleaner.reminder_days' => '7,21', 'drycleaner.declared_value_prompt' => '300.00',
        'drycleaner.service_turnaround_days' => 'DryClean=3,Laundry=1',
    ])
        ->and(DB::table('till_settings')->where('setting_key', 'like', 'drycleaner.%')->pluck('scope_id')->unique()->all())->toBe([$this->sync->leeds->id])
        ->and(DB::table('audit_logs')->where('action', 'drycleaning.settings_saved')->count())->toBe(1);

    $leeds = $this->sync->pull(0)->assertOk();
    expect(ContractSchema::pullErrors($leeds->json()))->toBe([])
        ->and(collect(Pull::changes($leeds))->where('entity', 'Setting')->pluck('payload.key')->filter(fn ($k) => str_starts_with($k, 'drycleaner.'))->count())->toBe(7)
        ->and(collect(Pull::changes($this->sync->pull(0, bradford: true)))->where('entity', 'Setting')->pluck('payload.key')->filter(fn ($k) => str_starts_with($k, 'drycleaner.'))->all())->toBe([]);

    // The same values again: nothing to save.
    ($this->as)()->put("/app/dry-cleaning/settings/{$this->sync->leeds->id}", ['values' => ['drycleaner.uncollected_days' => '120']])
        ->assertSessionHas('success', 'Nothing to save: no changes.');
});

test('a value outside the till\'s limits is refused and nothing is written', function (string $key, mixed $value) {
    ($this->as)()->put("/app/dry-cleaning/settings/{$this->sync->leeds->id}", ['values' => ['drycleaner.tag_copies' => '2', $key => $value]])
        ->assertSessionHasErrors("values.{$key}");

    expect(($this->stored)())->toBe([]);
})->with([
    'too few uncollected days' => ['drycleaner.uncollected_days', '13'],
    'not a whole number' => ['drycleaner.first_ticket_number', '1001.5'],
    'every day closed' => ['drycleaner.closed_days', 'Mon,Tue,Wed,Thu,Fri,Sat,Sun'],
    'a day the till does not know' => ['drycleaner.closed_days', 'Funday'],
    'a time out of range' => ['drycleaner.ready_time', '25:00'],
    'a service twice' => ['drycleaner.service_turnaround_days', 'Laundry=1,Laundry=2'],
    'too many service days' => ['drycleaner.service_turnaround_days', 'Laundry=61'],
    'uncollected terms without the days' => ['drycleaner.terms.uncollected', 'Please collect soon.'],
    'a reminder of 0 days' => ['drycleaner.reminder_days', '0,7'],
    'the shop type' => ['vertical.drycleaner', 'false'],
]);

test('who may change them: a one-shop manager their own dry cleaner only; staff and a grocery never', function () {
    $leedsManager = F::member($this->company, CompanyRole::Manager, $this->sync->leeds);
    ($this->as)($leedsManager)->put("/app/dry-cleaning/settings/{$this->sync->leeds->id}", ['values' => ['drycleaner.tag_copies' => '2']])->assertRedirect()->assertSessionHasNoErrors();
    ($this->as)($leedsManager)->put("/app/dry-cleaning/settings/{$this->sync->bradford->id}", ['values' => ['drycleaner.tag_copies' => '3']])->assertNotFound();
    ($this->as)()->put("/app/dry-cleaning/settings/{$this->sync->bradford->id}", ['values' => ['drycleaner.tag_copies' => '3']])->assertNotFound();
    ($this->as)(F::member($this->company, CompanyRole::Staff))->put("/app/dry-cleaning/settings/{$this->sync->leeds->id}", ['values' => ['drycleaner.tag_copies' => '3']])->assertForbidden();

    expect(($this->stored)())->toBe(['drycleaner.tag_copies' => '2']);
});
