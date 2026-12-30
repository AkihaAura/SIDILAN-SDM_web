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
        Schema::create('service_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('post_template_id')->nullable()->constrained('service_post_templates')->nullOnDelete();
            $table->foreignId('division_id')->constrained('divisions')->restrictOnDelete();
            $table->unsignedInteger('step_order');
            $table->string('name');
            $table->text('instruction_text')->nullable(); // perintah khusus pos pada layanan ini
            $table->json('allowed_actions')->nullable();   // ["verify", "approve", "reject", "return"]
            $table->timestamps();

            $table->unique(['service_id', 'step_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_steps');
    }
};
