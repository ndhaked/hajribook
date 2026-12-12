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
        // Every admin action (ADMIN_PANEL.md §9.6). The admin's name and role are copied so old entries stay readable.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('admin_id')->nullable()->constrained()->nullOnDelete();
            $table->string('admin_name');
            $table->string('admin_role', 20);
            $table->string('action', 40)->index();
            $table->string('target_type', 20)->nullable();
            $table->string('target_id', 36)->nullable()->index();
            $table->string('target_label')->nullable();
            $table->text('reason')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
