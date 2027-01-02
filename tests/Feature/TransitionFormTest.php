<?php

namespace Tests\Feature;

use App\Models\ParentAccess;
use App\Models\PlacementDecision;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\PaperConfirmation;
use App\Transition\Form\FormPdf;
use App\Transition\Form\TransitionFormService;
use App\Transition\Handover\HandoverConsent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Formular je Kind, Rückseite, PDF und Sicht der Verwaltung (Stories D1–D4, E1–E2, F1–F2; Auflagen 12, 14, 16, 20,
 * 36, 37, 40–42). Erfundene Daten.
 */
final class TransitionFormTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        // Rückseite wie bisher: Zusatzformular erforderlich (Z7, #202)
        $this->requireSpecialNeeds($this->student);
    }

    /**
     * @param  array<string, mixed>  $ze1
     * @param  array<string, mixed>  $ze2
     * @return array<string, mixed>
     */
    private function payload(array $ze1 = [], array $ze2 = [], array $extra = []): array
    {
        return array_replace_recursive([
            'lock_version' => $this->version(),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12',
                'nationality_code' => 'CH', 'first_language_code' => 'de',
                'street_address' => 'Musterweg 1', 'postal_code' => '8000', 'locality' => 'Beispielstadt', 'phone' => '',
                'reviewed' => true,
            ],
            'guardians' => [
                '1' => ['relationship_type' => 'mother', 'last_name' => 'Bärtschi', 'first_name' => 'Erika', 'email' => 'e.baertschi@example.org', 'mobile_phone' => ''],
                '2' => ['relationship_type' => '', 'last_name' => '', 'first_name' => '', 'email' => '', 'mobile_phone' => ''],
            ],
            'ze1' => $ze1 + [
                'division' => 'B', 'is_registered_gymnasium' => true, 'is_registered_private_school' => false,
                'decided_place' => 'Beispielstadt', 'decided_on' => now()->toDateString(),
                'conversation_held_on' => now()->toDateString(), 'conversation_place' => 'Schulhaus',
                'conversation_remark' => '', 'parent_consent' => 'agreed',
                'parents_declared_place' => 'Beispielstadt', 'parents_declared_on' => now()->toDateString(),
            ],
            'ze2' => $ze2,
            'remarks' => ['remarks' => 'Erfundene Bemerkung', 'remarks_signed_place' => '', 'remarks_signed_on' => ''],
        ], $extra);
    }

    /** Aktueller Stand des Formulars, wie ihn eine frisch geladene Seite kennt (#26). */
    private function version(): int
    {
        return TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id));
    }

    /** @return array{lock_version: int} */
    private function current(): array
    {
        return ['lock_version' => $this->version()];
    }

    private function completeSpecialNeeds(): void
    {
        $this->put('/uebertritt/kinder/'.$this->student->id.'/rueckseite', $this->current() + [
            'measures' => [['measure_type' => 'speech_therapy', 'detail' => '', 'started_in' => '2024', 'provider_name' => 'Erfunden', 'recommendation' => 'continue']],
            'disadvantage_compensation' => true,
            'disadvantage_compensation_note' => 'Erfundener Nachteilsausgleich',
            'special_attention' => false,
            'special_attention_note' => '',
            'records_access_status' => 'signed',
            'complete' => true,
        ])->assertSessionHasNoErrors();
    }

    public function test_formular_speichern_und_abschliessen(): void
    {
        $this->requireSpecialNeeds($this->student, true);
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;

        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/kind')
            ->where('personal.family_name', 'Bärtschi')
            ->has('missing.special_needs'));

        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        $this->assertNotNull($student->personal_data_reviewed_at);
        $this->assertSame('Musterweg 1', $student->street_address);
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $student->id)->count());
        $first = PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->firstOrFail();
        $this->assertSame('B', $first->division);
        $this->assertTrue(TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail()->is_registered_gymnasium);
        // Historie: handelnd ist der Link
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'placement_decisions')->where('actor_type', 'access_link')->exists());

        // ohne Rückseite nicht abschliessbar
        $this->post($url.'/abschliessen', $this->current())->assertSessionHasErrors('special_needs');
        $this->completeSpecialNeeds();
        $this->post($url.'/abschliessen', $this->current())->assertRedirect($url);

        $student->refresh()->load(['form', 'placementDecisions']);
        $this->assertSame('agreed_ze1', TransitionFormService::status($student));
        $this->assertSame('submitted', $student->placementDecisions->first()?->status);
        // danach nur lesen, Rückseite für die KLP nicht mehr einsehbar
        $this->put($url, $this->payload(['division' => 'A']))->assertSessionHasErrors('form');
        $this->get($url.'/rueckseite')->assertRedirect($url);
        $this->get($url.'/rueckseite.pdf')->assertRedirect($url);
    }

    public function test_zweites_fenster_meldet_konflikt(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('lock_version', 0));

        // beide Fenster laden Stand 0; das erste speichert
        $stale = $this->payload();
        $this->put($url, $this->payload(['division' => 'B']))->assertSessionHasNoErrors();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('lock_version', $this->version()));

        // das zweite Fenster überschreibt nichts – auch nicht mit unveränderten Personalien
        $this->put($url, array_replace_recursive($stale, ['ze1' => ['division' => 'C']]))->assertSessionHasErrors('lock_version');
        $this->assertSame('B', PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->value('division'));
        $this->put($url, $stale)->assertSessionHasErrors('lock_version');

        // Rückseite und Abschliessen teilen den Stand
        $before = $this->version();
        $this->get($url.'/rueckseite')->assertInertia(fn (AssertableInertia $page) => $page->where('lock_version', $before));
        $this->put($url.'/rueckseite', ['lock_version' => $before - 1, 'complete' => true])->assertSessionHasErrors('lock_version');
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('special_needs_completed_at'));
        $this->completeSpecialNeeds();
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $this->post($url.'/abschliessen', ['lock_version' => $before])->assertSessionHasErrors('lock_version');
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('submitted_at'));
        $this->post($url.'/abschliessen')->assertSessionHasErrors('lock_version');

        $this->post($url.'/abschliessen', $this->current())->assertRedirect($url);
    }

    public function test_speichern_nennt_den_eigenen_stand(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;

        // die Seite rechnet nie selbst (#604): ein Speichern kann den Stand um mehr als eins erhöhen
        $this->put($url, $this->payload(['division' => 'B']))->assertSessionHasNoErrors()->assertSessionHas('saved_version:'.$this->student->id, $this->version());
        $own = $this->version();
        TransitionForm::query()->where('transition_student_id', $this->student->id)->increment('lock_version');
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('saved_version', $own)->where('lock_version', $own + 1));
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('saved_version', null));

        $this->put($url.'/rueckseite', ['complete' => true] + $this->current())->assertSessionHasNoErrors()->assertSessionHas('saved_version:'.$this->student->id, $this->version());
        $this->get($url.'/rueckseite')->assertInertia(fn (AssertableInertia $page) => $page->where('saved_version', $this->version()));
    }

    public function test_ohne_formular_gilt_stand_null(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;

        $this->put($url, ['lock_version' => 1] + $this->payload())->assertSessionHasErrors('lock_version');
        $this->assertFalse(TransitionForm::query()->where('transition_student_id', $this->student->id)->exists());
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $this->assertGreaterThan(0, $this->version());
    }

    public function test_ze2_nur_bei_uneinigkeit(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $ze2 = ['division' => 'A', 'conversation_held_on' => now()->toDateString(), 'parent_consent' => 'disagreed', 'secondary_teacher_name' => 'Erfundene Sek-LP', 'school_head_name' => 'Erfundene SL'];

        $this->put($url, $this->payload([], $ze2))->assertSessionHasNoErrors();
        $this->assertFalse(PlacementDecision::query()->where('stage', 2)->exists());

        $this->put($url, $this->payload(['parent_consent' => 'disagreed'], $ze2))->assertSessionHasNoErrors();
        $second = PlacementDecision::query()->where('stage', 2)->firstOrFail();
        $this->assertSame('A', $second->division);
        $this->assertSame('Erfundene Sek-LP', $second->secondary_teacher_name);

        $this->completeSpecialNeeds();
        $this->post($url.'/abschliessen', $this->current())->assertRedirect();
        $student = TransitionStudent::query()->with(['form', 'placementDecisions'])->findOrFail($this->student->id);
        $this->assertSame('school_board', TransitionFormService::status($student));
    }

    public function test_pflichtangaben_und_laengen(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;

        $this->put($url, $this->payload([], [], ['remarks' => ['remarks' => str_repeat('x', 501)]]))->assertSessionHasErrors('remarks.remarks');
        $this->put($url, $this->payload(['conversation_held_on' => now()->addDay()->toDateString()]))->assertSessionHasErrors('ze1.conversation_held_on');
        $this->put($url, $this->payload([], [], ['guardians' => ['3' => ['last_name' => 'Dritte']]]))->assertSessionHasErrors('guardians');
        $this->put($url, $this->payload([], [], ['personal' => ['social_security_number' => '756.12']]))->assertSessionHasErrors('personal.social_security_number');

        $this->put($url, $this->payload(['division' => '', 'parent_consent' => ''], [], ['personal' => ['reviewed' => false]]))->assertSessionHasNoErrors();
        $this->post($url.'/abschliessen', $this->current())->assertSessionHasErrors(['personal.reviewed', 'ze1.division', 'ze1.parent_consent', 'special_needs']);
    }

    public function test_rueckseite_braucht_frischen_code(): void
    {
        $this->requireSpecialNeeds($this->student, true);
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id.'/rueckseite';
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('uebertritt/rueckseite'));
        $this->assertTrue(DB::table('security_events')->where('action', 'special_needs.read')->exists());

        // 16 Minuten später (Sitzung noch aktiv): Step-up
        $this->travel(10)->minutes();
        $this->get('/uebertritt/uebersicht')->assertOk();
        $this->travel(6)->minutes();
        $this->get($url)->assertRedirect('/uebertritt/code');
        $this->get('/uebertritt/code')->assertInertia(fn (AssertableInertia $page) => $page->where('stepUp', true));
        $this->post('/uebertritt/code', ['code' => $this->requestCode()])->assertRedirect($url);
        $this->get($url)->assertOk();
    }

    /** Speichern ohne frischen Code: Seite und Eingaben bleiben stehen, der Code kommt in ein Fenster (#584, Auflage 1601). */
    public function test_rueckseite_speichern_mit_neuem_code_im_fenster(): void
    {
        $this->requireSpecialNeeds($this->student, true);
        $link = $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id.'/rueckseite';
        $this->get($url)->assertOk();
        $data = $this->current() + ['special_attention' => true, 'special_attention_note' => 'Braucht einen Platz vorne.'];

        $this->travel(16)->minutes();
        $response = $this->put($url, $data, ['X-Inertia' => 'true'])->assertStatus(423)
            ->assertJsonPath('step_up', 'mail')->assertJsonPath('url', '/uebertritt/code')->assertJsonPath('send_url', '/uebertritt/code/senden');
        $this->assertStringNotContainsString('Platz vorne', (string) $response->getContent());

        $this->postJson('/uebertritt/code/senden')->assertOk()->assertJsonStructure(['message']);
        $this->postJson('/uebertritt/code/senden')->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/uebertritt/code', ['code' => 'falsch'])->assertStatus(422)->assertJsonValidationErrors('code');
        $this->put($url, $data, ['X-Inertia' => 'true'])->assertStatus(423);

        $this->travel(2)->minutes();
        $this->postJson('/uebertritt/code', ['code' => $this->requestCode()])->assertNoContent();
        $this->put($url, $data, ['X-Inertia' => 'true'])->assertRedirect();
        $this->assertSame('Braucht einen Platz vorne.', $this->student->form()->first()?->special_attention_note);

        // Zugang inzwischen widerrufen: Meldung im Fenster statt Weiterleitung
        $link->refresh()->forceFill(['locked_at' => now()])->save();
        $this->postJson('/uebertritt/code', ['code' => '123456'])->assertUnauthorized()->assertJsonStructure(['message']);
        $this->get('/uebertritt')->assertInertia(fn (AssertableInertia $page) => $page->where('signedIn', false)->whereNot('flash.status', null));
    }

    /** Nach Leerlauf nimmt das Fenster keinen Code mehr an, und die Sitzung endet (Auflage 1601). */
    public function test_fenster_nach_leerlauf_nur_mit_neuer_anmeldung(): void
    {
        $this->requireSpecialNeeds($this->student, true);
        foreach (['/uebertritt/code/senden' => [], '/uebertritt/code' => ['code' => '123456']] as $url => $data) {
            $this->signInTeacher();
            $this->travel(31)->minutes();
            $this->postJson($url, $data)->assertUnauthorized();
            $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
        }
    }

    public function test_rueckseite_nach_zwei_stunden_nur_mit_neuer_anmeldung(): void
    {
        $this->requireSpecialNeeds($this->student, true);
        $this->signInTeacher();
        for ($i = 0; $i < 5; $i++) {
            $this->travel(25)->minutes();
            $this->get('/uebertritt/uebersicht')->assertOk();
        }

        $this->get('/uebertritt/kinder/'.$this->student->id.'/rueckseite')->assertRedirect('/uebertritt');
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
    }

    public function test_pdf_ohne_kindernamen_im_dateinamen(): void
    {
        $this->useLegacyForms();
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->put($url, $this->payload())->assertSessionHasNoErrors();

        $pdf = $this->get($url.'/formular.pdf')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertSame('inline; filename="uebertritt-formular.pdf"', $pdf->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $pdf->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $contexts = DB::table('security_events')->where('action', 'placement_decisions.read')->pluck('details')
            ->map(fn (mixed $details): string => (string) (json_decode((string) $details, true)['context'] ?? ''))->all();
        $this->assertContains('pdf', $contexts);

        $back = $this->get($url.'/rueckseite.pdf')->assertOk();
        $this->assertSame('inline; filename="uebertritt-rueckseite.pdf"', $back->headers->get('Content-Disposition'));
    }

    public function test_pdf_dienst_liefert_bytes_und_feste_unterschriftsfelder(): void
    {
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        TransitionForm::factory()->create(['transition_student_id' => $student->id]);

        $this->assertStringStartsWith('%PDF', app(FormPdf::class)->formBytes($student));
        $this->assertStringStartsWith('%PDF', app(FormPdf::class)->specialNeedsBytes($student));
        $this->assertSame(['teacher_ze1', 'teacher_conversation', 'parents_conversation'], array_keys(FormPdf::formSignatures(false)));
        $this->assertCount(7, FormPdf::formSignatures(true));
        foreach ([...FormPdf::FORM_SIGNATURES, ...FormPdf::SPECIAL_NEEDS_SIGNATURES] as $field) {
            $this->assertLessThanOrEqual(210, $field['x'] + $field['width']);
            $this->assertLessThanOrEqual(297, $field['y'] + $field['height']);
        }
    }

    public function test_klasse_abschliessen_erst_wenn_alle_kinder_fertig(): void
    {
        $this->signInTeacher();

        $this->post('/uebertritt/klasse/abschliessen', ['confirmed' => true])->assertSessionHasErrors('class');
        $this->assertSame('link_sent', $this->class->refresh()->status->value);
    }

    public function test_sek_sieht_rueckseite_erst_nach_abschluss_und_bestaetigung(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $this->completeSpecialNeeds();
        $this->post($url.'/abschliessen', $this->current())->assertRedirect();
        $this->post('/uebertritt/abmelden');

        $this->signIn('special_needs');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->missing('student.special_needs')->where('student.handover_hint', HandoverConsent::HINT));
        $this->get('/verwaltung/kinder/'.$this->student->id.'/rueckseite.pdf')->assertNotFound();
        $this->giveHandoverConsent($this->student);
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('student.special_needs', null)->missing('student.handover_hint'));
        $this->get('/verwaltung/kinder/'.$this->student->id.'/rueckseite.pdf')->assertNotFound();

        $this->signIn('editor');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->missing('student.special_needs')->missing('student.social_security_number'));
        $this->get('/verwaltung/kinder/'.$this->student->id.'/rueckseite.pdf')->assertForbidden();
        // Papier-Rückfall der Rückseite auf der Seite des Kindes nur mit dem Recht für die Rückseite (Z7, Auflage 632);
        // sonst über «Papier zuordnen» (gleiche Logik)
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift-bestaetigen', ['confirm' => true])->assertNotFound();
        app(PaperConfirmation::class)->confirm(TransitionStudent::query()->findOrFail($this->student->id), User::query()->where('role', 'editor')->firstOrFail(), 'code');

        $this->signIn('special_needs');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('student.special_needs.measures.0.type', 'Logopädie'));
        $this->get('/verwaltung/kinder/'.$this->student->id.'/rueckseite.pdf')->assertOk();
        $this->assertSame(1, TransitionMeasure::query()->count());
    }

    public function test_verwaltung_sieht_klassen_und_stand(): void
    {
        $this->signInTeacher();
        $this->signIn('reader');

        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/klassen')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('verwaltung/runden/klassen')
                ->has('classes', 2)
                ->where('classes.0.teachers.0.link.revoked', false));
        $this->get('/verwaltung/klassen/'.$this->class->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->has('students', 2)->where('students.0.status', 'open'));
        $this->get('/verwaltung/kinder/'.$this->student->id.'/formular.pdf')->assertForbidden();
    }

    public function test_verwaltung_sieht_ergebnis_erst_nach_abschluss_und_mit_recht(): void
    {
        $this->useLegacyForms();
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->put($url, $this->payload())->assertSessionHasNoErrors();

        // Entwurf: keine Zuteilung, kein PDF für die Sek
        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('decisions', null)->where('status', 'draft'));
        $this->get('/verwaltung/kinder/'.$this->student->id.'/formular.pdf')->assertNotFound();

        $this->post('/uebertritt/abmelden');
        $this->signInTeacher();
        $this->completeSpecialNeeds();
        $this->post($url.'/abschliessen', $this->current())->assertRedirect();

        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('decisions.0.division', 'B')->where('status', 'agreed_ze1'));
        $this->get('/verwaltung/kinder/'.$this->student->id.'/formular.pdf')->assertOk();
        // U15: admin liest die Rückseite nicht
        $this->get('/verwaltung/kinder/'.$this->student->id.'/rueckseite.pdf')->assertForbidden();

        // ohne read_sensitive nur «abgeschlossen», ohne Ergebnis
        $this->signIn('reader');
        $this->get('/verwaltung/klassen/'.$this->class->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.status', 'submitted')->where('students.0.status_label', 'Abgeschlossen'));
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('decisions', null)->where('status', 'submitted'));
    }

    public function test_formular_ohne_k2_ohne_recht_read_personal(): void
    {
        $student = TransitionStudent::query()->findOrFail($this->student->id);
        $student->forceFill(['street_address' => 'Erfundener Weg 9'])->save();

        $with = implode(' ', array_map('strval', app(FormPdf::class)->formValues($student, true)));
        $without = app(FormPdf::class)->formValues($student->refresh(), false);

        $this->assertStringContainsString('Erfundener Weg 9', $with);
        $this->assertStringNotContainsString('Erfundener Weg 9', implode(' ', array_map('strval', $without)));
        $this->assertArrayNotHasKey('address', $without);
        $this->assertArrayNotHasKey('father', $without);
        $this->assertArrayNotHasKey('mother', $without);
        $this->assertNull($without['social_security_number']);
        $this->assertSame('Bärtschi', $without['family_name']);
    }

    /** #350, Auflage 755: Die KLP entfernt keine Person mit Vermerk «kein Elternzugang» (der Vermerk fiele mit ihr weg). */
    public function test_person_mit_vermerk_kein_elternzugang_nicht_entfernbar(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $guardian = TransitionGuardian::query()->where('transition_student_id', $this->student->id)->where('position', 1)->sole();
        $access = new ParentAccess;
        $access->forceFill(['transition_student_id' => $this->student->id, 'transition_guardian_id' => $guardian->id, 'no_access_at' => now()])->save();

        $empty = ['guardians' => ['1' => ['relationship_type' => '', 'last_name' => '', 'first_name' => '', 'email' => '', 'mobile_phone' => '']]];
        $this->put($url, $this->payload([], [], $empty))->assertSessionHasErrors(['guardians' => TransitionFormService::NO_ACCESS_GUARDIAN]);
        $this->assertNotNull($access->refresh()->no_access_at);
        $this->assertTrue($guardian->refresh()->exists);

        // Name am Ort ändern bleibt möglich, der Vermerk bleibt
        $this->put($url, $this->payload([], [], ['guardians' => ['1' => ['last_name' => 'Bärtschi-Muster']]]))->assertSessionHasNoErrors();
        $this->assertSame('Bärtschi-Muster', $guardian->refresh()->last_name);
        $this->assertNotNull($access->refresh()->no_access_at);

        // ohne Vermerk lässt sich die Person entfernen
        $access->forceFill(['no_access_at' => null])->save();
        $this->put($url, $this->payload([], [], $empty))->assertSessionHasNoErrors();
        $this->assertSame(0, TransitionGuardian::query()->where('transition_student_id', $this->student->id)->count());
    }
}
