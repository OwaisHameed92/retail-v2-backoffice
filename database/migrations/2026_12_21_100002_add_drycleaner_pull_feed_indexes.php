<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Hub-owned dry cleaning tables (dry cleaner pack 2026-12-02, D1; written out, never read from EntityRegistry). */
    private const HUB_TABLES = [
        'dry_clean_item_details', 'dry_clean_upcharges', 'dry_clean_customer_prefs', 'dry_clean_compensation_bands',
        'dry_clean_account_price_lists', 'dry_clean_account_prices', 'dry_clean_accounts',
    ];

    /**
     * Hand-written next to the generated 2026_12_21_100000 migration: `(company_id, hub_version)` on the new hub-owned
     * dry cleaning tables, as 2026_10_05_100000 did for the others (the pull feed reads them by version).
     */
    public function up(): void
    {
        foreach (self::HUB_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->index(['company_id', 'hub_version'], self::indexName($name));
            });
        }
    }

    public function down(): void
    {
        foreach (self::HUB_TABLES as $name) {
            Schema::table($name, function (Blueprint $table) use ($name) {
                $table->dropIndex(self::indexName($name));
            });
        }
    }

    /** Under MySQL's 64 characters (the longest, on dry_clean_account_price_lists, is 55). */
    private static function indexName(string $table): string
    {
        return $table.'_company_hub_version_index';
    }
};
