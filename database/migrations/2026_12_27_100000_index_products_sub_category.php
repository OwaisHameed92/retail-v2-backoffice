<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Departments and categories per shop (ShopGroups): the pull asks "does a product use this category as its
 * sub-category"; department_id and category_id already have such an index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->index(['company_id', 'sub_category_id'], 'products_company_id_sub_category_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_company_id_sub_category_id_index');
        });
    }
};
