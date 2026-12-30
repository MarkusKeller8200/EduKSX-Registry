<?php

namespace Tests\Feature;

use App\Access\HouseSight;
use App\Career\TransitionTakeover;
use App\Casts\SpecialDetailsEncrypted;
use App\Casts\SpecialNeedsEncrypted;
use App\Escola\EscolaAllowlist;
use App\Escola\EscolaClient;
use App\Escola\FakeEscolaClient;
use App\Models\EscolaTransfer;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\SecondTalkPlan;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\User;
use App\Signature\FakeSignatureService;
use App\Signature\SignatureService;
use App\Signature\SignatureWorkflow;
use App\Statistics\RoundStatistics;
use App\Transition\MunicipalityCounts;
use App\Transition\Process\NotEnteringService;
use App\Transition\Process\StudentStage;
use App\Transition\Reminders;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;
use Throwable;

/**
 * Stand «nicht eintretend» (#67, U31, Datenschutz-Auflagen 190–194, 201): Rechte, zweiter Faktor, Bestätigung,
 * Löschung K2–K4 mit erfundenen Merkwerten (auch Historie und signierte Dokumente), Rückruf bei Deepsign, Liste
 * «Escola-Entfernung offen» und Ausschluss aus Erinnerungen, Zählungen, Versand, Formular, PDFs, Statistik und Übernahme.
 * Nur erfundene Daten, .example-Adressen, AHV-Nummer mit falscher Prüfziffer.
 */
final class NotEnteringTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    /** erfundene Merkwerte: dürfen nach dem Markieren nirgends mehr in der Datenbank stehen */
    private const MARKERS = [
        'MERKWERT-STRASSE-4711', 'MERKWERT-ORT-4711', '+41 79 000 47 11', 'MERKWERT-ELTERNNAME', 'MERKWERT-ELTERNVORNAME',
        'merkwert.eltern@eltern.example', 'MERKWERT-BEMERKUNG', 'MERKWERT-K4-NACHTEILSAUSGLEICH', 'MERKWERT-MASSNAHME',
        'MERKWERT-GESPRAECH', 'merkwert.sek@sek.example', 'merkwert.schulleitung@primar.example', 'MERKWERT-SIGNIERTES-PDF',
        // AHV-Nummer erfunden, mit falscher Prüfziffer (richtig wäre 7)
        '756.9999.4711.03', 'MERKWERT-WIEDEROEFFNEN', '+41 79 000 47 12',
        // Zusatzangaben der Gemeindeliste (#159 Teil B, K5)
        'MERKWERT-K5-GESUNDHEIT', 'MERKWERT-UMGANGSSPRACHE',
        // Planung zweites Gespräch und Einteilungswünsche (#114, #115, Auflage 267)
        'MERKWERT-SEK-LEHRPERSON', 'merkwert.planung@example.org', 'MERKWERT-GESPRAECHSORT', 'MERKWERT-WUNSCH', 'MERKWERT-WUNSCHGRUND',
    ];

    private FakeSignatureService $signatureFake;

    private FakeEscolaClient $escolaFake;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
        // Rückseite wie bisher: Zusatzformular erforderlich (Z7, #202)
        $this->requireSpecialNeeds($this->student);
        $this->signatureFake = new FakeSignatureService;
        $this->app->instance(SignatureService::class, $this->signatureFake);
        $this->escolaFake = new FakeEscolaClient(EscolaAllowlist::fromConfig());
        $this->app->instance(EscolaClient::class, $this->escolaFake);
    }

    private function url(?TransitionStudent $student = null): string
    {
        return '/verwaltung/kinder/'.($student ?? $this->student)->id.'/nicht-eintretend';
    }

    private function fresh(): TransitionStudent
    {
        return TransitionStudent::query()->findOrFail($this->student->id);
    }

    /** Kind mit allen Kategorien K1–K4, Bemerkungen, ZE1/ZE2 mit Adressen und abgeschlossenem Formular. */
    private function filled(): void
    {
        $this->student->forceFill([
            'nationality_code' => 'CH', 'first_language_code' => 'de', 'street_address' => 'MERKWERT-STRASSE-4711',
            'postal_code' => '8888', 'locality' => 'MERKWERT-ORT-4711', 'phone' => '+41 79 000 47 11',
            'social_security_number' => '756.9999.4711.03', 'personal_data_reviewed_at' => now(),
        ])->save();
        TransitionGuardian::factory()->create([
            'transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother',
            'last_name' => 'MERKWERT-ELTERNNAME', 'first_name' => 'MERKWERT-ELTERNVORNAME', 'email' => 'merkwert.eltern@eltern.example',
            'mobile_phone' => '+41 79 000 47 12',
        ]);
        TransitionForm::factory()->create([
            'transition_student_id' => $this->student->id,
            'remarks' => 'MERKWERT-BEMERKUNG',
            'reopen_reason' => 'MERKWERT-WIEDEROEFFNEN',
            'is_registered_gymnasium' => true,
            'is_registered_private_school' => true,
            'disadvantage_compensation' => true,
            'disadvantage_compensation_note' => 'MERKWERT-K4-NACHTEILSAUSGLEICH',
            'preliminary_talk_on' => now()->subMonth()->toDateString(),
            'special_needs_completed_at' => now(),
        ])->forceFill(['submitted_at' => now(), 'special_needs_completed_at' => now(),
            'preliminary_talk_planned_on' => now()->addWeek()->toDateString(), 'preliminary_talk_shared_at' => now(),
            'talk_notice_at' => now(), 'talk_notice_for' => now()->addWeek()->toDateString()])->save();
        TransitionMeasure::factory()->create(['transition_student_id' => $this->student->id, 'detail' => 'MERKWERT-MASSNAHME']);
        TransitionStudentDetail::query()->create([
            'transition_student_id' => $this->student->id, 'gender' => 'female', 'isr' => 'no',
            'personal' => ['colloquial_language' => 'MERKWERT-UMGANGSSPRACHE'], 'special' => ['health' => 'MERKWERT-K5-GESUNDHEIT'],
        ]);
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'B',
            'parent_consent' => 'disagreed', 'conversation_remark' => 'MERKWERT-GESPRAECH',
        ]);
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 2, 'status' => 'submitted', 'division' => 'B',
            'parent_consent' => 'agreed', 'secondary_teacher_name' => 'Erfundene Sek-Lehrperson',
            'school_head_name' => 'Erfundene Schulleitung', 'secondary_teacher_email' => 'merkwert.sek@sek.example',
            'school_head_email' => 'merkwert.schulleitung@primar.example',
        ]);
        SecondTalkPlan::factory()->create([
            'transition_student_id' => $this->student->id, 'secondary_teacher_name' => 'MERKWERT-SEK-LEHRPERSON',
            'secondary_teacher_email' => 'merkwert.planung@example.org', 'place' => 'MERKWERT-GESPRAECHSORT',
        ]);
        PlacementWish::factory()->create(['transition_student_id' => $this->student->id, 'content' => 'MERKWERT-WUNSCH', 'outcome' => 'not_considered'])
            ->forceFill(['outcome_reason' => 'MERKWERT-WUNSCHGRUND'])->save();
    }

    /** Formular signiert und abgelegt (wie nach #16), optional schon nach Escola übertragen. */
    private function storedDocument(bool $transferred = false, string $kind = SignatureRequest::KIND_FORM): SignedDocument
    {
        $pdf = "%PDF-1.4\n% MERKWERT-SIGNIERTES-PDF\n%%EOF\n";
        $request = new SignatureRequest;
        $request->forceFill([
            'transition_student_id' => $this->student->id, 'document_kind' => $kind, 'status' => 'stored',
            'provider' => 'fake', 'initiated_by_type' => 'user', 'sent_at' => now(), 'completed_at' => now(), 'stored_at' => now(),
            'signed_sha256' => hash('sha256', $pdf), 'remote_deleted_at' => now(),
        ])->save();
        $document = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addMonths(6)]);
        $document->setPdf($pdf, SignedDocument::keyRefFor($kind));
        $document->save();
        if ($transferred) {
            $document->forceFill(['transferred_at' => now()])->save();
        }

        return $document;
    }

    private function linkedTransfer(SignedDocument $document, User $admin, string $status = 'succeeded', ?string $error = null): EscolaTransfer
    {
        $this->student->forceFill(['escola_student_id' => 650, 'escola_link_confirmed_at' => now(), 'escola_link_confirmed_by_id' => $admin->id])->save();

        return EscolaTransfer::query()->create([
            'transition_student_id' => $this->student->id, 'signed_document_id' => $document->id, 'document_kind' => 'form',
            'escola_student_id' => 650, 'escola_file_id' => 9001, 'dry_run' => false, 'status' => $status, 'error_code' => $error,
            'performed_by_id' => $admin->id, 'performed_at' => now(),
        ]);
    }

    /**
     * Alle Zeichenketten der Datenbank, verschlüsselte Werte entschlüsselt (App-Schlüssel und Schlüssel der Rückseite),
     * auch verschachtelt in JSON (data_changes, security_events).
     *
     * @return list<string>
     */
    private function databaseStrings(): array
    {
        $strings = [];
        $add = function (mixed $value) use (&$strings, &$add): void {
            if (is_array($value)) {
                array_walk_recursive($value, fn (mixed $v) => $add($v));

                return;
            }
            if (! is_string($value) || $value === '') {
                return;
            }
            $strings[] = $value;
            $json = json_decode($value, true);
            if (is_array($json)) {
                $add($json);
            }
            foreach ([fn (string $v): string => Crypt::decryptString($v), fn (string $v): string => SpecialNeedsEncrypted::encrypter()->decryptString($v), fn (string $v): string => SpecialDetailsEncrypted::encrypter()->decryptString($v)] as $decrypt) {
                try {
                    $strings[] = $decrypt($value);
                } catch (Throwable) {
                    // kein Chiffretext dieses Schlüssels
                }
            }
        };
        foreach (Schema::getTables() as $table) {
            $name = (string) $table['name'];
            if (in_array($name, ['migrations', 'sqlite_sequence'], true)) {
                continue;
            }
            foreach (DB::table($name)->get() as $row) {
                foreach ((array) $row as $value) {
                    $add(is_resource($value) ? stream_get_contents($value) : $value);
                }
            }
        }

        return $strings;
    }

    // ── Rechte, zweiter Faktor, Bestätigung ──────────────────────────────────────────────────────────────────────

    public function test_nur_admin_und_schulleitung_mit_bestaetigung(): void
    {
        foreach (['reader', 'editor', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->post($this->url(), ['confirm' => true])->assertForbidden();
            $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
                ->where('not_entering.can_mark', false)->where('not_entering.preview', null)
                // Hinweis, wer es kann, nur für Rollen, die Kinder bearbeiten
                ->where('not_entering.ask_others', in_array($role, ['editor', 'secretariat'], true)));
        }
        $this->assertNull($this->fresh()->not_entering_at);

        $this->signIn('school_head');
        // ohne ausdrückliche Bestätigung nichts gelöscht
        $this->post($this->url())->assertSessionHasErrors('confirm');
        $this->post($this->url(), ['confirm' => false])->assertSessionHasErrors('confirm');
        $this->assertNull($this->fresh()->not_entering_at);

        $this->post($this->url(), ['confirm' => true])->assertSessionHasNoErrors()
            ->assertRedirect('/verwaltung/kinder/'.$this->student->id);
        $this->assertNotNull($this->fresh()->not_entering_at);

        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$this->foreignStudent->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('not_entering.can_mark', true)
            ->where('not_entering.preview.signatures_running', 0));
        $this->post($this->url($this->foreignStudent), ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertNotNull($this->foreignStudent->refresh()->not_entering_at);
    }

    public function test_verlangt_frischen_zweiten_faktor(): void
    {
        $this->signIn('admin');
        $this->travel(11)->minutes();
        $this->post($this->url(), ['confirm' => true])->assertRedirect('/admin/bestaetigen');
        $this->assertNull($this->fresh()->not_entering_at);
    }

    // ── Löschung ─────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_loescht_k2_bis_k4_und_merkwerte_stehen_nirgends_mehr(): void
    {
        $this->filled();
        $this->storedDocument();
        // Kontrolle: vorher stehen die Merkwerte (entschlüsselt) in der Datenbank
        $before = implode("\n", $this->databaseStrings());
        foreach (self::MARKERS as $marker) {
            $this->assertStringContainsString($marker, $before, "Merkwert {$marker} fehlt schon vor dem Markieren.");
        }
        $guardianId = TransitionGuardian::query()->where('transition_student_id', $this->student->id)->value('id');

        $this->signIn('admin');
        $this->post($this->url(), ['confirm' => true])->assertSessionHasNoErrors();

        $student = $this->fresh();
        // K1 bleibt
        $this->assertSame('Bärtschi', $student->family_name);
        $this->assertSame('Zoë', $student->given_name);
        $this->assertSame('2015-03-12', $student->born_on->toDateString());
        $this->assertSame($this->class->id, $student->transition_class_id);
        // K2, K3 leer
        foreach (NotEnteringService::STUDENT_COLUMNS as $column) {
            $this->assertNull($student->getAttribute($column), $column);
        }
        $this->assertSame(0, TransitionGuardian::query()->where('transition_student_id', $student->id)->count());
        // K4 und Weiteres
        $this->assertSame(0, TransitionMeasure::query()->where('transition_student_id', $student->id)->count());
        // Planung zweites Gespräch und Einteilungswünsche (#114, #115, Auflage 267)
        $this->assertSame(0, SecondTalkPlan::query()->where('transition_student_id', $student->id)->count());
        $this->assertSame(0, PlacementWish::query()->where('transition_student_id', $student->id)->count());
        // Zusatzangaben der Gemeindeliste (#159 Teil B, K5)
        $this->assertSame(0, TransitionStudentDetail::query()->where('transition_student_id', $student->id)->count());
        $form = TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail();
        foreach ([...NotEnteringService::FORM_COLUMNS, ...TransitionForm::SPECIAL_NEEDS_COLUMNS] as $column) {
            $this->assertNull($form->getAttribute($column), $column);
        }
        // Anmeldung Gymnasium/Privatschule: Zweck entfallen, sonst faktisch Grund des Nicht-Eintritts (Auflage 203)
        $this->assertFalse($form->is_registered_gymnasium);
        $this->assertFalse($form->is_registered_private_school);
        foreach (PlacementDecision::query()->where('transition_student_id', $student->id)->get() as $decision) {
            foreach (NotEnteringService::DECISION_COLUMNS as $column) {
                $this->assertNull($decision->getAttribute($column), $column);
            }
        }
        $this->assertSame(0, SignedDocument::query()->count());

        // Merkwerte nirgends, auch nicht entschlüsselt in data_changes, security_events oder signed_documents (Auflage 191)
        $after = implode("\n", $this->databaseStrings());
        foreach (self::MARKERS as $marker) {
            $this->assertStringNotContainsString($marker, $after, "Merkwert {$marker} steht noch in der Datenbank.");
        }
        // Historie: Löschung der Eltern ohne Werte
        $deleted = DB::table('data_changes')->where('subject_type', 'transition_guardians')->where('subject_id', $guardianId)
            ->where('action', 'deleted')->first();
        $this->assertNotNull($deleted);

        // Sicherheitsprotokoll nur mit IDs und Mengen
        $event = DB::table('security_events')->where('action', 'student.not_entering')->first();
        $this->assertNotNull($event);
        $details = json_decode((string) $event->details, true);
        $this->assertIsArray($details);
        $this->assertSame($student->id, $details['student_id']);
        $this->assertSame(1, $details['guardians']);
        $this->assertSame(1, $details['signed_documents']);
        $this->assertSame(1, $details['second_talk_plans']);
        $this->assertSame(1, $details['wishes']);
        $this->assertSame(1, $details['details']);
        $this->assertStringNotContainsString('Bärtschi', (string) $event->details);

        // Stand für alle sichtbar, ohne Zuteilung; keine Personalien mehr in der Ansicht
        $this->get('/verwaltung/kinder/'.$student->id)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('status', StudentStage::NotEntering->value)
            ->where('status_label', 'Tritt nicht in die Sekundarschule ein')
            ->where('placement', null)
            ->where('not_entering.can_mark', false)
            ->where('student.personal.guardians', []));
        $this->signIn('reader');
        $this->get('/verwaltung/klassen/'.$this->class->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.status', 'not_entering'));
    }

    public function test_auch_in_abgeschlossener_einschulung_erlaubt(): void
    {
        // wie die Erfassung der Schulpflege (Plan P7): Kinder können noch nach dem Abschluss wegziehen
        $this->filled();
        $this->round->forceFill(['status' => RoundStatus::Closed->value, 'closed_at' => now()])->save();

        $this->signIn('admin');
        $this->post($this->url(), ['confirm' => true])->assertSessionHasNoErrors();

        $student = $this->fresh();
        $this->assertNotNull($student->not_entering_at);
        $this->assertSame(0, TransitionGuardian::query()->where('transition_student_id', $student->id)->count());
        $this->assertNull($student->social_security_number);
    }

    public function test_wiederholbar_und_nach_uebernahme_abgelehnt(): void
    {
        $this->filled();
        $service = app(NotEnteringService::class);
        $first = $service->mark($this->fresh());
        $this->assertFalse($first['already']);
        $this->assertSame(1, $first['guardians']);
        $at = $this->fresh()->not_entering_at;

        $second = $service->mark($this->fresh());
        $this->assertTrue($second['already']);
        $this->assertSame(0, $second['guardians']);
        $this->assertEquals($at, $this->fresh()->not_entering_at);

        // schon in die Schullaufbahn übernommen: dort den Austritt erfassen
        $this->foreignStudent->forceFill(['career_transferred_at' => now()])->save();
        $this->signIn('admin');
        $this->post($this->url($this->foreignStudent), ['confirm' => true])->assertSessionHasErrors('not_entering');
        $this->assertNull($this->foreignStudent->refresh()->not_entering_at);
    }

    // ── Rückruf: Deepsign und Escola ─────────────────────────────────────────────────────────────────────────────

    public function test_bricht_laufende_unterschrift_ab_und_loescht_bei_deepsign(): void
    {
        $this->filled();
        $admin = $this->signIn('admin');
        $result = app(SignatureWorkflow::class)->initiate($this->fresh(), [SignatureRequest::KIND_SPECIAL_NEEDS], $admin, $this->teacher);
        $this->assertCount(1, $result['created']);
        $request = SignatureRequest::query()->where('transition_student_id', $this->student->id)->firstOrFail();
        $this->assertSame('sent', $request->status);
        $documentId = (string) $request->provider_document_id;
        $this->assertTrue($this->signatureFake->exists($documentId));

        // admin ohne Recht für die Rückseite: Zahl ohne die Rückseite (Z7, #202, Auflage 632); Schulleitung mit Recht zählt sie
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('not_entering.preview.signatures_running', 0));
        $this->signIn('school_head');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('not_entering.preview.signatures_running', 1));
        $this->signIn('admin');
        $response = $this->post($this->url(), ['confirm' => true])->assertSessionHasNoErrors();
        // Meldung ohne Anzahl (sie schlösse die Rückseite ein)
        $this->assertStringNotContainsString(': 1.', (string) $response->getSession()?->get('status'));

        $request->refresh();
        $this->assertSame('withdrawn', $request->status);
        $this->assertNotNull($request->remote_deleted_at);
        $this->assertFalse($this->signatureFake->exists($documentId));
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('not_entering.deepsign_open', 0)->where('not_entering.escola_open', 0));
        // nichts mehr versenden (Absage)
        $retry = app(SignatureWorkflow::class)->initiate($this->fresh(), SignatureRequest::KINDS, $admin, $this->teacher);
        $this->assertSame([], $retry['created']);
        $this->assertContains(SignatureWorkflow::NOT_ENTERING, $retry['problems'][SignatureRequest::KIND_FORM]);
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift/formular/erneut-senden')->assertSessionHasErrors('signature');
        $this->assertSame(1, SignatureRequest::query()->where('transition_student_id', $this->student->id)->count());
    }

    public function test_deepsign_nicht_erreichbar_bleibt_als_aufgabe(): void
    {
        $this->filled();
        $admin = $this->signIn('admin');
        app(SignatureWorkflow::class)->initiate($this->fresh(), [SignatureRequest::KIND_FORM], $admin, $this->teacher);
        $this->signatureFake->failNext('withdraw', 'unreachable');
        $this->signatureFake->failNext('delete', 'unreachable');

        $this->post($this->url(), ['confirm' => true])->assertSessionHasNoErrors();
        // lokal trotzdem gelöscht und beendet; Löschen bei Deepsign wird mit Wartezeit wiederholt
        $this->assertSame(0, TransitionGuardian::query()->where('transition_student_id', $this->student->id)->count());
        $this->assertSame('withdrawn', SignatureRequest::query()->where('transition_student_id', $this->student->id)->value('status'));
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('not_entering.deepsign_open', 1));
    }

    public function test_escola_entfernung_offen_bis_zum_entfernen(): void
    {
        $this->filled();
        $admin = $this->signIn('admin');
        $transfer = $this->linkedTransfer($this->storedDocument(true), $admin);
        // fehlgeschlagene Übertragung mit Datei in Escola (not_recorded) gehört auch in die Liste (Auflage 193)
        $other = $this->linkedTransfer($this->storedDocument(true, SignatureRequest::KIND_SPECIAL_NEEDS), $admin, 'failed', 'not_recorded');
        $other->forceFill(['escola_file_id' => 9002])->save();
        // Probeläufe und Fehler ohne Datei nie
        EscolaTransfer::query()->create([
            'transition_student_id' => $this->student->id, 'document_kind' => 'form', 'escola_student_id' => 650,
            'dry_run' => true, 'status' => 'succeeded', 'performed_by_id' => $admin->id, 'performed_at' => now(),
        ]);

        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('not_entering.preview.escola_files', 2));
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page->where('removals', []));

        $this->post($this->url(), ['confirm' => true])->assertSessionHasNoErrors();
        // Zuordnung bleibt, solange Dateien in Escola liegen; keine neue Zuordnung, keine neue Übertragung
        $this->assertSame(650, $this->fresh()->escola_student_id);
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('not_entering.escola_open', 2));
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('removals', 2)
            ->where('removals.0.student', 'Bärtschi Zoë')
            ->where('removals.0.escola_student_id', 650));

        $this->post('/verwaltung/escola/anmelden', ['username' => 'verwaltung.test', 'password' => 'erfundenes-passwort'])->assertSessionHasNoErrors();
        $this->post('/verwaltung/escola/code', ['code' => FakeEscolaClient::CODE])->assertSessionHasNoErrors();
        $this->post('/verwaltung/escola/kinder/'.$this->student->id.'/zuordnung', ['escola_id' => 650, 'confirm' => true])
            ->assertSessionHasErrors('link');

        $this->post('/verwaltung/escola/transfers/'.$transfer->id.'/rueckgaengig', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertSame('undone', $transfer->refresh()->status);
        $this->assertSame(650, $this->fresh()->escola_student_id);

        $this->post('/verwaltung/escola/anmelden', ['username' => 'verwaltung.test', 'password' => 'erfundenes-passwort'])->assertSessionHasNoErrors();
        $this->post('/verwaltung/escola/code', ['code' => FakeEscolaClient::CODE])->assertSessionHasNoErrors();
        $this->post('/verwaltung/escola/transfers/'.$other->id.'/rueckgaengig', ['confirm' => true])->assertSessionHasNoErrors();
        $this->assertSame('undone', $other->refresh()->status);

        // erledigt: Liste leer, Zuordnung zu Escola gelöscht (Auflage 190)
        $this->get('/verwaltung/escola')->assertInertia(fn (AssertableInertia $page) => $page->where('removals', []));
        $student = $this->fresh();
        $this->assertNull($student->escola_student_id);
        $this->assertNull($student->escola_link_confirmed_at);
        $this->assertNull($student->escola_link_confirmed_by_id);
    }

    // ── Ausschlüsse ──────────────────────────────────────────────────────────────────────────────────────────────

    public function test_klassenlehrperson_sieht_zeile_ohne_link_und_kein_formular(): void
    {
        $link = $this->signInTeacher();
        app(NotEnteringService::class)->mark($this->fresh());
        $this->assertNotNull($link);

        $this->get('/uebertritt/uebersicht')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.name', fn (string $name): bool => str_ends_with($name, ' Bärtschi'))
            ->where('students.0.checklist', null)
            ->where('students.0.note', 'Tritt nicht in die Sekundarschule ein – keine Erfassung nötig'));
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->get($url)->assertNotFound();
        $this->get($url.'/formular.pdf')->assertNotFound();
        $this->get($url.'/entscheid-a.pdf')->assertNotFound();
        $this->get($url.'/rueckseite')->assertNotFound();
        $this->post($url.'/unterschrift')->assertNotFound();

        // Klassenabschluss: das Kind zählt nicht als offen
        $other = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        TransitionForm::factory()->create(['transition_student_id' => $other->id])->forceFill(['submitted_at' => now()])->save();
        $this->post('/uebertritt/klasse/abschliessen', ['confirmed' => true])->assertSessionHasNoErrors();
    }

    public function test_verwaltung_pdfs_wiederoeffnen_und_schulpflege_gesperrt(): void
    {
        $this->filled();
        app(NotEnteringService::class)->mark($this->fresh());
        $this->signIn('admin');
        $base = '/verwaltung/kinder/'.$this->student->id;
        $this->get($base.'/formular.pdf')->assertNotFound();
        $this->get($base.'/entscheid-a.pdf')->assertNotFound();
        $this->get($base.'/unterschrift/signiert-formular.pdf')->assertNotFound();
        $this->post($base.'/wieder-oeffnen', ['reason' => 'other'])->assertSessionHasErrors('reason');
        $this->put($base.'/schulpflege', ['lock_version' => 0, 'referral_responsible' => 'primary_head', 'referred_on' => now()->toDateString()])->assertSessionHasErrors('board');
        $this->assertSame(0, PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 3)->count());
        $this->assertNotNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('submitted_at'));
    }

    public function test_erinnerungen_zaehlungen_statistik_und_uebernahme_ohne_nicht_eintretende(): void
    {
        $other = TransitionStudent::query()->where('family_name', 'Testerin')->firstOrFail();
        TransitionForm::factory()->create(['transition_student_id' => $other->id])->forceFill(['submitted_at' => now()])->save();
        $class = fn () => $this->class->refresh()->load(['students.form', 'students.placementDecisions'])->setRelation('round', $this->round);
        // vorher: das Kind ist offen, also gibt es eine Frist für die Erinnerung
        $this->assertNotNull(app(Reminders::class)->nextDeadline($class(), now()));

        app(NotEnteringService::class)->mark($this->fresh());

        $this->assertNull(app(Reminders::class)->nextDeadline($class(), now()));
        $counts = MunicipalityCounts::forRound($this->round, HouseSight::everyone());
        $this->assertSame(2, array_sum($counts['students']));
        $this->assertSame(1, array_sum($counts['not_entering']));

        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.open_students_count', 1));
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/klassen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('classes.0.students', 1)->where('classes.0.submitted', 1)->where('classes.0.not_entering', 1));

        // Statistik: eigene Zahl mit Kleinzahlregel (Auflage 201), nicht als eintretend
        $stats = RoundStatistics::for($this->round, true, HouseSight::everyone());
        $notEntering = collect($stats['round_totals'])->firstWhere('key', 'not_entering');
        $this->assertIsArray($notEntering);
        $this->assertNotSame(1, $notEntering['value']);
        $this->assertArrayHasKey('suppressed', (array) $notEntering['value']);

        // Übernahme in die Schullaufbahn: nicht übernehmen
        $this->round->forceFill(['status' => RoundStatus::Closed->value, 'closed_at' => now()])->save();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'status' => 'submitted', 'division' => 'A', 'parent_consent' => 'agreed']);
        $result = app(TransitionTakeover::class)->run($this->round->refresh(), null);
        $this->assertSame(1, $result['not_entering']);
        $this->assertNull($this->fresh()->career_transferred_at);
        $this->assertSame(1, TransitionTakeover::summary($this->round)['not_entering']);
    }
}
