<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoFenixLocalCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_demo_command_requires_explicit_database_confirmation(): void
    {
        $this->artisan('demo:cargar-local')
            ->expectsOutput('La carga local requiere APP_ENV=local y --confirmar-base=gymcontrol.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('socios', 0);
    }

    public function test_local_demo_command_refuses_to_run_outside_local_environment(): void
    {
        $this->artisan('demo:cargar-local', ['--confirmar-base' => 'gymcontrol'])
            ->expectsOutput('La carga local requiere APP_ENV=local y --confirmar-base=gymcontrol.')
            ->assertExitCode(1);

        $this->assertDatabaseCount('socios', 0);
    }
}
