<?php

namespace App\Domain\ShopSettings\Support;

use App\Domain\Tenancy\CurrentCompany;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Company;
use App\Domain\TillData\Actions\SaveTillSetting;
use App\Domain\TillData\Enums\SettingScope;
use App\Domain\TillData\Models\TillSetting;

/**
 * Each shop's own name, address and phone on its till, for a business with two or more shops.
 *
 * The till keeps `shop.name`, `shop.address`, `shop.city`, `shop.postcode` and `shop.phone` (printed on receipts) as
 * company settings, and a shop-scope row of the same key wins on that shop's till. A business with one row for all
 * its shops shows the last till's shop on every till (Asian Supermarket, 2026-12-21: a new shop's till set the
 * business name to its own and the other two printed it). So every shop of such a business gets its own shop-scope
 * rows, taken from the shop's details on the Shops page: a missing row is filled (a till's own row is kept), and a
 * change on the Shops page rewrites that shop's rows. A one-shop business is left alone.
 */
final class ShopIdentity
{
    /** Setting key => how the value comes from the shop. */
    public const KEYS = ['shop.name', 'shop.address', 'shop.city', 'shop.postcode', 'shop.phone'];

    public function __construct(
        private readonly SaveTillSetting $save,
        private readonly CurrentCompany $tenancy,
    ) {}

    /**
     * @param  Branch|null  $only  just this shop (else every active shop)
     * @param  bool  $overwrite  replace the shop's rows with its details (a Shops page edit); else fill missing ones
     * @return list<array{shop: string, key: string, before: ?string, after: string}> what was (or would be) written
     */
    public function sync(Company $company, ?Branch $only = null, bool $overwrite = false, bool $dryRun = false): array
    {
        return $this->tenancy->runAs($company, function () use ($company, $only, $overwrite, $dryRun): array {
            $shops = Branch::query()->where('is_active', true)->orderBy('created_at')->orderBy('id')->get();

            if ($shops->count() < 2) {
                return [];
            }

            $rows = TillSetting::query()->where('scope', SettingScope::Branch->value)
                ->whereIn('scope_id', $shops->pluck('id')->all())->whereIn('setting_key', self::KEYS)
                ->get(['scope_id', 'setting_key', 'value'])
                ->mapWithKeys(fn (TillSetting $s): array => ["{$s->scope_id}|{$s->setting_key}" => $s->value])->all();
            $changes = [];

            foreach ($shops as $shop) {
                if ($only !== null && $shop->id !== $only->id) {
                    continue;
                }

                foreach (self::values($shop) as $key => $value) {
                    $current = $rows["{$shop->id}|{$key}"] ?? null;

                    if ($value === '' || $current === $value || ($current !== null && $current !== '' && ! $overwrite)) {
                        continue;
                    }

                    $changes[] = ['shop' => (string) $shop->name, 'key' => $key, 'before' => $current, 'after' => $value];

                    if (! $dryRun) {
                        $this->save->handle($company, SettingScope::Branch, $shop, $key, $value);
                    }
                }
            }

            return $changes;
        });
    }

    /** @return array<string, string> the shop's own values from its details (blank when it has none) */
    public static function values(Branch $shop): array
    {
        // The Shops page keeps one address line ("63-65 Nantwich Road/Crewe/CW2 6AW", "9 Beam Street, Nantwich, CW5 5NA");
        // the till's `shop.address` is the street alone, town and postcode have their own keys.
        $street = trim((string) preg_split('/\s*[,\/\n]\s*/', trim((string) $shop->address))[0]);

        return [
            'shop.name' => trim((string) $shop->name),
            'shop.address' => $street,
            'shop.city' => trim((string) $shop->town),
            'shop.postcode' => trim((string) $shop->postcode),
            'shop.phone' => trim((string) $shop->phone),
        ];
    }
}
