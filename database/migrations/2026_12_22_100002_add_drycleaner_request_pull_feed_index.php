<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hand-written next to the generated 2026_12_22_100000 migration: `(company_id, hub_version)` on the new hub-owned
     * request table (dry cleaner pack 2026-12-03, D5a), as 2026_12_21_100002 did for the other dry cleaning hub tables
     * (the pull feed reads them by version).
     */
    public function up(): void
    {
        Schema::table('dry_clean_portal_requests', function (Blueprint $table) {
            $table->index(['company_id', 'hub_version'], 'dry_clean_portal_requests_company_hub_version_index');
        });
    }

    public function down(): void
    {
        Schema::table('dry_clean_portal_requests', function (Blueprint $table) {
            $table->dropIndex('dry_clean_portal_requests_company_hub_version_index');
        });
    }
};
