<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which shops sell a product (owner 2026-12-18, ProductShops). No row for a product = every shop (as before); rows =
 * only those shops, and only they get the product and its barcodes, units… in their pull. Portal-only: not a till
 * entity. `companies.new_products_scope`: where a product a till adds goes, `all` (every shop, as before) or `shop`
 * (only the shop that added it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_shops', function (Blueprint $table) {
            $table->id();
            $table->string('company_id', 26);
            $table->string('product_id', 26);
            $table->string('branch_id', 26);
            $table->timestamps();

            $table->unique(['product_id', 'branch_id']);
            $table->index(['company_id', 'branch_id']);
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->string('new_products_scope', 10)->default('all');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_shops');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('new_products_scope');
        });
    }
};
