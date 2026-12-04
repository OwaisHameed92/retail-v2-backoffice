<?php

namespace App\Domain\DryCleaning\Data;

use App\Domain\DryCleaning\Support\DryCleanerShops;
use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Branch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * The shop the Dry cleaning pages show (D2). Only the business's dry cleaner shops are offered (DryCleanerShops: the
 * till's switch); a one-shop user is pinned to their shop. `shop` null = every dry cleaner shop of the business; the
 * default is the shop picked in the top bar when it is a dry cleaner, else every one.
 */
final readonly class DryCleaningFilters
{
    /**
     * @param  array<string, string>  $shops  dry cleaner shops this user may see, id => name
     */
    public function __construct(
        public ?string $shop,
        public bool $shopLocked,
        public array $shops,
    ) {}

    public static function fromRequest(Request $request, CurrentCompany $tenancy, ?string $currentShop): self
    {
        $company = $tenancy->require();
        $restricted = $tenancy->restrictedBranchId();
        $ids = array_values(array_filter(DryCleanerShops::branchIds($company->id), fn (string $id) => $restricted === null || $id === $restricted));
        $shops = Branch::query()->whereKey($ids)->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
        $asked = $request->query('shop');

        return new self(
            shop: match (true) {
                $restricted !== null => $restricted,
                $asked === 'all' => null,
                is_string($asked) && isset($shops[$asked]) => $asked,
                $currentShop !== null && isset($shops[$currentShop]) && $asked === null => $currentShop,
                default => null,
            },
            shopLocked: $restricted !== null,
            shops: $shops,
        );
    }

    /** Every dry cleaner shop this user may see (a one-shop user: theirs), with no shop picked. */
    public static function everyShop(CurrentCompany $tenancy): self
    {
        $restricted = $tenancy->restrictedBranchId();
        $ids = array_values(array_filter(DryCleanerShops::branchIds($tenancy->require()->id), fn (string $id) => $restricted === null || $id === $restricted));

        return new self(
            shop: $restricted !== null && in_array($restricted, $ids, true) ? $restricted : null,
            shopLocked: $restricted !== null,
            shops: Branch::query()->whereKey($ids)->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all(),
        );
    }

    /**
     * Narrow a dry cleaning row query to the shop picked, else to the dry cleaner shops this user may see.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function scope(Builder $query): Builder
    {
        $column = $query->getModel()->qualifyColumn('branch_id');

        return $this->shop !== null ? $query->where($column, $this->shop) : $query->whereIn($column, array_keys($this->shops));
    }

    /** The shop's name, for a row's branch id. */
    public function shopName(?string $branchId): ?string
    {
        return $branchId !== null ? ($this->shops[$branchId] ?? null) : null;
    }

    /**
     * @return array{shop: string|null, shopLocked: bool, shops: list<array{value: string, label: string}>}
     */
    public function toArray(): array
    {
        return [
            'shop' => $this->shop,
            'shopLocked' => $this->shopLocked,
            'shops' => array_map(fn (string $id, string $name) => ['value' => $id, 'label' => $name], array_keys($this->shops), $this->shops),
        ];
    }
}
