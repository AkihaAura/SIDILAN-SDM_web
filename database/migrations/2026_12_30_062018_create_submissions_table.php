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
        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_number', 40)->unique();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete(); // pemohon (ASN)
            $table->unsignedInteger('service_version')->default(1);
            $table->foreignId('current_step_id')->nullable()->constrained('service_steps')->nullOnDelete();
            $table->enum('status', [
                'draft',
                'in_progress',
                'returned',
                'approved',
                'rejected',
                'completed',
            ])->default('draft')->index();
            $table->json('payload_json')->nullable();     // isian form dinamis
            $table->json('attachments_json')->nullable(); // path file privat per jenis dokumen
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('submissions');
    }
};
