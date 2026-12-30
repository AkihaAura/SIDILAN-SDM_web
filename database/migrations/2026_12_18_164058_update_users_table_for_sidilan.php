<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('master_pegawai_id')
                ->nullable()
                ->unique()
                ->after('id')
                ->constrained('master_pegawai')
                ->nullOnDelete();

            $table->string('email')->nullable()->change();
            $table->enum('role', ['pegawai', 'admin'])->default('pegawai')->after('password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('master_pegawai_id');
            $table->dropColumn('role');
            $table->string('email')->nullable(false)->change();
        });
    }
};