<?php

namespace Tests\Feature;

use App\Access\AccountRights;
use App\Models\TransitionStudent;
use App\Transition\Bista;
use App\Transition\ClassStatus;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\Import\ImportPreparer;
use Database\Factories\TransitionStudentFactory;
use EduKSX\Core\Data\SocialSecurityNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * AHV-Nummer mit der Prüfung aus eduksx/core (#161): Formular der Klassenlehrperson speichert eine Nummer mit falscher
 * Prüfziffer (Hinweis beim Feld), schliesst aber erst nach der Korrektur ab (Entscheid Markus 09.12.2026); falsches
 * Format wird abgelehnt. Import und BISTA-Pflichtfelder wie bisher. Nur erfundene Nummern (Auflagen 39, 466); keine
 * Meldung nennt die Nummer.
 */
final class SocialSecurityNumberTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        // Formular der Sekundarschule mit Rückseite; Formulare V8: FormsV8Test
        $this->useLegacyForms();
    }

    private function url(): string
    {
        return '/uebertritt/kinder/'.$this->student->id;
    }

    private function set(?string $value): void
    {
        $this->student->forceFill(['social_security_number' => $value])->save();
    }

    private function stored(): ?string
    {
        return $this->student->refresh()->social_security_number;
    }

    public function test_klassenlehrperson_sieht_nie_die_nummer_nur_ob_sie_fehlt(): void
    {
        $valid = StudentsWithoutClassTest::validSocialSecurityNumber();
        $this->set($valid);
        $this->signInTeacher();

        $response = $this->get($this->url())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('personal.social_security_number')
            ->where('social_security_number', ['state' => 'recorded', 'editable' => false, 'viewable' => true, 'printable' => true]));
        $this->assertStringNotContainsString($valid, (string) $response->getContent());
        $this->get($this->url().'/formular.pdf')->assertOk();
        // nichts gelesen, also auch kein Eintrag im Leseprotokoll
        $this->assertSame(0, DB::table('security_events')->where('action', 'social_security_numbers.read')->count());

        $this->set(null);
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('social_security_number', ['state' => 'missing', 'editable' => true, 'viewable' => false, 'printable' => true]));
    }

    public function test_klassenlehrperson_traegt_fehlende_nummer_nach_ohne_dass_der_wert_zurueckkommt(): void
    {
        $this->set(null);
        $this->signInTeacher();
        $valid = StudentsWithoutClassTest::validSocialSecurityNumber();
        $version = TransitionFormService::version($this->student->refresh()->load('form'));

        $this->from($this->url())->put($this->url().'/ahv-nummer', ['social_security_number' => str_replace('.', ' ', $valid)])
            ->assertRedirect($this->url())->assertSessionHasNoErrors();
        $this->assertSame($valid, $this->stored());
        // ungespeicherte Angaben im Formular geraten nicht in einen Konflikt
        $this->assertSame($version, TransitionFormService::version($this->student->refresh()->load('form')));
        $this->assertStringNotContainsString($valid, (string) $this->get($this->url())->getContent());

        $event = DB::table('security_events')->where('action', 'social_security_numbers.recorded')->sole();
        $this->assertStringContainsString($this->student->id, (string) $event->details);
        $this->assertStringNotContainsString($valid, json_encode($event, JSON_THROW_ON_ERROR));

        // zweites Mal: nicht überschreiben
        $this->put($this->url().'/ahv-nummer', ['social_security_number' => '756.9217.0769.85'])->assertSessionHasNoErrors();
        $this->assertSame($valid, $this->stored());
    }

    public function test_ungueltige_nummer_wird_abgelehnt_und_nicht_in_die_sitzung_gelegt(): void
    {
        $this->set(null);
        $this->signInTeacher();

        foreach (['755.1234.5678.90', '756.1234.5678', 'keine Nummer', '', TransitionStudentFactory::invalidSocialSecurityNumber()] as $value) {
            $this->put($this->url().'/ahv-nummer', ['social_security_number' => $value])->assertSessionHasErrors([
                'social_security_number' => 'Die AHV-Nummer ist ungültig. Bitte die Eingabe kontrollieren.',
            ]);
            $this->assertArrayNotHasKey('social_security_number', (array) session()->getOldInput());
        }
        $this->put($this->url().'/ahv-nummer', ['social_security_number' => ['756.9217.0769.85']])->assertSessionHasErrors('social_security_number');
        $this->assertNull($this->stored());
    }

    public function test_nummer_eines_anderen_kindes_wird_der_klassenlehrperson_nicht_verraten(): void
    {
        $valid = StudentsWithoutClassTest::validSocialSecurityNumber();
        $other = TransitionStudent::query()->whereKeyNot($this->student->id)->where('transition_round_id', $this->student->transition_round_id)->firstOrFail();
        $other->forceFill(['social_security_number' => $valid])->save();
        $this->set(null);
        $this->signInTeacher();

        $this->put($this->url().'/ahv-nummer', ['social_security_number' => $valid])->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Der Nachtrag ist eingegangen. Die Schulverwaltung prüft ihn.');
    }

    public function test_nachtragen_nur_bis_zum_abschluss_der_klasse_und_zur_frist(): void
    {
        $this->set(null);
        $this->signInTeacher();
        $valid = StudentsWithoutClassTest::validSocialSecurityNumber();

        $this->class->forceFill(['status' => ClassStatus::Submitted])->save();
        $this->put($this->url().'/ahv-nummer', ['social_security_number' => $valid])->assertSessionHasErrors('social_security_number');
        // Klasse wieder in Arbeit, aber Frist abgelaufen
        $this->class->refresh()->forceFill(['status' => ClassStatus::InProgress, 'deadline_extended_until' => null])->save();
        $this->student->round->forceFill(['submission_due_on' => now()->subDays(3)->toDateString(), 'second_submission_due_on' => null])->save();
        $this->put($this->url().'/ahv-nummer', ['social_security_number' => $valid])->assertSessionHasErrors('social_security_number');
        $this->assertNull($this->stored());
    }

    public function test_kind_einer_anderen_klasse_404(): void
    {
        $this->signInTeacher();
        $foreign = TransitionStudent::query()->where('transition_class_id', '!=', $this->class->id)->first()
            ?? TransitionStudent::factory()->create(['transition_round_id' => $this->student->transition_round_id]);
        $foreign->forceFill(['social_security_number' => null])->save();

        $status = $this->put('/uebertritt/kinder/'.$foreign->id.'/ahv-nummer', ['social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()])->getStatusCode();
        $this->assertContains($status, [403, 404]);
        $this->assertNull($foreign->refresh()->social_security_number);
    }

    public function test_nationalitaet_nach_dem_abschluss_der_klasse_verborgen_und_nicht_ueberschrieben(): void
    {
        $this->student->forceFill(['nationality_code' => 'PT'])->save();
        $this->signInTeacher();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('origin_visible', true)->where('personal.nationality_code', 'PT'));

        $this->class->forceFill(['status' => ClassStatus::Submitted])->save();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('origin_visible', false)->where('personal.nationality_code', '')
            // Erstsprache bleibt (Verständigung mit den Eltern)
            ->where('personal.first_language_code', $this->student->first_language_code ?? ''));
        // PDF der Klassenlehrperson: ohne Herkunft
        $spy = new class extends FormPdf
        {
            public ?bool $origin = null;

            public function formBytes(TransitionStudent $student, bool $withPersonal = true, bool $withOnsite = true, bool $withProtected = true, bool $withOrigin = true): string
            {
                $this->origin = $withOrigin;

                return parent::formBytes($student, $withPersonal, $withOnsite, $withProtected, $withOrigin);
            }
        };
        $this->app->instance(FormPdf::class, $spy);
        $this->get($this->url().'/formular.pdf')->assertOk();
        $this->assertFalse($spy->origin);
        $values = app(FormPdf::class)->formValues($this->student->refresh(), withOrigin: false);
        $this->assertStringNotContainsString('PT', (string) $values['nationality']);

        $this->put($this->url(), [
            'lock_version' => TransitionFormService::version($this->student->load('form')),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12', 'nationality_code' => '',
                'first_language_code' => 'de', 'street_address' => '', 'postal_code' => '', 'locality' => '', 'phone' => '', 'reviewed' => true,
            ],
            'guardians' => [], 'ze1' => ['division' => 'B'], 'ze2' => [],
        ])->assertSessionHasNoErrors();
        $this->assertSame('PT', $this->student->refresh()->nationality_code);
    }

    public function test_verwaltung_korrigiert_und_loescht_die_nummer(): void
    {
        $this->set(TransitionStudentFactory::invalidSocialSecurityNumber());
        $valid = StudentsWithoutClassTest::validSocialSecurityNumber();
        $other = TransitionStudent::query()->whereKeyNot($this->student->id)->where('transition_round_id', $this->student->transition_round_id)->firstOrFail();
        $other->forceFill(['social_security_number' => $valid])->save();
        $admin = '/verwaltung/kinder/'.$this->student->id;
        $this->signIn('secretariat');

        $this->get($admin)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('social_security_number.editable', true)
            ->where('social_security_number.problem', TransitionFormService::SOCIAL_SECURITY_NUMBER_CHECK_DIGIT)
            ->where('social_security_number.duplicates', []));
        $this->put($admin.'/ahv-nummer', ['social_security_number' => '756.12', 'version' => $this->student->refresh()->lock_version])->assertSessionHasErrors('social_security_number');
        $this->put($admin.'/ahv-nummer', ['social_security_number' => $valid, 'version' => $this->student->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->assertSame($valid, $this->stored());
        $this->get($admin)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('social_security_number.problem', null)
            ->where('social_security_number.duplicates.0.id', $other->id));

        $this->put($admin.'/ahv-nummer', ['social_security_number' => '', 'version' => $this->student->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->assertNull($this->stored());
        $events = DB::table('security_events')->where('action', 'social_security_numbers.changed')->pluck('details')->implode(' ');
        $this->assertStringContainsString('corrected', $events);
        $this->assertStringContainsString('deleted', $events);
        $this->assertStringNotContainsString($valid, $events);
    }

    public function test_verwaltung_ersetzt_keine_inzwischen_nachgetragene_nummer(): void
    {
        $this->set(null);
        $version = $this->student->refresh()->lock_version;
        $valid = StudentsWithoutClassTest::validSocialSecurityNumber();
        $this->set($valid);
        $this->signIn('secretariat');

        $this->put('/verwaltung/kinder/'.$this->student->id.'/ahv-nummer', ['social_security_number' => '', 'version' => $version])
            ->assertSessionHasErrors('social_security_number');
        $this->assertSame($valid, $this->stored());
    }

    public function test_verwaltung_nicht_bei_nicht_eintretenden_kindern(): void
    {
        $this->student->forceFill(['not_entering_at' => now()])->save();
        $this->signIn('secretariat');

        $this->put('/verwaltung/kinder/'.$this->student->id.'/ahv-nummer', [
            'social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber(), 'version' => $this->student->refresh()->lock_version,
        ])->assertNotFound();
    }

    public function test_abgewiesene_nummer_im_formular_kommt_nicht_in_die_sitzung(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), ['personal' => ['family_name' => 'Bärtschi', 'social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()]])
            ->assertSessionHasErrors('personal.social_security_number');
        $this->assertSame('Bärtschi', session()->getOldInput('personal.family_name'));
        $this->assertNull(session()->getOldInput('personal.social_security_number'));
    }

    public function test_bearbeiten_und_fachstelle_oeffnen_das_formular_nicht(): void
    {
        foreach (['editor' => false, 'special_needs' => false, 'school_head' => true, 'admin' => true, 'secretariat' => true] as $role => $expected) {
            $this->assertSame($expected, AccountRights::has($this->signIn($role), 'transition_students.read_protected'), $role);
        }
    }

    public function test_verwaltung_ohne_schreibrecht_sieht_weder_knopf_noch_dubletten(): void
    {
        $this->set(TransitionStudentFactory::invalidSocialSecurityNumber());
        $this->signIn('reader');
        $admin = '/verwaltung/kinder/'.$this->student->id;

        $this->get($admin)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('social_security_number.editable', false)->where('social_security_number.problem', null)->where('social_security_number.duplicates', []));
        $this->put($admin.'/ahv-nummer', ['social_security_number' => '', 'version' => $this->student->refresh()->lock_version])->assertForbidden();
        $this->assertNotNull($this->stored());
    }

    public function test_importierte_nummer_mit_falscher_pruefziffer_wird_der_verwaltung_gemeldet(): void
    {
        // Fixture: Nummer mit falscher Prüfziffer, wie sie der Import übernimmt
        $student = $this->student->refresh();
        $this->assertSame(SocialSecurityNumber::CHECK_DIGIT, SocialSecurityNumber::problem((string) $student->social_security_number));
        $this->assertSame(TransitionFormService::SOCIAL_SECURITY_NUMBER_CHECK_DIGIT, TransitionFormService::socialSecurityNumberProblem($student));

        $student->forceFill(['social_security_number' => null])->save();
        $this->assertNull(TransitionFormService::socialSecurityNumberProblem($student->refresh()));
    }

    /** Import (#159): falsches Format → nicht übernommen, falsche Prüfziffer → Hinweis (Tests in ImportTest); Vorschau. */
    public function test_import_vorschau_ahv_mit_falscher_pruefziffer_gilt_als_fehlend(): void
    {
        $base = ['family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'gender' => 'f', 'born_on' => '2015-03-12',
            'nationality_code' => 'CH', 'first_language_code' => 'de', 'isr' => 'no'];

        $this->assertContains('social_security_number', ImportPreparer::bistaMissing($base + ['social_security_number' => TransitionStudentFactory::invalidSocialSecurityNumber()]));
        $this->assertNotContains('social_security_number', ImportPreparer::bistaMissing($base + ['social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()]));
    }

    public function test_bista_ahv_nur_mit_richtiger_pruefziffer_erfuellt(): void
    {
        $bit = Bista::BITS['social_security_number'];
        $this->assertSame($bit, Bista::mask(['social_security_number' => TransitionStudentFactory::invalidSocialSecurityNumber()]) & $bit);
        $this->assertSame($bit, Bista::mask(['social_security_number' => '756.1234']) & $bit);
        $this->assertSame(0, Bista::mask(['social_security_number' => StudentsWithoutClassTest::validSocialSecurityNumber()]) & $bit);
    }
}
