<?php

namespace App\Domain\Agreements\Support;

use App\Domain\Billing\Support\BillingAccounts;
use App\Domain\Billing\Support\BillingFormat;
use App\Domain\Billing\Support\CompanyPricing;
use App\Domain\Mail\Support\MailFormat;
use App\Domain\Tenancy\Models\Company;
use App\Http\Controllers\LegalController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The customer agreement's text and the business details shown with it (owner 2026-12-13). The text is the terms
 * page (resources/legal/terms.md, or the country's own copy) with the supplier's details filled in; it is copied into
 * each agreement as sent, so a later change to the page never changes what someone signed.
 */
final class AgreementTerms
{
    public function __construct(private readonly BillingAccounts $accounts) {}

    /** The terms as they are now, supplier details filled in. */
    public function markdown(): string
    {
        return self::fill((string) file_get_contents(LegalController::path('terms')));
    }

    /** The supplier's details in place of {{supplier_name}}, {{supplier_company_number}} and {{supplier_address}}. */
    public static function fill(string $text): string
    {
        $supplier = (array) config('agreements.supplier', []);

        return strtr($text, [
            '{{supplier_name}}' => trim((string) ($supplier['name'] ?? '')) ?: 'Switch & Save',
            '{{supplier_company_number}}' => trim((string) ($supplier['company_number'] ?? '')) ?: '[company number]',
            '{{supplier_address}}' => trim((string) ($supplier['address'] ?? '')) ?: '[registered office]',
        ]);
    }

    /** Markdown to safe HTML (raw HTML in the text is escaped), as the legal pages render it. */
    public static function html(string $markdown): string
    {
        return (string) Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    /**
     * The business details shown above the terms and printed on the PDF, in order. Stored as a list of label/value
     * rows, not a label => value object: MySQL re-sorts a JSON object's keys.
     *
     * @return list<array{label: string, value: string}>
     */
    public function details(Company $company, User $owner): array
    {
        $tills = DB::table('registers')->where('company_id', $company->id)->where('is_active', true)->count();

        $details = array_filter([
            'Business' => $company->name,
            'Account holder' => $owner->name,
            'Email' => $owner->email,
            'Plan' => $this->plan($company),
            'Tills' => $tills > 0 ? (string) $tills : '',
            'Agreement sent' => MailFormat::date(now()),
        ], fn (string $value) => $value !== '');

        return array_map(fn (string $label, string $value) => ['label' => $label, 'value' => $value], array_keys($details), array_values($details));
    }

    /** "Retail Pro, £25.00 per till per month", or '' when the business has no plan. */
    private function plan(Company $company): string
    {
        $account = $this->accounts->for($company);
        $pricing = CompanyPricing::for($company, $account);

        if ($pricing->plan === null) {
            return '';
        }

        return $pricing->plan->name.', '.BillingFormat::money($pricing->unitPrice($account->cycle)).' per '.$pricing->mode->unit().' '.$account->cycle->per();
    }
}
