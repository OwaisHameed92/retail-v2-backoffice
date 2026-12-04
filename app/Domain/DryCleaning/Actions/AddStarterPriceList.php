<?php

namespace App\Domain\DryCleaning\Actions;

use App\Domain\DryCleaning\Support\DryCleanerPack;
use App\Domain\DryCleaning\Support\DryCleaningServices;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Models\DryCleanItemDetail;
use App\Domain\TillData\Models\DryCleanUpcharge;
use Illuminate\Support\Facades\DB;

/**
 * "Add UK starter list" (D3, PORTAL-ADMIN §3.1): the till's own starter list (`samples/starter-price-list.json` of the
 * pack), with its example prices or every price at £0.00 ("not priced yet"). Any name already on the list (archived
 * included) is skipped, so pressing it twice adds nothing. The starter's express upcharge is express only when the
 * business has none yet: it never takes the express charge off one the shop chose.
 */
final class AddStarterPriceList
{
    public function __construct(
        private readonly SavePriceListItem $items,
        private readonly SaveUpcharge $upcharges,
        private readonly CurrentCompany $tenancy,
    ) {}

    /**
     * @return array{items: int, upcharges: int}
     */
    public function handle(Company $company, bool $withPrices): array
    {
        $starter = DryCleanerPack::json('samples/starter-price-list.json');

        return $this->tenancy->runAs($company, fn (): array => DB::transaction(function () use ($company, $starter, $withPrices): array {
            $haveItems = array_flip(array_map('mb_strtolower', DryCleanItemDetail::withTrashed()->join('products', 'products.id', '=', 'dry_clean_item_details.product_id')
                ->pluck('products.name')->map(fn ($n) => trim((string) $n))->all()));
            $haveUpcharges = array_flip(array_map('mb_strtolower', DryCleanUpcharge::withTrashed()->pluck('name')->map(fn ($n) => trim((string) $n))->all()));
            $hasExpress = DryCleanUpcharge::query()->where('is_express', true)->exists();
            $added = ['items' => 0, 'upcharges' => 0];

            foreach ($starter['items'] ?? [] as $item) {
                if (isset($haveItems[mb_strtolower(trim((string) $item['name']))]) || ! isset(DryCleaningServices::ALL[$item['service']])) {
                    continue;
                }

                $this->items->handle($company, null, [
                    'name' => $item['name'], 'service' => $item['service'], 'piecesPerItem' => (int) $item['pieces'],
                    'price' => $withPrices ? (string) $item['examplePrice'] : '0', 'expressPrice' => null,
                    'turnaroundDays' => (int) $item['turnaroundDays'], 'expressTurnaroundDays' => null, 'pricedBy' => $item['pricedBy'],
                ]);
                $haveItems[mb_strtolower(trim((string) $item['name']))] = true;
                $added['items']++;
            }

            foreach ($starter['upcharges'] ?? [] as $upcharge) {
                if (isset($haveUpcharges[mb_strtolower(trim((string) $upcharge['name']))])) {
                    continue;
                }

                $express = (bool) $upcharge['isExpress'] && ! $hasExpress;
                $this->upcharges->handle($company, null, [
                    'name' => $upcharge['name'], 'kind' => $upcharge['kind'], 'amount' => $withPrices ? (string) $upcharge['exampleAmount'] : '0',
                    'services' => (string) $upcharge['services'], 'isExpress' => $express, 'isActive' => true,
                ]);
                $hasExpress = $hasExpress || $express;
                $added['upcharges']++;
            }

            return $added;
        }));
    }
}
