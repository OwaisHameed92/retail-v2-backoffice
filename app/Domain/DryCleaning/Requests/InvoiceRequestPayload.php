<?php

namespace App\Domain\DryCleaning\Requests;

use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\TillData\Enums\DryCleanPortalAction;
use App\Domain\TillData\Models\DryCleanAccount;
use App\Domain\TillData\Models\DryCleanAccountInvoice;
use Illuminate\Support\Facades\DB;

/**
 * Group (c) account invoices (D5d, drycleaner/requests/c-invoices.md): checks a portal form from the Accounts screen and
 * builds the request's shop, target, `payloadJson` members and `basedOnRowVersion`. Only invoices of the dry cleaner
 * shops this user may see can be named; `invoiceMake` names a (company-wide) account and the shop whose tickets go on
 * the draft. The checks are the till's own where the portal can see them (a draft to issue, with lines; issued to
 * e-mail; not paid or void to void; issued to check paid; a period of a year at most; lengths). Nothing here moves
 * money: the till takes an account payment at its counter and `invoicePaid` only has it read its ledger.
 *
 * Form members: shop and accountId (make), invoiceId (the others), periodFrom / periodTo (`Y-m-d`), note, address,
 * reason, rowVersion (the version the user was looking at).
 */
final class InvoiceRequestPayload
{
    public const ACTIONS = [
        DryCleanPortalAction::InvoiceMake, DryCleanPortalAction::InvoiceIssue, DryCleanPortalAction::InvoiceEmail,
        DryCleanPortalAction::InvoiceVoid, DryCleanPortalAction::InvoicePaid,
    ];

    public const NOTE_MAX = 500;

    public const ADDRESS_MAX = 255;

    public const REASON_MIN = 3;

    public const REASON_MAX = 200;

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    public static function build(DryCleanPortalAction $action, array $input, DryCleaningFilters $filters): array
    {
        if ($action === DryCleanPortalAction::InvoiceMake) {
            return self::make($input, $filters);
        }

        $invoice = $filters->scope(DryCleanAccountInvoice::query())->find((string) ($input['invoiceId'] ?? ''))
            ?? RequestInput::fail('invoiceId', 'This invoice is not one of your shops\'.');
        $status = RequestInput::status($invoice, 'status');
        $on = fn (array $payload, bool $versioned = true) => [
            'shop' => (string) $invoice->branch_id, 'target' => (string) $invoice->id, 'payload' => $payload,
            'basedOn' => $versioned ? (RequestInput::version($input['rowVersion'] ?? null) ?? (int) $invoice->row_version) : null,
        ];

        return match ($action) {
            DryCleanPortalAction::InvoiceIssue => self::issue($input, $invoice, $status, $on),
            DryCleanPortalAction::InvoiceEmail => self::email($input, $invoice, $status, $on),
            DryCleanPortalAction::InvoiceVoid => self::void($input, $status, $on),
            default => $status === 'issued' ? $on([], false) : RequestInput::fail('action', 'Only an issued invoice can be marked paid.'),
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function make(array $input, DryCleaningFilters $filters): array
    {
        $account = DryCleanAccount::query()->find((string) ($input['accountId'] ?? '')) ?? RequestInput::fail('accountId', 'Pick the account.');
        $shop = (string) ($input['shop'] ?? $filters->shop ?? (count($filters->shops) === 1 ? array_key_first($filters->shops) : ''));

        if (! isset($filters->shops[$shop])) {
            RequestInput::fail('shop', 'Pick the shop.');
        }

        $from = RequestInput::date($input, 'periodFrom', 'Pick the first day.') ?? RequestInput::fail('periodFrom', 'Pick the first day.');
        $to = RequestInput::date($input, 'periodTo', 'Pick the last day.') ?? RequestInput::fail('periodTo', 'Pick the last day.');

        if ($to->lessThan($from)) {
            RequestInput::fail('periodTo', 'The last day cannot be before the first.');
        }

        if ($to->greaterThanOrEqualTo($from->addYear())) {
            RequestInput::fail('periodTo', 'An invoice covers a year at most.');
        }

        return [
            'shop' => $shop, 'target' => (string) $account->id, 'basedOn' => (int) $account->row_version,
            'payload' => ['periodFrom' => $from->format('Y-m-d'), 'periodTo' => $to->format('Y-m-d')],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  callable(array<string, mixed>, bool=): array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}  $on
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function issue(array $input, DryCleanAccountInvoice $invoice, ?string $status, callable $on): array
    {
        if ($status !== 'draft') {
            RequestInput::fail('action', 'Only a draft invoice can be issued.');
        }

        if (! DB::table('dry_clean_account_invoice_lines')->where('invoice_id', $invoice->id)->whereNull('deleted_at')->exists()) {
            RequestInput::fail('action', 'This invoice has no tickets on it.');
        }

        $note = RequestInput::text($input, 'note', self::NOTE_MAX);

        // Empty keeps the draft's payment details (c-invoices.md: omit or null).
        return $on(['note' => $note === '' ? null : $note]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  callable(array<string, mixed>, bool=): array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}  $on
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function email(array $input, DryCleanAccountInvoice $invoice, ?string $status, callable $on): array
    {
        if (! in_array($status, ['issued', 'paid'], true)) {
            RequestInput::fail('action', 'Issue the invoice before sending it; a void invoice is never sent.');
        }

        $address = RequestInput::text($input, 'address', self::ADDRESS_MAX);

        if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            RequestInput::fail('address', 'Enter a valid e-mail address.');
        }

        if ($address === '' && trim((string) DryCleanAccount::query()->where('customer_id', $invoice->customer_id)->value('invoice_email')) === '') {
            RequestInput::fail('address', 'The account has no invoice e-mail: enter the address to send it to.');
        }

        return $on(['address' => $address], false);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  callable(array<string, mixed>, bool=): array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}  $on
     * @return array{shop: string, target: string, payload: array<string, mixed>, basedOn: int|null}
     */
    private static function void(array $input, ?string $status, callable $on): array
    {
        if (! in_array($status, ['draft', 'issued'], true)) {
            RequestInput::fail('action', 'A paid or already void invoice cannot be voided.');
        }

        $reason = RequestInput::text($input, 'reason', self::REASON_MAX);

        if (mb_strlen($reason) < self::REASON_MIN) {
            RequestInput::fail('reason', 'Say why it is void (at least 3 characters).');
        }

        return $on(['reason' => $reason]);
    }
}
