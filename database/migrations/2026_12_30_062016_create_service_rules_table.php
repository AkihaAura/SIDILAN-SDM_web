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
        Schema::create('service_rules', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique(); // contoh: REQUIRED_DOC, MAX_DAYS, MIN_TENURE_YEARS
            $table->string('name');
            $table->string('type', 40);           // document | quota | tenure | period | approval
            $table->json('default_config_json')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_rules');
    }
};
