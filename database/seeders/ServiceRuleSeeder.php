<?php

namespace Database\Seeders;

use App\Models\ServiceRule;
use Illuminate\Database\Seeder;

class ServiceRuleSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            [
                'code' => 'REQUIRED_DOC',
                'name' => 'Dokumen Wajib',
                'type' => 'document',
                'default_config_json' => [
                    'documents' => [],
                    'max_size_mb' => 5,
                    'allowed_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
                ],
                'description' => 'Daftar berkas wajib yang harus diunggah pada pengajuan layanan.',
                'is_active' => true,
            ],
            [
                'code' => 'MAX_DAYS',
                'name' => 'Batas Maksimal Hari',
                'type' => 'quota',
                'default_config_json' => [
                    'max_days' => 12,
                    'unit' => 'workdays',
                ],
                'description' => 'Batas maksimal durasi hari kerja/kalender yang diperbolehkan.',
                'is_active' => true,
            ],
            [
                'code' => 'MIN_TENURE_YEARS',
                'name' => 'Masa Kerja Minimal (Tahun)',
                'type' => 'tenure',
                'default_config_json' => [
                    'min_years' => 4,
                    'reference_date' => 'last_promotion',
                ],
                'description' => 'Syarat minimal masa kerja sejak TMT atau kenaikan pangkat terakhir.',
                'is_active' => true,
            ],
            [
                'code' => 'ALLOW_RETURN_REVISION',
                'name' => 'Izinkan Pengembalian Revisi',
                'type' => 'approval',
                'default_config_json' => [
                    'allow_return' => true,
                    'require_note' => true,
                ],
                'description' => 'Memungkinkan petugas mengembalikan berkas untuk revisi dengan catatan wajib.',
                'is_active' => true,
            ],
        ];

        foreach ($rules as $rule) {
            ServiceRule::updateOrCreate(
                ['code' => $rule['code']],
                $rule
            );
        }
    }
}
