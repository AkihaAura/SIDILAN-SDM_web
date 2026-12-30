<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_pegawai', function (Blueprint $table) {
            $table->id();
            $table->string('nip', 18)->unique();
            $table->string('nama')->index();
            $table->foreignId('satker_id')->nullable()->constrained('satkers')->nullOnDelete();
            $table->enum('jenis_kelamin', ['Laki-laki', 'Perempuan'])->nullable();
            $table->string('tempat_lahir', 100)->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->string('agama', 30)->nullable();
            $table->string('gol_ruang', 20)->nullable();
            $table->date('tmt_golongan')->nullable();
            $table->text('jabatan')->nullable();
            $table->date('tmt_jabatan')->nullable();
            $table->unsignedSmallInteger('mk_tahun')->default(0);
            $table->unsignedTinyInteger('mk_bulan')->default(0);
            $table->string('pendidikan')->nullable();
            $table->smallInteger('tahun_lulus')->nullable();
            $table->string('tingkat_ijazah', 50)->nullable();
            $table->date('tmt_pensiun')->nullable();
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_pegawai');
    }
};