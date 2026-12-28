<?php

namespace Tests\Feature;

use App\Demo\DemoData;
use App\Demo\DemoMailbox;
use App\Demo\DemoSandbox;
use App\Models\PlacementDecision;
use App\Models\SecondaryClassAssignment;
use App\Models\SecondarySchoolHouseHead;
use App\Models\SecondTalkPlan;
use App\Models\SendingMunicipality;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Testing\TestMode;
use App\Transition\Process\StudentStage;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Mime\Email;
use Tests\Concerns\DemoFixtures;
use Tests\TestCase;

/**
 * Demo zurücksetzen und Zufallsdaten (#162, #240, Auflagen 824, 826): Vorlage mit Kindern in allen Ständen, nur
 * erfundene Adressen, keine AHV-Nummer; Löschen aller Spielwiesen um Mitternacht und einzelner nach Inaktivität.
 */
final class DemoResetTest extends TestCase
{
    use DemoFixtures, RefreshDatabase;

    public function test_zuruecksetzen_nur_auf_der_demo_instanz(): void
    {
        $this->artisan('registry:demo-zuruecksetzen', ['--force' => true])->assertFailed();
        $this->artisan('registry:demo-spielwiesen-aufraeumen')->assertFailed();
        $this->artisan('registry:demo-daten')->assertFailed();
    }

    public function test_mitternacht_loescht_alle_spielwiesen_und_erzeugt_die_vorlage_neu(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $first = $this->startDemo();
        $this->newVisitor();
        $second = $this->startDemo();
        $this->inSandbox($first, fn () => DemoMailbox::store((new Email)->from('a@b.example')->to('c@d.example')->subject('Alt')->text('x')));
        $this->assertSame(2, DemoSandbox::count());
        $before = (int) filemtime(DemoSandbox::templatePath());
        touch(DemoSandbox::templatePath(), $before - 3600);

        $this->artisan('registry:demo-zuruecksetzen', ['--force' => true, '--seed' => 99, '--kinder' => 12])->assertSuccessful();

        $this->assertSame(0, DemoSandbox::count());
        $this->assertFalse(DemoSandbox::exists($first));
        $this->assertFalse(DemoSandbox::exists($second));
        $this->assertDirectoryDoesNotExist(DemoSandbox::sandboxDirectory().'/'.DemoSandbox::key($first));
        $this->assertTrue(DemoSandbox::templateReady());
        $this->assertGreaterThan($before - 3600, (int) filemtime(DemoSandbox::templatePath()), 'Vorlage neu erzeugt');

        // Besuch mit gelöschter Spielwiese: Sitzung endet, Einstieg neu
        $this->get('/verwaltung/einschulungen')->assertRedirect('/demo');
        $this->assertGuest();
        $this->assertNull(session(DemoSandbox::SESSION_KEY));
    }

    public function test_erster_start_prueft_die_konfigurierte_ablage(): void
    {
        $this->enableDemo();
        $this->assertFalse(DemoSandbox::templateReady());
        $this->artisan('registry:demo-zuruecksetzen', ['--force' => true, '--nur-wenn-fehlt' => true, '--seed' => 5, '--kinder' => 8])->assertSuccessful();
        $this->assertTrue(DemoSandbox::templateReady());
        $this->assertStringStartsWith($this->demoRoot, DemoSandbox::templatePath());

        $id = $this->startDemo();
        $before = (int) filemtime(DemoSandbox::templatePath());
        touch(DemoSandbox::templatePath(), $before - 3600);
        $this->artisan('registry:demo-zuruecksetzen', ['--force' => true, '--nur-wenn-fehlt' => true])->assertSuccessful();
        $this->assertSame($before - 3600, (int) filemtime(DemoSandbox::templatePath()), 'Vorlage vorhanden: nichts neu');
        $this->assertTrue(DemoSandbox::exists($id));
        $this->assertFileDoesNotExist(DemoSandbox::resetFlagPath());
    }

    /** Nach einem Update mit neuen Migrationen passen Vorlage und Spielwiesen nicht mehr (sonst Fehler 500 bis Mitternacht). */
    public function test_start_nach_update_mit_neuen_migrationen_erzeugt_die_vorlage_neu(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $this->assertTrue(DemoSandbox::templateCurrent());
        $id = $this->startDemo();
        // Vorlage aus einer älteren Version: die letzte Migration fehlt
        $pdo = new \PDO('sqlite:'.DemoSandbox::templatePath());
        $pdo->exec('delete from migrations where id = (select max(id) from migrations)');
        $this->assertFalse(DemoSandbox::templateCurrent());

        $this->artisan('registry:demo-zuruecksetzen', ['--force' => true, '--nur-wenn-fehlt' => true, '--seed' => 5, '--kinder' => 8])->assertSuccessful();

        $this->assertTrue(DemoSandbox::templateCurrent());
        $this->assertFalse(DemoSandbox::exists($id), 'Spielwiese mit altem Datenbankstand gelöscht');
        $this->get('/verwaltung/einschulungen')->assertRedirect('/demo');
        $this->startDemo();
        $this->get('/verwaltung/einschulungen')->assertOk();
    }

    public function test_scheitert_der_neubau_nach_einem_update_bleibt_keine_veraltete_vorlage(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        // neue Version mit einer Migration, die scheitert
        $migrations = $this->demoRoot.'/migrationen';
        File::ensureDirectoryExists($migrations);
        File::put($migrations.'/2099_01_01_000000_scheitert.php', <<<'PHP'
            <?php
            return new class extends \Illuminate\Database\Migrations\Migration
            {
                public function up(): void
                {
                    throw new \RuntimeException('Erfundener Fehler im Test.');
                }
            };
            PHP);
        $this->app->make('migrator')->path($migrations);

        $this->artisan('registry:demo-zuruecksetzen', ['--force' => true, '--nur-wenn-fehlt' => true])->assertFailed();

        $this->assertFalse(DemoSandbox::templateReady());
        $this->get('/demo')->assertOk();
        $this->post('/demo')->assertRedirect();
        $this->assertNull(session(DemoSandbox::SESSION_KEY));
        $this->assertFileDoesNotExist(DemoSandbox::resetFlagPath());
    }

    public function test_spielwiesen_nach_vier_stunden_ohne_nutzung_geloescht(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $old = $this->startDemo();
        $this->newVisitor();
        $fresh = $this->startDemo();
        touch(DemoSandbox::databasePath($old), time() - 4 * 3600 - 60);
        touch(DemoSandbox::databasePath($fresh), time() - 3 * 3600);

        $this->artisan('registry:demo-spielwiesen-aufraeumen')->assertSuccessful();

        $this->assertFalse(DemoSandbox::exists($old));
        $this->assertTrue(DemoSandbox::exists($fresh));
        $this->assertTrue(DemoSandbox::templateReady(), 'Vorlage bleibt');
    }

    public function test_nutzung_haelt_die_spielwiese_am_leben(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $id = $this->startDemo();
        touch(DemoSandbox::databasePath($id), time() - 4 * 3600 - 60);
        $this->get('/verwaltung/einschulungen')->assertOk();

        $this->artisan('registry:demo-spielwiesen-aufraeumen')->assertSuccessful();
        $this->assertTrue(DemoSandbox::exists($id));
    }

    public function test_zufallsdaten_in_allen_staenden_nur_erfunden(): void
    {
        $this->enableDemo();
        $this->prepareTemplate();
        $id = $this->startDemo();

        $this->inSandbox($id, function (): void {
            $this->assertTrue(TestMode::instanceMarked());
            $round = TransitionRound::query()->sole();
            $this->assertSame(RoundStatus::Open, $round->status);
            $this->assertSame(DemoData::schoolYear(), $round->school_year_start);
            $this->assertSame(['Primarschule Ahorn', 'Primarschule Linde', 'Primarschule Birke'], SendingMunicipality::query()->orderBy('sort_order')->pluck('name')->all());
            $this->assertTrue(User::query()->where('role', User::TEST_ALL)->exists());
            $this->assertTrue(User::query()->where('role', User::PRIMARY_OFFICE)->exists(), 'Testperson der Primarschulverwaltung');

            $this->assertSame(['school_head'], SecondarySchoolHouseHead::query()->with('user')->get()->map(fn (SecondarySchoolHouseHead $h): ?string => $h->user?->role)->all(), 'Schulleitung führt ein Schulhaus (#439)');

            $students = TransitionStudent::query()->with(['form', 'placementDecisions'])->get();
            $this->assertCount(20, $students);
            $stages = $students->map(fn (TransitionStudent $s): string => StudentStage::of($s, true)->value)->unique()->all();
            foreach ([StudentStage::Open, StudentStage::Draft, StudentStage::AgreedFirst, StudentStage::NotEntering] as $stage) {
                $this->assertContains($stage->value, $stages, 'Stand '.$stage->value);
            }

            // Auflage 824: keine AHV-Nummer, Adressen nur .example, keine gültige Telefonnummer
            $this->assertSame(0, DB::table('transition_students')->whereNotNull('social_security_number')->count());
            foreach ([...TransitionGuardian::query()->pluck('email')->all(), ...TransitionTeacher::query()->pluck('email')->all(), ...User::query()->pluck('email')->all()] as $email) {
                $this->assertMatchesRegularExpression('/@[a-z0-9.-]+\.example$/', (string) $email);
            }
            $this->assertSame(0, DB::table('paper_scans')->count(), 'keine Scans');
        });
    }

    public function test_generator_mit_mehr_kindern_zeigt_zweitgespraech_ze2_schulpflege_und_klasseneinteilung(): void
    {
        $this->enableDemo();
        // direkt in die Testdatenbank (wie auf einer markierten dev-Testinstanz)
        TestMode::markInstance(true, true);
        $this->artisan('registry:demo-daten', ['--seed' => 1234, '--kinder' => 75])->assertSuccessful();
        $this->artisan('registry:demo-daten', ['--seed' => 1234])->assertFailed();

        $students = TransitionStudent::query()->with(['form', 'placementDecisions'])->get();
        $this->assertCount(75, $students);
        $stages = $students->map(fn (TransitionStudent $s): string => StudentStage::of($s, true)->value)->unique()->all();
        foreach ([StudentStage::Open, StudentStage::Draft, StudentStage::AgreedFirst, StudentStage::AgreedSecond, StudentStage::NotEntering] as $stage) {
            $this->assertContains($stage->value, $stages, 'Stand '.$stage->value);
        }
        $this->assertTrue(PlacementDecision::query()->where('stage', 3)->exists(), 'Entscheid der Schulpflege');
        $this->assertTrue(SecondTalkPlan::query()->exists(), 'Zweitgespräch geplant');
        $this->assertTrue(SecondaryClassAssignment::query()->exists(), 'Klasseneinteilung');
        $this->assertSame(0, DB::table('transition_students')->whereNotNull('social_security_number')->count());
    }

    public function test_gleicher_seed_gleiche_namen(): void
    {
        $this->enableDemo();
        TestMode::markInstance(true, true);
        DB::beginTransaction();
        DemoData::generate(42, 12);
        $first = TransitionStudent::query()->orderBy('family_name')->orderBy('given_name')->get()->map(fn ($s) => $s->given_name.' '.$s->family_name)->all();
        DB::rollBack();
        DemoData::generate(42, 12);
        $second = TransitionStudent::query()->orderBy('family_name')->orderBy('given_name')->get()->map(fn ($s) => $s->given_name.' '.$s->family_name)->all();
        $this->assertSame($first, $second);
    }
}
