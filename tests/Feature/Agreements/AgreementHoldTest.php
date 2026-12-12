<?php

use App\Domain\Agreements\Actions\RemindAgreements;
use App\Domain\Agreements\Actions\SendAgreement;
use App\Domain\Mail\Actions\UpdateEmailSettings;
use App\Domain\Mail\Enums\EmailCategory;
use App\Domain\Mail\Models\HeldEmail;
use App\Domain\Tenancy\Models\Company;
use Inertia\Testing\AssertableInertia;
use Tests\Feature\Billing\BillingTestHelpers;
use Tests\Feature\Licensing\LicensingTestHelpers;
use Tests\Feature\Tenants\TenantTestHelpers;

uses(TenantTestHelpers::class, LicensingTestHelpers::class, BillingTestHelpers::class);

/*
 * The customer agreement with emails held for an admin (P11): the set-up email waits like the welcome email, an
 * admin's own send goes straight away, and a new link discards the held copies whose links no longer work.
 */
beforeEach(function () {
    $this->withoutVite();
    config(['mail.default' => 'array', 'agreements.enabled' => true]);
    $this->atLondon('2026-12-13 10:00');
    app(UpdateEmailSettings::class)->handle(array_fill_keys(EmailCategory::values(), false));
});

/** @return list<string> "to: subject" of every message the array mailer sent */
function agreementMailSent(): array
{
    return collect(app('mail.manager')->mailer('array')->getSymfonyTransport()->messages())
        ->map(fn ($message) => $message->getEnvelope()->getRecipients()[0]->getAddress().': '.$message->getOriginalMessage()->getSubject())
        ->values()->all();
}

/** @return array<string, int> this business's held agreement emails, counted by status */
function heldAgreementEmails(Company $company): array
{
    return HeldEmail::query()->where('company_id', $company->id)->where('template', 'agreement-request')
        ->pluck('status')->countBy()->sortKeys()->all();
}

test('held on set-up and shown as not sent; the admin\'s send goes straight away and discards the held copy', function () {
    $company = $this->tenant('Khan Mini Mart');
    $owner = $this->ownerOf($company);
    $admin = $this->admin();

    expect(heldAgreementEmails($company))->toBe([HeldEmail::HELD => 1])
        ->and(agreementMailSent())->not->toContain($owner->email.': Please sign your customer agreement');

    $this->actingAs($admin, 'admin')->get(route('admin.tenants.show', [$company, 'tab' => 'emails']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('emails.agreement.held', true));

    $this->actingAs($admin, 'admin')->post(route('admin.tenants.agreement.send', $company))->assertSessionHas('success');

    expect(agreementMailSent())->toContain($owner->email.': Please sign your customer agreement')
        ->and(heldAgreementEmails($company))->toBe([HeldEmail::DISCARDED => 1]);

    $this->actingAs($admin, 'admin')->get(route('admin.tenants.show', [$company, 'tab' => 'emails']))->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('emails.agreement.held', false));
});

test('a reminder discards the held earlier email, so only the working link waits', function () {
    $company = $this->tenant('Khan Mini Mart');
    app(SendAgreement::class)->handle(Company::query()->findOrFail($company->id));

    expect(heldAgreementEmails($company))->toBe([HeldEmail::DISCARDED => 1, HeldEmail::HELD => 1]);

    $this->travel(3)->days();
    expect(app(RemindAgreements::class)->handle())->toBe(1)
        ->and(heldAgreementEmails($company))->toBe([HeldEmail::DISCARDED => 2, HeldEmail::HELD => 1]);
});
