<?php

namespace Tests\Feature;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\OutboxEvent;
use App\Models\TransitionRound;
use App\Support\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Zugriffe ausserhalb der laufenden Organisation (#338): nur über die benannten Wege inOrganization() und
 * acrossOrganizations() aus BelongsToOrganization; jedes Modell mit organization_id trägt den Filter.
 */
final class OrganizationScopeTest extends TestCase
{
    use RefreshDatabase;

    private const A = '01937a00-0000-7000-8000-0000000000aa';

    private const B = '01937a00-0000-7000-8000-0000000000bb';

    /**
     * Modelle mit organization_id, die den Filter bewusst nicht tragen.
     *
     * @var array<class-string<Model>, string>
     */
    private const WITHOUT_FILTER = [
        OutboxEvent::class => 'Versand über alle Schulen durch den Outbox-Befehl; die Organisation steht im Ereignis',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['registry.tenants' => ['schule-a.example' => self::A, 'schule-b.example' => self::B]]);
    }

    protected function tearDown(): void
    {
        Organization::set(null);
        parent::tearDown();
    }

    public function test_kein_direktes_aufheben_des_filters_ausserhalb_des_benannten_wegs(): void
    {
        $found = [];
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            if ($file->getRelativePathname() === 'Models/Concerns/BelongsToOrganization.php') {
                continue;
            }
            if (preg_match('/withoutGlobalScopes?\s*\(/', $file->getContents()) === 1) {
                $found[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $found, 'Filter der Organisation nur über inOrganization() oder acrossOrganizations() aufheben.');
    }

    public function test_jedes_modell_mit_organisation_traegt_den_filter(): void
    {
        $missing = [];
        $checked = 0;
        foreach (Finder::create()->files()->in(app_path('Models'))->depth(0)->name('*.php') as $file) {
            $class = 'App\\Models\\'.$file->getBasename('.php');
            if (! class_exists($class) || ! is_subclass_of($class, Model::class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            $table = (new $class)->getTable();
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'organization_id')) {
                continue;
            }
            $checked++;
            $filtered = in_array(BelongsToOrganization::class, class_uses_recursive($class), true);
            if (! $filtered && ! array_key_exists($class, self::WITHOUT_FILTER)) {
                $missing[] = $class;
            }
        }

        $this->assertGreaterThan(20, $checked, 'Es wurden zu wenige Modelle geprüft.');
        $this->assertSame([], $missing, 'Modelle mit organization_id ohne BelongsToOrganization.');
    }

    public function test_in_organization_ersetzt_den_filter_und_entfernt_ihn_nie_ersatzlos(): void
    {
        $roundA = Organization::run(self::A, fn () => TransitionRound::factory()->create(['school_year_start' => 2027]));
        $roundB = Organization::run(self::B, fn () => TransitionRound::factory()->create(['school_year_start' => 2028]));

        Organization::run(self::A, function () use ($roundA, $roundB): void {
            $this->assertNull(TransitionRound::query()->find($roundB->id), 'Laufende Schule A sieht B nicht');
            $this->assertNotNull(TransitionRound::query()->inOrganization(self::B)->find($roundB->id));
            $this->assertNull(TransitionRound::query()->inOrganization(self::B)->find($roundA->id), 'Mit B ist A nicht sichtbar');
            $this->assertSame(2, TransitionRound::query()->acrossOrganizations()->count());
            $this->assertSame(1, TransitionRound::query()->count(), 'Der Filter gilt für die nächste Abfrage wieder');
        });
    }
}
