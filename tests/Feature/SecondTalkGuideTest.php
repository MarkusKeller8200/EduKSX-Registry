<?php

namespace Tests\Feature;

use App\Jobs\SendSecondTalkNotice;
use App\Mail\SecondTalkNoticeMail;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\SecondTalkTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Support\SchoolHolidays;
use App\Transition\Form\TransitionFormService;
use App\Transition\Process\NotEnteringService;
use App\Transition\Process\RoundSchedule;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\Process\SecondTalkTeachers;
use App\Transition\RoundStatus;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Leitfaden der Primarschulen und der Sekundarschule zu Gesprächen ohne Einigung (#213–#216, #218, U49–U52, U54,
 * Datenschutz-Auflagen 670–684, 689): Zeitplan, Abteilungswunsch der Eltern, Termin durch die Klassenlehrperson,
 * Liste der Lehrpersonen für Zweitgespräche, Link zum Leitfaden. Nur erfundene Daten, .example-Adressen.
 */
final class SecondTalkGuideTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    private const SEK_EMAIL = 'sek.beispiel@example.org';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
    }

    private function firstDecision(TransitionStudent $student, string $consent = 'disagreed', ?string $parentDivision = null): PlacementDecision
    {
        TransitionForm::factory()->create(['transition_student_id' => $student->id]);

        return PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'status' => 'draft',
            'division' => 'B', 'parent_consent' => $consent, 'parent_division' => $parentDivision,
        ]);
    }

    /** Planung durch die Verwaltung, ohne Termin. */
    private function assignTeacher(?TransitionStudent $student = null): void
    {
        $this->signIn('school_head');
        $this->put('/verwaltung/kinder/'.($student ?? $this->student)->id.'/gespraech/planung', [
            'lock_version' => 0, 'secondary_teacher_name' => 'Erfundene Sek-Lehrperson', 'secondary_teacher_email' => self::SEK_EMAIL,
            'date' => '', 'time' => '', 'place' => '',
        ])->assertSessionHasNoErrors();
    }

    private function plan(): SecondTalkPlan
    {
        return SecondTalkPlan::query()->where('transition_student_id', $this->student->id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function talkData(int $version, array $overrides = []): array
    {
        return $overrides + ['lock_version' => $version, 'date' => now()->addDays(14)->toDateString(), 'time' => '16:15', 'place' => 'Schulhaus Erle, Zimmer 3'];
    }

    // ── L1 Zeitplan (#213) ───────────────────────────────────────────────────────────────────────────────────────

    public function test_zeitplan_gespraeche_ohne_einigung_eigene_kette(): void
    {
        $this->signIn('editor');
        // ohne die Vorgabe der Ferien (#562): die Fristen der Einschulung liegen relativ zu heute
        app(Settings::class)->set([SchoolHolidays::SETTING => '']);
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/terminplan';
        $year = $this->round->school_year_start;
        // ohne Zeitplan: ZE2 vor ZE1 ergibt einen Hinweis (Handreichung)
        $this->round->forceFill(['submission_due_on' => $year.'-03-31', 'second_submission_due_on' => $year.'-03-10'])->save();
        $this->assertNotSame([], RoundSchedule::hints($this->round->refresh()));

        // immer Werktage: sonst hängt der Wochenend-Hinweis vom laufenden Jahr ab
        [$report, $talks] = array_map(fn (string $day): string => Carbon::parse($year.$day)->subDay()->nextWeekday()->toDateString(), ['-01-29', '-03-01']);
        $this->put($url, ['lock_version' => $this->round->lock_version, 'second_talk_report_due_on' => $report, 'second_talks_from_on' => $talks])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Terminplan gespeichert.');
        $round = $this->round->refresh();
        $this->assertSame($report, $round->second_talk_report_due_on?->toDateString());
        $this->assertSame($talks, $round->second_talks_from_on?->toDateString());
        $this->assertSame([], RoundSchedule::hints($round));

        // Kette ohne Einigung: Zweitgespräche nach der Frist ZE2 ergibt einen Hinweis
        $this->put($url, ['lock_version' => $round->lock_version, 'second_talk_report_due_on' => $year.'-01-29', 'second_talks_from_on' => $year.'-03-20'])
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, 'Bitte Reihenfolge prüfen') && str_contains($s, '«Frist ZE2»'));
        // leeren
        $this->put($url, ['lock_version' => $this->round->refresh()->lock_version, 'second_talk_report_due_on' => '', 'second_talks_from_on' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->round->refresh()->second_talk_report_due_on);
    }

    public function test_klp_sieht_die_meldefrist_und_die_verwaltung_den_zeitplan(): void
    {
        $year = $this->round->school_year_start;
        $this->round->forceFill(['second_talk_report_due_on' => $year.'-01-29', 'second_talks_from_on' => $year.'-03-01'])->save();
        $this->firstDecision($this->student);
        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.second_talk_report_due_on', $year.'-01-29'));
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.second_talk_report_due_on', $year.'-01-29')
            ->where('round.second_talks_from_on', $year.'-03-01'));
    }

    // ── L2 Abteilungswunsch der Eltern (#214) ────────────────────────────────────────────────────────────────────

    public function test_abteilungswunsch_nur_bei_nicht_einverstanden_verschluesselt_und_versteckt(): void
    {
        $first = $this->firstDecision($this->student, 'disagreed', 'A');
        $raw = (string) DB::table('placement_decisions')->where('id', $first->id)->value('parent_division');
        $this->assertNotSame('A', $raw);
        $this->assertSame('A', $first->refresh()->parent_division);
        // nie in Arrays/JSON (Export, API, Auflage 672)
        $this->assertArrayNotHasKey('parent_division', $first->toArray());

        // Wechsel auf «einverstanden» leert den Wunsch (Auflage 673)
        $first->forceFill(['parent_consent' => 'agreed'])->save();
        $this->assertNull($first->refresh()->parent_division);
        $this->assertNull(DB::table('placement_decisions')->where('id', $first->id)->value('parent_division'));
        // nie beim ZE2
        $second = PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 2, 'parent_consent' => 'disagreed', 'parent_division' => 'A']);
        $this->assertNull($second->refresh()->parent_division);
    }

    public function test_klp_erfasst_den_wunsch_und_die_verwaltung_sieht_antrag_und_wunsch(): void
    {
        $this->signInTeacher();
        $student = TransitionStudent::query()->with('form')->findOrFail($this->student->id);
        $payload = fn (array $ze1): array => [
            'lock_version' => TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id)),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12',
                'nationality_code' => 'CH', 'first_language_code' => 'de', 'street_address' => 'Musterweg 1', 'postal_code' => '8000',
                'locality' => 'Beispielstadt', 'phone' => '', 'reviewed' => true,
            ],
            'ze1' => $ze1 + ['division' => 'B', 'parent_consent' => 'disagreed'],
            'ze2' => [],
        ];
        $url = '/uebertritt/kinder/'.$student->id;
        // nur Abteilungen des Sek-Modells
        $this->put($url, $payload(['parent_division' => 'X']))->assertSessionHasErrors('ze1.parent_division');
        // Wunsch gleich dem Antrag: keine Angabe
        $this->put($url, $payload(['parent_division' => 'B']))->assertSessionHasErrors('ze1.parent_division');
        $this->put($url, $payload(['parent_division' => 'A']))->assertSessionHasNoErrors();
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('ze1.parent_division', 'A'));

        $this->signIn('school_head');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.division', 'B')
            ->where('students.0.parent_division', 'A'));

        // einverstanden: Wunsch weg
        $this->signInTeacher();
        $this->put($url, $payload(['parent_division' => 'A', 'parent_consent' => 'agreed']))->assertSessionHasNoErrors();
        $this->assertNull(PlacementDecision::query()->where('transition_student_id', $student->id)->where('stage', 1)->sole()->parent_division);
    }

    public function test_abteilungswunsch_geloescht_bei_nicht_eintretend(): void
    {
        $this->firstDecision($this->student, 'disagreed', 'A');
        app(NotEnteringService::class)->mark($this->student);
        $this->assertSame(0, PlacementDecision::query()->where('transition_student_id', $this->student->id)->whereNotNull('parent_division')->count());
    }

    // ── L3 Termin durch die Klassenlehrperson (#215) ─────────────────────────────────────────────────────────────

    public function test_mitteilung_ohne_termin_nennt_den_kontakt_ohne_link(): void
    {
        $this->firstDecision($this->student);
        $this->assignTeacher();
        $this->post('/verwaltung/kinder/'.$this->student->id.'/gespraech/planung/mitteilung')->assertSessionHasNoErrors();

        Mail::assertSent(SecondTalkNoticeMail::class, function (SecondTalkNoticeMail $mail): bool {
            if (! $mail->hasTo(self::SEK_EMAIL)) {
                return false;
            }
            $mail->assertSeeInText('Sie sind als Lehrperson der Sekundarschule für ein zweites Übertrittsgespräch vorgesehen');
            $mail->assertSeeInText('Termin: wird von der Klassenlehrperson festgelegt');
            $mail->assertSeeInText('Klara Lehrperson, klp.6a@example.org');
            foreach (['ZE2', 'Abteilung', 'http', 'Bärtschi', 'einverstanden'] as $forbidden) {
                $mail->assertDontSeeInText($forbidden);
            }

            return true;
        });
        Mail::assertSent(SecondTalkNoticeMail::class, function (SecondTalkNoticeMail $mail): bool {
            if (! $mail->hasTo('klp.6a@example.org')) {
                return false;
            }
            $mail->assertSeeInText('Erfundene Sek-Lehrperson, '.self::SEK_EMAIL);
            $mail->assertSeeInText('tragen Sie den vereinbarten Termin auf der Seite des Kindes ein');
            $mail->assertDontSeeInText('http');

            return true;
        });
    }

    public function test_klp_traegt_termin_ein_und_die_sek_lp_erhaelt_eine_mitteilung(): void
    {
        $this->firstDecision($this->student);
        $this->assignTeacher();
        $version = $this->plan()->lock_version;

        $this->signInTeacher();
        Queue::fake();
        $url = '/uebertritt/kinder/'.$this->student->id.'/gespraech/termin';
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('second_talk.lock_version', $version)
            ->where('second_talk.editable', true)
            ->where('second_talk.scheduled_by_teacher', false));
        $this->put($url, $this->talkData($version))->assertSessionHasNoErrors();

        $plan = $this->plan();
        $this->assertTrue($plan->scheduled_by_teacher);
        $this->assertSame('16:15', $plan->scheduled_at?->copy()->setTimezone('Europe/Zurich')->format('H:i'));
        $this->assertSame('Schulhaus Erle, Zimmer 3', $plan->place);
        // nie Lehrperson oder Adresse (Auflage 676)
        $this->assertSame(self::SEK_EMAIL, $plan->secondary_teacher_email);
        Queue::assertPushed(SendSecondTalkNotice::class, fn (SendSecondTalkNotice $job): bool => $job->recipient === SendSecondTalkNotice::SECONDARY
            && $job->byTeacher && $job->notifiedVersion === $plan->lock_version && $job->delay !== null);
        Queue::assertPushed(SendSecondTalkNotice::class, 1);
        $event = DB::table('security_events')->where('action', 'second_talk.scheduled_by_teacher')->sole();
        $this->assertStringNotContainsString('Erle', (string) $event->details);
        $this->assertStringNotContainsString(self::SEK_EMAIL, (string) $event->details);

        // Einladungsbrief für die Eltern, nur eigene Klasse (404 sonst)
        $letter = $this->get($url.'/einladung.pdf')->assertOk();
        $this->assertSame('application/pdf', $letter->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $letter->headers->get('Cache-Control'));
        $this->assertSame(1, DB::table('security_events')->where('action', 'second_talk_invitation.pdf')->count());
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id.'/gespraech/termin/einladung.pdf')->assertNotFound();

        // veralteter Stand
        $this->put($url, $this->talkData($version))->assertSessionHasErrors('second_talk');
        // zweimal speichern: nur der letzte Stand wird gesendet (Auflage 679)
        $this->put($url, $this->talkData($plan->lock_version, ['time' => '17:00']))->assertSessionHasNoErrors();
        $jobs = Queue::pushed(SendSecondTalkNotice::class);
        $this->assertCount(2, $jobs);
        Mail::fake();
        $jobs->first()->handle();
        Mail::assertNothingSent();
        $jobs->last()->handle();
        // erste tatsächlich versendete Mitteilung: nicht «geändert»
        Mail::assertSent(SecondTalkNoticeMail::class, fn (SecondTalkNoticeMail $mail): bool => $mail->hasTo(self::SEK_EMAIL)
            && str_contains($mail->render(), '17:00 Uhr') && ! str_contains($mail->render(), 'haben sich geändert'));
        Mail::assertSent(SecondTalkNoticeMail::class, 1);
        $this->assertNotNull($this->plan()->secondary_notified_at);
        // nach dem Versand erneut geändert: «geändert»
        $this->put($url, $this->talkData($this->plan()->lock_version, ['time' => '17:30']))->assertSessionHasNoErrors();
        Mail::fake();
        Queue::pushed(SendSecondTalkNotice::class)->last()->handle();
        Mail::assertSent(SecondTalkNoticeMail::class, fn (SecondTalkNoticeMail $mail): bool => str_contains($mail->render(), '17:30 Uhr')
            && str_contains($mail->render(), 'haben sich geändert'));

        // Verwaltung sieht «von der KLP eingetragen»
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.plan.scheduled_by_teacher', true)
            ->where('students.0.plan.time', '17:30'));
        // Termin durch die Verwaltung geändert: nicht mehr von der KLP
        $this->put('/verwaltung/kinder/'.$this->student->id.'/gespraech/planung', [
            'lock_version' => $this->plan()->lock_version, 'secondary_teacher_name' => 'Erfundene Sek-Lehrperson', 'secondary_teacher_email' => self::SEK_EMAIL,
            'date' => now()->addDays(15)->toDateString(), 'time' => '08:00', 'place' => '',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($this->plan()->scheduled_by_teacher);
    }

    public function test_klp_termin_nur_eigene_klasse_mit_planung_vor_frist_und_offen(): void
    {
        $this->firstDecision($this->student);
        $this->firstDecision($this->foreignStudent);
        $this->signInTeacher();
        // ohne Planung
        $this->put('/uebertritt/kinder/'.$this->student->id.'/gespraech/termin', $this->talkData(0))->assertSessionHasErrors('second_talk');
        $this->assignTeacher();
        $this->assignTeacher($this->foreignStudent);
        $this->signInTeacher();
        // fremde Klasse: 404 (Auflage 676)
        $this->put('/uebertritt/kinder/'.$this->foreignStudent->id.'/gespraech/termin', $this->talkData(1))->assertNotFound();
        // nur Datum, Zeit, Ort: Lehrperson wird ignoriert
        $this->put('/uebertritt/kinder/'.$this->student->id.'/gespraech/termin', $this->talkData($this->plan()->lock_version, [
            'secondary_teacher_name' => 'Andere Person', 'secondary_teacher_email' => 'andere@example.org',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('Erfundene Sek-Lehrperson', $this->plan()->secondary_teacher_name);
        // Frist ZE2 abgelaufen
        $this->round->forceFill(['submission_due_on' => now()->subDays(2)->toDateString(), 'second_submission_due_on' => now()->subDay()->toDateString()])->save();
        $this->put('/uebertritt/kinder/'.$this->student->id.'/gespraech/termin', $this->talkData($this->plan()->lock_version))->assertSessionHasErrors('second_talk');
        // ZE1 nun «einverstanden»: Planung entfällt, kein Block mehr (Auflage 680)
        $this->round->forceFill(['submission_due_on' => now()->addMonth()->toDateString(), 'second_submission_due_on' => now()->addMonths(3)->toDateString()])->save();
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->sole()->forceFill(['parent_consent' => 'agreed'])->save();
        $this->put('/uebertritt/kinder/'.$this->student->id.'/gespraech/termin', $this->talkData($this->plan()->lock_version))->assertSessionHasErrors(['second_talk' => SecondTalkPlanning::CANCELLED]);
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page->where('second_talk', null));
        // nicht in der Terminliste der KLP (Auflage 677)
        $this->get('/uebertritt/gespraeche')->assertOk()->assertDontSee('Schulhaus Erle');
    }

    public function test_klp_termin_in_abgeschlossener_einschulung_gesperrt(): void
    {
        $this->firstDecision($this->student);
        $this->assignTeacher();
        $this->signInTeacher();
        $this->round->forceFill(['status' => RoundStatus::Closed])->save();
        // Zugang der Klassenlehrperson endet mit der Einschulung; nichts gespeichert
        $version = $this->plan()->lock_version;
        $this->put('/uebertritt/kinder/'.$this->student->id.'/gespraech/termin', $this->talkData($version))->assertRedirect('/uebertritt');
        $this->assertSame($version, $this->plan()->lock_version);
        $this->assertFalse($this->plan()->scheduled_by_teacher);
    }

    // ── L4 Liste der Lehrpersonen (#216) ─────────────────────────────────────────────────────────────────────────

    public function test_liste_der_lehrpersonen_nur_schulleitung_und_admin(): void
    {
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/ze2-lehrpersonen';
        foreach (['reader', 'editor', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($url)->assertForbidden();
            $this->post($url, ['name' => 'Erfundene Person', 'email' => 'person@example.org'])->assertForbidden();
        }
        foreach (['admin', 'school_head'] as $role) {
            $this->signIn($role);
            // eigene Seite ist jetzt ein Register (#702)
            $this->get($url)->assertRedirect('/verwaltung/einschulungen/'.$this->round->id.'/ze2?reiter=lehrpersonen');
            $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page
                ->component('verwaltung/runden/ze2')->has('listed_teachers', 0));
        }
    }

    public function test_lehrpersonen_erfassen_aendern_entfernen(): void
    {
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/ze2-lehrpersonen';
        $this->signIn('school_head');
        $this->post($url, ['name' => 'Erfundene Person', 'email' => 'person@freemail.example'])->assertSessionHasErrors('email');
        $this->post($url, ['name' => 'Erfundene Person', 'email' => 'Person@Example.org'])->assertSessionHasNoErrors();
        $this->post($url, ['name' => 'Doppelt', 'email' => 'person@example.org'])->assertSessionHasErrors(['email' => SecondTalkTeachers::DUPLICATE]);
        $teacher = SecondTalkTeacher::query()->sole();
        $this->assertSame('person@example.org', $teacher->email);
        $this->assertSame(SecondTalkTeacher::emailHash('person@example.org'), $teacher->email_hash);
        $this->assertNotSame(hash('sha256', 'person@example.org'), $teacher->email_hash);
        $this->assertStringNotContainsString('person@', (string) DB::table('second_talk_teachers')->value('email'));
        $events = DB::table('security_events')->where('action', 'like', 'second_talk_teacher.%')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('person@', $events);
        $this->assertStringNotContainsString('Erfundene Person', $events);

        $this->put('/verwaltung/ze2-lehrpersonen/'.$teacher->id, ['lock_version' => $teacher->lock_version, 'name' => 'Erfundene Person B', 'email' => 'person@example.org'])->assertSessionHasNoErrors();
        $this->put('/verwaltung/ze2-lehrpersonen/'.$teacher->id, ['lock_version' => $teacher->lock_version, 'name' => 'Veraltet', 'email' => 'person@example.org'])->assertSessionHasErrors('teacher');
        $this->assertSame('Erfundene Person B', $teacher->refresh()->name);

        // in der Planung zur Auswahl, mit Anzahl Gespräche
        $this->firstDecision($this->student);
        $this->put('/verwaltung/kinder/'.$this->student->id.'/gespraech/planung', [
            'lock_version' => 0, 'secondary_teacher_name' => 'Erfundene Person B', 'secondary_teacher_email' => 'person@example.org', 'date' => '', 'time' => '', 'place' => '',
        ])->assertSessionHasNoErrors();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('teachers.0.name', 'Erfundene Person B')
            ->where('teachers.0.listed', true)
            ->where('teachers.0.talks', 1)
            ->has('listed_teachers', 1));

        // entfernen ändert keine Planung (Auflage 684)
        $this->delete('/verwaltung/ze2-lehrpersonen/'.$teacher->id, ['lock_version' => $teacher->refresh()->lock_version])->assertSessionHasNoErrors();
        $this->assertSame(0, SecondTalkTeacher::query()->count());
        $this->assertSame('person@example.org', $this->plan()->secondary_teacher_email);

        // abgeschlossene Einschulung: nur lesen; gelöscht mit der Einschulung
        $this->post($url, ['name' => 'Erfundene Person C', 'email' => 'c@example.org'])->assertSessionHasNoErrors();
        $this->round->forceFill(['status' => RoundStatus::Closed])->save();
        $this->post($url, ['name' => 'Erfundene Person D', 'email' => 'd@example.org'])->assertSessionHasErrors('teacher');
    }

    // ── Telefon und Erreichbarkeit (#222, Auflagen 704–706) ──────────────────────────────────────────────────────────

    public function test_telefon_und_erreichbarkeit(): void
    {
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/ze2-lehrpersonen';
        $this->signIn('school_head');
        // optional
        $this->post($url, ['name' => 'Erfundene Person', 'email' => 'person@example.org'])->assertSessionHasNoErrors();
        $this->assertNull(SecondTalkTeacher::query()->sole()->phone);
        // Telefon nur mit Ziffern, Länge begrenzt
        $this->post($url, ['name' => 'Erfundene Sek-Lehrperson', 'email' => self::SEK_EMAIL, 'phone' => 'abc'])->assertSessionHasErrors('phone');
        // mindestens 6 Ziffern (Review PR #232)
        $this->post($url, ['name' => 'Erfundene Sek-Lehrperson', 'email' => self::SEK_EMAIL, 'phone' => '------'])->assertSessionHasErrors('phone');
        $this->post($url, ['name' => 'Erfundene Sek-Lehrperson', 'email' => self::SEK_EMAIL, 'phone' => '(((((( 12'])->assertSessionHasErrors('phone');
        $this->post($url, ['name' => 'Erfundene Sek-Lehrperson', 'email' => self::SEK_EMAIL, 'phone' => str_repeat('0', 41)])->assertSessionHasErrors('phone');
        $this->post($url, ['name' => 'Erfundene Sek-Lehrperson', 'email' => self::SEK_EMAIL, 'availability' => str_repeat('x', 201)])->assertSessionHasErrors('availability');
        $this->post($url, ['name' => 'Erfundene Sek-Lehrperson', 'email' => self::SEK_EMAIL, 'phone' => '044 000 00 00', 'availability' => 'Mo und Do ab 15 Uhr'])
            ->assertSessionHasNoErrors();
        $teacher = SecondTalkTeacher::query()->where('email_hash', SecondTalkTeacher::emailHash(self::SEK_EMAIL))->sole();
        $this->assertSame(['044 000 00 00', 'Mo und Do ab 15 Uhr'], [$teacher->phone, $teacher->availability]);
        // Telefon verschlüsselt, nicht im Protokoll (Auflage 704)
        $this->assertStringNotContainsString('044 000 00 00', (string) DB::table('second_talk_teachers')->where('id', $teacher->id)->value('phone'));
        $events = DB::table('security_events')->where('action', 'like', 'second_talk_teacher.%')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('044 000 00 00', $events);
        $this->assertStringNotContainsString('Mo und Do', $events);
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('listed_teachers.1.phone', '044 000 00 00')
            ->where('listed_teachers.1.availability', 'Mo und Do ab 15 Uhr')
            // keine Anzahl Gespräche auf der Liste (Auflage 683)
            ->missing('listed_teachers.1.talks'));
        // leeren
        $this->put('/verwaltung/ze2-lehrpersonen/'.$teacher->id, ['lock_version' => $teacher->lock_version, 'name' => $teacher->name, 'email' => self::SEK_EMAIL, 'phone' => '  ', 'availability' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame([null, null], [$teacher->refresh()->phone, $teacher->availability]);
        $this->put('/verwaltung/ze2-lehrpersonen/'.$teacher->id, ['lock_version' => $teacher->lock_version, 'name' => $teacher->name, 'email' => self::SEK_EMAIL, 'phone' => '+41 44 000 00 00', 'availability' => 'Di'])
            ->assertSessionHasNoErrors();

        // ZE2-Planung: Angaben bei der Auswahl
        $this->firstDecision($this->student);
        $this->assignTeacher();
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/ze2')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('teachers', fn ($teachers): bool => collect($teachers)->firstWhere('email', self::SEK_EMAIL)['phone'] === '+41 44 000 00 00'));

        // KLP: nur die zugeteilte Lehrperson ihres Kindes (Auflage 706)
        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('second_talk.secondary_teacher_name', 'Erfundene Sek-Lehrperson')
            ->where('second_talk.secondary_teacher_phone', '+41 44 000 00 00')
            ->where('second_talk.secondary_teacher_availability', 'Di'));
    }

    public function test_lehrperson_einer_anderen_organisation_nicht_erreichbar(): void
    {
        $this->signIn('school_head');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/ze2-lehrpersonen', ['name' => 'Erfundene Person', 'email' => 'person@example.org'])->assertSessionHasNoErrors();
        $teacher = SecondTalkTeacher::query()->sole();
        // andere Schule (Mandant) sieht den Eintrag nicht
        config(['registry.organization_id' => '01937a00-0000-7000-8000-0000000000b2']);
        $this->put('/verwaltung/ze2-lehrpersonen/'.$teacher->id, ['lock_version' => 0, 'name' => 'X', 'email' => 'person@example.org'])->assertNotFound();
    }

    // ── L6 Link zum Leitfaden (#218) ─────────────────────────────────────────────────────────────────────────────

    public function test_leitfaden_link_nur_https(): void
    {
        $this->assertNull(RegistrySettings::guideUrl());
        $settings = app(Settings::class);
        $settings->set([RegistrySettings::GUIDE_URL => 'https://schule.example/leitfaden.pdf']);
        $this->assertSame('https://schule.example/leitfaden.pdf', RegistrySettings::guideUrl());
        $this->signInTeacher();
        $this->get('/uebertritt/leitfaden')->assertInertia(fn (AssertableInertia $page) => $page->where('guide_url', 'https://schule.example/leitfaden.pdf'));
        $this->signIn('reader');
        $this->get('/info/lehrpersonen/details')->assertSee('<meta name="referrer" content="no-referrer">', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('guide_url', 'https://schule.example/leitfaden.pdf'));

        $this->expectException(\Throwable::class);
        $settings->set([RegistrySettings::GUIDE_URL => 'http://schule.example/leitfaden.pdf']);
    }
}
