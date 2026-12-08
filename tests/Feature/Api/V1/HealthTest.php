<?php

namespace Tests\Feature\Api\V1;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_endpoint_reports_the_api_is_running(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('message', 'Teman UT API berjalan.')
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonStructure([
                'message',
                'data' => ['status'],
                'meta',
            ])
            ->assertJsonMissingPath('data.environment')
            ->assertJsonMissingPath('data.database');
    }

    public function test_health_endpoint_is_reachable_from_a_browser_origin(): void
    {
        $this->withHeaders(['Origin' => 'http://localhost:3000'])
            ->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }

    public function test_health_hides_database_failure_details(): void
    {
        DB::shouldReceive('connection')->once()->andThrow(new RuntimeException('private database details'));

        $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertJsonPath('code', 'SERVICE_UNAVAILABLE')
            ->assertDontSee('private database details');
    }
}
