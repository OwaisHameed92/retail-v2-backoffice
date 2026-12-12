<?php

namespace App\Domain\Agreements\Actions;

use App\Domain\Agreements\Models\Agreement;
use App\Domain\Mail\Data\AgreementSignedData;
use App\Domain\Mail\Mailables\AgreementSignedMail;
use App\Domain\Shared\Actions\RecordAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Records the signature (owner 2026-12-13): the typed name, the time, IP and browser. The text signed is the one
 * already stored on the agreement. The signer gets the signed PDF, and our staff address a copy. Signing twice is a
 * no-op (the first signature stands).
 */
final class SignAgreement
{
    public function __construct(private readonly RecordAudit $audit) {}

    public function handle(Agreement $agreement, string $name, ?string $ip, ?string $userAgent): Agreement
    {
        $signed = DB::transaction(function () use ($agreement, $name, $ip, $userAgent) {
            $locked = Agreement::query()->whereKey($agreement->id)->lockForUpdate()->firstOrFail();

            if ($locked->isSigned()) {
                return null;
            }

            $locked->forceFill([
                'signed_at' => now(),
                'signed_name' => mb_substr(trim($name), 0, 120),
                'signed_ip' => $ip === null ? null : mb_substr($ip, 0, 45),
                'signed_user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 500),
            ])->save();

            $this->audit->handle('agreement.signed', $locked, null, null, [
                'business' => $locked->details['Business'] ?? null,
                'signed_by' => $locked->signed_name,
                'terms_hash' => $locked->terms_hash,
            ], companyId: $locked->company_id);

            return $locked;
        });

        if ($signed === null) {
            return $agreement->refresh();
        }

        $mail = fn (bool $staff) => new AgreementSignedMail(new AgreementSignedData(
            businessName: (string) ($signed->details['Business'] ?? ''),
            recipientName: $signed->name,
            signedName: (string) $signed->signed_name,
            signedAt: $signed->signed_at ?? now(),
            agreementId: $signed->id,
            staffCopy: $staff,
            companyId: $signed->company_id,
        ));

        Mail::to($signed->email)->queue($mail(false));
        Mail::to((string) config('sspos.staff_email'))->queue($mail(true));

        return $signed;
    }
}
