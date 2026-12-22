<?php

namespace App\Console\Commands;

use App\Domain\Catalogue\Actions\SetProductShops;
use App\Domain\Catalogue\Support\ProductShops;
use App\Domain\Shared\Actions\RecordAudit;
use App\Domain\Shared\Support\Ulid;
use App\Domain\Tenancy\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Products per shop, put right after a business's products went to every shop by mistake (the choice for new till
 * products left on "Every shop"): each product sold in every shop goes back to the shop whose till added it, and
 * products added on the portal to --portal-to when given (else left in every shop). With --shop-scope new till
 * products stay in their shop from now on. Dry run unless --yes.
 */
class TenantKeepProductsInShopCommand extends Command
{
    protected $signature = 'tenant:keep-products-in-shop
        {company : Business id}
        {--portal-to= : Shop id for products added on the portal (else they stay in every shop)}
        {--shop-scope : Also keep new till products in their shop from now on}
        {--yes : Make the change (without it, only counts)}';

    protected $description = 'Put products that went to every shop back in the shop that added them (dry run unless --yes)';

    public function handle(SetProductShops $shops, RecordAudit $audit): int
    {
        $key = trim((string) $this->argument('company'));
        $company = Ulid::isValid($key) ? Company::query()->find($key) : null;

        if ($company === null) {
            $this->error("No business has the id \"{$key}\".");

            return self::FAILURE;
        }

        $names = DB::table('branches')->where('company_id', $company->id)->whereNull('deleted_at')->pluck('name', 'id')->all();
        $portalTo = $this->option('portal-to') === null ? null : trim((string) $this->option('portal-to'));

        if ($portalTo !== null && ! isset($names[$portalTo])) {
            $this->error("{$portalTo} is not one of {$company->name}'s shops.");

            return self::FAILURE;
        }

        $every = DB::table('products')->where('company_id', $company->id)->whereNull('deleted_at')
            ->whereNotExists(fn ($q) => $q->from('product_shops')->whereColumn('product_shops.product_id', 'products.id'))
            ->get(['id', 'origin_branch_id']);
        $plan = [];
        $left = 0;

        foreach ($every as $p) {
            $shop = $p->origin_branch_id !== null && isset($names[$p->origin_branch_id]) ? (string) $p->origin_branch_id : $portalTo;
            $shop === null ? $left++ : $plan[$shop][] = (string) $p->id;
        }

        $this->line("<info>{$company->name}</info> ({$company->id}): ".number_format($every->count()).' products in every shop. New till products go to: '.ProductShops::scope($company->id));
        $this->table(['Goes to', 'Products'], [
            ...array_map(fn (string $id, array $ids): array => [$names[$id], number_format(count($ids))], array_keys($plan), $plan),
            ['(stays in every shop)', number_format($left)],
        ]);

        if (! $this->option('yes')) {
            $this->line('Dry run: nothing changed. Add --yes to make the change.');

            return self::SUCCESS;
        }

        $moved = 0;

        foreach ($plan as $shop => $ids) {
            $moved += $shops->many($company->id, $ids, [$shop]);
        }

        if ($this->option('shop-scope') && ProductShops::scope($company->id) !== ProductShops::SCOPE_SHOP) {
            $company->forceFill(['new_products_scope' => ProductShops::SCOPE_SHOP])->save();
            $audit->handle('catalogue.new_products_scope_changed', $company, ['new_products_scope' => ProductShops::SCOPE_ALL], ['new_products_scope' => ProductShops::SCOPE_SHOP], ['via' => 'console'], null, $company->id);
        }

        $this->info('Done: '.number_format($moved).' products now sold only in their own shop. New till products go to: '.ProductShops::scope($company->id).'.');

        return self::SUCCESS;
    }
}
