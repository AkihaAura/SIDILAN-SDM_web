<?php

namespace Tests\Feature;

use App\Exceptions\DomainActionException;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Service;
use App\Models\Submission;
use App\Models\User;
use App\Services\WorkflowEngineService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkflowEngineIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_submit_strict_gating_cross_division_reject_claim_approve_and_audit_logs(): void
    {
        Storage::fake('local');

        $pegawai = User::where('email', 'pegawai@kemenag-tmg.test')->firstOrFail();
        $adminTu = User::where('email', 'admin.tu@kemenag-tmg.test')->firstOrFail();
        $adminKepeg = User::where('email', 'admin.kepeg@kemenag-tmg.test')->firstOrFail();
        $service = Service::where('code', 'CUTI_SAKIT')->firstOrFail();

        /** @var WorkflowEngineService $engine */
        $engine = app(WorkflowEngineService::class);

        $initialFile = [
            [
                'name' => 'surat_permohonan.pdf',
                'path' => 'submissions/test/surat_permohonan.pdf',
                'disk' => 'local',
                'mime' => 'application/pdf',
                'size' => 1024,
            ],
        ];

        // 1. Submit tiket -> pos 1 (TU) aktif, pos 2 (KEPEG) waiting
        $submission = $engine->createAndSubmit(
            $pegawai,
            $service,
            ['judul' => 'Cuti Tahunan 3 Hari'],
            $initialFile
        );

        $this->assertEquals('in_progress', $submission->status);
        $this->assertTrue($service->fresh()->is_locked_after_use);

        $states = $submission->stepStates()->orderBy('step_order')->get();
        $this->assertCount(3, $states);
        $this->assertEquals('active', $states[0]->status);
        $this->assertEquals($adminTu->division_id, $states[0]->division_id);
        $this->assertEquals('waiting', $states[1]->status);
        $this->assertEquals($adminKepeg->division_id, $states[1]->division_id);
        $this->assertEquals('waiting', $states[2]->status);

        // 2. Admin beda divisi (KEPEG) ditolak 403
        $tuDivision = Division::findOrFail($adminTu->division_id);
        try {
            $engine->claimStep($adminKepeg, $submission);
            $this->fail('Admin beda divisi seharusnya ditolak dengan DomainActionException 403.');
        } catch (DomainActionException $e) {
            $this->assertEquals(403, $e->statusCode);
            $this->assertEquals(
                "Sedang dikerjakan oleh bagian {$tuDivision->name}, tunggu sampai giliranmu.",
                $e->getMessage()
            );
        }

        // 3. Admin pos 1 (TU) claim & approve (dengan update berkas)
        $claimedState = $engine->claimStep($adminTu, $submission);
        $this->assertEquals($adminTu->id, $claimedState->claimed_by_user_id);

        $updatedFiles = array_merge($initialFile, [
            [
                'name' => 'disposisi_tu.pdf',
                'path' => 'submissions/test/disposisi_tu.pdf',
                'disk' => 'local',
                'mime' => 'application/pdf',
                'size' => 2048,
            ],
        ]);

        $updatedSubmission = $engine->approveStep(
            $adminTu,
            $submission,
            $updatedFiles,
            'Berkas lengkap, diteruskan ke Kepegawaian.'
        );

        // 4. Verifikasi geser ke pos 2 (KEPEG)
        $refreshedStates = $updatedSubmission->stepStates()->orderBy('step_order')->get();
        $this->assertEquals('completed', $refreshedStates[0]->status);
        $this->assertEquals('active', $refreshedStates[1]->status);
        $this->assertEquals($adminKepeg->division_id, $refreshedStates[1]->division_id);
        $this->assertEquals('waiting', $refreshedStates[2]->status);
        $this->assertEquals($refreshedStates[1]->service_step_id, $updatedSubmission->current_step_id);

        // 5. Verifikasi audit_logs tercatat (submitted, claimed, approved + before/after snapshot)
        $logs = AuditLog::query()
            ->where('submission_id', $submission->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $logs);
        $this->assertEquals(['submitted', 'claimed', 'approved'], $logs->pluck('action')->all());

        $approveLog = $logs->last();
        $this->assertEquals($adminTu->id, $approveLog->actor_id);
        $this->assertEquals($adminTu->division_id, $approveLog->division_id);
        $this->assertCount(1, $approveLog->before_snapshot['attachments']);
        $this->assertCount(2, $approveLog->after_snapshot['attachments']);
        $this->assertEquals('Berkas lengkap, diteruskan ke Kepegawaian.', $approveLog->notes);
    }

    public function test_api_v1_sanctum_auth_and_submission_flow(): void
    {
        Storage::fake('local');

        $service = Service::where('code', 'CUTI_SAKIT')->firstOrFail();

        // Admin ditolak di endpoint API khusus pegawai
        $this->postJson('/api/v1/auth/login', [
            'login' => 'admin.tu@kemenag-tmg.test',
            'password' => 'Password123!',
        ])->assertStatus(403);

        // Pegawai login menggunakan NIP
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'login' => '199204152019031005',
            'password' => 'Password123!',
            'device_name' => 'phpunit-mobile',
        ])->assertOk()
          ->assertJsonStructure(['token', 'token_type', 'user']);

        $token = $loginRes->json('token');
        $headers = ['Authorization' => "Bearer {$token}"];

        // Cek /me & /services
        $this->getJson('/api/v1/me', $headers)
            ->assertOk()
            ->assertJsonPath('user.role', 'pegawai');

        $this->getJson('/api/v1/services', $headers)
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Submit tiket dengan berkas PDF ke storage privat
        $file = UploadedFile::fake()->create('izin_sakit.pdf', 120, 'application/pdf');
        $createRes = $this->post('/api/v1/submissions', [
            'service_id' => $service->id,
            'judul' => 'Izin Sakit 2 Hari',
            'keterangan' => 'Surat dokter terlampir',
            'attachments' => [$file],
        ], array_merge($headers, ['Accept' => 'application/json']))
            ->assertCreated()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.step_states.0.status', 'active')
            ->assertJsonPath('data.step_states.1.status', 'waiting');

        $ticketNumber = $createRes->json('data.ticket_number');
        $submission = Submission::where('ticket_number', $ticketNumber)->firstOrFail();
        $storedPath = $submission->attachments_json[0]['path'];
        Storage::disk('local')->assertExists($storedPath);

        // List & detail
        $this->getJson('/api/v1/submissions', $headers)
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson("/api/v1/submissions/{$ticketNumber}", $headers)
            ->assertOk()
            ->assertJsonPath('data.ticket_number', $ticketNumber)
            ->assertJsonPath('data.audit_logs.0.action', 'submitted');

        // Logout mencabut token
        $this->postJson('/api/v1/auth/logout', [], $headers)
            ->assertOk();
    }

    public function test_api_v1_domain_exception_json_format(): void
    {
        $pegawai = User::where('email', 'pegawai@kemenag-tmg.test')->firstOrFail();
        $superAdmin = User::where('email', 'superadmin@kemenag-tmg.test')->firstOrFail();

        $inactiveService = Service::create([
            'code' => 'TEST_DRAFT',
            'name' => 'Layanan Draft',
            'status' => 'draft',
            'version' => 1,
            'is_locked_after_use' => false,
            'created_by' => $superAdmin->id,
        ]);

        $token = $pegawai->createToken('test')->plainTextToken;
        $this->postJson('/api/v1/submissions', [
            'service_id' => $inactiveService->id,
            'judul' => 'Uji Layanan Nonaktif',
        ], ['Authorization' => "Bearer {$token}"])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'context'])
            ->assertJsonPath('message', 'Layanan belum aktif.');
    }

    public function test_web_views_render_cleanly(): void
    {
        $pegawai = User::where('email', 'pegawai@kemenag-tmg.test')->firstOrFail();
        $superAdmin = User::where('email', 'superadmin@kemenag-tmg.test')->firstOrFail();

        $this->actingAs($pegawai)->get('/portal')->assertOk();
        $this->actingAs($superAdmin)->get('/super-admin')->assertOk();
    }

    public function test_admin_workspace_renders_with_active_division_session(): void
    {
        $adminTu = User::where('email', 'admin.tu@kemenag-tmg.test')->firstOrFail();

        $this->post('/login', [
            'login' => $adminTu->email,
            'password' => 'Password123!',
        ])->assertRedirect('/admin/workspace');

        $division = Division::findOrFail($adminTu->division_id);
        $this->assertNotNull($division->active_session_id);
        $this->assertEquals($adminTu->id, $division->active_user_id);

        $this->actingAs($adminTu)
            ->withCookie(config('session.cookie'), $division->active_session_id)
            ->get('/admin/workspace')
            ->assertOk();
    }
}
