<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class StartTest extends TestCase
{
    use RefreshDatabase;

    public function test_startseite_zeigt_version(): void
    {
        $this->withoutVite()
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('start')
                ->where('version', trim((string) file_get_contents(base_path('VERSION')))));
    }

    public function test_up_antwortet(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_openapi_wird_ausgeliefert(): void
    {
        $this->get('/openapi/registry-v1.json')
            ->assertOk()
            ->assertJsonPath('info.x-eduksx-module', 'registry');
    }
}
