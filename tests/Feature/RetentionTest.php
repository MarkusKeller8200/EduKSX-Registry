<?php

namespace Tests\Feature;

use App\Data\Purposes;
use App\Documents\DocumentTemplates;
use App\Mail\AccountNoticeMail;
use App\Mail\Templates\MailTemplates;
use App\Models\AccessLink;
use App\Models\ClassAssignmentVariant;
use App\Models\ConversationAppointment;
use App\Models\EmailDispatch;
use App\Models\FormTemplate;
use App\Models\ImportRun;
use App\Models\MunicipalityDelivery;
use App\Models\OneTimeCode;
use App\Models\PaperScan;
use App\Models\PlacementDecision;
use App\Models\PlacementWish;
use App\Models\PrimaryOfficeProfile;
use App\Models\ProvisionalPlacement;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkRequest;
use App\Models\SecondTalkTeacher;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\SignatureRequest;
use App\Models\SignatureSignee;
use App\Models\SignedDocument;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionGuardian;
use App\Models\TransitionMeasure;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Retention\Categories\QueueCategory;
use App\Retention\Categories\TemplateHistoryCategory;
use App\Retention\RetentionCatalog;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Form\DocumentCodes;
use App\Transition\Scan\PaperScans;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Settings\Settings;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

/**
 * Löschfristen und Lösch-Job (#22, Auflagen 900–920): Grenzen der Fristen, Rückstellungen (Rekurs, Signaturdienst,
 * Archivpflicht), Wiederholbarkeit, Vorschau ohne Wirkung und ohne Namen, Nachweis ohne Merkwerte und ohne Kinder-IDs,
 * Mandantentrennung, Katalog ↔ Purposes ↔ DATENSCHUTZ § 2, Zeitplan; Zugangslinks, Klassenlehrpersonen, Import-Läufe,
 * Primar-Konten und Warteschlange (#257, Auflagen 960–966). Nur erfundene Daten, .example-Adressen.
 * Einschulung SJ 27/28: Stichtag C = 1. August 2027, 00:00 Europe/Zurich.
 */
final class RetentionTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER_ORGANIZATION = '01937a00-0000-7000-8000-0000000000c3';

    private TransitionRound $round;

    private TransitionClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->round = TransitionRound::factory()->create(['school_year_start' => 2027, 'status' => 'closed']);
        $this->class = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => '6a']);
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Europe/Zurich'));
    }

    private function run_(bool $preview = false): string
    {
        $code = Artisan::call('registry:loeschfristen', $preview ? ['--vorschau' => true] : []);
        $output = Artisan::output();
        $this->assertSame(0, $code, $output);

        return $output;
    }

    private function kid(string $family = 'Bärtschi', bool $decision = false): TransitionStudent
    {
        $student = TransitionStudent::factory()->withSocialSecurityNumber()->create([
            'transition_class_id' => $this->class->id, 'family_name' => $family, 'given_name' => 'Zoë',
            'street_address' => 'MERKWERT-STRASSE-4711',
        ]);
        TransitionGuardian::factory()->create([
            'transition_student_id' => $student->id, 'position' => 1, 'last_name' => 'MERKWERT-ELTERNNAME',
            'email' => 'merkwert.eltern@eltern.example',
        ]);
        TransitionStudentDetail::query()->create(['transition_student_id' => $student->id, 'gender' => 'female', 'special' => ['health' => 'MERKWERT-K5']]);
        if ($decision) {
            PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 1, 'status' => 'submitted']);
        }

        return $student;
    }

    /** @param  array<string, mixed>  $attributes */
    private function boardDecision(TransitionStudent $student, array $attributes): PlacementDecision
    {
        $decision = PlacementDecision::factory()->create(['transition_student_id' => $student->id, 'stage' => 3, 'status' => 'submitted']);
        $decision->forceFill($attributes)->save();

        return $decision;
    }

    private function signatureRequest(TransitionStudent $student, string $kind, bool $remotePending = false, bool $document = false): SignatureRequest
    {
        $request = new SignatureRequest;
        $request->forceFill([
            'transition_student_id' => $student->id, 'document_kind' => $kind, 'status' => 'stored', 'provider' => 'fake',
            'initiated_by_type' => 'user', 'sent_at' => now(), 'completed_at' => now(), 'stored_at' => now(),
            'includes_second_stage' => $kind === SignatureRequest::KIND_SECOND_DECISION,
            'signed_sha256' => str_repeat('a', 64), 'provider_document_id' => 'erfunden-'.substr($student->id, -6).$kind,
            'remote_deleted_at' => $remotePending ? null : now(),
        ])->save();
        if ($document) {
            $pdf = "%PDF-1.4\n% MERKWERT-SIGNIERTES-PDF\n%%EOF\n";
            $signed = new SignedDocument(['signature_request_id' => $request->id, 'signed_at' => now(), 'delete_after' => now()->addYears(3)]);
            $signed->setPdf($pdf, SignedDocument::keyRefFor($kind));
            $signed->save();
        }

        return $request;
    }

    /** @return array<string, mixed> */
    private function event(string $category): array
    {
        $row = DB::table('security_events')->where('action', 'retention.deleted')->orderByDesc('id')->get()
            ->map(fn ($r): array => (array) json_decode((string) $r->details, true))
            ->first(fn (array $d): bool => ($d['category'] ?? null) === $category);

        return $row ?? [];
    }

    public function test_kind_mit_allen_daten_drei_monate_nach_dem_stichtag(): void
    {
        $plain = $this->kid('Ohneentscheid');
        $decided = $this->kid(decision: true);
        $taken = $this->kid('Uebernommen', decision: true);
        DB::table('transition_students')->where('id', $taken->id)->update(['career_transferred_at' => '2027-07-10 10:00:00']);
        (new ProvisionalPlacement)->forceFill(['transition_round_id' => $decided->transition_round_id, 'transition_student_id' => $decided->id, 'division' => 'B'])->save();
        $request = $this->signatureRequest($decided, SignatureRequest::KIND_FORM, document: true);
        $talk = new SecondTalkTeacher;
        $talk->forceFill(['transition_round_id' => $this->round->id, 'name' => 'Vera Muster', 'email' => 'vera@schule.example', 'email_hash' => str_repeat('d', 64)])->save();

        $this->at('2027-10-31 23:59:59');
        $this->run_();
        $this->assertSame(3, TransitionStudent::query()->count());
        $this->assertNotNull($decided->fresh()?->social_security_number);
        $this->assertSame(1, ProvisionalPlacement::query()->count());

        $this->at('2027-11-01 00:00:00');
        $this->run_();
        // übernommen oder nicht, mit oder ohne Entscheid (#255, #611, Auflage 1628)
        foreach ([$plain, $decided, $taken] as $student) {
            $this->assertNull(TransitionStudent::query()->find($student->id));
        }
        foreach ([PlacementDecision::class, TransitionGuardian::class, TransitionStudentDetail::class, ProvisionalPlacement::class, SignedDocument::class] as $model) {
            $this->assertSame(0, $model::query()->count(), $model);
        }
        $this->assertNull(SignatureRequest::query()->find($request->id));
        $this->assertNull(SecondTalkTeacher::query()->find($talk->id));
        // Historie: Quelle «job», gelöscht ohne Werte
        $history = DB::table('data_changes')->where('subject_type', 'transition_guardians')->where('action', 'deleted')->first();
        $this->assertNotNull($history);
        $this->assertSame('job', $history->source);
        $this->assertStringNotContainsString('MERKWERT', (string) $history->changes);
        $this->assertSame(3, $this->event('personal')['deleted']);
        $this->assertSame(3, $this->event('child')['deleted']);

        // zweiter Lauf am selben Tag: nichts mehr, kein Fehler
        $before = DB::table('security_events')->where('action', 'retention.deleted')->count();
        $this->run_();
        $this->assertSame($before, DB::table('security_events')->where('action', 'retention.deleted')->count());
    }

    /** Auflage 1628: sonst löschte der nächste Lauf die eingelesenen Kinder. */
    public function test_schuljahr_mit_abgelaufener_loeschfrist_laesst_sich_nicht_erfassen(): void
    {
        $this->at('2026-11-01 08:00:00');
        $this->signIn('admin');
        $data = fn (int $year): array => ['school_year_start' => $year, 'submission_due_on' => '2027-03-01', 'links_valid_until_on' => '2027-04-01'];
        $this->post('/verwaltung/einschulungen', $data(2026))->assertSessionHasErrors('school_year_start');
        $this->assertSame(0, TransitionRound::query()->where('school_year_start', 2026)->count());
    }

    public function test_signaturdienst_stellt_das_kind_zurueck(): void
    {
        $remote = $this->kid('Signaturdienst');
        $this->signatureRequest($remote, SignatureRequest::KIND_FORM, remotePending: true);

        $this->at('2027-11-01 00:00:00');
        $this->run_();
        $this->assertNotNull(TransitionStudent::query()->find($remote->id));
        $this->assertSame(1, $this->event('child')['deferred_remote']);
    }

    /** Auflage 1628: Mit laufendem Rekurs bleiben Entscheid, Nachweis, signiertes PDF und Scan, die Rückseite nicht. */
    public function test_rekurs_haelt_auch_nachweis_pdf_und_scan(): void
    {
        $student = $this->kid('Rekurs', decision: true);
        $board = $this->boardDecision($student, ['referred_on' => '2027-06-01', 'decided_on' => '2027-06-20', 'notified_on' => '2027-06-25', 'appeal_filed_on' => '2027-07-10']);
        $request = $this->signatureRequest($student, SignatureRequest::KIND_FORM);
        $withPdf = $this->signatureRequest($student, SignatureRequest::KIND_SECOND_DECISION, document: true);
        SignedDocument::query()->where('signature_request_id', $withPdf->id)->update(['delete_after' => '2027-10-31 23:00:00']);
        $scan = fn (string $document): PaperScan => tap(new PaperScan(['transition_student_id' => $student->id, 'document' => $document, 'pages' => 1, 'delete_after' => '2027-10-31 12:00:00']), function (PaperScan $s): void {
            $s->setPdf('%PDF-1.4 erfunden');
            $s->save();
        });
        $front = $scan(DocumentCodes::SECOND_DECISION);
        $back = $scan(DocumentCodes::SPECIAL_NEEDS);
        $prune = function (): void {
            $this->run_();
            $this->assertSame(0, Artisan::call('registry:signierte-dokumente-aufraeumen'));
            $this->assertSame(0, Artisan::call('registry:scans-aufraeumen'));
        };

        $this->at('2027-11-02 00:00:00');
        $prune();
        $this->assertNotNull(TransitionStudent::query()->find($student->id));
        $this->assertNotNull(SignatureRequest::query()->find($request->id));
        $this->assertSame(1, SignedDocument::query()->count());
        $this->assertNotNull(PaperScan::query()->find($front->id));
        $this->assertNull(PaperScan::query()->find($back->id));
        $this->assertSame(1, $this->event('child')['deferred_appeal']);
        $this->assertSame(1, $this->event('signature_proof')['deferred_appeal']);

        // Verfahren und Frist für den Weiterzug vorbei: alles weg
        $board->forceFill(['appeal_decided_on' => '2027-11-10'])->save();
        $this->at('2027-12-12 00:00:00');
        $prune();
        $this->assertNull(TransitionStudent::query()->find($student->id));
        $this->assertSame(0, SignedDocument::query()->count() + PaperScan::query()->count() + SignatureRequest::query()->count());
    }

    public function test_rekurs_sperre_stufe_drei_rekurs_und_rekursfrist(): void
    {
        $pending = $this->kid('Rekurs', decision: true);
        $this->boardDecision($pending, ['referred_on' => '2027-06-01', 'decided_on' => '2027-06-20', 'notified_on' => '2027-06-25', 'appeal_filed_on' => '2027-07-10']);
        $referred = $this->kid('Ueberwiesen', decision: true);
        $this->boardDecision($referred, ['referred_on' => '2027-06-01']);

        $this->at('2027-11-01 00:00:00');
        $this->run_();
        $this->assertSame(2, $this->event('personal')['deferred_appeal']);
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $pending->id)->count());

        // Rekurs entschieden: Frist für den Weiterzug läuft noch 30 Tage (Auflage 915)
        PlacementDecision::query()->where('transition_student_id', $pending->id)->where('stage', 3)->firstOrFail()
            ->forceFill(['appeal_decided_on' => '2027-11-10'])->save();
        $this->at('2027-12-10 12:00:00');
        $this->run_();
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $pending->id)->count());
        $this->at('2027-12-11 00:00:00');
        $this->run_();
        $this->assertSame(0, TransitionGuardian::query()->where('transition_student_id', $pending->id)->count());
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $referred->id)->count());
    }

    public function test_entscheid_stufe_drei_ohne_eroeffnung_sperrt_bis_zur_eroeffnung(): void
    {
        $student = $this->kid('Uneroeffnet', decision: true);
        $this->boardDecision($student, ['referred_on' => '2027-06-01', 'decided_on' => '2027-06-20']);

        // entschieden, aber nicht eröffnet: Rekursfrist läuft noch nicht (Auflage 957)
        $this->at('2027-11-01 00:00:00');
        $this->run_();
        $this->assertSame(1, $this->event('personal')['deferred_appeal']);
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $student->id)->count());

        PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 3)->firstOrFail()
            ->forceFill(['notified_on' => '2027-11-05'])->save();
        $this->at('2027-12-05 12:00:00');
        $this->run_();
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $student->id)->count());
        $this->at('2027-12-06 00:00:00');
        $this->run_();
        $this->assertSame(0, TransitionGuardian::query()->where('transition_student_id', $student->id)->count());
    }

    public function test_rueckseite_am_31_oktober_auch_bei_rekurs_und_wiedereroeffnung(): void
    {
        $student = $this->kid(decision: true);
        $this->boardDecision($student, ['referred_on' => '2027-06-01']);
        TransitionForm::factory()->create(['transition_student_id' => $student->id, 'disadvantage_compensation' => true,
            'disadvantage_compensation_note' => 'MERKWERT-K4'])
            ->forceFill(['special_needs_required' => true, 'reopen_reason_category' => 'other', 'paper_signature_confirmed_at' => now()])->save();
        TransitionMeasure::factory()->create(['transition_student_id' => $student->id, 'detail' => 'MERKWERT-MASSNAHME']);
        $this->signatureRequest($student, SignatureRequest::KIND_SPECIAL_NEEDS, document: true);
        $form = $this->signatureRequest($student, SignatureRequest::KIND_FORM, document: true);
        // Wiederöffnen verschiebt nichts (Auflage 144): closed_at später, Stand offen
        $this->round->forceFill(['status' => 'open', 'closed_at' => '2027-12-01 10:00:00'])->save();

        $this->at('2027-10-30 23:59:59');
        $this->run_();
        $this->assertSame(1, TransitionMeasure::query()->where('transition_student_id', $student->id)->count());

        $this->at('2027-10-31 00:00:00');
        $this->run_();
        $this->assertSame(0, TransitionMeasure::query()->where('transition_student_id', $student->id)->count());
        $row = TransitionForm::query()->where('transition_student_id', $student->id)->firstOrFail();
        $this->assertNull($row->disadvantage_compensation_note);
        $this->assertNull($row->reopen_reason_category);
        $this->assertNull($row->paper_signature_confirmed_at);
        $this->assertFalse((bool) $row->special_needs_required);
        $this->assertSame(0, SignatureRequest::query()->where('transition_student_id', $student->id)->where('document_kind', SignatureRequest::KIND_SPECIAL_NEEDS)->count());
        // Formular bleibt (eigene Frist)
        $this->assertSame(1, SignedDocument::query()->where('signature_request_id', $form->id)->count());
        $event = $this->event('special_needs');
        $this->assertSame(1, $event['deleted']);
        $this->assertSame(1, $event['special_needs_despite_appeal']);

        // zweiter Lauf: nichts mehr zu löschen
        $this->run_();
        $run = (array) json_decode((string) DB::table('security_events')->where('action', 'retention.run')->orderByDesc('id')->value('details'), true);
        $this->assertSame(0, $run['deleted']);
    }

    public function test_arbeitsstaende_wuensche_und_anfragen(): void
    {
        $a = $this->kid('Erstes', decision: true);
        $b = $this->kid('Zweites', decision: true);
        $held = $this->kid('Gesperrt', decision: true);
        $this->boardDecision($held, ['referred_on' => '2027-06-01']);
        PlacementWish::factory()->create(['transition_student_id' => $a->id, 'content' => 'MERKWERT-WUNSCH']);
        PlacementWish::factory()->create(['transition_student_id' => $b->id, 'kind' => 'with_student', 'content' => null, 'target_student_id' => $held->id, 'transition_round_id' => $this->round->id]);
        SecondTalkPlan::factory()->create(['transition_student_id' => $a->id]);
        ConversationAppointment::factory()->create(['transition_student_id' => $a->id]);
        // geplantes Standortgespräch (#744), auch ohne Prüfstand
        TransitionForm::query()->updateOrCreate(['transition_student_id' => $a->id])
            ->forceFill(['preliminary_talk_planned_on' => '2027-02-10', 'preliminary_talk_shared_at' => '2027-01-20 10:00:00', 'talk_notice_at' => '2027-01-20 10:00:00', 'talk_notice_for' => '2027-02-10', 'reviewed_at' => null, 'reviewed_by_id' => null, 'review_cause' => null])->save();
        $done = new SecondTalkRequest;
        $done->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $a->id, 'message' => 'MERKWERT-ANFRAGE',
            'requested_at' => '2027-05-01 10:00:00', 'done_at' => '2027-06-01 10:00:00'])->save();
        $open = new SecondTalkRequest;
        $open->forceFill(['transition_round_id' => $this->round->id, 'transition_student_id' => $b->id, 'message' => 'Erfunden',
            'requested_at' => '2027-05-01 10:00:00'])->save();

        $variant = new ClassAssignmentVariant;
        $variant->forceFill(['transition_round_id' => $this->round->id, 'label' => 'A', 'origin' => ClassAssignmentVariant::FROM_EMPTY])->save();

        // 30 Tage nach «erledigt» (A6)
        $this->at('2027-07-01 10:00:01');
        $this->run_();
        $this->assertNull(SecondTalkRequest::query()->find($done->id));
        $this->assertNotNull(SecondTalkRequest::query()->find($open->id));
        $this->assertSame(2, PlacementWish::query()->count());

        $this->at('2027-08-30 23:59:59');
        $this->run_();
        $this->assertSame(1, ClassAssignmentVariant::query()->count());

        $this->at('2027-08-31 00:00:00');
        $this->run_();
        // Varianten der Klasseneinteilung (Auflage 2056)
        $this->assertSame(0, ClassAssignmentVariant::query()->count());
        $this->assertNull(SecondTalkRequest::query()->find($open->id));
        $this->assertSame(0, SecondTalkPlan::query()->count());
        $this->assertSame(0, ConversationAppointment::query()->count());
        $form = TransitionForm::query()->where('transition_student_id', $a->id)->sole();
        $this->assertSame([null, null, null, null], [$form->preliminary_talk_planned_on, $form->preliminary_talk_shared_at, $form->talk_notice_at, $form->talk_notice_for]);
        // Wunsch, der ein Kind mit hängiger Stufe 3 nennt, bleibt (Auflage 915)
        $this->assertSame(1, PlacementWish::query()->count());
        $this->assertSame(1, $this->event('wishes')['deferred_appeal']);
    }

    public function test_versandprotokoll_je_art(): void
    {
        $general = EmailDispatch::factory()->create(['transition_round_id' => $this->round->id, 'message_type' => 'reminder', 'sent_at' => '2027-03-01 08:00:00']);
        $pdf = EmailDispatch::factory()->create(['transition_round_id' => $this->round->id, 'message_type' => 'decision_pdf_parents', 'sent_at' => '2027-05-01 08:00:00']);
        $hearing = EmailDispatch::factory()->create(['transition_round_id' => $this->round->id, 'message_type' => 'hearing_invitation', 'sent_at' => '2027-06-10 08:00:00']);

        $this->at('2027-05-31 08:00:01');
        $this->run_();
        $this->assertNull(EmailDispatch::query()->find($pdf->id));
        $this->assertNotNull(EmailDispatch::query()->find($hearing->id));
        $this->assertNotNull(EmailDispatch::query()->find($general->id));

        $this->at('2027-08-30 23:59:59');
        $this->run_();
        $this->assertNull(EmailDispatch::query()->find($hearing->id));
        $this->assertNotNull(EmailDispatch::query()->find($general->id));
        $this->at('2027-08-31 00:00:00');
        $this->run_();
        $this->assertSame(0, EmailDispatch::query()->count());
    }

    public function test_historie_geloeschter_datensaetze_nach_dreissig_tagen_auch_bei_kaskade(): void
    {
        $student = $this->kid(decision: true);
        $this->at('2027-10-20 10:00:00');
        $wish = PlacementWish::factory()->create(['transition_student_id' => $student->id]);
        // Löschung am Modell vorbei (wie über den Fremdschlüssel) schreibt kein «deleted» (Auflage 917)
        DB::table('placement_wishes')->where('id', $wish->id)->delete();
        $this->at('2027-11-01 00:00:00');
        $this->run_();
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'transition_guardians')->exists());
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'placement_wishes')->where('subject_id', $wish->id)->exists());

        $this->at('2027-12-02 00:00:01');
        $this->run_();
        $this->assertFalse(DB::table('data_changes')->where('subject_type', 'transition_guardians')->exists());
        $this->assertFalse(DB::table('data_changes')->where('subject_type', 'placement_wishes')->where('subject_id', $wish->id)->exists());
        $this->assertFalse(DB::table('data_changes')->where('subject_type', 'transition_students')->where('subject_id', $student->id)->exists());
        // Historie bestehender Datensätze bleibt
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'transition_classes')->where('subject_id', $this->class->id)->exists());
        $this->assertGreaterThan(0, $this->event('history')['deleted']);
    }

    /** #988: Fassungen der Übertrittsformulare */
    public function test_historie_geloeschter_formularfassungen_nach_dreissig_tagen(): void
    {
        $this->at('2027-10-01 10:00:00');
        [$gone, $kept] = [FormTemplate::query()->create(['document' => 'ze1', 'version' => 1, 'released_at' => now()]), FormTemplate::query()->create(['document' => 'ze1', 'version' => 2, 'released_at' => now()])];
        $history = fn (FormTemplate $t): bool => DB::table('data_changes')->where('subject_type', 'form_templates')->where('subject_id', $t->id)->exists();
        $this->assertTrue($history($gone));
        $gone->delete();
        $this->at('2027-10-30 10:00:00');
        $this->run_();
        $this->assertTrue($history($gone));
        $this->at('2027-11-01 10:00:00');
        $this->run_();
        $this->assertFalse($history($gone));
        $this->assertTrue($history($kept));
    }

    public function test_vorschau_zaehlt_ohne_wirkung_und_ohne_namen(): void
    {
        $student = $this->kid(decision: true);
        $this->boardDecision($student, ['referred_on' => '2027-06-01']);
        $this->kid('Vorschaukind');
        $this->at('2027-10-15 10:00:00');
        $events = DB::table('security_events')->count();
        $changes = DB::table('data_changes')->count();

        $output = $this->run_(preview: true);
        $this->assertStringContainsString('Vorschau', $output);
        $this->assertStringContainsString($this->round->name, $output);
        $this->assertStringContainsString('zurückgestellt Rekurs', $output);
        $this->assertStringContainsString('Personalien', $output);
        foreach (['Bärtschi', 'Vorschaukind', 'Zoë', 'MERKWERT', $student->id] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $output);
        }
        $this->assertSame($events, DB::table('security_events')->count());
        $this->assertSame($changes, DB::table('data_changes')->count());
        $this->assertSame(2, TransitionGuardian::query()->count());
    }

    public function test_vorschau_in_der_administration_nur_mit_zahlen(): void
    {
        $student = $this->kid(decision: true);
        $this->boardDecision($student, ['referred_on' => '2027-06-01']);
        $this->kid('Vorschaukind');
        $this->at('2027-10-15 10:00:00');
        $events = DB::table('security_events')->count();

        $this->signIn('admin');
        $this->get('/admin/system')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('admin/einstellungen/system')
            ->missing('retention')
            ->loadDeferredProps('retention', function (AssertableInertia $reload): void {
                $reload->where('retention.days', 30)
                    ->where('retention.failed', 0)
                    ->where('retention.rows', function ($rows): bool {
                        $rows = collect($rows);
                        $personal = $rows->firstWhere('category', 'personal');
                        $json = (string) json_encode($rows->all());
                        foreach (['Bärtschi', 'Vorschaukind', 'Zoë', 'MERKWERT'] as $forbidden) {
                            $this->assertStringNotContainsString($forbidden, $json);
                        }

                        // Stichtag 1. August 2027 + 3 Monate: Personalien in den nächsten 30 Tagen fällig
                        return is_array($personal) && $personal['round'] === $this->round->name
                            && $personal['due_now'] === 0 && $personal['due_soon'] === 1 && $personal['active'] === true;
                    });
            }));
        // nichts gelöscht, nichts protokolliert ausser der Anmeldung
        $this->assertSame(2, TransitionGuardian::query()->count());
        $this->assertSame(0, DB::table('security_events')->where('action', 'like', 'retention.%')->count());
        $this->assertGreaterThanOrEqual($events, DB::table('security_events')->count());

        // Rekurszahlen nur mit placement_decisions.read_sensitive (Auflage 921)
        $this->signIn('admin');
        $this->app->make(Gate::class)->before(fn ($u, string $ability): ?bool => $ability === 'placement_decisions.read_sensitive' ? false : null);
        $this->get('/admin/system')->assertInertia(fn (AssertableInertia $page) => $page
            ->loadDeferredProps('retention', fn (AssertableInertia $reload) => $reload
                ->where('retention.rows', fn ($rows): bool => collect($rows)->every(fn (array $r): bool => $r['deferred_appeal'] === null))));

        // nur mit system.read
        $this->signIn('editor');
        $this->get('/admin/system')->assertForbidden();
    }

    public function test_fehler_nur_mit_klassennamen_und_ohne_kinder_ids_im_nachweis(): void
    {
        $student = $this->kid(decision: true);
        TransitionGuardian::deleting(function (): void {
            throw new RuntimeException('MERKWERT-FEHLERMELDUNG merkwert.eltern@eltern.example');
        });
        TransitionStudent::deleting(function (): void {
            throw new RuntimeException('MERKWERT-FEHLERMELDUNG');
        });
        $this->at('2027-11-01 00:00:00');
        $code = Artisan::call('registry:loeschfristen');
        $output = Artisan::output();
        $this->assertSame(1, $code);
        $this->assertStringNotContainsString('MERKWERT', $output);
        $failed = DB::table('security_events')->where('action', 'retention.failed')->first();
        $this->assertNotNull($failed);
        $this->assertStringContainsString('RuntimeException', (string) $failed->details);
        // keine Merkwerte und keine Kinder-UUID in retention.*-Ereignissen
        foreach (DB::table('security_events')->where('action', 'like', 'retention.%')->get() as $event) {
            $this->assertStringNotContainsString('MERKWERT', (string) $event->details.$event->reason);
            $this->assertStringNotContainsString('merkwert', (string) $event->details);
            $this->assertStringNotContainsString($student->id, (string) $event->details);
        }
        // Transaktion zurückgerollt: Angaben noch da
        $this->assertNotNull($student->fresh()?->social_security_number);
    }

    public function test_fehler_in_der_abfrage_der_kandidaten_wird_gezaehlt_und_der_lauf_geht_weiter(): void
    {
        $student = $this->kid(decision: true);
        // Abfrage der Wünsche schlägt fehl (Tabelle fehlt); Rückbau durch RefreshDatabase
        Schema::rename('placement_wishes', 'placement_wishes_weg');
        $this->at('2027-11-01 00:00:00');
        $code = Artisan::call('registry:loeschfristen');
        $this->assertSame(1, $code);
        $failed = DB::table('security_events')->where('action', 'retention.failed')->get()
            ->map(fn ($r): array => (array) json_decode((string) $r->details, true))
            ->first(fn (array $d): bool => ($d['category'] ?? null) === 'wishes');
        $this->assertNotNull($failed);
        $this->assertSame(1, $failed['failed']);
        $this->assertSame(['QueryException'], $failed['errors']);
        $this->assertSame($this->round->id, $failed['round_id']);
        // die übrigen Kategorien laufen weiter
        $this->assertSame(0, TransitionGuardian::query()->where('transition_student_id', $student->id)->count());
        $this->assertSame(1, DB::table('security_events')->where('action', 'retention.run')->count());
        $this->assertSame(1, Artisan::call('registry:loeschfristen', ['--vorschau' => true]));
    }

    /** Auflage 1570: Hinweise je Termin mit den Arbeitsständen, auch bei abgeschlossener oder gelöschter Einschulung. */
    public function test_hinweise_je_termin_nach_dreissig_tagen(): void
    {
        $notes = ['info_event_on' => 'Raum reservieren.'];
        $this->round->forceFill(['schedule_notes' => $notes, 'info_event_place' => '19.00 Uhr, Aula Musterhausen'])->save();
        $open = TransitionRound::factory()->open()->create(['school_year_start' => 2026, 'schedule_notes' => $notes]);
        $deleted = TransitionRound::factory()->create(['school_year_start' => 2025, 'schedule_notes' => $notes]);
        $deleted->delete();
        $later = TransitionRound::factory()->create(['school_year_start' => 2028, 'schedule_notes' => $notes]);
        $stored = fn (TransitionRound $round): ?array => TransitionRound::query()->withTrashed()->findOrFail($round->id)->schedule_notes;

        $this->at('2027-08-30 23:59:59');
        $this->run_();
        $this->assertSame($notes, $stored($this->round));

        $this->at('2027-08-31 00:00:00');
        $this->run_(preview: true);
        $this->assertSame($notes, $stored($this->round));
        $this->run_();
        foreach ([$this->round, $open, $deleted] as $round) {
            $this->assertNull($stored($round));
        }
        $this->assertNull($this->round->refresh()->info_event_place);
        $this->assertSame($notes, $stored($later));
        $this->assertSame(1, $this->event('round_work')['deleted']);
    }

    /** Auflage 1900: ein Formular, das nur noch den Anlass der erneuten Prüfung trägt, wird auch bereinigt. */
    public function test_anlass_der_erneuten_pruefung_wird_mit_den_arbeitsstaenden_geloescht(): void
    {
        $form = TransitionForm::factory()->create(['transition_student_id' => $this->kid()->id]);
        $form->forceFill(['reviewed_at' => null, 'review_cause' => 'change'])->save();

        $this->at('2027-08-30 23:59:59');
        $this->run_();
        $this->assertNotNull($form->refresh()->review_cause);

        $this->at('2027-08-31 00:00:00');
        $this->run_();
        $this->assertNull(TransitionForm::query()->withoutGlobalScopes()->find($form->id)?->review_cause);
        $this->assertSame(1, $this->event('round_work')['deleted']);
    }

    public function test_mandanten_getrennt_und_soft_geloeschte_einschulung_erfasst(): void
    {
        $foreign = Organization::run(self::OTHER_ORGANIZATION, function (): TransitionStudent {
            $round = TransitionRound::factory()->create(['school_year_start' => 2027]);
            $class = TransitionClass::factory()->create(['transition_round_id' => $round->id]);

            return TransitionStudent::factory()->withSocialSecurityNumber()->create(['transition_class_id' => $class->id, 'family_name' => 'Fremdschule']);
        });
        $student = $this->kid(decision: true);
        $this->round->delete();

        $this->at('2027-11-01 00:00:00');
        $this->run_();
        $this->assertNull(TransitionStudent::query()->find($student->id));
        $other = Organization::run(self::OTHER_ORGANIZATION, fn () => TransitionStudent::query()->find($foreign->id));
        $this->assertNotNull($other?->social_security_number);
    }

    public function test_stichtag_aus_der_einstellung_auch_fuer_scans(): void
    {
        config(['registry.school_year.cutoff' => '08-15']);
        app(Settings::class)->flush();
        $student = $this->kid(decision: true);
        $this->assertSame('2027-11-15', PaperScans::deleteAfter($student, DocumentCodes::FORM)->toDateString());
        $this->at('2027-11-14 23:59:59');
        $this->run_();
        $this->assertNotNull($student->fresh()?->social_security_number);
        $this->at('2027-11-15 00:00:00');
        $this->run_();
        $this->assertNull($student->fresh()?->social_security_number);
    }

    private function teacher(string $email, ?TransitionClass $class = null): TransitionTeacher
    {
        $teacher = TransitionTeacher::factory()->create([
            'transition_round_id' => $this->round->id, 'family_name' => 'Erfunden', 'given_name' => 'Lehrperson', 'email' => $email,
        ]);
        TransitionClassTeacher::factory()->create(['transition_class_id' => ($class ?? $this->class)->id, 'transition_teacher_id' => $teacher->id]);

        return $teacher;
    }

    public function test_zugangslinks_und_klassenlehrpersonen_mit_kaskaden(): void
    {
        $plain = $this->teacher('klp.ohne@schule.example');
        $signing = $this->teacher('klp.unterschrift@schule.example');
        $appealClass = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => '6b']);
        $appeal = $this->teacher('klp.rekurs@schule.example', $appealClass);
        $held = TransitionStudent::factory()->create(['transition_class_id' => $appealClass->id, 'family_name' => 'Rekurskind']);
        $this->boardDecision($held, ['referred_on' => '2027-06-01']);

        // Link abgelaufen am 30.6., Versandprotokoll und Einmalcode verweisen darauf
        $link = AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $plain->id, 'expires_at' => '2027-06-30 12:00:00']);
        $dispatch = EmailDispatch::factory()->create(['transition_round_id' => $this->round->id, 'access_link_id' => $link->id, 'message_type' => 'access_link', 'sent_at' => '2027-05-01 08:00:00']);
        OneTimeCode::query()->create(['access_link_id' => $link->id, 'code_hash' => str_repeat('c', 64), 'expires_at' => '2027-05-02 08:00:00']);
        // Einmalcodes noch gültiger Links nach 24 Stunden (963); neuere zählt die Tagesgrenze
        $this->at('2027-05-02 07:00:00');
        OneTimeCode::query()->toBase()->update(['created_at' => '2027-05-01 07:01:00']);
        $this->run_();
        $this->assertSame(1, OneTimeCode::query()->count());
        OneTimeCode::query()->toBase()->update(['created_at' => '2027-05-01 06:59:00']);
        $this->run_();
        $this->assertSame(0, OneTimeCode::query()->count());
        OneTimeCode::query()->create(['access_link_id' => $link->id, 'code_hash' => str_repeat('d', 64), 'expires_at' => '2027-05-02 07:10:00']);
        // widerrufener Link ohne Verweise
        $revoked = AccessLink::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $signing->id, 'expires_at' => '2027-07-31 00:00:00']);
        $revoked->forceFill(['revoked_at' => '2027-05-15 10:00:00'])->save();
        // Unterzeichnende verweisen auf die Lehrperson; der Signaturdienst hält Kind und Nachweis der digitalen Unterschrift
        $student = $this->kid(decision: true);
        $request = $this->signatureRequest($student, SignatureRequest::KIND_FORM, remotePending: true);
        $signee = new SignatureSignee;
        $signee->forceFill(['signature_request_id' => $request->id, 'role' => 'teacher', 'transition_teacher_id' => $signing->id, 'signature_field' => 'teacher'])->save();

        $this->at('2027-06-14 10:00:01');
        $this->run_();
        $this->assertNull(AccessLink::query()->find($revoked->id), '30 Tage nach Widerruf');

        $this->at('2027-07-30 12:00:01');
        $this->run_();
        $this->assertNotNull(AccessLink::query()->find($link->id), 'Versandprotokoll verweist noch');
        $this->assertSame(1, $this->event('access_links')['deferred_dependency']);

        // Stichtag + 30 Tage: Versandprotokoll weg, danach der Link samt Einmalcode
        $this->at('2027-08-31 00:00:00');
        $this->run_();
        $this->assertNull(EmailDispatch::query()->find($dispatch->id));
        $this->assertNull(AccessLink::query()->find($link->id));
        $this->assertSame(0, OneTimeCode::query()->count());

        $this->at('2027-10-31 23:59:59');
        $this->run_();
        $this->assertSame(3, TransitionTeacher::query()->count());

        $this->at('2027-11-01 00:00:00');
        $this->run_();
        $this->assertNull(TransitionTeacher::query()->find($plain->id));
        $this->assertNotNull(TransitionTeacher::query()->find($signing->id), 'Unterzeichnende verweisen noch');
        $this->assertNotNull(TransitionTeacher::query()->find($appeal->id), 'Rekurs-Sperre');
        $this->assertSame($signing->id, SignatureSignee::query()->findOrFail($signee->id)->transition_teacher_id);
        $event = $this->event('teachers');
        $this->assertSame(1, $event['deleted']);
        $this->assertSame(1, $event['deferred_dependency']);
        $this->assertSame(1, $event['deferred_appeal']);
        $this->assertSame(0, TransitionClassTeacher::query()->where('transition_teacher_id', $plain->id)->count());

        // Historie mit alten Adressen 30 Tage nach der Löschung (Auflage 146)
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'transition_teachers')->where('subject_id', $plain->id)->exists());
        $this->at('2027-12-01 00:00:01');
        $this->run_();
        $this->assertFalse(DB::table('data_changes')->where('subject_type', 'transition_teachers')->where('subject_id', $plain->id)->exists());
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'transition_teachers')->where('subject_id', $signing->id)->exists());

        // beim Dienst gelöscht: Auftrag samt Unterzeichnenden, danach die Lehrperson
        $request->forceFill(['remote_deleted_at' => now()])->save();
        $this->at('2028-02-01 00:00:00');
        $this->run_();
        $this->assertNull(SignatureRequest::query()->find($request->id));
        $this->assertNull(TransitionTeacher::query()->find($signing->id));
        foreach (DB::table('security_events')->where('action', 'like', 'retention.%')->get() as $row) {
            $this->assertStringNotContainsString('schule.example', (string) $row->details);
            $this->assertStringNotContainsString($plain->id, (string) $row->details);
        }
    }

    public function test_import_laeufe_nach_dem_stichtag_offener_lieferauftrag_stellt_zurueck(): void
    {
        $done = SendingMunicipality::factory()->create();
        $open = SendingMunicipality::factory()->create();
        $doneRun = ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $done->id,
            'status' => 'applied', 'source_columns' => ['MERKWERT-SPALTE'], 'applied_at' => '2027-03-01 10:00:00']);
        $openRun = ImportRun::factory()->create(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $open->id]);
        foreach ([[$done, $doneRun, '2027-03-02 10:00:00'], [$open, $openRun, null]] as [$municipality, $run, $completed]) {
            $delivery = new MunicipalityDelivery;
            $delivery->forceFill(['transition_round_id' => $this->round->id, 'sending_municipality_id' => $municipality->id,
                'due_on' => '2027-03-31', 'invited_at' => '2027-02-01 10:00:00', 'delivered_at' => '2027-03-01 10:00:00',
                'import_run_id' => $run->id, 'completed_at' => $completed])->save();
        }
        $student = $this->kid(decision: true);
        $student->forceFill(['import_run_id' => $doneRun->id])->save();

        $this->at('2027-08-30 23:59:59');
        $this->run_();
        $this->assertSame(2, ImportRun::query()->count());

        $this->at('2027-08-31 00:00:00');
        $this->run_();
        $this->assertNull(ImportRun::query()->find($doneRun->id));
        $this->assertNull($student->fresh()?->import_run_id);
        $this->assertNotNull(ImportRun::query()->find($openRun->id), 'Lieferauftrag nicht abgeschlossen');
        $event = $this->event('import_runs');
        $this->assertSame(1, $event['deleted']);
        $this->assertSame(1, $event['deferred_dependency']);
    }

    /** @param  array<string, mixed>  $extra */
    private function primaryAccount(string $email, SendingMunicipality $municipality, ?string $lastLogin, array $extra = []): User
    {
        $user = User::factory()->create(['role' => User::PRIMARY_OFFICE, 'sending_municipality_id' => $municipality->id,
            'name' => 'Erfundene Person', 'email' => $email] + $extra);
        $profile = new PrimaryOfficeProfile;
        $profile->forceFill(['user_id' => $user->id, 'confirmed_at' => '2027-01-01 10:00:00'])->save();
        DB::table('users')->where('id', $user->id)->update(['created_at' => '2027-01-01 10:00:00', 'updated_at' => $lastLogin !== null ? $lastLogin.' 10:00:00' : '2027-01-01 10:00:00', 'last_login_on' => $lastLogin]);

        return $user;
    }

    public function test_zugaenge_der_primarschulen_ankuendigen_aussetzen_und_loeschen(): void
    {
        Mail::fake();
        $this->at('2027-05-01 08:00:00');
        $municipality = SendingMunicipality::factory()->create(['name' => 'Musterhausen', 'contact_email' => 'Verwaltung@gemeinde.example']);
        $access = $this->primaryAccount('verwaltung@gemeinde.example', $municipality, '2027-06-01', ['two_factor_secret' => 'MERKWERT', 'two_factor_confirmed_at' => now()]);
        $access->primaryProfile?->forceFill(['given_name' => 'Erfundene', 'family_name' => 'Person', 'phone_direct' => '044 000 00 00', 'note' => 'Notiz'])->save();
        $personal = $this->primaryAccount('vera.muster@gemeinde.example', $municipality, '2027-10-15');
        $locked = $this->primaryAccount('gesperrt@gemeinde.example', $municipality, '2027-06-01', ['disabled_at' => '2027-07-01 10:00:00']);
        $persona = $this->primaryAccount('primar@testpersonen.registry.example', $municipality, null, ['is_test_persona' => true]);
        $protected = $this->primaryAccount('primar.geschuetzt@gemeinde.example', $municipality, null, ['protected_until' => '2030-01-01 00:00:00']);
        $newer = $this->primaryAccount('neu@gemeinde.example', $municipality, '2027-09-01');
        DB::table('users')->where('id', $newer->id)->update(['created_at' => '2027-09-01 10:00:00']);
        $invited = $this->primaryAccount('eingeladen@gemeinde.example', $municipality, '2027-06-01');
        $next = TransitionRound::factory()->create(['school_year_start' => 2028]);
        $delivery = new MunicipalityDelivery;
        $delivery->forceFill(['transition_round_id' => $next->id, 'sending_municipality_id' => $municipality->id,
            'due_on' => '2028-03-31', 'invited_at' => '2027-09-10 10:00:00', 'invited_user_id' => $invited->id])->save();
        $staff = User::factory()->role('editor')->create(['email' => 'sek@schule.example', 'created_at' => '2026-01-01 10:00:00']);
        $foreign = Organization::run(self::OTHER_ORGANIZATION, fn (): User => $this->primaryAccount('primar.fremd@gemeinde.example', SendingMunicipality::factory()->create(), '2027-06-01'));

        // Ende am 1.11.2027 (Stichtag 1.8. + 3 Monate), Ankündigung 30 Tage davor
        $this->at('2027-10-01 23:59:59');
        $this->run_();
        Mail::assertNothingQueued();
        $this->at('2027-10-02 04:00:00');
        $this->run_(true);
        Mail::assertNothingQueued();
        $this->run_();
        $this->assertSame(3, $this->event('primary_notice')['deleted']);
        Mail::assertQueued(AccountNoticeMail::class, 2);
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->hasTo('verwaltung@gemeinde.example') && $m->kind === 'primary_access_pause' && $m->dueOn === '01.11.2027');
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->hasTo('vera.muster@gemeinde.example') && $m->kind === 'primary_access_deletion');
        // nicht zweimal, und vorher endet nichts
        $this->at('2027-10-31 23:00:00');
        $this->run_();
        Mail::assertQueued(AccountNoticeMail::class, 2);
        $this->assertTrue($access->fresh()?->isActive());
        $this->assertTrue($personal->fresh()?->isActive());

        $this->at('2027-11-01 04:00:00');
        $this->run_();
        $this->assertNull(User::query()->find($personal->id), 'persönliches Konto, trotz Anmeldung im Oktober');
        $this->assertNull(PrimaryOfficeProfile::query()->find($personal->id));
        $this->assertNull(User::query()->find($locked->id), 'gesperrtes Konto');
        $paused = $access->fresh();
        $this->assertNotNull($paused?->disabled_at);
        $this->assertNotNull($paused->primary_access_paused_at);
        $this->assertSame('Schulverwaltung Musterhausen', $paused->name);
        $this->assertNull($paused->two_factor_secret);
        $this->assertNull($paused->last_login_on);
        $this->assertNotSame($access->password, $paused->password);
        $this->assertSame([], array_filter($paused->primaryProfile?->only(PrimaryOfficeProfile::EDITABLE) ?? ['fehlt']));
        foreach ([$persona, $protected, $newer, $invited, $staff] as $kept) {
            $this->assertNull($kept->fresh()?->disabled_at, $kept->email);
            $this->assertNotNull($kept->fresh());
        }
        $this->assertNotNull(Organization::run(self::OTHER_ORGANIZATION, fn (): ?User => User::query()->find($foreign->id)));
        $this->assertSame(1, $this->event('primary_lock')['deleted']);
        $this->assertSame(2, $this->event('primary_accounts')['deleted']);
        $expired = DB::table('security_events')->where('action', 'primary_staff.expired')->first();
        $this->assertNotNull($expired);
        $this->assertSame(['via' => 'retention'], json_decode((string) $expired->details, true));
        $this->assertNull($expired->target_id, 'Kennung entfernt, Pseudonym bleibt (Auflage 1285)');
        foreach (DB::table('security_events')->pluck('details') as $details) {
            $this->assertStringNotContainsString('gemeinde.example', (string) $details);
            $this->assertStringNotContainsString('Erfundene', (string) $details);
        }

        // ausgesetzter Zugang: 12 Monate wieder nutzbar, dann gelöscht
        $this->at('2028-10-31 23:00:00');
        $this->run_();
        $this->assertNotNull(User::query()->find($access->id));
        $this->at('2028-11-01 05:00:00');
        $this->run_();
        $this->assertNull(User::query()->find($access->id));
    }

    public function test_ankuendigung_verspaetet_verschiebt_das_ende(): void
    {
        Mail::fake();
        $this->at('2027-05-01 08:00:00');
        $personal = $this->primaryAccount('vera.muster@gemeinde.example', SendingMunicipality::factory()->create(), '2027-10-15');
        $this->at('2027-12-10 04:00:00');
        $this->run_();
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->dueOn === '09.01.2028');
        $this->at('2028-01-08 04:00:00');
        $this->run_();
        $this->assertNotNull(User::query()->find($personal->id));
        $this->at('2028-01-09 04:00:00');
        $this->run_();
        $this->assertNull(User::query()->find($personal->id));
    }

    public function test_unbenutztes_primar_konto_nach_12_monaten_angekuendigt_geloescht(): void
    {
        Mail::fake();
        $this->at('2027-05-01 08:00:00');
        $this->round->forceDelete();
        $municipality = SendingMunicipality::factory()->create(['contact_email' => 'verwaltung@gemeinde.example']);
        $stale = $this->primaryAccount('primar.alt@gemeinde.example', $municipality, '2027-06-01');
        $access = $this->primaryAccount('verwaltung@gemeinde.example', $municipality, '2027-06-01');
        // wieder geöffneter Zugang ohne Anmeldung: Es zählt die Bestätigung, nicht die Anlage
        $reopened = $this->primaryAccount('primar.offen@gemeinde.example', $municipality, null);
        $reopened->primaryProfile?->forceFill(['confirmed_at' => '2028-05-01 10:00:00'])->save();
        $this->at('2028-05-01 04:00:00');
        $this->run_();
        Mail::assertNothingQueued();
        $this->at('2028-05-02 04:00:00');
        $this->run_();
        Mail::assertQueued(AccountNoticeMail::class, 2);
        $this->at('2028-05-31 23:59:59');
        $this->run_();
        $this->assertNotNull(User::query()->find($stale->id));
        $this->at('2028-06-01 04:00:00');
        $this->run_();
        $this->assertNull(User::query()->find($stale->id));
        $this->assertNotNull($access->fresh()?->primary_access_paused_at, 'Zugang der Schulgemeinde ausgesetzt, nicht gelöscht');
        $this->assertTrue($reopened->fresh()?->isActive());
    }

    public function test_anmeldung_oder_einladung_nach_der_ankuendigung_hebt_das_ende_auf(): void
    {
        Mail::fake();
        $this->at('2027-05-01 08:00:00');
        $municipality = SendingMunicipality::factory()->create();
        $invited = $this->primaryAccount('eingeladen@gemeinde.example', $municipality, '2027-06-01');
        $this->at('2027-10-02 04:00:00');
        $this->run_();
        $this->assertNotNull($invited->fresh()?->primary_access_ends_on);
        $next = TransitionRound::factory()->create(['school_year_start' => 2028]);
        (new MunicipalityDelivery)->forceFill(['transition_round_id' => $next->id, 'sending_municipality_id' => $municipality->id,
            'due_on' => '2028-03-31', 'invited_at' => '2027-10-10 10:00:00', 'invited_user_id' => $invited->id])->save();
        $this->at('2027-10-15 10:00:00');
        $unused = $this->primaryAccount('unbenutzt@gemeinde.example', $municipality, null);
        DB::table('users')->where('id', $unused->id)->update(['created_at' => '2027-09-15 10:00:00']);
        $this->at('2027-11-01 04:00:00');
        $this->run_();
        $this->assertNotNull($invited->fresh());
        $this->assertNull($invited->fresh()->primary_access_ends_on);

        // 12 Monate ohne Anmeldung: angekündigt, dann doch angemeldet
        $this->at('2028-08-16 04:00:00');
        $this->run_();
        $this->assertSame('2028-09-15', $unused->fresh()?->primary_access_ends_on?->toDateString());
        DB::table('users')->where('id', $unused->id)->update(['last_login_on' => '2028-08-30']);
        $this->at('2028-09-15 04:00:00');
        $this->run_();
        $this->assertNotNull($unused->fresh());
        $this->assertNull($unused->fresh()->primary_access_ends_on);
        // der Übertritt 2028 endet: neue Ankündigung mit neuer Frist
        $this->at('2028-10-02 04:00:00');
        $this->run_();
        $this->assertSame('2028-11-01', $unused->fresh()?->primary_access_ends_on?->toDateString());
        $this->assertSame('2028-11-01', $invited->fresh()?->primary_access_ends_on?->toDateString());
    }

    public function test_ankuendigung_gilt_nicht_mehr_nach_entsperren_oder_neuer_funktions_adresse(): void
    {
        Mail::fake();
        $this->at('2027-05-01 08:00:00');
        $municipality = SendingMunicipality::factory()->create(['contact_email' => 'verwaltung@gemeinde.example']);
        $locked = $this->primaryAccount('gesperrt@gemeinde.example', $municipality, '2027-06-01', ['disabled_at' => '2027-07-01 10:00:00']);
        $access = $this->primaryAccount('verwaltung@gemeinde.example', $municipality, '2027-06-01');
        $this->at('2027-10-02 04:00:00');
        $this->run_();
        Mail::assertQueued(AccountNoticeMail::class, 1);
        $this->at('2027-10-20 10:00:00');
        $locked->refresh()->forceFill(['disabled_at' => null])->save();
        $municipality->forceFill(['contact_email' => 'neu@gemeinde.example'])->save();
        $this->at('2027-11-01 04:00:00');
        $this->run_();
        $this->assertTrue($locked->fresh()?->isActive());
        $this->assertTrue($access->fresh()?->isActive());
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->hasTo('gesperrt@gemeinde.example') && $m->dueOn === '01.12.2027');
        Mail::assertQueued(AccountNoticeMail::class, fn (AccountNoticeMail $m): bool => $m->hasTo('verwaltung@gemeinde.example') && $m->kind === 'primary_access_deletion' && $m->dueOn === '01.12.2027');
        $this->at('2027-12-01 04:00:00');
        $this->run_();
        $this->assertNull(User::query()->find($locked->id));
        $this->assertNull(User::query()->find($access->id));
    }

    public function test_warteschlange_nur_alte_nicht_laufende_auftraege_der_eigenen_schule(): void
    {
        $this->at('2028-03-01 12:00:00');
        $own = (string) json_encode(['organization_id' => Organization::id(), 'data' => 'MERKWERT-NUTZLAST']);
        $foreign = (string) json_encode(['organization_id' => self::OTHER_ORGANIZATION]);
        $old = now()->subDays(31)->getTimestamp();
        $row = fn (string $payload, int $available, ?int $reserved = null): int => (int) DB::table('jobs')->insertGetId([
            'queue' => 'default', 'payload' => $payload, 'attempts' => 0, 'reserved_at' => $reserved, 'available_at' => $available, 'created_at' => $available,
        ]);
        $stale = $row($own, $old);
        $stuck = $row($own, $old, $old);
        $running = $row($own, $old, now()->subSeconds(30)->getTimestamp());
        $recent = $row($own, now()->subDays(29)->getTimestamp());
        $delayed = $row($own, now()->addDays(3)->getTimestamp());
        $other = $row($foreign, $old);

        config(['registry.tenants' => ['a.example' => Organization::instanceId(), 'b.example' => self::OTHER_ORGANIZATION]]);
        $preview = (new QueueCategory)->process(CarbonImmutable::now(), false);
        $this->assertSame(2, $preview->deleted);
        $this->assertSame(6, DB::table('jobs')->count());
        $count = (new QueueCategory)->process(CarbonImmutable::now(), true);
        $this->assertSame(2, $count->deleted);
        $this->assertSame([$running, $recent, $delayed, $other], DB::table('jobs')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all());
        $this->assertNotContains($stale, DB::table('jobs')->pluck('id')->all());
        $this->assertNotContains($stuck, DB::table('jobs')->pluck('id')->all());
    }

    public function test_vorlagentexte_in_der_historie_nach_dreissig_tagen_geleert(): void
    {
        $texts = fn (): array => DB::table(DataChanges::table())->where('subject_type', 'settings')->orderBy('id')->pluck('changes')->all();
        $settings = app(Settings::class);
        $key = DocumentTemplates::key('terminplan');
        $this->at('2028-01-01 12:00:00');
        $settings->set([$key => 'MERKWERT alt'], null);
        $settings->set(['school.name' => 'Schule Musterhausen'], null);
        $this->at('2028-01-20 12:00:00');
        $settings->set([$key => 'MERKWERT neu'], null);
        $before = $texts();

        $this->at('2028-01-31 11:59:00');
        $this->assertSame(0, (new TemplateHistoryCategory)->process(CarbonImmutable::now(), true)->deleted);
        $this->at('2028-02-01 03:35:00');
        $this->assertSame(1, (new TemplateHistoryCategory)->process(CarbonImmutable::now(), false)->deleted);
        $this->assertSame($before, $texts());
        $this->run_();
        $after = $texts();
        $this->assertSame(['value' => 'changed'], json_decode((string) $after[0], true));
        // andere Einstellungen und jüngere Änderungen unverändert
        $this->assertSame(array_slice($before, 1), array_slice($after, 1));
        $this->assertSame(1, $this->event('template_history')['deleted']);
        // wiederholbar; der geltende Text bleibt
        $this->assertSame(0, (new TemplateHistoryCategory)->process(CarbonImmutable::now(), true)->deleted);
        $this->assertSame('MERKWERT neu', DocumentTemplates::text('terminplan'));
    }

    /** Mailvorlagen, Einladung, Signaturen (#971, Auflage 2402) und freie Texte der Schulangaben (#983, Auflage 2404): Einträge von früher werden wie die Dokumentvorlagen geleert. */
    public function test_texte_von_mailvorlagen_und_signaturen_in_der_historie_geleert(): void
    {
        $this->at('2028-01-01 12:00:00');
        $municipality = SendingMunicipality::factory()->create();
        $keys = [MailTemplates::PREFIX.'irgendeine.default.body', MailTemplates::SIGNATURE_SECONDARY, 'invitation.primary_text', 'document.letterhead.footer', ...RegistrySettings::FREE_TEXTS];
        foreach ($keys as $key) {
            DataChanges::write('settings', $key, 'updated', ['value' => ['old' => 'MERKWERT alt', 'new' => 'MERKWERT neu']]);
        }
        DataChanges::write('sending_municipalities', $municipality->id, 'updated', [
            'name' => ['old' => 'A', 'new' => 'B'], 'mail_signature' => ['old' => null, 'new' => 'MERKWERT'],
        ], $municipality->organization_id);
        $history = fn (): string => DB::table(DataChanges::table())->pluck('changes')->implode(' ');

        $this->at('2028-01-31 11:59:00');
        $this->assertSame(0, (new TemplateHistoryCategory)->process(CarbonImmutable::now(), true)->deleted);
        $this->at('2028-02-01 03:35:00');
        $this->assertSame(7, (new TemplateHistoryCategory)->process(CarbonImmutable::now(), true)->deleted);
        $this->assertStringNotContainsString('MERKWERT', $history());
        $changes = json_decode((string) DB::table(DataChanges::table())->where('subject_id', $municipality->id)->orderByDesc('id')->value('changes'), true);
        $this->assertEquals(['name' => ['old' => 'A', 'new' => 'B'], 'mail_signature' => 'changed'], $changes);
        $this->assertSame(0, (new TemplateHistoryCategory)->process(CarbonImmutable::now(), true)->deleted);
    }

    public function test_katalog_purposes_datenschutz_und_zeitplan(): void
    {
        $purposes = Purposes::all();
        $privacy = (string) file_get_contents(base_path('docs/DATENSCHUTZ.md'));
        foreach (RetentionCatalog::all() as $key => $category) {
            $this->assertStringContainsString($category['label'], $privacy, "DATENSCHUTZ § 2 nennt «{$key}»");
            $this->assertContains($category['status'], ['beschlossen', 'vorschlag', 'zu_pruefen']);
            $this->assertArrayHasKey($key, (array) config('registry.retention.categories'));
            foreach ($category['tables'] as $table) {
                $this->assertArrayHasKey($table, $purposes);
                $this->assertStringContainsString('registry:loeschfristen', $purposes[$table]['retention'], "Purposes {$table}");
            }
        }

        $commands = collect(app(Schedule::class)->events())->map(fn (Event $e): string => (string) $e->command.' '.(string) $e->description);
        $this->assertTrue($commands->contains(fn (string $c): bool => str_contains($c, 'registry:loeschfristen') || str_contains($c, 'registry-retention')));
        $this->assertTrue($commands->contains(fn (string $c): bool => str_contains($c, 'queue:prune-failed --hours=720')));
        $this->assertTrue($commands->contains(fn (string $c): bool => str_contains($c, 'registry:sicherungen-aufraeumen')));
    }

    /** Sicherungen vor einem Update enthalten den ganzen Bestand: höchstens 30 Tage alt. */
    public function test_sicherungen_vor_einem_update_nach_30_tagen_geloescht(): void
    {
        $folder = storage_path('app/backups');
        File::ensureDirectoryExists($folder);
        $old = $folder.'/vor-update-'.now()->utc()->subDays(31)->format('Ymd\THis').'Z.sqlite';
        $new = $folder.'/vor-update-'.now()->utc()->subDays(29)->format('Ymd\THis').'Z.sqlite';
        File::put($old, 'alt');
        File::put($new, 'neu');
        try {
            $this->artisan('registry:sicherungen-aufraeumen')->expectsOutput('Sicherungen gelöscht: 1.')->assertSuccessful();
            $this->assertFileDoesNotExist($old);
            $this->assertFileExists($new);
        } finally {
            File::delete([$old, $new]);
        }
    }

    /** Schulleitungen der Primar (#596, Auflage 1595): Stichtag + 3 Monate, Historie 30 Tage nach der Löschung. */
    public function test_schulleitungen_der_primar_drei_monate_nach_dem_stichtag(): void
    {
        $this->at('2027-05-01 08:00:00');
        $head = SendingSchoolHead::query()->create([
            'transition_round_id' => $this->round->id, 'sending_school_id' => SendingSchool::factory()->create()->id,
            'given_name' => 'Testleitung', 'family_name' => 'Muster', 'email' => 't.muster@schule.example',
        ]);
        $history = fn (): bool => DB::table('data_changes')->where('subject_type', 'sending_school_heads')->where('subject_id', $head->id)->exists();

        $this->at('2027-10-31 23:59:59');
        $this->run_();
        $this->assertTrue(SendingSchoolHead::query()->whereKey($head->id)->exists());

        $this->at('2027-11-01 00:00:00');
        $this->run_();
        $this->assertFalse(SendingSchoolHead::query()->whereKey($head->id)->exists());
        $this->assertSame(1, $this->event('school_heads')['deleted']);
        $this->assertTrue($history());

        $this->at('2027-12-01 00:00:01');
        $this->run_();
        $this->assertFalse($history());
    }
}
