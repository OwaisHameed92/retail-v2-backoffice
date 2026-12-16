<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Handheld (PDA) product add / edit / archive (owner 2026-12-16, docs/pda-api.md §2.4): `can_manage_products` may add
 * products and change their details, archive and restore them from the handheld (default no). Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('handheld_users', function (Blueprint $table) {
            $table->boolean('can_manage_products')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('handheld_users', function (Blueprint $table) {
            $table->dropColumn('can_manage_products');
        });
    }
};
