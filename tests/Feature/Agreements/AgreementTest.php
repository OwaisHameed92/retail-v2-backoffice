<?php

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Agreements\Actions\RemindAgreements;
use App\Domain\Agreements\Actions\SendAgreement;
use App\Domain\Agreements\Models\Agreement;
use App\Domain\Mail\Mailables\AgreementRequestMail;
use App\Domain\Mail\Mailables\AgreementSignedMail;
use App\Domain\Shared\Models\AuditLog;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestHelpers;
use Tests\Feature\Licensing\LicensingTestHelpers;
use Tests\Feature\Tenants\TenantTestHelpers;

uses(TenantTestHelpers::class, LicensingTestHelpers::class, BillingTestHelpers::class);

/* Customer agreement (owner 2026-12-13): emailed on set-up, signed from a link, PDF copy, reminders, never blocking. */
beforeEach(function () {
    $this->withoutVite();
    Mail::fake();
    $this->atLondon('2026-12-13 10:00');
    config(['agreements.enabled' => true, 'sspos.staff_email' => 'staff@switch.test']);
});

/** The token of the latest agreement email to this address. */
function agreementToken(string $email): string
{
    $mail = Mail::queued(AgreementRequestMail::class, fn (AgreementRequestMail $m) => $m->hasTo($email))->last();
    expect($mail)->not->toBeNull();

    return basename($mail->data->url);
}

test('a new business is sent the agreement with the terms as they are and its own details', function () {
    $company = $this->tenant('Khan Mini Mart');
    $owner = $this->ownerOf($company);
    $agreement = Agreement::query()->where('company_id', $company->id)->sole();

    Mail::assertQueued(AgreementRequestMail::class, fn (AgreementRequestMail $m) => $m->hasTo($owner->email) && $m->data->reminder === 0
        && $m->subjectLine() === 'Please sign your customer agreement');

    expect($agreement->email)->toBe($owner->email)
        ->and($agreement->terms_hash)->toBe(hash('sha256', $agreement->terms))
        ->and($agreement->terms)->toContain('Customer agreement and terms of service')->not->toContain('{{supplier_name}}')
        ->and($agreement->details[0])->toBe(['label' => 'Business', 'value' => 'Khan Mini Mart'])
        ->and(array_column($agreement->details, 'label'))->toBe(['Business', 'Account holder', 'Email', 'Tills', 'Agreement sent'])
        ->and($agreement->detail('Tills'))->toBe('2')
        ->and($agreement->signed_at)->toBeNull()
        ->and(Agreement::findByToken(agreementToken($owner->email))?->id)->toBe($agreement->id)
        ->and(AuditLog::query()->where('action', 'agreement.sent')->count())->toBe(1);
});

test('nothing is sent on set-up while agreements are switched off', function () {
    config(['agreements.enabled' => false]);
    $company = $this->tenant('Khan Mini Mart');

    expect(Agreement::query()->where('company_id', $company->id)->exists())->toBeFalse();
    Mail::assertNotQueued(AgreementRequestMail::class);
});

test('the owner reads and signs from the link; the signer and staff get the PDF; signing again changes nothing', function () {
    $company = $this->tenant('Khan Mini Mart');
    $owner = $this->ownerOf($company);
    $token = agreementToken($owner->email);

    $this->get(route('agreement.show', $token))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('agreement/show')
            ->where('agreement.signedAt', null)
            ->where('agreement.html', fn (string $html) => str_contains($html, 'Customer agreement and terms of service'))
            ->where('agreement.details.0', ['label' => 'Business', 'value' => 'Khan Mini Mart']));

    $this->post(route('agreement.sign', $token), ['name' => '', 'agree' => false])->assertSessionHasErrors(['name', 'agree']);
    expect(Agreement::query()->sole()->signed_at)->toBeNull();

    $this->withHeaders(['User-Agent' => 'TestBrowser/1.0'])
        ->post(route('agreement.sign', $token), ['name' => 'Aisha Khan', 'agree' => true])
        ->assertRedirect(route('agreement.show', $token));

    $agreement = Agreement::query()->sole();
    expect($agreement->signed_at?->toDateTimeString())->toBe('2026-12-13 10:00:00')
        ->and($agreement->signed_name)->toBe('Aisha Khan')
        ->and($agreement->signed_ip)->toBe('127.0.0.1')
        ->and($agreement->signed_user_agent)->toBe('TestBrowser/1.0')
        ->and(AuditLog::query()->where('action', 'agreement.signed')->count())->toBe(1);

    Mail::assertQueued(AgreementSignedMail::class, fn (AgreementSignedMail $m) => $m->hasTo($owner->email) && ! $m->data->staffCopy);
    Mail::assertQueued(AgreementSignedMail::class, fn (AgreementSignedMail $m) => $m->hasTo('staff@switch.test') && $m->data->staffCopy);
    $attachment = Mail::queued(AgreementSignedMail::class)->first()->attachments()[0];
    expect($attachment)->not->toBeNull();

    $this->travel(1)->hours();
    $this->post(route('agreement.sign', $token), ['name' => 'Someone Else', 'agree' => true]);
    expect(Agreement::query()->sole()->signed_name)->toBe('Aisha Khan');
    Mail::assertQueuedCount(4); // request + 2 signed copies (+ the welcome email); nothing more

    $this->get(route('agreement.pdf', $token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('agreement.show', $token))->assertInertia(fn (AssertableInertia $page) => $page->where('agreement.signedName', 'Aisha Khan'));
});

test('an unknown link shows the "no longer works" page and cannot sign', function () {
    $token = str_repeat('a', 48);

    $this->get(route('agreement.show', $token))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('agreement', null));
    $this->post(route('agreement.sign', $token), ['name' => 'X Y', 'agree' => true])->assertNotFound();
    $this->get(route('agreement.pdf', $token))->assertNotFound();
});

test('reminders go after 3 days, then weekly, at most 4, each with a new link; signed or suspended businesses get none', function () {
    $company = $this->tenant('Khan Mini Mart');
    $owner = $this->ownerOf($company);
    $first = agreementToken($owner->email);
    $remind = app(RemindAgreements::class);

    $this->travel(2)->days();
    expect($remind->handle())->toBe(0);

    $this->travel(1)->days();
    expect($remind->handle())->toBe(1)
        ->and(Agreement::findByToken($first))->toBeNull(); // the old link stops working
    $second = agreementToken($owner->email);
    expect(Agreement::findByToken($second))->not->toBeNull();
    Mail::assertQueued(AgreementRequestMail::class, fn (AgreementRequestMail $m) => $m->data->reminder === 1 && str_starts_with($m->subjectLine(), 'Reminder'));

    expect($remind->handle())->toBe(0); // not again the same day
    foreach (range(1, 5) as $week) {
        $this->travel(7)->days();
        $remind->handle();
    }
    expect(Agreement::query()->sole()->reminders_sent)->toBe(4);

    // Another business, suspended: no reminder.
    $other = $this->tenant('Stoney Mini Mart', 1, 'STN');
    $other->forceFill(['status' => CompanyStatus::Suspended])->save();
    $this->travel(4)->days();
    expect($remind->handle())->toBe(0);
});

test('the business page shows the agreement and staff can send it again; a signed business is refused', function () {
    $company = $this->tenant('Khan Mini Mart');
    $owner = $this->ownerOf($company);
    $admin = $this->admin();

    $this->actingAs($admin, 'admin')->get(route('admin.tenants.show', [$company, 'tab' => 'emails']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('emails.agreement.email', $owner->email)->where('emails.agreement.signedAt', null));

    $old = agreementToken($owner->email);
    $this->actingAs($admin, 'admin')->post(route('admin.tenants.agreement.send', $company))->assertSessionHas('success');
    expect(Agreement::query()->where('company_id', $company->id)->count())->toBe(1)
        ->and(Agreement::findByToken($old))->toBeNull();

    $this->actingAs($admin, 'admin')->get(route('admin.tenants.agreement.pdf', $company))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $this->post(route('agreement.sign', agreementToken($owner->email)), ['name' => 'Aisha Khan', 'agree' => true]);
    $this->actingAs($admin, 'admin')->post(route('admin.tenants.agreement.send', $company))->assertSessionHasErrors('agreement');
    expect(fn () => app(SendAgreement::class)->handle(Company::query()->findOrFail($company->id)))->toThrow(ValidationException::class);

    $support = $this->admin(AdminRole::Support);
    $this->actingAs($support, 'admin')->post(route('admin.tenants.agreement.send', $company))->assertForbidden();
});

test('the public terms page shows the supplier details, not the placeholders', function () {
    config(['agreements.supplier.name' => 'Example Supplier Ltd']);

    $this->get(route('legal', 'terms'))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('html', fn (string $html) => str_contains($html, 'Example Supplier Ltd') && ! str_contains($html, '{{')));
});
