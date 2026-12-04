<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\DryCleaning\Data\DryCleaningFilters;
use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\DryCleaning\Support\DryCleaningAccess;
use App\Domain\DryCleaning\Support\DryCleaningRows as Rows;
use App\Domain\DryCleaning\Support\TicketSql;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Enums\Ability;
use App\Domain\TillData\Models\Customer;
use App\Domain\TillData\Models\DryCleanAccount;
use App\Domain\TillData\Models\DryCleanAccountPriceList;
use App\Domain\TillData\Models\DryCleanCustomerPrefs;
use App\Domain\TillData\Models\DryCleanTicket;
use Carbon\CarbonImmutable;

/**
 * The customer card's "Dry cleaning" group (D2, PORTAL-ADMIN §3.9): the customer's standing preferences (printed on every
 * new ticket), their business account if they have one, and their tickets. Only for a business with a dry cleaner shop
 * and a user who may see the Dry cleaning pages; null otherwise, so no other business sees a word of it. Read only
 * here: preferences and accounts become editable in D3.
 */
final class CustomerDryCleaning
{
    /**
     * @return array<string, mixed>|null
     */
    public static function for(CurrentCompany $tenancy, Customer $customer): ?array
    {
        $company = $tenancy->require();

        if (! $tenancy->can(Ability::DryCleaningView) || ! DryCleanerShops::anyDryCleaner($company->id)) {
            return null;
        }

        $filters = DryCleaningFilters::everyShop($tenancy);
        $tickets = fn () => $filters->scope(DryCleanTicket::query())->where('customer_id', $customer->id);
        $prefs = DryCleanCustomerPrefs::query()->where('customer_id', $customer->id)->first();
        $account = DryCleanAccount::query()->where('customer_id', $customer->id)->first();
        $priceList = $account !== null && (string) $account->price_list_id !== ''
            ? DryCleanAccountPriceList::query()->whereKey($account->price_list_id)->value('name') : null;

        return [
            'customerId' => (string) $customer->id,
            'canEdit' => DryCleaningAccess::canEditLists($tenancy) && $customer->anonymised_at === null,
            'preferences' => $prefs === null ? null : [
                'starch' => Rows::value($prefs, 'starch'), 'finish' => Rows::value($prefs, 'finish'),
                'crease' => Rows::value($prefs, 'crease'), 'note' => Rows::text($prefs->standing_note),
            ],
            'account' => $account === null ? null : [
                'kind' => Rows::value($account, 'kind'), 'priceList' => Rows::text($priceList),
                'invoiceDay' => (int) $account->getRawOriginal('invoice_day_of_month') ?: null,
                'paymentTermsDays' => $account->getRawOriginal('payment_terms_days') !== null ? (int) $account->getRawOriginal('payment_terms_days') : null,
                'poRequired' => (bool) $account->po_required, 'contactName' => Rows::text($account->contact_name),
                'invoiceEmail' => Rows::text($account->invoice_email), 'isActive' => (bool) $account->is_active,
            ],
            'openTickets' => TicketSql::open($tickets())->count(),
            'tickets' => TicketSql::withMoney($tickets()->select('dry_clean_tickets.*'))->orderByDesc('dropped_at')->limit(5)->get()
                ->map(fn (DryCleanTicket $t) => TicketList::row($t, $filters, CarbonImmutable::now('UTC')))->values()->all(),
            'ticketCount' => $tickets()->count(),
        ];
    }
}
