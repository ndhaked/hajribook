<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // App users (contractors and workers)
        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 150);
            $table->string('mobile', 10)->unique();
            $table->string('email')->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('photo_url')->nullable();
            $table->string('village', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('district', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('pincode', 6)->nullable();
            $table->boolean('is_worker')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        // The contractor role of an account; admins approve it
        Schema::create('contractors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('status', ['pending_admin', 'active', 'rejected', 'suspended'])->default('pending_admin')->index();
            $table->string('reject_reason', 300)->nullable();
            $table->string('suspend_reason', 300)->nullable();
            $table->string('trade', 100);
            $table->string('first_site_name', 150);
            $table->decimal('ot_multiplier', 2, 1)->default(1);
            $table->unsignedBigInteger('settings_updated_at_ms')->default(0);
            $table->unsignedBigInteger('settings_rev')->default(0);
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        // One app login (one device). Its refresh tokens are in refresh_tokens; revoking the session logs that device out.
        Schema::create('account_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['contractor', 'worker']);
            $table->string('device_id', 64)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->dateTime('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        // Source of the global, ever-increasing sync "rev" numbers (API.md §4)
        Schema::create('sync_revs', function (Blueprint $table) {
            $table->id();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sync_revs');
        Schema::dropIfExists('account_sessions');
        Schema::dropIfExists('contractors');
        Schema::dropIfExists('accounts');
    }
};
