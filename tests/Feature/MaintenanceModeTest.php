<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\App;
use Tests\TestCase;

class MaintenanceModeTest extends TestCase
{
    public function test_api_v1_returns_clean_json_503_during_maintenance_mode(): void
    {
        $maintenance = App::maintenanceMode();
        $maintenance->activate(['except' => ['/up'], 'status' => 503]);

        try {
            $this->getJson('/api/v1/services')
                ->assertStatus(503)
                ->assertJson([
                    'status' => 503,
                    'maintenance' => true,
                ])
                ->assertJsonStructure(['status', 'maintenance', 'message']);

            $this->get('/api/v1/services')
                ->assertStatus(503)
                ->assertJson([
                    'status' => 503,
                    'maintenance' => true,
                ]);
        } finally {
            $maintenance->deactivate();
        }
    }

    public function test_web_returns_minimal_maintenance_page_during_maintenance_mode(): void
    {
        $maintenance = App::maintenanceMode();
        $maintenance->activate(['except' => ['/up'], 'status' => 503]);

        try {
            $this->get('/login')
                ->assertStatus(503)
                ->assertSee('Sistem Sedang Dalam Pemeliharaan');
        } finally {
            $maintenance->deactivate();
        }
    }
}
