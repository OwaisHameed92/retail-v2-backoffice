<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Products per shop in the CSV import (owner 2026-12-18): the shops the import's new products are sold in, chosen when
 * it is started. Null = every shop (as before).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_imports', function (Blueprint $table) {
            $table->json('shop_ids')->nullable()->after('mapping');
        });
    }

    public function down(): void
    {
        Schema::table('product_imports', function (Blueprint $table) {
            $table->dropColumn('shop_ids');
        });
    }
};
