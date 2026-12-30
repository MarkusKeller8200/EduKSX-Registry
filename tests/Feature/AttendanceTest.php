<?php

namespace Tests\Feature;

use App\Models\OnsiteSignature;
use App\Models\PlacementDecision;
use App\Models\SignatureRequest;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Signature\Attendance;
use App\Signature\FakeSignatureService;
use App\Signature\OnsiteSignatures;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Transition\Form\TransitionFormService;
use App\Transition\Process\NotEnteringService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Es unterschreiben die anwesenden Eltern (#831, U129, Auflagen 2243–2247): Erfassen je Gespräch, nötige Personen vor Ort und
 * digital, Sichtbarkeit, Vergessen bei einem Personenwechsel. Nur erfundene Daten.
 */
final class AttendanceTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private FakeSignatureService $fake;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->fake = new FakeSignatureService;
        $this->app->instance(SignatureService::class, $this->fake);
        URL::forceRootUrl('https://registry.example');
        URL::forceScheme('https');
    }

    private function url(string $suffix = ''): string
    {
        return '/uebertritt/kinder/'.$this->student->id.$suffix;
    }

    private function fresh(): TransitionStudent
    {
        return TransitionStudent::query()->with(['form', 'round', 'guardians', 'placementDecisions'])->findOrFail($this->student->id);
    }

    private function guardians(?string $secondEmail = 'emil@eltern.example'): void
    {
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Muster', 'first_name' => 'Erika', 'email' => 'erika@eltern.example']);
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father', 'last_name' => 'Muster', 'first_name' => 'Emil', 'email' => $secondEmail]);
    }

    /** Abgeschlossenes Formular mit zwei Personen; mit $second auch ZE2. */
    private function submitted(?string $first, ?string $second = null, bool $withSecond = false): TransitionStudent
    {
        $this->guardians();
        TransitionForm::factory()->create(['transition_student_id' => $this->student->id])->forceFill(['submitted_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => $withSecond ? 'disagreed' : 'agreed', 'guardians_present' => $first]);
        if ($withSecond) {
            PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 2, 'parent_consent' => 'agreed', 'guardians_present' => $second,
                'secondary_teacher_name' => 'Erfundene Sek-Lehrperson', 'school_head_name' => 'Erfundene Schulleitung',
                'secondary_teacher_email' => 'sek.lehrperson@sek.example', 'school_head_email' => 'schulleitung@primar.example']);
        }

        return $this->fresh();
    }

    /**
     * @param  array<string, mixed>  $ze1
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $ze1 = [], array $extra = []): array
    {
        $person = fn (string $type, string $first): array => ['relationship_type' => $type, 'last_name' => 'Muster', 'first_name' => $first, 'email' => '', 'mobile_phone' => ''];

        return $extra + [
            'lock_version' => TransitionFormService::version($this->fresh()),
            'personal' => ['family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12', 'reviewed' => true],
            'guardians' => ['1' => $person('mother', 'Erika'), '2' => $person('father', 'Emil')],
            'ze1' => $ze1 + ['division' => 'B', 'conversation_mode' => 'in_person', 'conversation_held_on' => now()->toDateString(), 'parent_consent' => 'agreed'],
        ];
    }

    private function present(int $stage = 1): ?string
    {
        return PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', $stage)->sole()->guardians_present;
    }

    private function signOnsite(string $role): TestResponse
    {
        return $this->post($this->url('/unterschrift-vor-ort'), ['document' => 'ze1', 'role' => $role, 'method' => 'typed', 'typed_name' => match ($role) {
            'guardian_1' => 'Erika Muster', 'guardian_2' => 'Emil Muster', default => trim($this->teacher->given_name.' '.$this->teacher->family_name),
        }]);
    }

    public function test_erfassen_und_pflicht_nur_bei_zwei_personen_im_gespraech(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), $this->payload())->assertSessionHasNoErrors();
        $this->assertNull($this->present());
        $this->assertSame(TransitionFormService::ATTENDANCE_MISSING, app(TransitionFormService::class)->missing($this->fresh())['ze1.guardians_present']);

        $this->put($this->url(), $this->payload(['guardians_present' => [2]]))->assertSessionHasNoErrors();
        $this->assertSame('2', $this->present());
        $this->assertArrayNotHasKey('ze1.guardians_present', app(TransitionFormService::class)->missing($this->fresh()));
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page->where('ze1.guardians_present', [2]));
        // Historie ohne Wert
        $history = array_filter(DB::table('data_changes')->where('subject_type', 'placement_decisions')->pluck('changes')->map(fn (mixed $c): mixed => ((array) json_decode((string) $c, true))['guardians_present'] ?? null)->all());
        $this->assertNotSame([], $history);
        $this->assertStringNotContainsString('2', (string) json_encode(array_values($history)));

        // Fehlt der Schlüssel, bleibt der Wert
        $this->put($this->url(), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame('2', $this->present());

        $this->put($this->url(), $this->payload(['guardians_present' => [3]]))->assertSessionHasErrors('ze1.guardians_present.0');

        // früher erfasster Korrespondenzweg: keine Anwesenheit, nicht verlangt (Verzicht: TalkWaiverTest)
        PlacementDecision::query()->sole()->forceFill(['conversation_mode' => 'correspondence', 'conversation_held_on' => null])->save();
        $this->put($this->url(), $this->payload(['guardians_present' => [1, 2], 'conversation_mode' => 'correspondence']))->assertSessionHasNoErrors();
        $this->assertNull($this->present());
        $this->assertArrayNotHasKey('ze1.guardians_present', app(TransitionFormService::class)->missing($this->fresh()));
    }

    public function test_eine_erfasste_person_ohne_angabe(): void
    {
        $this->signInTeacher();
        $payload = $this->payload(['guardians_present' => [1]]);
        $payload['guardians']['2']['last_name'] = '';
        $this->put($this->url(), $payload)->assertSessionHasNoErrors();
        $this->assertNull($this->present());
        $this->assertArrayNotHasKey('ze1.guardians_present', app(TransitionFormService::class)->missing($this->fresh()));
        $this->assertSame(['guardian_1', 'teacher'], array_keys(OnsiteSignatures::signers($this->fresh(), 'ze1')));
    }

    public function test_zweites_gespraech_wird_eigens_verlangt(): void
    {
        $this->signInTeacher();
        $this->put($this->url(), $this->payload(['guardians_present' => [1], 'parent_consent' => 'disagreed'], ['ze2' => ['division' => 'B']]))->assertSessionHasNoErrors();
        $this->assertArrayHasKey('ze2.guardians_present', app(TransitionFormService::class)->missing($this->fresh()));
        $this->put($this->url(), $this->payload(['guardians_present' => [1], 'parent_consent' => 'disagreed'], ['ze2' => ['division' => 'B', 'guardians_present' => [1, 2]]]))->assertSessionHasNoErrors();
        $this->assertSame('1,2', $this->present(2));
        $this->assertArrayNotHasKey('ze2.guardians_present', app(TransitionFormService::class)->missing($this->fresh()));
    }

    /** @return array<string, array{0: string|null, 1: string|null, 2: list<string>, 3: list<string>}> */
    public static function documents(): array
    {
        return [
            'je Gespräch andere Person' => ['1', '2', ['guardian_1'], ['guardian_2']],
            'beide, dann eine' => ['1,2', '1', ['guardian_1', 'guardian_2'], ['guardian_1']],
            'erstes unbekannt' => [null, '2', ['guardian_1', 'guardian_2'], ['guardian_2']],
        ];
    }

    /**
     * @param  list<string>  $first
     * @param  list<string>  $second
     */
    #[DataProvider('documents')]
    public function test_noetige_personen_je_dokument(?string $ze1, ?string $ze2, array $first, array $second): void
    {
        $guardians = fn (string $document): array => array_values(array_filter(array_keys(OnsiteSignatures::signers($this->fresh(), $document)), fn (string $r): bool => str_starts_with($r, 'guardian')));
        $this->submitted($ze1, $ze2, true);
        $this->assertSame($first, $guardians('ze1'));
        $this->assertSame($second, $guardians('ze2'));
        $this->assertSame($first, $guardians('rueckseite'));

        // Formular der Sekundarschule mit beiden Entscheiden: Anwesende beider Gespräche, unbekannt = alle
        $this->useLegacyForms();
        $this->assertSame($ze1 === null ? ['guardian_1', 'guardian_2'] : array_values(array_unique([...$first, ...$second])), $guardians('formular'));
    }

    public function test_vor_ort_genuegt_die_anwesende_zweite_person(): void
    {
        $this->submitted('2');
        $this->signInTeacher();
        $this->signOnsite('guardian_1')->assertNotFound();
        $this->signOnsite('guardian_2')->assertSessionHasNoErrors();
        $this->assertNull(OnsiteSignatures::completedAt($this->fresh(), 'ze1'));
        $this->signOnsite('teacher')->assertSessionHasNoErrors();
        $this->assertNotNull(OnsiteSignatures::completedAt($this->fresh(), 'ze1'));
        // Protokoll ohne Hinweis auf die Vollständigkeit
        foreach (DB::table('security_events')->where('action', 'signatures.onsite_signed')->pluck('details') as $details) {
            $this->assertStringNotContainsString('complete', (string) $details);
        }
        // Erklärung der Eltern und Entscheid bleiben unberührt
        $this->assertSame('agreed', $this->fresh()->placementDecisions->sole()->parent_consent);
    }

    public function test_beide_anwesend_eine_unterschrift_bleibt_unvollstaendig(): void
    {
        $this->submitted('1,2');
        $this->signInTeacher();
        $this->signOnsite('guardian_1')->assertSessionHasNoErrors();
        $this->signOnsite('teacher')->assertSessionHasNoErrors();
        $this->assertNull(OnsiteSignatures::completedAt($this->fresh(), 'ze1'));
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('onsite.documents.0.completed_at', null)->has('onsite.documents.0.signers', 3)->where('onsite.documents.0.attendance_note', null));
    }

    public function test_unbekannte_anwesenheit_verlangt_beide_mit_hinweis(): void
    {
        $this->submitted(null);
        $this->signInTeacher();
        $this->get($this->url())->assertInertia(fn (AssertableInertia $page) => $page
            ->has('onsite.documents.0.signers', 3)->where('onsite.documents.0.attendance_note', Attendance::NOTE_UNKNOWN)
            ->where('onsite.parent_info', OnsiteSignatures::PARENT_INFO));
        PlacementDecision::query()->sole()->forceFill(['conversation_mode' => 'correspondence', 'conversation_held_on' => null, 'conversation_place' => null])->save();
        $this->assertSame(Attendance::NOTE_CORRESPONDENCE, Attendance::note($this->fresh(), 'ze1'));
    }

    public function test_digital_nur_an_die_anwesende_person(): void
    {
        $student = $this->submitted('2');
        $plan = app(SignatureWorkflow::class)->plan($student, $this->teacher)[SignatureRequest::KIND_FORM];
        $this->assertSame([], $plan['problems']);
        $this->assertSame(['emil@eltern.example'], array_column(array_values(array_filter($plan['recipients'], fn (array $r): bool => $r['role'] === 'guardian')), 'email'));
        $this->signInTeacher();
        $this->post($this->url('/unterschrift'))->assertSessionHasNoErrors();
        $signees = SignatureRequest::query()->sole()->signees()->where('role', 'guardian')->get();
        $this->assertSame([$student->guardians->firstWhere('position', 2)->id], $signees->pluck('transition_guardian_id')->all());
    }

    public function test_digital_nichts_wenn_eine_anwesende_person_nicht_erreichbar_ist(): void
    {
        $student = $this->submitted('1,2');
        $student->guardians->firstWhere('position', 2)->forceFill(['no_delivery_at' => now()])->save();
        $plan = app(SignatureWorkflow::class)->plan($this->fresh(), $this->teacher)[SignatureRequest::KIND_FORM];
        $this->assertSame([SignatureWorkflow::GUARDIAN_UNREACHABLE], $plan['problems']);
        $this->signInTeacher();
        $this->post($this->url('/unterschrift'));
        $this->assertSame(0, SignatureRequest::query()->count());

        // unbekannt: wie vor Ort braucht es beide, nicht nur die erreichbare Person (#887)
        PlacementDecision::query()->sole()->forceFill(['guardians_present' => null])->save();
        $plan = app(SignatureWorkflow::class)->plan($this->fresh(), $this->teacher)[SignatureRequest::KIND_FORM];
        $this->assertSame([SignatureWorkflow::GUARDIAN_UNREACHABLE], $plan['problems']);
        $student->guardians->firstWhere('position', 2)->forceFill(['no_delivery_at' => null])->save();
        $this->assertSame([], app(SignatureWorkflow::class)->plan($this->fresh(), $this->teacher)[SignatureRequest::KIND_FORM]['problems']);
    }

    /** Eine Unterschrift gilt nur für die Person, die unterschrieben hat (#887, Auflage 2250). */
    public function test_ersetzte_person_muss_selbst_unterschreiben_namenskorrektur_nicht(): void
    {
        $student = $this->submitted('1,2');
        $this->signInTeacher();
        foreach (['guardian_1', 'guardian_2', 'teacher'] as $role) {
            $this->signOnsite($role)->assertSessionHasNoErrors();
        }
        $done = fn (): bool => OnsiteSignatures::completedAt($this->fresh(), 'ze1') !== null;
        $this->assertTrue($done());
        $second = $student->guardians->firstWhere('position', 2);
        $second->fill(['last_name' => 'Neuname'])->save();
        $this->assertTrue($done(), 'Korrektur');
        $second->fill(['first_name' => 'Emill', 'relationship_type' => 'mother'])->save();
        $this->assertFalse($done(), 'mit dem Namen auch die Beziehung geändert');
        $this->signOnsite('guardian_2')->assertSessionHasNoErrors();
        $second->fill(['first_name' => 'Konrad'])->save();
        $this->assertFalse($done(), 'andere Person');
        $this->assertSame(['guardian_1', 'teacher'], OnsiteSignature::query()->orderBy('signer_role')->pluck('signer_role')->all());

        $this->signOnsite('guardian_2')->assertSessionHasNoErrors();
        $this->assertTrue($done());
        $second->delete();
        TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 2, 'last_name' => 'Muster', 'first_name' => 'Emil']);
        $this->assertFalse($done(), 'entfernt und neu erfasst');
        // niemand erfasst: nie vollständig
        TransitionGuardian::query()->where('transition_student_id', $student->id)->get()->each->delete();
        $this->assertFalse($done());
        $this->assertSame(['teacher'], OnsiteSignature::query()->pluck('signer_role')->all());
    }

    #[DataProvider('names')]
    public function test_andere_person_oder_korrektur(string $first, string $last, string $newFirst, string $newLast, bool $other): void
    {
        $this->assertSame($other, OnsiteSignatures::otherPerson($first, $last, $newFirst, $newLast));
    }

    /** @return array<string, array{string, string, string, string, bool}> */
    public static function names(): array
    {
        return [
            'Tippfehler' => ['Erika', 'Muster', 'Erica', 'Muster', false],
            'neuer Nachname' => ['Erika', 'Muster', 'Erika', 'Beispiel', false],
            'zweiter Vorname' => ['Anna', 'Muster', 'Anna Maria', 'Muster', false],
            'Vorname und Name vertauscht' => ['Muster', 'Erika', 'Erika', 'Muster', false],
            'zweiter Vorname weggelassen' => ['Anna Maria', 'Muster', 'Maria', 'Muster', false],
            'nur ein gemeinsamer Vorname' => ['Anna Maria', 'Muster', 'Maria Lena', 'Muster', true],
            'Umlaut' => ['Jürg', 'Müster', 'Juerg', 'Muester', false],
            'Vorname nachgetragen' => ['', 'Muster', 'Erika', 'Muster', false],
            'gleicher Name, andere Person' => ['Anna', 'Muster', 'Konrad', 'Muster', true],
            'ganz andere Person' => ['Anna', 'Muster', 'Konrad', 'Beispiel', true],
            'ohne Vorname, anderer Name' => ['', 'Muster', 'Erika', 'Beispiel', true],
            'beide ohne Vorname, anderer Name' => ['', 'Muster', '', 'Beispiel', true],
            'Vorname entfernt' => ['Anna', 'Muster', '', 'Muster', true],
            'Andreas und Andrea' => ['Andreas', 'Muster', 'Andrea', 'Muster', true],
            'Daniel und Daniela' => ['Daniel', 'Muster', 'Daniela', 'Beispiel', true],
            'Mario und Maria' => ['Mario', 'Muster', 'Maria', 'Muster', true],
            'Marco und Maria' => ['Marco', 'Muster', 'Maria', 'Muster', true],
            'Simon und Simone' => ['Simon', 'Muster', 'Simone', 'Beispiel', true],
            'Teil des Vornamens, anderer Name' => ['Anna Maria', 'Muster', 'Maria', 'Beispiel', true],
        ];
    }

    public function test_erneut_senden_laesst_den_laufenden_auftrag_stehen_und_verraet_nichts(): void
    {
        $student = $this->submitted('1,2');
        $this->signInTeacher();
        $this->post($this->url('/unterschrift'))->assertSessionHasNoErrors();
        $before = SignatureRequest::query()->sole()->status;
        $student->guardians->firstWhere('position', 2)->forceFill(['no_delivery_at' => now()])->save();
        $message = function (string $role): string {
            $this->signIn($role);
            $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/formular/erneut-senden')->assertSessionHasErrors('signature');

            return (string) session('errors')->first('signature');
        };
        $this->assertStringContainsString(SignatureWorkflow::GUARDIAN_UNREACHABLE_NEUTRAL, $message('secretariat'));
        $this->assertStringContainsString(SignatureWorkflow::GUARDIAN_UNREACHABLE, $message('admin'));
        $this->assertSame($before, SignatureRequest::query()->sole()->status);
    }

    public function test_ersetzte_person_oeffnet_unterschriebenes_nicht_aber_beilage_allein_genuegt_nicht(): void
    {
        $student = $this->submitted('1');
        $replace = function () use ($student): void {
            TransitionGuardian::query()->where('transition_student_id', $student->id)->where('position', 2)->sole()->delete();
            TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 2, 'last_name' => 'Muster', 'first_name' => 'Emilio']);
        };
        $this->signInTeacher();
        $this->signOnsite('guardian_1');
        $this->signOnsite('teacher');
        $replace();
        $this->assertSame('1', $this->present());
        $this->assertNotNull(OnsiteSignatures::completedAt($this->fresh(), 'ze1'));

        // zweites Dokument zum gleichen Gespräch noch offen
        $this->requireSpecialNeeds($this->student);
        $replace();
        $this->assertNull($this->present());
    }

    public function test_verwaltung_sieht_anwesenheit_und_unterzeichnende_nur_mit_read_sensitive(): void
    {
        $this->submitted('2');
        $this->signInTeacher();
        $this->post($this->url('/unterschrift'))->assertSessionHasNoErrors();
        $path = '/verwaltung/kinder/'.$this->student->id;

        $this->signIn('school_head');
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('decisions.0.present', ['Vater'])->has('signatures.form.signees', 2));
        $this->signIn('secretariat');
        $this->get($path)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('decisions.0.present', [])->where('signatures.form.signees', [])->where('signatures.form.status_label', fn ($label): bool => $label !== ''));
        $this->assertArrayNotHasKey('guardians_present', PlacementDecision::query()->sole()->toArray());
    }

    public function test_personenwechsel_vergisst_die_anwesenheit(): void
    {
        $student = $this->submitted('1', '1', true);
        $second = $student->guardians->firstWhere('position', 2);
        // andere Angaben ändern nichts
        $second->fill(['email' => 'neu@eltern.example'])->save();
        $this->assertSame('1', $this->present());
        $second->fill(['first_name' => 'Andere'])->save();
        $this->assertNull($this->present());
        $this->assertNull($this->present(2));

        foreach ([1, 2] as $stage) {
            PlacementDecision::query()->where('stage', $stage)->sole()->forceFill(['guardians_present' => '1'])->save();
        }
        $second->delete();
        $this->assertNull($this->present());
    }

    public function test_namenskorrektur_oeffnet_ein_unterschriebenes_dokument_nicht(): void
    {
        $this->submitted('2', '2', true);
        $this->signInTeacher();
        $this->signOnsite('guardian_2');
        $this->signOnsite('teacher');
        $signed = OnsiteSignatures::completedAt($this->fresh(), 'ze1');
        $this->assertNotNull($signed);
        $this->fresh()->guardians->firstWhere('position', 1)->fill(['first_name' => 'Erica'])->save();
        $this->assertEquals($signed, OnsiteSignatures::completedAt($this->fresh(), 'ze1'));
        $this->assertSame('2', $this->present());
        // das zweite Gespräch ist noch nicht unterschrieben: unbekannt
        $this->assertNull($this->present(2));
    }

    public function test_nur_erziehungsberechtigte_zaehlen(): void
    {
        $student = $this->submitted('2');
        $this->assertSame([2], Attendance::required($student, 'ze1'));

        // Person 2 ist neu nur informationsberechtigt: Anwesenheit vergessen, Person 1 unterschreibt allein, auch digital
        $student->guardians->firstWhere('position', 2)->update(['authority' => 'information']);
        $student = $this->fresh();
        $this->assertNull($this->present());
        $this->assertSame([1], Attendance::required($student, 'ze1'));
        $this->assertNull(Attendance::note($student, 'ze1'));
        $plan = app(SignatureWorkflow::class)->plan($student, $this->teacher)[SignatureRequest::KIND_FORM];
        $this->assertSame(['erika@eltern.example'], array_column(array_filter($plan['recipients'], fn (array $r): bool => $r['role'] === 'guardian'), 'email'));

        // eine erziehungsberechtigte Person: keine Angabe nötig, auch wenn jemand sie mitschickt
        $this->student->form()->update(['submitted_at' => null]);
        $payload = $this->payload(['guardians_present' => [2]]);
        $payload['guardians']['2']['authority'] = 'information';
        $this->put($this->url(), $payload)->assertSessionHasNoErrors();
        $this->assertNull($this->present());
    }

    public function test_nicht_eintretend_loescht_die_anwesenheit(): void
    {
        $this->assertContains('guardians_present', NotEnteringService::DECISION_COLUMNS);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function invalid(): array
    {
        return [
            'Wert' => [['guardians_present' => '3']],
            'Reihenfolge' => [['guardians_present' => '2,1']],
            'Stufe 3' => [['guardians_present' => '1', 'stage' => 3]],
            'Korrespondenzweg' => [['guardians_present' => '1', 'conversation_mode' => 'correspondence', 'conversation_held_on' => null]],
        ];
    }

    /** @param  array<string, mixed>  $values */
    #[DataProvider('invalid')]
    public function test_datenbank_weist_ungueltige_werte_ab(array $values): void
    {
        $decision = PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1]);
        $this->expectException(QueryException::class);
        DB::table('placement_decisions')->where('id', $decision->id)->update($values);
    }

    public function test_wert_aus_der_auswahl(): void
    {
        $this->assertSame('1,2', Attendance::value([2, 1]));
        $this->assertNull(Attendance::value([]));
        $this->assertNull(Attendance::present(null));
    }
}
