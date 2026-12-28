<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\ResponseController;
use App\Models\ConversationAppointment;
use App\Models\ParentAccess;
use App\Models\ParentPreliminaryResponse;
use App\Models\PlacementDecision;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Process\NotEnteringService;
use App\Transition\Process\RoundSchedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Vorinformation der Eltern (#228, Paket E5, Auflagen 737, 738, 743, 601): je Person «einverstanden» bzw. «im Gespräch
 * besprechen», nie die Abteilung, die andere Person sieht die Antwort nicht, KLP «Meine Klasse» nur ja/nein, Stand je
 * Kind nur auf «Eltern» und beim Kind, nichts für die Verwaltung, nicht im PDF; änderbar bis zum Gespräch, gelöscht mit
 * dem erfassten ZE1, bei «nicht eintretend» und beim Abschluss. Nur erfundene Daten.
 */
final class ParentPreinformationTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
    }

    private function access(): ParentAccess
    {
        return ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->firstOrFail();
    }

    public function test_rueckmeldung_nur_allowlist_ohne_abteilung_mit_hinweis(): void
    {
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'division' => 'B', 'parent_consent' => null]);
        $this->signInParent();
        $response = $this->get('/eltern/rueckmeldung')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('eltern/rueckmeldung')
            ->where('response', null)
            ->where('editable', true));
        $props = $this->assertParentProps($response, ResponseController::PROPS);
        $json = (string) json_encode($props, JSON_UNESCAPED_UNICODE);
        foreach (['division', 'Abteilung', 'Vaterteil', $this->student->id] as $value) {
            $this->assertStringNotContainsString($value, $json, $value);
        }
        // der Hinweis steht auf der Seite
        $page = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(resource_path('js/pages/eltern/rueckmeldung.tsx')));
        $this->assertStringContainsString('Ihre Antwort dient der Vorbereitung auf das Gespräch. Sie ersetzt die Unterschrift auf dem Zuteilungsentscheid nicht.', $page);
        $this->assertStringContainsString('Ich bin mit der voraussichtlichen Zuteilung einverstanden.', $page);
        $this->assertStringContainsString('Ich möchte die Zuteilung im Gespräch besprechen.', $page);
    }

    public function test_speichern_aendern_verschluesselt_und_unbekannte_antwort(): void
    {
        $this->signInParent();
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHasNoErrors();
        $this->put('/eltern/rueckmeldung', ['response' => 'egal'])->assertSessionHasErrors('response');
        $this->put('/eltern/rueckmeldung', ['response' => 'discuss'])->assertSessionHasNoErrors();
        $this->assertSame(1, ParentPreliminaryResponse::query()->count());
        $this->assertSame('discuss', ParentPreliminaryResponse::query()->sole()->response);
        $this->assertStringNotContainsString('discuss', (string) DB::table('parent_preliminary_responses')->value('response'));
        $this->get('/eltern/rueckmeldung')->assertInertia(fn (AssertableInertia $page) => $page->where('response', 'discuss'));
        $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('sections.response.given', true));
        // Protokoll ohne Inhalt
        $log = (string) DB::table('security_events')->where('action', 'parent_preinfo.saved')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('discuss', $log);
        $this->assertStringNotContainsString('agreed', $log);
    }

    public function test_erste_antwort_gleichzeitig_ergibt_keine_zweite_zeile(): void
    {
        $this->signInParent();
        $access = $this->access();
        // Wettlauf nachstellen: gleich nach der Suche (keine Antwort) speichert «eine andere Anfrage» die erste Antwort
        $done = false;
        DB::listen(function (QueryExecuted $query) use (&$done, $access): void {
            if (! $done && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'parent_preliminary_responses')) {
                $done = true;
                DB::table('parent_preliminary_responses')->insert(['id' => (string) Str::uuid7(), 'organization_id' => $access->organization_id, 'transition_round_id' => $this->round->id, 'transition_student_id' => $this->student->id, 'parent_access_id' => $access->id, 'response' => Crypt::encryptString('agreed'), 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        // UNIQUE je Zugang verletzt: eigene Transaktion (Savepoint) und neuer Versuch statt 500
        app(ParentPreinformation::class)->save($access, 'discuss');
        $this->assertSame(1, ParentPreliminaryResponse::query()->count());
        $this->assertSame('discuss', ParentPreliminaryResponse::query()->sole()->response);
    }

    public function test_ze1_nur_ueber_eloquent_geschrieben(): void
    {
        // Wächter (Auflagen 743, 1103): Vorinformation und provisorische Zuteilung löscht PlacementDecision::saved. Schreibt Code die Erklärung der
        // Eltern am Modell vorbei (Query-Builder), bliebe sie stehen – darum hier verboten.
        $offending = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            foreach (file($file->getPathname()) ?: [] as $number => $line) {
                if (str_contains($line, 'parent_consent') && preg_match('/->(update|insert|upsert|updateOrInsert)\(|DB::table\(/', $line) === 1) {
                    $offending[] = $file->getPathname().':'.($number + 1);
                }
                if (preg_match("/DB::table\\('placement_decisions'\\)|PlacementDecision::query\\(\\).*->update\\(/", $line) === 1) {
                    $offending[] = $file->getPathname().':'.($number + 1);
                }
            }
        }
        $this->assertSame([], $offending);
    }

    public function test_andere_person_sieht_antwort_nicht_widerspruch_gibt_gespraech_verlangt(): void
    {
        $this->signInParent();
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHasNoErrors();

        $this->signInParent($this->father);
        $this->get('/eltern/rueckmeldung')->assertInertia(fn (AssertableInertia $page) => $page->where('response', null));
        $this->get('/eltern/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('sections.response.given', false));

        // KLP: einverstanden
        $this->flushSession();
        $this->signInTeacher();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.preinfo', 'agreed'));

        // Widerspruch: «Gespräch verlangt», ohne wer
        $this->signInParentAgain($this->father);
        $this->put('/eltern/rueckmeldung', ['response' => 'discuss'])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->signInTeacher();
        $eltern = $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.preinfo', 'discuss'));
        $kind = $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('parent_preinfo', 'discuss'));
        foreach ([$eltern, $kind] as $response) {
            $json = (string) json_encode($response->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString($this->access()->id, $json);
        }
    }

    public function test_meine_klasse_nur_ja_nein_verwaltung_nichts_pdf_unveraendert(): void
    {
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'division' => 'B', 'parent_consent' => null]);
        $this->signInParent();
        $this->put('/eltern/rueckmeldung', ['response' => 'discuss'])->assertSessionHasNoErrors();

        $this->flushSession();
        $this->signInTeacher();
        $klasse = $this->get('/uebertritt/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('parent_preinfo', true)
            ->where('students', fn ($students): bool => collect($students)->firstWhere('id', $this->student->id)['preinfo_given'] === true
                && collect($students)->where('id', '!=', $this->student->id)->every(fn (array $s): bool => $s['preinfo_given'] === false)));
        $json = (string) json_encode($klasse->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('discuss', $json);
        $this->assertStringNotContainsString('agreed', $json);

        // ZE1 nicht vorausgefüllt, PDF ohne Vorinformation
        $this->assertNull(PlacementDecision::query()->where('transition_student_id', $this->student->id)->sole()->parent_consent);
        $values = (string) json_encode(app(FormPdf::class)->documentValues($this->student->refresh(), DocumentCodes::FORM), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Vorinformation', $values);
        $this->assertStringNotContainsString('besprechen', $values);

        // Verwaltung: weder Stand noch Zahl
        $this->flushSession();
        $this->signIn('admin');
        foreach (['/verwaltung/kinder/'.$this->student->id, '/verwaltung/einschulungen/'.$this->round->id] as $url) {
            $response = $this->get($url)->assertOk();
            $json = (string) json_encode($response->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString('preinfo', $json, $url);
            // der Termin «Vorinformation an Primarschulen …» (#577) und sein Hinweis-Vorschlag sind etwas anderes
            $json = str_replace([RoundSchedule::FIELDS['pre_information_on'], RoundSchedule::DEFAULT_NOTES['pre_information_on']], '', $json);
            $this->assertStringNotContainsString('Vorinformation', $json, $url);
        }
    }

    public function test_nach_dem_termin_nur_lesen(): void
    {
        ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => now()->addDays(3)]);
        $this->signInParent();
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHasNoErrors();
        $this->travel(4)->days();
        $this->signInParentAgain();
        $this->get('/eltern/rueckmeldung')->assertInertia(fn (AssertableInertia $page) => $page->where('editable', false)->where('response', 'agreed'));
        $this->put('/eltern/rueckmeldung', ['response' => 'discuss'])->assertSessionHasErrors('response');
        $this->assertSame('agreed', ParentPreliminaryResponse::query()->sole()->response);
    }

    public function test_ze1_erfasst_loescht_und_sperrt(): void
    {
        $decision = PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'parent_consent' => null]);
        $this->signInParent();
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHasNoErrors();
        // ZE1 ohne Erklärung: bleibt
        $decision->refresh()->forceFill(['conversation_remark' => 'Erfundene Notiz.'])->save();
        $this->assertSame(1, ParentPreliminaryResponse::query()->count());
        // Erklärung erfasst: gelöscht, danach keine neue Antwort
        $decision->refresh()->forceFill(['parent_consent' => 'agreed'])->save();
        $this->assertSame(0, ParentPreliminaryResponse::query()->count());
        $this->get('/eltern/rueckmeldung')->assertInertia(fn (AssertableInertia $page) => $page->where('editable', false)->where('response', null));
        $this->put('/eltern/rueckmeldung', ['response' => 'discuss'])->assertSessionHasErrors('response');
        $this->assertSame(0, ParentPreliminaryResponse::query()->count());
    }

    public function test_nicht_eintretend_und_abschluss_loeschen(): void
    {
        $this->signInParent();
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHasNoErrors();
        $result = app(NotEnteringService::class)->mark($this->student);
        $this->assertSame(1, $result['parent_preinfo']);
        $this->assertSame(0, ParentPreliminaryResponse::query()->count());
    }

    public function test_abschluss_der_einschulung_loescht(): void
    {
        $this->signInParent();
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->signIn('admin');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, ParentPreliminaryResponse::query()->count());
    }

    public function test_schalter_aus_404_und_keine_spalte(): void
    {
        $this->signInParent();
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHasNoErrors();
        config(['registry.parents.enabled' => false]);
        $this->get('/eltern/rueckmeldung')->assertNotFound();
        $this->put('/eltern/rueckmeldung', ['response' => 'discuss'])->assertNotFound();
        $this->flushSession();
        $this->signInTeacher();
        $this->get('/uebertritt/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('parent_preinfo', false)
            ->where('students.0.preinfo_given', null));
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('parent_preinfo', null));
    }

    public function test_migration_hin_und_zurueck(): void
    {
        /** @var Migration $migration */
        $migration = require base_path('database/migrations/2026_12_16_030500_create_parent_preliminary_responses.php');
        $this->signInParent();
        $this->put('/eltern/rueckmeldung', ['response' => 'agreed'])->assertSessionHasNoErrors();
        try {
            $migration->down();
            $this->fail('Rückbau trotz Antworten');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        ParentPreliminaryResponse::query()->delete();
        $migration->down();
        $migration->up();
        $this->assertSame(0, ParentPreliminaryResponse::query()->count());
    }
}
