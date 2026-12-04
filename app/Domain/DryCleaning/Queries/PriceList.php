<?php

namespace App\Domain\DryCleaning\Queries;

use App\Domain\Cash\Support\CashLookup;
use App\Domain\DryCleaning\Support\DryCleaningRows as Rows;
use App\Domain\DryCleaning\Support\DryCleaningServices;
use App\Domain\Shared\Support\TableQuery;
use App\Domain\TillData\Models\DryCleanItemDetail;
use App\Domain\TillData\Models\DryCleanUpcharge;
use App\Domain\TillData\Models\VatRate;
use App\Http\Requests\App\DryCleaning\DryCleaningRequest;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Price list screen (D3, PORTAL-ADMIN §3.1–§3.2): the items (each a Product with its DryCleanItemDetail) and the
 * upcharges, company-wide. Filters: name, service, not priced only, show archived. The price is the product's
 * `sell_price` inc VAT (a shop's own price, BranchPrice, still wins on that shop's till).
 */
final class PriceList
{
    /**
     * @return array<string, mixed>
     */
    public static function for(DryCleaningRequest $request): array
    {
        $service = $request->choice('service', array_keys(DryCleaningServices::ALL));
        $unpriced = $request->query('unpriced') === '1';
        $archived = $request->query('archived') === '1';

        $items = DryCleanItemDetail::query()
            ->join('products', fn ($j) => $j->on('products.id', '=', 'dry_clean_item_details.product_id')->on('products.company_id', '=', 'dry_clean_item_details.company_id'))
            ->whereNull('products.deleted_at')
            ->select('dry_clean_item_details.*', 'products.name as product_name', 'products.sell_price as product_price', 'products.vat_rate_id as product_vat', 'products.is_active as product_active')
            ->when(! $archived, fn (Builder $q) => $q->where('products.is_active', true))
            ->when($service !== null, fn (Builder $q) => $q->where('dry_clean_item_details.service', $service))
            ->when($unpriced, fn (Builder $q) => $q->where(fn (Builder $w) => $w->whereNull('products.sell_price')->orWhere('products.sell_price', '<=', 0)))
            ->when(TableQuery::from($request)->search(), fn (Builder $q, string $term) => $q->where('products.name', 'like', "%{$term}%"));

        $vat = VatRate::query()->orderBy('code')->get();

        return [
            'items' => TableQuery::from($request)->sortable(['product_name', 'sort_order'])->defaultSort('product_name', 'asc')->defaultPerPage(50)
                ->paginate($items, fn (DryCleanItemDetail $d) => [
                    'productId' => (string) $d->product_id,
                    'name' => (string) $d->getAttribute('product_name'),
                    'service' => Rows::value($d, 'service'),
                    'piecesPerItem' => (int) $d->pieces_per_item,
                    'price' => CashLookup::money($d->getAttribute('product_price')) ?? '0.00',
                    'expressPrice' => CashLookup::money($d->getRawOriginal('express_price')),
                    'turnaroundDays' => (int) $d->turnaround_days,
                    'expressTurnaroundDays' => $d->getRawOriginal('express_turnaround_days') !== null ? (int) $d->getRawOriginal('express_turnaround_days') : null,
                    'pricedBy' => Rows::value($d, 'priced_by'),
                    'needsHeatSeal' => (bool) $d->needs_heat_seal,
                    'needsPhoto' => (bool) $d->needs_photo,
                    'vatRateId' => Rows::text($d->getAttribute('product_vat')),
                    'isActive' => (bool) $d->getAttribute('product_active'),
                ]),
            'upcharges' => DryCleanUpcharge::query()->orderBy('sort_order')->orderBy('name')->get()->map(fn (DryCleanUpcharge $u) => [
                'id' => (string) $u->id, 'name' => (string) $u->name, 'kind' => Rows::value($u, 'kind'),
                'amount' => CashLookup::money($u->amount) ?? '0.00',
                'services' => array_values(array_filter(explode(',', (string) $u->services), fn (string $s) => trim($s) !== '')),
                'isExpress' => (bool) $u->is_express, 'isActive' => (bool) $u->is_active, 'sortOrder' => (int) $u->sort_order,
            ])->values()->all(),
            'vatRates' => $vat->map(fn (VatRate $r) => ['value' => (string) $r->id, 'label' => trim(((string) $r->name !== '' ? $r->name : $r->code).' · '.rtrim(rtrim((string) $r->percentage, '0'), '.').'%'), 'isDefault' => (bool) $r->is_default])->values()->all(),
            'service' => $service,
            'unpriced' => $unpriced,
            'archived' => $archived,
            'counts' => [
                'items' => DryCleanItemDetail::query()->join('products', 'products.id', '=', 'dry_clean_item_details.product_id')->where('products.is_active', true)->whereNull('products.deleted_at')->count(),
                'unpriced' => DryCleanItemDetail::query()->join('products', 'products.id', '=', 'dry_clean_item_details.product_id')->where('products.is_active', true)->whereNull('products.deleted_at')
                    ->where(fn ($w) => $w->whereNull('products.sell_price')->orWhere('products.sell_price', '<=', 0))->count(),
            ],
        ];
    }
}
