<?php

namespace Tests\Feature;

use App\Models\PlacementDecision;
use App\Models\ProvisionalPlacement;
use App\Models\TransitionStudent;
use App\Transition\Form\TransitionFormService;
use App\Transition\Process\NotEnteringService;
use App\Transition\SubjectAccess\SubjectAccessReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Provisorische Zuteilung der Klassenlehrperson (#288, Paket L2, Auflagen 1100–1105): Tabelle der eigenen Klasse,
 * Werte nur aus dem Sek-Modell, verschlüsselt, nur Angebot im ZE1, gelöscht mit dem ZE1, bei «nicht eintretend» und
 * beim Abschluss der Einschulung; nie bei der Verwaltung.
 */
class ProvisionalPlacementTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->round->forceFill(['divisions' => 'A,B,C', 'level_subjects' => 'mathematics,english', 'levels' => 'I,II,III'])->save();
    }

    private function url(?TransitionStudent $student = null): string
    {
        return '/uebertritt/zuteilung/'.($student ?? $this->student)->id;
    }

    public function test_tabelle_speichern_und_lesen(): void
    {
        $this->signInTeacher();
        $this->get('/uebertritt/zuteilung')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/zuteilung')
            ->has('students', 2)
            ->has('school_model.divisions', 3)
            ->has('school_model.subjects', 2)
            ->where('students.0.source', 'none')
            ->where('students.0.editable', true));

        $this->put($this->url(), ['division' => 'B', 'levels' => ['mathematics' => 'II', 'english' => ''], 'lock_version' => 0])
            ->assertSessionHasNoErrors();
        $row = ProvisionalPlacement::query()->sole();
        $this->assertSame('B', $row->division);
        $this->assertSame(['mathematics' => 'II'], $row->levels);
        // verschlüsselt in der Datenbank (Auflage 1101)
        $raw = DB::table('provisional_placements')->sole();
        $this->assertStringNotContainsString('II', (string) $raw->levels);
        $this->assertNotSame('B', $raw->division);

        $this->get('/uebertritt/zuteilung')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.source', 'proposal')
            ->where('students.0.division', 'B')
            ->where('students.0.levels.mathematics', 'II')
            ->where('students.0.lock_version', 0));
        $this->put($this->url(), ['division' => 'C', 'levels' => ['mathematics' => 'II'], 'lock_version' => 0])->assertSessionHasNoErrors();
        $this->assertSame(1, ProvisionalPlacement::query()->sole()->lock_version);

        // veralteter Stand: Konflikt
        $this->put($this->url(), ['division' => 'A', 'levels' => [], 'lock_version' => 0])->assertSessionHasErrors('lock_version');
        // alles leer: Vorschlag gelöscht
        $this->put($this->url(), ['division' => null, 'levels' => [], 'lock_version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, ProvisionalPlacement::query()->count());
    }

    public function test_nur_werte_des_sek_modells(): void
    {
        $this->round->forceFill(['divisions' => 'A,B', 'levels' => 'I,II'])->save();
        $this->signInTeacher();
        $this->put($this->url(), ['division' => 'C', 'levels' => [], 'lock_version' => 0])->assertSessionHasErrors('division');
        $this->put($this->url(), ['division' => 'A', 'levels' => ['mathematics' => 'III'], 'lock_version' => 0])->assertSessionHasErrors('levels');
        $this->put($this->url(), ['division' => 'A', 'levels' => ['german' => 'I'], 'lock_version' => 0])->assertSessionHasErrors('levels');
        $this->assertSame(0, ProvisionalPlacement::query()->count());
    }

    public function test_fremde_klasse_404(): void
    {
        $this->signInTeacher();
        $this->put($this->url($this->foreignStudent), ['division' => 'A', 'levels' => [], 'lock_version' => 0])->assertNotFound();
        $this->assertSame(0, ProvisionalPlacement::query()->count());
    }

    public function test_ze1_bietet_uebernahme_an_und_loescht_den_vorschlag(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), ['division' => 'B', 'levels' => ['mathematics' => 'II'], 'lock_version' => 0])->assertSessionHasNoErrors();
        $url = '/uebertritt/kinder/'.$this->student->id;
        // nur Angebot: der ZE1 selbst bleibt leer (Auflage 1104)
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ze1.division', '')
            ->where('ze1_proposal.division', 'B')
            ->where('ze1_proposal.levels.mathematics', 'II'));
        $this->assertSame(0, PlacementDecision::query()->count());

        // Speichern ohne Abteilung im ZE1: Vorschlag bleibt
        $this->put($url, $this->payload(['ze1' => ['division' => null]]))->assertSessionHasNoErrors();
        $this->assertSame(1, ProvisionalPlacement::query()->count());

        // ZE1 mit Abteilung gespeichert: Vorschlag gelöscht (Auflage 1103), Zeile nur noch lesen
        $this->put($url, $this->payload(['ze1' => ['division' => 'A']]))->assertSessionHasNoErrors();
        $this->assertSame(0, ProvisionalPlacement::query()->count());
        $this->get('/uebertritt/zuteilung')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.source', 'ze1')
            ->where('students.0.division', 'A')
            ->where('students.0.editable', false));
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('ze1_proposal', null));
        $this->put($this->url(), ['division' => 'B', 'levels' => [], 'lock_version' => 0])->assertSessionHasErrors('division');
    }

    public function test_nicht_eintretend_und_abschluss_loeschen(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), ['division' => 'B', 'levels' => [], 'lock_version' => 0])->assertSessionHasNoErrors();
        $lea = TransitionStudent::query()->where('transition_class_id', $this->class->id)->where('given_name', 'Léa')->sole();
        $this->put($this->url($lea), ['division' => 'A', 'levels' => [], 'lock_version' => 0])->assertSessionHasNoErrors();
        $this->assertSame(2, ProvisionalPlacement::query()->count());

        app(NotEnteringService::class)->mark($this->student->fresh());
        $this->assertSame(1, ProvisionalPlacement::query()->count());

        // Abschluss der Einschulung über die Verwaltung
        $this->flushSession();
        $this->signIn('admin');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, ProvisionalPlacement::query()->count());
    }

    public function test_frist_abgelaufen_nur_lesen(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), ['division' => 'B', 'levels' => [], 'lock_version' => 0])->assertSessionHasNoErrors();
        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString()])->save();
        $this->get('/uebertritt/zuteilung')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.editable', false));
        $this->put($this->url(), ['division' => 'A', 'levels' => [], 'lock_version' => 0])->assertSessionHasErrors('division');
        $this->assertSame('B', ProvisionalPlacement::query()->sole()->division);
    }

    public function test_klassenwechsel_loescht_den_vorschlag(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), ['division' => 'B', 'levels' => [], 'lock_version' => 0])->assertSessionHasNoErrors();
        $student = $this->student->fresh();
        $student->forceFill(['transition_class_id' => $this->foreignStudent->transition_class_id])->save();
        $this->assertSame(0, ProvisionalPlacement::query()->count());
    }

    public function test_auskunft_zeigt_den_vorschlag_solange_er_besteht(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), ['division' => 'B', 'levels' => ['mathematics' => 'II'], 'lock_version' => 0])->assertSessionHasNoErrors();
        $this->flushSession();
        $admin = $this->signIn('admin');
        $report = SubjectAccessReport::forStudent($admin, $this->student->fresh(), SubjectAccessReport::REQUESTER_STUDENT, 'AK-2027-1', false);
        $category = collect($report['categories'])->firstWhere('key', 'provisional');
        $this->assertSame('data', $category['status']);
        $values = collect($category['entries'][0])->pluck('value', 'label')->all();
        $this->assertSame('B', $values['Abteilung']);
        $this->assertSame('Mathematik II', $values['Stufen']);
    }

    public function test_nie_bei_der_verwaltung_export_oder_statistik(): void
    {
        // Wächter (Auflage 1102): Modell, Dienst und Tabelle kommen nur in den vorgesehenen Klassen vor (Seite der KLP,
        // Löschwege, Datenklassen, Auskunft)
        $allowed = [
            'Models/ProvisionalPlacement.php', 'Transition/Provisional/ProvisionalPlacements.php',
            'Http/Controllers/Uebertritt/ProvisionalPlacementController.php', 'Http/Controllers/Uebertritt/StudentController.php',
            'Transition/SubjectAccess/SubjectAccessReport.php', 'Models/PlacementDecision.php', 'Models/TransitionStudent.php',
            'Transition/Process/TransitionDataEraser.php', 'Http/Controllers/Verwaltung/TransitionRoundController.php',
            'Retention/HistoryRetention.php', 'Retention/RetentionCatalog.php', 'Retention/Categories/PersonalCategory.php',
            'Data/RegistryDataClasses.php', 'Data/Purposes.php',
            // Elternansicht nur mit Schalter UND Freigabe (#294, F1, Auflagen 1110–1112)
            'Http/Controllers/Eltern/OverviewController.php', 'Transition/Parents/Preinfo/ParentPreinformation.php',
        ];
        $offending = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen(app_path()) + 1);
            if (in_array($relative, $allowed, true)) {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            if (str_contains($content, 'ProvisionalPlacement') || str_contains($content, 'provisional_placements')) {
                $offending[] = $relative;
            }
        }
        $this->assertSame([], $offending);
    }

    /** @return array<string, mixed> */
    private function payload(array $extra = []): array
    {
        return array_replace_recursive([
            'lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id)),
            'personal' => ['family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12', 'reviewed' => true],
            'guardians' => ['1' => ['relationship_type' => 'mother', 'last_name' => 'Bärtschi', 'first_name' => 'Erika', 'email' => 'e.baertschi@eltern.example', 'mobile_phone' => '']],
            'ze1' => ['division' => null],
        ], $extra);
    }
}
