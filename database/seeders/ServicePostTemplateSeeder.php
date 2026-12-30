<?php

namespace Database\Seeders;

use App\Models\Division;
use App\Models\ServicePostTemplate;
use Illuminate\Database\Seeder;

class ServicePostTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $divisions = Division::query()->pluck('id', 'code');

        $templates = [
            [
                'code' => 'REGISTRASI_TU',
                'name' => 'Loket Registrasi & Agenda TU',
                'default_division_id' => $divisions['TU'],
                'default_instruction' => 'Periksa kelengkapan awal dokumen masuk dan catat nomor agenda surat.',
                'is_active' => true,
            ],
            [
                'code' => 'VERIFIKASI_KEPEG',
                'name' => 'Verifikasi Administrasi Kepegawaian',
                'default_division_id' => $divisions['KEPEG'],
                'default_instruction' => 'Validasi kesesuaian data kepegawaian, riwayat, dan aturan layanan.',
                'is_active' => true,
            ],
            [
                'code' => 'VALIDASI_KEU',
                'name' => 'Validasi Anggaran & Keuangan',
                'default_division_id' => $divisions['KEU'],
                'default_instruction' => 'Pastikan kesesuaian komponen anggaran, gaji, dan tunjangan pegawai.',
                'is_active' => true,
            ],
            [
                'code' => 'PERSETUJUAN_KEPEG',
                'name' => 'Persetujuan Akhir Kepegawaian',
                'default_division_id' => $divisions['KEPEG'],
                'default_instruction' => 'Lakukan tinjauan akhir dan berikan keputusan persetujuan layanan.',
                'is_active' => true,
            ],
            [
                'code' => 'PENERBITAN_SK_TU',
                'name' => 'Penerbitan & Pengarsipan Dokumen TU',
                'default_division_id' => $divisions['TU'],
                'default_instruction' => 'Terbitkan dokumen/surat keputusan final dan simpan pada arsip TU.',
                'is_active' => true,
            ],
        ];

        foreach ($templates as $template) {
            ServicePostTemplate::updateOrCreate(
                ['code' => $template['code']],
                $template
            );
        }
    }
}
