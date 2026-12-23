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
        // Ausnahmeregister (U11, #25): beschriebene Verwaltungsoperationen ohne API-Route bis Ident
        $this->assertOpenApiConforms(base_path('openapi/registry-v1.json'), OpenApiContractTest::plannedOperations());
    }

    public function test_platform(): void
    {
        $this->assertPlatformEndpointsConform();
    }

    public function test_logging(): void
    {
        $this->assertLoggingMasksPersonalData();
    }

    /** Kanal des Images (#441) */
    public function test_logging_im_container(): void
    {
        $this->assertLoggingMasksPersonalData('stderr');
    }

    public function test_data_classes(): void
    {
        $this->assertDataClassesComplete();
    }

    public function test_roles(): void
    {
        // Rollen reader ⊆ editor ⊆ admin, read_sensitive nur admin; Matrix docs/ROLLEN-RECHTE.md aktuell
        $this->assertRolesConform();
    }
}
