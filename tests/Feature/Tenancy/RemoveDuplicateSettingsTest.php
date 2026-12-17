<?php

use App\Domain\Shared\Models\AuditLog;
use App\Domain\Shared\Support\Ulid;
use App\Domain\Tenancy\Actions\RemoveDuplicateSettings;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Handheld\HandheldFixtures as H;
use Tests\Feature\Purchasing\PurchasingFixtures as F;
use Tests\Feature\Sync\PullTestHelpers as Pull;
use Tests\Feature\Sync\SyncApiFixtures;
use Tests\Feature\TillData\TillFixtures;

/*
 * The old copy of a business's till settings (owner 2026-12-16): after a till is set up again it sends its own VAT
 * rates, payment types, roles, "Manager" user… with new ids, so the portal holds two of each. The old, unused copy
 * goes (soft delete, sent to the tills); anything in use stays.
 */

beforeEach(function () {
    $this->travelTo('2026-12-16 09:00:00');
    $this->sync = new SyncApiFixtures($this);
    $this->company = $this->sync->company;
    F::catalogue($this->company);   // VAT_STD (used by Cola) and VAT_ZERO (used by Water), made "now"
    $old = ['created_at' => '2026-12-04 13:28:55'];
    $new = ['created_at' => '2026-12-10 14:45:55'];

    $this->oldStandard = Pull::portalCreate($this->company, 'VatRate', [...TillFixtures::sample('entities/VatRate.json'), 'id' => Ulid::new()], $old)->id;
    $this->oldZero = Pull::portalCreate($this->company, 'VatRate', [...TillFixtures::sample('entities/VatRate.json'), 'id' => Ulid::new(), 'name' => 'Zero', 'percentage' => 0.0], $old)->id;
    DB::table('products')->where('id', F::WATER)->update(['vat_rate_id' => $this->oldZero]);   // the old Zero is in use

    $type = fn (string $name, array $at) => Pull::portalCreate($this->company, 'PaymentType', Pull::payload('PaymentType', Ulid::new(), ['name' => $name, 'isCash' => $name === 'Cash', 'isActive' => true]), $at)->id;
    $this->oldCash = $type('Cash', $old);
    $this->newCash = $type('Cash', $new);
    $this->oldCard = $type('Card', $old);
    $this->newCard = $type('Card', $new);
    $this->voucher = $type('Voucher', $old);   // only one: not a duplicate

    // Sale payments are till rows (sync only), so straight into the table.
    $pay = fn (string $typeId) => DB::table('sale_payments')->insert(['id' => Ulid::new(), 'company_id' => $this->company->id, 'branch_id' => $this->sync->leeds->id, 'payment_type_id' => $typeId]);
    $pay($this->newCash);
    $pay($this->oldCard);   // a sale took the old Card: it stays

    // A held cart on the till names the old Standard rate inside its JSON: that keeps it.
    $this->oldReduced = Pull::portalCreate($this->company, 'VatRate', [...TillFixtures::sample('entities/VatRate.json'), 'id' => Ulid::new(), 'name' => 'Reduced', 'percentage' => 5.0], $old)->id;
    Pull::portalCreate($this->company, 'VatRate', [...TillFixtures::sample('entities/VatRate.json'), 'id' => Ulid::new(), 'name' => 'Reduced', 'percentage' => 5.0], $new);
    DB::table('held_orders')->insert(['id' => Ulid::new(), 'company_id' => $this->company->id, 'branch_id' => $this->sync->leeds->id, 'cart_json' => json_encode(['lines' => [['vatRateId' => $this->oldReduced]]])]);

    $role = fn (array $at) => Pull::portalCreate($this->company, 'Role', Pull::payload('Role', Ulid::new(), ['name' => 'Manager']), $at)->id;
    $this->oldRole = $role($old);
    $this->newRole = $role($new);

    foreach ([$this->oldRole, $this->oldRole, $this->newRole] as $i => $roleId) {
        Pull::portalCreate($this->company, 'RolePermission', Pull::payload('RolePermission', Ulid::new(), ['roleId' => $roleId, 'permissionKey' => "perm.{$i}"]), $roleId === $this->oldRole ? $old : $new);
    }

    $this->oldManager = Pull::portalCreate($this->company, 'User', Pull::payload('User', Ulid::new(), ['name' => 'MANAGER', 'roleId' => $this->oldRole]), $old)->id;
    $this->newManager = Pull::portalCreate($this->company, 'User', Pull::payload('User', Ulid::new(), ['name' => 'Manager', 'roleId' => $this->newRole]), $new)->id;

    $this->other = H::otherBusiness()['company'];
    Pull::portalCreate($this->other, 'PaymentType', Pull::payload('PaymentType', Ulid::new(), ['name' => 'Cash', 'isActive' => true]), $old);
    Pull::portalCreate($this->other, 'PaymentType', Pull::payload('PaymentType', Ulid::new(), ['name' => 'Cash', 'isActive' => true]), $new);

    $this->since = $this->sync->pull(0)->json('highestVersion');
});

$live = fn (string $table, string $id) => DB::table($table)->where('id', $id)->whereNull('deleted_at')->exists();

test('the dry run lists each setting shown twice and what happens to each row; nothing changes', function () use ($live) {
    $plan = app(RemoveDuplicateSettings::class)->plan($this->company);
    $action = collect($plan['rows'])->pluck('action', 'id');

    expect($action[$this->oldCash])->toBe('remove')->and($action[$this->newCash])->toBe('keep (newest)')
        ->and($action[$this->oldCard])->toBe('keep (in use: sale_payments.payment_type_id)')
        ->and($action[$this->oldStandard])->toBe('remove')->and($action[$this->oldZero])->toBe('keep (in use: products.vat_rate_id)')
        ->and($action[$this->oldManager])->toBe('remove')->and($action[$this->oldRole])->toBe('remove')
        ->and($action[$this->oldReduced])->toBe('keep (in use: held_orders.cart_json)')
        ->and($action->has($this->voucher))->toBeFalse()
        ->and($plan['remove'])->toBe(['vat_rates' => 1, 'payment_types' => 1, 'till_roles' => 1, 'till_users' => 1, 'till_role_permissions' => 2]);

    expect($live('payment_types', $this->oldCash))->toBeTrue();
});

test('removing takes the old unused copy only (a role with its user and permissions); the tills get the deletes', function () use ($live) {
    $removed = app(RemoveDuplicateSettings::class)->handle($this->company);

    expect($removed)->toBe(['till_role_permissions' => 2, 'vat_rates' => 1, 'payment_types' => 1, 'till_roles' => 1, 'till_users' => 1])
        ->and($live('payment_types', $this->oldCash))->toBeFalse()->and($live('payment_types', $this->newCash))->toBeTrue()
        ->and($live('payment_types', $this->oldCard))->toBeTrue()->and($live('payment_types', $this->newCard))->toBeTrue()
        ->and($live('payment_types', $this->voucher))->toBeTrue()
        ->and($live('vat_rates', $this->oldStandard))->toBeFalse()->and($live('vat_rates', F::VAT_STD))->toBeTrue()
        ->and($live('vat_rates', $this->oldZero))->toBeTrue()->and($live('vat_rates', $this->oldReduced))->toBeTrue()
        ->and($live('till_users', $this->oldManager))->toBeFalse()->and($live('till_users', $this->newManager))->toBeTrue()
        ->and($live('till_roles', $this->oldRole))->toBeFalse()->and($live('till_roles', $this->newRole))->toBeTrue()
        ->and(DB::table('till_role_permissions')->where('role_id', $this->newRole)->whereNull('deleted_at')->count())->toBe(1)
        // Soft deletes: the rows are still there.
        ->and(DB::table('payment_types')->where('id', $this->oldCash)->exists())->toBeTrue()
        // Another business is not touched.
        ->and(DB::table('payment_types')->where('company_id', $this->other->id)->whereNull('deleted_at')->count())->toBe(2);

    $deletes = collect(Pull::summary($this->sync->pull($this->since)))->where(1, 'D')->countBy(0)->sortKeys()->all();
    expect($deletes)->toBe(['PaymentType' => 1, 'Role' => 1, 'RolePermission' => 2, 'User' => 1, 'VatRate' => 1]);

    expect(AuditLog::query()->where('action', 'company.duplicate_settings_removed')->sole()->meta['removed'])->toHaveKey('payment_types', 1)
        ->and(app(RemoveDuplicateSettings::class)->handle($this->company))->toBe([]);
});

test('the command is a dry run without --yes and asks for the exact name', function () use ($live) {
    $this->artisan('tenant:remove-duplicate-settings', ['company' => $this->company->id])
        ->expectsOutputToContain('Dry run: nothing removed.')->assertSuccessful();
    $this->artisan('tenant:remove-duplicate-settings', ['company' => $this->company->id, '--yes' => true])
        ->expectsQuestion("The tills drop these at their next sync. Type the business's exact name to go on", 'Wrong name')
        ->expectsOutputToContain('Name does not match.')->assertFailed();
    expect($live('payment_types', $this->oldCash))->toBeTrue();

    $this->artisan('tenant:remove-duplicate-settings', ['company' => $this->company->id, '--yes' => true])
        ->expectsQuestion("The tills drop these at their next sync. Type the business's exact name to go on", $this->company->name)
        ->expectsOutputToContain('6 old setting rows removed')->assertSuccessful();
    expect($live('payment_types', $this->oldCash))->toBeFalse();

    $this->artisan('tenant:remove-duplicate-settings', ['company' => 'not-an-id'])->assertFailed();
});
