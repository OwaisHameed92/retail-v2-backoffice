<?php

namespace App\Domain\Agreements\Actions;

use App\Domain\Agreements\Models\Agreement;
use App\Domain\Mail\Data\AgreementRequestData;
use App\Domain\Mail\Mailables\AgreementRequestMail;
use App\Domain\Tenancy\Enums\CompanyStatus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Reminds owners who have not signed (owner 2026-12-13: reminders only, nothing is blocked): the first
 * `reminder_after_days` after sending, then every `reminder_every_days`, at most `max_reminders`. A reminder carries
 * a new link (only the token's hash is stored, so the old one cannot be emailed again); the old link stops working.
 * Cancelled or suspended businesses are skipped.
 */
final class RemindAgreements
{
    public function __construct(private readonly DiscardStaleAgreementEmails $discardStale) {}

    /** @return int reminders sent */
    public function handle(): int
    {
        $after = max(1, (int) config('agreements.reminder_after_days', 3));
        $every = max(1, (int) config('agreements.reminder_every_days', 7));
        $max = max(0, (int) config('agreements.max_reminders', 4));
        $sent = 0;

        $due = Agreement::query()->unsigned()->where('reminders_sent', '<', $max)->with('company')
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('reminders_sent', 0)->where('sent_at', '<=', now()->subDays($after)))
                ->orWhere(fn ($q) => $q->where('reminders_sent', '>', 0)->where('last_reminded_at', '<=', now()->subDays($every))))
            ->orderBy('sent_at')->get();

        foreach ($due as $agreement) {
            $company = $agreement->company;

            if ($company === null || in_array($company->status, [CompanyStatus::Cancelled, CompanyStatus::Suspended], true)) {
                continue;
            }

            $token = Str::random(48);
            $agreement->forceFill([
                'token_hash' => Agreement::hashToken($token),
                'reminders_sent' => $agreement->reminders_sent + 1,
                'last_reminded_at' => now(),
            ])->save();

            $this->discardStale->handle($company->id);

            Mail::to($agreement->email)->queue(new AgreementRequestMail(new AgreementRequestData(
                businessName: $company->name,
                recipientName: $agreement->name,
                url: Agreement::url($token),
                reminder: $agreement->reminders_sent,
                companyId: $company->id,
            )));
            $sent++;
        }

        return $sent;
    }
}
