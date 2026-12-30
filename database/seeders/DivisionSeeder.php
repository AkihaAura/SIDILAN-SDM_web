<?php

namespace Database\Seeders;

use App\Models\Division;
use Illuminate\Database\Seeder;

class DivisionSeeder extends Seeder
{
    public function run(): void
    {
        $divisions = [
            [
                'code' => 'KEPEG',
                'name' => 'Kepegawaian',
                'description' => 'Pengelolaan administrasi kepegawaian, cuti, mutasi, dan kenaikan pangkat.',
                'is_active' => true,
            ],
            [
                'code' => 'KEU',
                'name' => 'Keuangan',
                'description' => 'Verifikasi anggaran, tunjangan, dan penyesuaian hak keuangan pegawai.',
                'is_active' => true,
            ],
            [
                'code' => 'TU',
                'name' => 'Perencanaan & TU',
                'description' => 'Registrasi surat masuk, tata usaha, arsip, dan penerbitan dokumen final.',
                'is_active' => true,
            ],
        ];

        foreach ($divisions as $division) {
            Division::updateOrCreate(
                ['code' => $division['code']],
                $division
            );
        }
    }
}
