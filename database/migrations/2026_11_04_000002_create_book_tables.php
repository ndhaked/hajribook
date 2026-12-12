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
        // A contractor's "book". Rows are written on the phone and synced (API.md §4).
        Schema::create('sites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $this->syncColumns($table);
        });

        Schema::create('workers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 150);
            $table->string('mobile', 10);
            $table->string('skill', 30)->default('other');
            $table->unsignedInteger('wage')->default(0);
            $table->date('join')->nullable();
            $table->string('idref', 50)->default('');
            $table->boolean('active')->default(true);
            $table->string('photo_url')->nullable();
            // Set by the server only
            $table->enum('link_status', ['unclaimed', 'pending', 'active', 'rejected'])->default('unclaimed');
            $table->foreignUuid('account_id')->nullable()->constrained()->nullOnDelete();
            $table->date('left_at')->nullable();
            $table->enum('left_by', ['worker', 'admin'])->nullable();
            $this->syncColumns($table);

            $table->index(['contractor_id', 'mobile']);
            $table->index(['mobile', 'active', 'deleted']);
        });

        Schema::create('attendance', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('worker_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('site_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->enum('status', ['P', 'A', 'H']);
            $table->decimal('ot', 4, 1)->default(0);
            $table->string('remark', 200)->default('');
            $table->unsignedInteger('wage')->default(0);
            $table->decimal('ot_multiplier', 2, 1)->default(1);
            $this->syncColumns($table);

            $table->unique(['worker_id', 'date']);
            $table->index(['contractor_id', 'date']);
            $table->index('date');
        });

        // Advances (adv) and payments (pay)
        Schema::create('transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('worker_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('site_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('kind', ['adv', 'pay']);
            $table->date('date');
            $table->unsignedInteger('amount');
            $table->string('note', 200)->default('');
            $this->syncColumns($table);

            $table->index(['contractor_id', 'kind']);
        });

        // A worker account asking to see a contractor's records about them
        Schema::create('link_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('contractor_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('worker_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('account_name', 150);
            $table->string('mobile', 10);
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $this->syncColumns($table);
        });
    }

    /** Fields every synced row has: the device's timestamp, the tombstone flag and the server revision. */
    protected function syncColumns(Blueprint $table): void
    {
        $table->unsignedBigInteger('updated_at_ms')->default(0);
        $table->boolean('deleted')->default(false);
        $table->unsignedBigInteger('rev')->default(0)->index();
        $table->timestamps();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('link_requests');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('attendance');
        Schema::dropIfExists('workers');
        Schema::dropIfExists('sites');
    }
};
