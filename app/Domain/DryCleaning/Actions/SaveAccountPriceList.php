<?php

namespace App\Domain\DryCleaning\Actions;

use App\Domain\DryCleaning\Support\PriceListCatalogue;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Models\DryCleanAccountPrice;
use App\Domain\TillData\Models\DryCleanAccountPriceList;
use App\Domain\TillData\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds or changes an account price list and its prices together (D3, PORTAL-ADMIN §3.6): the list (name ≤ 80, notes ≤
 * 500, in use) and one price per price-list item (price and express price, £0.00 or more). All hub-owned, pulled by
 * every dry cleaner's till, the list before its prices. A price taken off the list is soft-deleted (pulled as `D`).
 * Only rows that changed are written. Audited once, with what changed.
 *
 * `$data`: name, notes, isActive, prices: list of {productId, price, expressPrice (null = none)}.
 */
final class SaveAccountPriceList
{
    public function __construct(private readonly RecordAudit $audit, private readonly CurrentCompany $tenancy) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Company $company, ?string $id, array $data): DryCleanAccountPriceList
    {
        return $this->tenancy->runAs($company, fn (): DryCleanAccountPriceList => DB::transaction(function () use ($id, $data): DryCleanAccountPriceList {
            $list = $id !== null ? DryCleanAccountPriceList::query()->find($id) : null;

            if ($id !== null && $list === null) {
                throw ValidationException::withMessages(['name' => 'This price list no longer exists.']);
            }

            $prices = $this->prices($data['prices'] ?? []);
            $created = $list === null;
            $list ??= new DryCleanAccountPriceList;
            $list->forceFill(['name' => trim((string) $data['name']), 'notes' => trim((string) ($data['notes'] ?? '')), 'is_active' => (bool) ($data['isActive'] ?? true)]);
            $changes = ['list' => $created || $list->isDirty(), 'added' => 0, 'changed' => 0, 'removed' => 0];

            if ($changes['list']) {
                if (! $created) {
                    $list->row_version = (int) $list->row_version + 1;
                }

                $list->save();
            }

            $existing = DryCleanAccountPrice::withTrashed()->where('price_list_id', $list->id)->get()->keyBy('product_id');

            foreach ($prices as $productId => [$price, $express]) {
                $row = $existing[$productId] ?? null;
                $new = $row === null || $row->trashed();
                $row ??= new DryCleanAccountPrice;
                $row->forceFill(['price_list_id' => $list->id, 'product_id' => $productId, 'price' => $price, 'express_price' => $express, 'deleted_at' => null]);

                if (! $row->exists || $row->isDirty()) {
                    if ($row->exists) {
                        $row->row_version = (int) $row->row_version + 1;
                    }

                    $row->save();
                    $changes[$new ? 'added' : 'changed']++;
                }
            }

            foreach ($existing as $productId => $row) {
                if (! isset($prices[$productId]) && ! $row->trashed()) {
                    $row->delete();
                    $changes['removed']++;
                }
            }

            if ($changes['list'] || $changes['added'] + $changes['changed'] + $changes['removed'] > 0) {
                $this->audit->handle($created ? 'drycleaning.account_price_list_added' : 'drycleaning.account_price_list_changed', $list, null, null, ['name' => $list->name, ...$changes]);
            }

            return $list;
        }));
    }

    /**
     * The prices asked for, by product: each must be a price-list item, once.
     *
     * @param  array<int, mixed>  $rows
     * @return array<string, array{0: string, 1: string|null}>
     */
    private function prices(array $rows): array
    {
        $out = [];

        foreach (array_values($rows) as $i => $row) {
            $productId = (string) ($row['productId'] ?? '');
            $product = $productId !== '' ? Product::query()->find($productId) : null;

            if ($product === null || ! PriceListCatalogue::isItem($product)) {
                throw ValidationException::withMessages(["prices.{$i}.productId" => 'Choose an item of your dry cleaning price list.']);
            }

            if (isset($out[$productId])) {
                throw ValidationException::withMessages(["prices.{$i}.productId" => "{$product->name} is on this list twice."]);
            }

            $express = $row['expressPrice'] ?? null;
            $out[$productId] = [Money::normalise($row['price']), $express === null || $express === '' ? null : Money::normalise($express)];
        }

        return $out;
    }
}
