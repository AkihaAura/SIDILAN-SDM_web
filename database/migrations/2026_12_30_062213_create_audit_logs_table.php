<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained('submissions')->cascadeOnDelete();
            $table->foreignId('service_step_id')->nullable()->constrained('service_steps')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('division_id')->nullable()->constrained('divisions')->nullOnDelete();
            $table->string('action', 40); // submitted | claimed | approved | rejected | returned | updated
            $table->string('status_from', 30)->nullable();
            $table->string('status_to', 30)->nullable();
            $table->json('before_snapshot')->nullable(); // snapshot data/berkas sebelum
            $table->json('after_snapshot')->nullable();  // snapshot data/berkas sesudah
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['submission_id', 'created_at']);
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
