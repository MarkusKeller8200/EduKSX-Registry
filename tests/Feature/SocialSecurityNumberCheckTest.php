<?php

namespace Tests\Feature;

use App\Http\Middleware\RealDataLock;
use App\Models\DocumentCode;
use App\Models\TransitionGuardian;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\ClassStatus;
use App\Transition\Process\NotEnteringService;
use App\Transition\SocialSecurityNumberNotes;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ApprovesTexts;
use Tests\Concerns\ReadsFormPdf;
use Tests\Concerns\RestrictsStudents;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Kontrolle der AHV-Nummer (#1081, AH4, Auflagen 2753–2757): Die Klassenlehrperson sieht sie mit Link einzeln auf Knopfdruck, meldet Abweichungen
 * und trägt fehlende nach. Ob ein Nachtrag gespeichert wurde, erfährt nur das Sekretariat. Nur erfundene Daten.
 */
final class SocialSecurityNumberCheckTest extends TestCase
{
    use ApprovesTexts, ReadsFormPdf, RefreshDatabase, RestrictsStudents, TransitionFixtures;

    private const NUMBER = '756.9217.0769.85';

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->url = '/uebertritt/kinder/'.$this->student->id;
    }

    private function state(string $state, bool $editable, bool $viewable): void
    {
        $this->get($this->url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('social_security_number', ['state' => $state, 'editable' => $editable, 'viewable' => $viewable]));
    }

    private function supplement(): void
    {
        $this->from($this->url)->put($this->url.'/ahv-nummer', ['social_security_number' => self::NUMBER])
            ->assertRedirect($this->url)->assertSessionHasNoErrors()->assertSessionHas('status', SocialSecurityNumberNotes::RECEIVED);
    }

    private function events(string $action): int
    {
        return DB::table('security_events')->where('action', 'social_security_numbers.'.$action)->count();
    }

    private function missingInClass(): bool
    {
        $students = $this->get('/uebertritt/uebersicht')->assertOk()->viewData('page')['props']['students'];

        return collect($students)->firstWhere('id', $this->student->id)['ssn_missing'];
    }

    public function test_anzeigen_nur_auf_knopfdruck_und_mit_eintrag(): void
    {
        $number = (string) $this->student->social_security_number;
        $this->signInTeacher();
        $this->state('recorded', false, true);
        $this->assertSame(0, $this->events('read'));
        $this->postJson($this->url.'/ahv-nummer/anzeigen')->assertOk()->assertExactJson(['social_security_number' => $number])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertSame(1, $this->events('read'));
        $this->assertStringNotContainsString($number, (string) DB::table('security_events')->pluck('details')->implode(' '));
        $this->assertStringNotContainsString($number, (string) $this->get($this->url)->getContent());
        // anderes Kind derselben Einschulung, andere Klasse
        $this->postJson('/uebertritt/kinder/'.$this->foreignStudent->id.'/ahv-nummer/anzeigen')->assertNotFound();
    }

    public function test_nach_dem_abschluss_der_klasse_nicht_mehr_sichtbar(): void
    {
        $this->signInTeacher();
        $this->class->forceFill(['status' => ClassStatus::Submitted])->save();
        $this->state('recorded', false, false);
        $this->postJson($this->url.'/ahv-nummer/anzeigen')->assertNotFound();
        $this->post($this->url.'/ahv-nummer/abweichung')->assertNotFound();
        $this->assertSame(0, $this->events('read'));
        $this->assertNull($this->student->refresh()->social_security_number_note);
    }

    /** Auflage 2755: Der Code per E-Mail genügt mit echten Daten nicht; auch nach der Bestätigung der Schule bleibt die Nummer verborgen. */
    public function test_mit_echten_daten_nicht_sichtbar(): void
    {
        $this->signInTeacher();
        $this->approve('social_security_number');
        $this->app['env'] = 'production';
        $this->withoutMiddleware([RealDataLock::class, PreventRequestForgery::class]);
        $this->state('recorded', false, false);
        $this->postJson($this->url.'/ahv-nummer/anzeigen')->assertNotFound();
        // eine fehlende nachtragen geht weiter
        $this->student->forceFill(['social_security_number' => null])->save();
        $this->supplement();
        $this->assertSame(self::NUMBER, $this->student->refresh()->social_security_number);
    }

    public function test_abweichung_melden_und_vom_sekretariat_klaeren(): void
    {
        $number = (string) $this->student->social_security_number;
        $this->signInTeacher();
        $this->from($this->url)->post($this->url.'/ahv-nummer/abweichung')->assertRedirect($this->url)->assertSessionHasNoErrors();
        $this->state('mismatch', false, false);
        $this->postJson($this->url.'/ahv-nummer/anzeigen')->assertNotFound();
        $this->assertSame($number, $this->student->refresh()->social_security_number);
        $this->assertSame(1, $this->events('mismatch_reported'));
        // ein Nachtrag danach überschreibt nichts und verdrängt die Meldung nicht
        $this->supplement();
        $this->assertSame('mismatch', $this->student->refresh()->social_security_number_note);

        $office = '/verwaltung/kinder/'.$this->student->id;
        $list = '/verwaltung/einschulungen/'.$this->round->id.'/pruefliste';
        foreach (['admin', 'editor', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($office)->assertInertia(fn (AssertableInertia $page) => $page->where('social_security_number.note', null));
            $this->get($list)->assertInertia(fn (AssertableInertia $page) => $page->where('number_notes', []));
            $this->post($office.'/ahv-nummer/geprueft', ['version' => $this->student->lock_version])->assertForbidden();
        }
        $this->signIn('secretariat');
        $this->get($office)->assertInertia(fn (AssertableInertia $page) => $page->where('social_security_number.note.kind', 'mismatch'));
        $this->get($list)->assertInertia(fn (AssertableInertia $page) => $page->has('number_notes', 1)->where('number_notes.0.id', $this->student->id));
        $this->post($office.'/ahv-nummer/geprueft', ['version' => 0])->assertSessionHasErrors('social_security_number');
        $this->post($office.'/ahv-nummer/geprueft', ['version' => $this->student->lock_version])->assertSessionHasNoErrors();
        $student = $this->student->refresh();
        $this->assertSame([null, null], [$student->social_security_number_note, $student->social_security_number_noted_at]);
        $this->assertSame(1, $this->events('note_settled'));
    }

    /** Auflage 2753: leer, erfasst und gesperrt antworten gleich und sehen danach gleich aus; überschrieben wird nie. */
    public function test_nachtrag_antwortet_immer_gleich(): void
    {
        $before = (string) $this->student->social_security_number;
        $this->signInTeacher();

        // leer
        $this->student->forceFill(['social_security_number' => null])->save();
        $this->state('missing', true, false);
        $this->assertTrue($this->missingInClass());
        $this->supplement();
        $this->state('received', false, false);
        $this->assertFalse($this->missingInClass());
        $student = $this->student->refresh();
        $this->assertSame([self::NUMBER, 'supplement'], [$student->social_security_number, $student->social_security_number_note]);

        // inzwischen erfasst
        $student->forceFill(['social_security_number' => $before, 'social_security_number_note' => null, 'social_security_number_noted_at' => null])->save();
        $this->supplement();
        $this->state('received', false, false);
        $student->refresh();
        $this->assertSame([$before, 'supplement_ignored'], [$student->social_security_number, $student->social_security_number_note]);

        // gesperrt
        $student->forceFill(['social_security_number_note' => null, 'social_security_number_noted_at' => null])->save();
        $this->restrictStudent($student);
        $this->state('missing', true, false);
        $this->assertTrue($this->missingInClass());
        $this->postJson($this->url.'/ahv-nummer/anzeigen')->assertNotFound();
        $this->supplement();
        $this->state('received', false, false);
        $this->assertFalse($this->missingInClass());
        $student->refresh();
        $this->assertSame([$before, 'supplement_ignored'], [$student->social_security_number, $student->social_security_number_note]);

        // geprüft: Der Stand bleibt, sonst erschiene die gesperrte Nummer wieder als fehlend
        SocialSecurityNumberNotes::settle($student);
        $this->assertNull($student->refresh()->social_security_number_note);
        $this->state('received', false, false);
    }

    public function test_korrektur_des_sekretariats_erledigt_den_vermerk(): void
    {
        $this->signInTeacher();
        $this->post($this->url.'/ahv-nummer/abweichung')->assertSessionHasNoErrors();
        $this->signIn('secretariat');
        $this->put('/verwaltung/kinder/'.$this->student->id.'/ahv-nummer', ['social_security_number' => self::NUMBER, 'version' => $this->student->refresh()->lock_version])->assertSessionHasNoErrors();
        $student = $this->student->refresh();
        $this->assertSame([self::NUMBER, null, null], [$student->social_security_number, $student->social_security_number_note, $student->social_security_number_noted_at]);
    }

    /** Auflage 2758: nur auf Verlangen auf den Personaldaten, mit Eintrag; der Dokumentcode bleibt gleich und das Blatt lässt sich nicht einlesen. */
    public function test_nummer_auf_dem_blatt_personaldaten(): void
    {
        $this->round->forceFill(['form_version' => TransitionRound::FORMS_V8])->save();
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1]);
        $number = (string) $this->student->social_security_number;
        $sheet = $this->url.'/personaldaten.pdf';
        $this->signInTeacher();
        $this->assertFalse(self::shows((string) $this->get($sheet)->assertOk()->getContent(), $number));
        $this->assertSame(0, $this->events('read'));
        $this->assertTrue(self::shows((string) $this->get($sheet.'?ahv=1')->assertOk()->getContent(), $number));
        $this->assertTrue(self::shows((string) $this->get($sheet.'?person=1&ahv=1')->assertOk()->getContent(), $number));
        $this->assertSame(2, $this->events('read'));
        $this->assertSame(1, DocumentCode::query()->where('transition_student_id', $this->student->id)->count());
        // kein anderes Blatt, keine Vorschau
        $this->get($sheet.'?ahv=1&vorschau=1')->assertNotFound();
        foreach (['formular.pdf', 'entscheid-1.pdf'] as $other) {
            $this->assertFalse(self::shows((string) $this->get($this->url.'/'.$other.'?ahv=1')->getContent(), $number));
        }

        $office = '/verwaltung/kinder/'.$this->student->id.'/personaldaten.pdf';
        $this->signIn('editor');
        $this->get($office.'?ahv=1')->assertForbidden();
        $this->signIn('secretariat');
        $this->assertTrue(self::shows((string) $this->get($office.'?ahv=1')->assertOk()->getContent(), $number));
        $this->assertFalse(self::shows((string) $this->get($office)->assertOk()->getContent(), $number));

        // geschützte Kontaktangaben: nicht auf dem Blatt für eine Person; gesperrt: wie nicht erfasst
        $this->student->refresh()->forceFill(['contact_protected_at' => now()])->save();
        $this->assertFalse(self::shows((string) $this->get($office.'?person=1&ahv=1')->getContent(), $number));
        $this->student->forceFill(['contact_protected_at' => null])->save();
        $this->restrictStudent($this->student);
        $this->assertFalse(self::shows((string) $this->get($office.'?ahv=1')->assertOk()->getContent(), $number));

        $this->signInTeacher();
        $this->get($sheet.'?ahv=1')->assertNotFound();
    }

    public function test_vermerk_faellt_mit_der_nummer_bei_nicht_eintretend(): void
    {
        foreach (['social_security_number', 'social_security_number_note', 'social_security_number_noted_at'] as $column) {
            $this->assertContains($column, NotEnteringService::STUDENT_COLUMNS);
            $this->assertArrayNotHasKey($column, TransitionStudent::query()->findOrFail($this->student->id)->toArray());
        }
    }
}
