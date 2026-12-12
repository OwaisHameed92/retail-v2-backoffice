<?php

namespace App\Domain\Agreements\Actions;

use App\Domain\Agreements\Models\Agreement;
use App\Domain\Agreements\Support\AgreementTerms;
use App\Domain\Mail\Data\AgreementRequestData;
use App\Domain\Mail\Mailables\AgreementRequestMail;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Tenancy\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Emails a business's owner a link to read and sign the customer agreement (owner 2026-12-13): on set-up, or from
 * the business page. Each send is a fresh agreement with the terms as they are now and a new link; an older unsigned
 * one stops working (its link is replaced). A business that has signed is refused: it already has its agreement.
 */
final class SendAgreement
{
    public function __construct(
        private readonly AgreementTerms $terms,
        private readonly RecordAudit $audit,
        private readonly DiscardStaleAgreementEmails $discardStale,
    ) {}

    /** @throws ValidationException when the business has signed, or has no active owner with an email */
    public function handle(Company $company, ?User $owner = null): Agreement
    {
        if (Agreement::query()->where('company_id', $company->id)->whereNotNull('signed_at')->exists()) {
            throw ValidationException::withMessages(['agreement' => "{$company->name} has already signed its agreement."]);
        }

        $owner ??= $company->owners()->orderBy('users.id')->first();

        if (! $owner instanceof User || trim((string) $owner->email) === '') {
            throw ValidationException::withMessages(['agreement' => "{$company->name} has no active owner to send the agreement to."]);
        }

        $token = Str::random(48);
        $terms = $this->terms->markdown();

        $agreement = DB::transaction(function () use ($company, $owner, $token, $terms) {
            Agreement::query()->where('company_id', $company->id)->unsigned()->delete();

            $agreement = Agreement::query()->create([
                'company_id' => $company->id,
                'user_id' => $owner->id,
                'email' => $owner->email,
                'name' => $owner->name,
                'terms' => $terms,
                'terms_hash' => hash('sha256', $terms),
                'details' => $this->terms->details($company, $owner),
                'token_hash' => Agreement::hashToken($token),
                'sent_at' => now(),
            ]);

            $this->audit->handle('agreement.sent', $agreement, null, null, ['business' => $company->name, 'to' => $owner->email], companyId: $company->id);

            return $agreement;
        });

        $this->discardStale->handle($company->id);

        Mail::to($owner->email)->queue(new AgreementRequestMail(new AgreementRequestData(
            businessName: $company->name,
            recipientName: $owner->name,
            url: Agreement::url($token),
            companyId: $company->id,
        )));

        return $agreement;
    }
}
