<?php

namespace Database\Seeders;

use App\Models\Division;
use App\Models\Service;
use App\Models\ServicePostTemplate;
use App\Models\ServiceRule;
use App\Models\ServiceRuleAssignment;
use App\Models\ServiceStep;
use App\Models\User;
use Illuminate\Database\Seeder;

class ServiceWorkflowSeeder extends Seeder
{
    public function run(): void
    {
        $divisions = Division::query()->pluck('id', 'code');
        $templates = ServicePostTemplate::query()->pluck('id', 'code');
        $rules = ServiceRule::query()->pluck('id', 'code');
        $superAdminId = User::query()->where('role', 'super_admin')->value('id');

        // 1. Layanan: Cuti/Sakit
        $cutiService = Service::updateOrCreate(
            ['code' => 'CUTI_SAKIT'],
            [
                'name' => 'Cuti/Sakit',
                'description' => 'Pengajuan izin cuti tahunan maupun izin sakit bagi ASN.',
                'status' => 'active',
                'version' => 1,
                'is_locked_after_use' => false,
                'created_by' => $superAdminId,
            ]
        );

        $cutiSteps = [
            1 => [
                'post_template_id' => $templates['REGISTRASI_TU'],
                'division_id' => $divisions['TU'],
                'name' => 'Registrasi Berkas TU',
                'instruction_text' => 'Cek kelengkapan surat permohonan cuti/sakit dan catat nomor agenda surat masuk.',
                'allowed_actions' => ['verify', 'return', 'reject'],
            ],
            2 => [
                'post_template_id' => $templates['VERIFIKASI_KEPEG'],
                'division_id' => $divisions['KEPEG'],
                'name' => 'Verifikasi Kepegawaian',
                'instruction_text' => 'Validasi sisa kuota cuti tahunan atau keabsahan surat keterangan dokter.',
                'allowed_actions' => ['verify', 'approve', 'return', 'reject'],
            ],
            3 => [
                'post_template_id' => $templates['PENERBITAN_SK_TU'],
                'division_id' => $divisions['TU'],
                'name' => 'Penerbitan & Arsip Surat Cuti',
                'instruction_text' => 'Terbitkan surat izin cuti/sakit yang telah disetujui dan arsipkan dokumen final.',
                'allowed_actions' => ['approve', 'return'],
            ],
        ];

        $cutiStepModels = [];
        foreach ($cutiSteps as $order => $stepData) {
            $cutiStepModels[$order] = ServiceStep::updateOrCreate(
                [
                    'service_id' => $cutiService->id,
                    'step_order' => $order,
                ],
                $stepData
            );
        }

        ServiceRuleAssignment::updateOrCreate(
            [
                'service_id' => $cutiService->id,
                'service_step_id' => null,
                'service_rule_id' => $rules['REQUIRED_DOC'],
            ],
            [
                'config_override_json' => [
                    'documents' => ['surat_permohonan', 'surat_dokter_atau_pendukung'],
                ],
                'is_required' => true,
            ]
        );

        ServiceRuleAssignment::updateOrCreate(
            [
                'service_id' => $cutiService->id,
                'service_step_id' => null,
                'service_rule_id' => $rules['MAX_DAYS'],
            ],
            [
                'config_override_json' => [
                    'max_days' => 12,
                    'unit' => 'workdays',
                ],
                'is_required' => true,
            ]
        );

        ServiceRuleAssignment::updateOrCreate(
            [
                'service_id' => $cutiService->id,
                'service_step_id' => $cutiStepModels[2]->id,
                'service_rule_id' => $rules['ALLOW_RETURN_REVISION'],
            ],
            [
                'config_override_json' => [
                    'allow_return' => true,
                    'require_note' => true,
                ],
                'is_required' => false,
            ]
        );

        // 2. Layanan: Kenaikan Pangkat
        $kpService = Service::updateOrCreate(
            ['code' => 'KENAIKAN_PANGKAT'],
            [
                'name' => 'Kenaikan Pangkat',
                'description' => 'Pengajuan usulan kenaikan pangkat reguler maupun pilihan bagi ASN.',
                'status' => 'active',
                'version' => 1,
                'is_locked_after_use' => false,
                'created_by' => $superAdminId,
            ]
        );

        $kpSteps = [
            1 => [
                'post_template_id' => $templates['REGISTRASI_TU'],
                'division_id' => $divisions['TU'],
                'name' => 'Registrasi & Agenda TU',
                'instruction_text' => 'Periksa berkas fisik/digital usulan kenaikan pangkat dan catat agenda surat.',
                'allowed_actions' => ['verify', 'return', 'reject'],
            ],
            2 => [
                'post_template_id' => $templates['VERIFIKASI_KEPEG'],
                'division_id' => $divisions['KEPEG'],
                'name' => 'Verifikasi Berkas & Masa Kerja',
                'instruction_text' => 'Cek SK pangkat terakhir, SKP 2 tahun terakhir, serta kelayakan masa kerja minimal.',
                'allowed_actions' => ['verify', 'return', 'reject'],
            ],
            3 => [
                'post_template_id' => $templates['VALIDASI_KEU'],
                'division_id' => $divisions['KEU'],
                'name' => 'Validasi Anggaran & Gaji',
                'instruction_text' => 'Verifikasi kesiapan anggaran serta penyesuaian komponen gaji dan tunjangan.',
                'allowed_actions' => ['verify', 'approve', 'return'],
            ],
            4 => [
                'post_template_id' => $templates['PERSETUJUAN_KEPEG'],
                'division_id' => $divisions['KEPEG'],
                'name' => 'Persetujuan Final Kepegawaian',
                'instruction_text' => 'Lakukan validasi akhir usulan kenaikan pangkat dan terbitkan rekomendasi SK.',
                'allowed_actions' => ['approve', 'return', 'reject'],
            ],
        ];

        $kpStepModels = [];
        foreach ($kpSteps as $order => $stepData) {
            $kpStepModels[$order] = ServiceStep::updateOrCreate(
                [
                    'service_id' => $kpService->id,
                    'step_order' => $order,
                ],
                $stepData
            );
        }

        ServiceRuleAssignment::updateOrCreate(
            [
                'service_id' => $kpService->id,
                'service_step_id' => null,
                'service_rule_id' => $rules['REQUIRED_DOC'],
            ],
            [
                'config_override_json' => [
                    'documents' => ['sk_pangkat_terakhir', 'skp_2_tahun_terakhir', 'ijazah_dan_transkrip'],
                ],
                'is_required' => true,
            ]
        );

        ServiceRuleAssignment::updateOrCreate(
            [
                'service_id' => $kpService->id,
                'service_step_id' => null,
                'service_rule_id' => $rules['MIN_TENURE_YEARS'],
            ],
            [
                'config_override_json' => [
                    'min_years' => 4,
                    'reference_date' => 'last_promotion',
                ],
                'is_required' => true,
            ]
        );

        ServiceRuleAssignment::updateOrCreate(
            [
                'service_id' => $kpService->id,
                'service_step_id' => $kpStepModels[2]->id,
                'service_rule_id' => $rules['ALLOW_RETURN_REVISION'],
            ],
            [
                'config_override_json' => [
                    'allow_return' => true,
                    'require_note' => true,
                ],
                'is_required' => false,
            ]
        );
    }
}
