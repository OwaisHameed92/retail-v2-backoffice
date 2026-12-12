<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer agreements (owner 2026-12-13): one row per agreement sent to a business's owner. It keeps the exact text
 * sent (and its SHA-256), the business details shown with it, and, once signed, who signed, when, from where.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agreements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('email', 255);
            $table->string('name', 255);
            $table->longText('terms');
            $table->char('terms_hash', 64);
            $table->json('details');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('sent_at');
            $table->unsignedSmallInteger('reminders_sent')->default(0);
            $table->timestamp('last_reminded_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('signed_name', 120)->nullable();
            $table->string('signed_ip', 45)->nullable();
            $table->string('signed_user_agent', 500)->nullable();
            $table->timestamps();
            $table->index(['company_id', 'signed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agreements');
    }
};
