<?php

namespace Tests\Feature;

use EduKSX\Core\Testing\AssertsConformance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Konformitätstest der EduKSX-Plattform (DB-Standard E5, API-Standard D8), Stufe 1 «Kern» (Modulvorlage M3).
 */
final class ConformanceTest extends TestCase
{
    use AssertsConformance, RefreshDatabase;

    public function test_database(): void
    {
        $this->assertDatabaseConforms();
    }

    public function test_api_basics(): void
    {
        $this->assertApiBasicsConform();
    }

    public function test_openapi(): void
    {
        $this->assertOpenApiConforms(base_path('openapi/registry-v1.json'));
    }

    public function test_platform(): void
    {
        $this->assertPlatformEndpointsConform();
    }

    public function test_logging(): void
    {
        $this->assertLoggingMasksPersonalData();
    }
}
