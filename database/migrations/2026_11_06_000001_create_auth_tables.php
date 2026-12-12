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
        // Every refresh token issued for a session. A used token presented again means it was stolen:
        // the whole session (token family) is revoked (API.md §8).
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('account_sessions')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Email OTPs: signup, forgot/change password, change email, worker invite (API.md §2, §3.3, §5.2)
        Schema::create('otp_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('purpose', 20)->index();
            $table->foreignUuid('account_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('code_hash');
            // Only filled when HAJRI_DEV_OTP=true (never in production), so QA can test without an inbox
            $table->string('dev_code', 6)->nullable();
            // Signup data waiting for the OTP (the password is already hashed), encrypted
            $table->text('payload')->nullable();
            $table->string('locale', 2)->default('hi');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedSmallInteger('sends')->default(1);
            $table->dateTime('expires_at');
            $table->dateTime('resend_after');
            $table->timestamp('verified_at')->nullable();
            // Forgot/change password: a short-lived token handed out after the OTP is verified
            $table->string('reset_token_hash', 64)->nullable()->unique();
            $table->timestamp('reset_expires_at')->nullable();
            $table->timestamps();

            $table->index('email');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('otp_challenges');
        Schema::dropIfExists('refresh_tokens');
    }
};
