<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\MasterPegawai;
use App\Models\Satker;
use App\Models\Service;
use App\Models\Submission;
use App\Models\User;
use App\Services\WorkflowEngineService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityAndDukImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_other_pegawai_cannot_download_submission_attachment(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('submissions/2026/12/rahasia.pdf', 'konten-privat');

        $owner = User::where('email', 'pegawai@kemenag-tmg.test')->firstOrFail();
        $otherPegawai = User::create([
            'name' => 'Pegawai Lain',
            'email' => 'pegawai.lain@kemenag-tmg.test',
            'nip' => '199501012020121009',
            'password' => 'Password123!',
            'role' => 'pegawai',
            'is_active' => true,
        ]);

        $service = Service::where('code', 'CUTI_SAKIT')->firstOrFail();
        $submission = app(WorkflowEngineService::class)->createAndSubmit(
            $owner,
            $service,
            ['judul' => 'Cuti Pribadi'],
            [[
                'name' => 'rahasia.pdf',
                'path' => 'submissions/2026/12/rahasia.pdf',
                'disk' => 'local',
                'mime' => 'application/pdf',
                'size' => 13,
            ]]
        );

        // Pegawai lain ditolak 403
        $this->actingAs($otherPegawai)
            ->get("/portal/submissions/{$submission->id}/attachments/0")
            ->assertForbidden();

        // Pemilik asli berhasil mengunduh dengan header nosniff
        $this->actingAs($owner)
            ->get("/portal/submissions/{$submission->id}/attachments/0")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_unrelated_division_admin_cannot_download_attachment_and_super_admin_can(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('submissions/2026/12/cuti.pdf', 'berkas-cuti');

        $owner = User::where('email', 'pegawai@kemenag-tmg.test')->firstOrFail();
        $adminTu = User::where('email', 'admin.tu@kemenag-tmg.test')->firstOrFail();
        $adminKeu = User::where('email', 'admin.keu@kemenag-tmg.test')->firstOrFail();
        $superAdmin = User::where('email', 'superadmin@kemenag-tmg.test')->firstOrFail();

        // CUTI_SAKIT hanya melewati TU dan KEPEG (KEU tidak terlibat)
        $service = Service::where('code', 'CUTI_SAKIT')->firstOrFail();
        $submission = app(WorkflowEngineService::class)->createAndSubmit(
            $owner,
            $service,
            ['judul' => 'Cuti Sakit'],
            [[
                'name' => 'cuti.pdf',
                'path' => 'submissions/2026/12/cuti.pdf',
                'disk' => 'local',
                'mime' => 'application/pdf',
                'size' => 11,
            ]]
        );

        // Klaim sesi aktif untuk admin KEU & TU langsung di tabel divisions (ID 40 alfanumerik valid Laravel)
        $keuSessionId = Str::random(40);
        Division::findOrFail($adminKeu->division_id)->update([
            'active_user_id' => $adminKeu->id,
            'active_session_id' => $keuSessionId,
            'active_since' => now(),
        ]);

        // Admin divisi tidak terkait (KEU) ditolak 403
        $this->actingAs($adminKeu)
            ->withCookie(config('session.cookie'), $keuSessionId)
            ->get("/admin/submissions/{$submission->id}/attachments/0")
            ->assertForbidden();

        // Admin divisi terkait (TU) dengan sesi aktif valid berhasil 200
        $tuSessionId = Str::random(40);
        Division::findOrFail($adminTu->division_id)->update([
            'active_user_id' => $adminTu->id,
            'active_session_id' => $tuSessionId,
            'active_since' => now(),
        ]);

        $this->actingAs($adminTu)
            ->withCookie(config('session.cookie'), $tuSessionId)
            ->get("/admin/submissions/{$submission->id}/attachments/0")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // Super admin berhasil 200 melalui route super-admin
        $this->actingAs($superAdmin)
            ->get("/super-admin/submissions/{$submission->id}/attachments/0")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_private_attachment_blocks_path_traversal_and_non_local_disk(): void
    {
        Storage::fake('local');

        $owner = User::where('email', 'pegawai@kemenag-tmg.test')->firstOrFail();
        $service = Service::where('code', 'CUTI_SAKIT')->firstOrFail();
        $submission = app(WorkflowEngineService::class)->createAndSubmit(
            $owner,
            $service,
            ['judul' => 'Uji Traversal'],
            [
                [
                    'name' => 'evil.env',
                    'path' => '../../.env',
                    'disk' => 'local',
                    'mime' => 'text/plain',
                    'size' => 10,
                ],
                [
                    'name' => 'wrong-disk.pdf',
                    'path' => 'submissions/2026/12/file.pdf',
                    'disk' => 'public',
                    'mime' => 'application/pdf',
                    'size' => 10,
                ],
            ]
        );

        // Traversal -> 404 bersih tanpa membocorkan path internal
        $this->actingAs($owner)
            ->get("/portal/submissions/{$submission->id}/attachments/0")
            ->assertNotFound();

        // Disk selain local -> 403 bersih
        $this->actingAs($owner)
            ->get("/portal/submissions/{$submission->id}/attachments/1")
            ->assertForbidden();

        // Index tidak ada -> 404 bersih
        $this->actingAs($owner)
            ->get("/portal/submissions/{$submission->id}/attachments/99")
            ->assertNotFound();
    }

    public function test_api_v1_submission_detail_never_exposes_raw_filesystem_path(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('submissions/2026/12/private_doc.pdf', 'abc');

        $owner = User::where('email', 'pegawai@kemenag-tmg.test')->firstOrFail();
        $service = Service::where('code', 'CUTI_SAKIT')->firstOrFail();
        $submission = app(WorkflowEngineService::class)->createAndSubmit(
            $owner,
            $service,
            ['judul' => 'Uji API Aman'],
            [[
                'name' => 'private_doc.pdf',
                'path' => 'submissions/2026/12/private_doc.pdf',
                'disk' => 'local',
                'mime' => 'application/pdf',
                'size' => 3,
            ]]
        );

        $token = $owner->createToken('test-sec')->plainTextToken;
        $response = $this->getJson("/api/v1/submissions/{$submission->ticket_number}", [
            'Authorization' => "Bearer {$token}",
        ])->assertOk();

        $attachment = $response->json('data.attachments.0');
        $this->assertArrayNotHasKey('path', $attachment);
        $this->assertArrayNotHasKey('disk', $attachment);
        $this->assertStringNotContainsString('submissions/2026/12/private_doc.pdf', $response->getContent());
    }

    public function test_import_duk_command_dry_run_and_idempotent_import(): void
    {
        $tempXlsx = tempnam(sys_get_temp_dir(), 'duk_test_') . '.xlsx';

        $rows = [
            ['No', 'NIP', 'Nama', 'Satker', 'Jenis Kelamin', 'Gol Ruang', 'TMT Golongan', 'MK Tahun', 'MK Bulan', 'Jabatan'],
            ['1', "'198801012015031001", 'Ahmad Fauzi', 'Kemenag Temanggung', 'L', 'III/b', '2023-04-01', '10', '2', 'Analis Kepegawaian'],
            ['', '', '', '', '', '', '', '', '', ''], // baris kosong -> skip
            ['2', '12345', 'NIP Salah', 'Kemenag Temanggung', 'P', 'III/a', '', '2', '0', 'Staff'], // NIP invalid -> error
            ['3', '19910512 201903 2 004', 'Siti Aminah', 'MTsN 1 Temanggung', 'Perempuan', 'III/a', '01-10-2022', '5', '8', 'Guru'],
        ];

        $this->createMinimalXlsx($tempXlsx, $rows);

        try {
            // 1. Dry-run tidak menulis apapun ke database
            $this->artisan('sidilan:import-duk', [
                'path' => $tempXlsx,
                '--dry-run' => true,
            ])->assertSuccessful();

            $this->assertDatabaseCount('satkers', 0);
            $this->assertDatabaseCount('master_pegawai', 0);

            // 2. Import pertama menyimpan 2 satker & 2 pegawai valid
            $this->artisan('sidilan:import-duk', [
                'path' => $tempXlsx,
            ])->assertSuccessful();

            $this->assertDatabaseCount('satkers', 2);
            $this->assertDatabaseCount('master_pegawai', 2);
            $this->assertDatabaseHas('satkers', ['nama_satker' => 'Kemenag Temanggung']);
            $this->assertDatabaseHas('satkers', ['nama_satker' => 'MTsN 1 Temanggung']);
            $this->assertDatabaseHas('master_pegawai', [
                'nip' => '198801012015031001',
                'nama' => 'Ahmad Fauzi',
                'jenis_kelamin' => 'Laki-laki',
                'gol_ruang' => 'III/b',
                'mk_tahun' => 10,
                'mk_bulan' => 2,
            ]);
            $this->assertDatabaseHas('master_pegawai', [
                'nip' => '199105122019032004',
                'nama' => 'Siti Aminah',
                'jenis_kelamin' => 'Perempuan',
            ]);

            // 3. Import ulang (idempotent) tidak menduplikasi baris
            $this->artisan('sidilan:import-duk', [
                'path' => $tempXlsx,
            ])->assertSuccessful();

            $this->assertEquals(2, Satker::count());
            $this->assertEquals(2, MasterPegawai::count());
        } finally {
            @unlink($tempXlsx);
        }
    }

    /**
     * Buat file .xlsx minimal valid menggunakan pure PHP ZIP (method 0 / stored)
     * sehingga pengujian tidak bergantung pada ekstensi ext-zip.
     *
     * @param array<int, array<int, string>> $rows
     */
    private function createMinimalXlsx(string $path, array $rows): void
    {
        $sheetRowsXml = '';
        foreach ($rows as $rIdx => $row) {
            $excelRow = $rIdx + 1;
            $cellsXml = '';
            foreach ($row as $cIdx => $val) {
                $colLetter = chr(ord('A') + $cIdx);
                $escaped = htmlspecialchars($val, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $cellsXml .= "<c r=\"{$colLetter}{$excelRow}\" t=\"inlineStr\"><is><t>{$escaped}</t></is></c>";
            }
            $sheetRowsXml .= "<row r=\"{$excelRow}\">{$cellsXml}</row>";
        }

        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
                . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="DUK" sheetId="1" r:id="rId1"/></sheets>'
                . '</workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '</Relationships>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<sheetData>' . $sheetRowsXml . '</sheetData>'
                . '</worksheet>',
        ];

        $zipData = '';
        $centralDir = '';
        $offset = 0;

        foreach ($files as $name => $content) {
            $len = strlen($content);
            $crc = crc32($content);
            $nameLen = strlen($name);

            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034b50,
                20,
                0,
                0,
                0,
                0,
                $crc,
                $len,
                $len,
                $nameLen,
                0
            );
            $zipData .= $localHeader . $name . $content;

            $centralHeader = pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014b50,
                20,
                20,
                0,
                0,
                0,
                0,
                $crc,
                $len,
                $len,
                $nameLen,
                0,
                0,
                0,
                0,
                0,
                $offset
            );
            $centralDir .= $centralHeader . $name;
            $offset += strlen($localHeader) + $nameLen + $len;
        }

        $eocd = pack(
            'VvvvvVVv',
            0x06054b50,
            0,
            0,
            count($files),
            count($files),
            strlen($centralDir),
            $offset,
            0
        );

        file_put_contents($path, $zipData . $centralDir . $eocd);
    }
}
