<?php

namespace Tests\Feature;

use App\Jobs\SendSecondTalkNotice;
use App\Mail\SecondTalkNoticeMail;
use App\Models\PlacementDecision;
use App\Models\SecondTalkPlan;
use App\Models\SendingMunicipality;
use App\Models\SendingSchoolHead;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\ParentConsent;
use App\Transition\Process\NotEnteringService;
use App\Transition\Process\SecondTalkPlanning;
use App\Transition\ReadLog;
use App\Transition\RoundStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * ZE2-Gespräche planen (#114, Schritt 9, Datenschutz-Auflagen 261–264, 267): Rechte je Rolle, Liste mit Leseprotokoll,
 * Verschlüsselung, Locking, Domain-Allowlist, Mitteilung ohne sensible Angaben, Zustandsprüfung vor dem Versand,
 * Vorausfüllen im Formular der Klassenlehrperson. Nur erfundene Daten, .example-Adressen.
 */
final class SecondTalkPlanTest extends TestCase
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

    /** ZE1 mit Elternerklärung; Formular abgeschlossen oder noch in Arbeit. */
    private function firstDecision(TransitionStudent $student, string $consent = 'disagreed', bool $submitted = true): void
    {
        $form = TransitionForm::factory()->create(['transition_student_id' => $student->id]);
        if ($submitted) {
            $form->forceFill(['submitted_at' => now()->subDays(5), 'special_needs_completed_at' => now()->subDays(6)])->save();
        }
        PlacementDecision::factory()->create([
            'transition_student_id' => $student->id, 'stage' => 1, 'status' => $submitted ? 'submitted' : 'draft',
            'division' => 'B', 'parent_consent' => $consent, 'conversation_remark' => 'Erfundene Gesprächsbemerkung',
        ]);
    }

    private function planUrl(?TransitionStudent $student = null): string
    {
        return '/verwaltung/kinder/'.($student ?? $this->student)->id.'/gespraech/planung';
    }

    private function listUrl(): string
    {
        return '/verwaltung/einschulungen/'.$this->round->id.'/ze2';
    }

    /** @return array<string, mixed> */
    private function planData(int $version = 0, array $overrides = []): array
    {
        return $overrides + [
            'lock_version' => $version,
            'secondary_teacher_name' => 'Erfundene Sek-Lehrperson',
            'secondary_teacher_email' => self::SEK_EMAIL,
            'date' => now()->addDays(10)->toDateString(),
            'time' => '14:30',
            'place' => 'Schulhaus Beispiel, Zimmer 12',
        ];
    }

    private function plan(): SecondTalkPlan
    {
        return SecondTalkPlan::query()->where('transition_student_id', $this->student->id)->firstOrFail();
    }

    // ── Rechte ───────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_nur_admin_und_schulleitung_mit_read_sensitive(): void
    {
        $this->firstDecision($this->student);
        foreach (['reader', 'editor', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->get($this->listUrl())->assertForbidden();
            $this->put($this->planUrl(), $this->planData())->assertForbidden();
            $this->post($this->planUrl().'/mitteilung')->assertForbidden();
            $this->post($this->listUrl().'/mitteilungen')->assertForbidden();
        }
        $this->assertSame(0, SecondTalkPlan::query()->count());

        // Recht zum Planen ohne «Zuteilung lesen» genügt nicht (Auflage 261)
        config(['eduksx.access.roles.editor' => [...(array) config('eduksx.access.roles.editor'), 'second_talks.write']]);
        $this->signIn('editor');
        $this->get($this->listUrl())->assertForbidden();

        foreach (['admin', 'school_head'] as $role) {
            $this->signIn($role);
            $this->get($this->listUrl())->assertOk();
        }
        $this->signIn('school_head');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();
        $this->assertSame(1, SecondTalkPlan::query()->count());
    }

    // ── Liste ────────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_liste_nur_ze1_nicht_einverstanden_mit_entwurf_und_leseprotokoll(): void
    {
        // in Arbeit, aber ZE1 «nicht einverstanden»: als Entwurf
        $this->firstDecision($this->student, 'disagreed', false);
        $agreed = TransitionStudent::query()->where('transition_class_id', $this->class->id)->whereKeyNot($this->student->id)->firstOrFail();
        $this->firstDecision($agreed, 'agreed');
        // «nicht eintretend» erscheint nicht
        $this->firstDecision($this->foreignStudent);
        $this->foreignStudent->forceFill(['not_entering_at' => now()])->save();

        $this->signIn('admin');
        $before = DB::table('security_events')->where('action', ReadLog::ACTION)->count();
        $this->get($this->listUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/ze2')
            ->has('students', 1)
            ->where('students.0.id', $this->student->id)
            ->where('students.0.draft', true)
            ->where('students.0.cancelled', false)
            ->where('students.0.class', '6a')
            ->where('students.0.class_teachers', ['Klara Lehrperson'])
            ->where('students.0.plan', null)
            ->where('pending', 0)
            // Antrag und Abteilungswunsch (#214, nur mit read_sensitive), keine Bemerkung in der Liste
            ->has('students.0.division')
            ->where('students.0.parent_division', null)
            ->missing('students.0.conversation_remark'));
        $event = DB::table('security_events')->where('action', ReadLog::ACTION)->orderByDesc('occurred_at')->first();
        $this->assertSame($before + 1, DB::table('security_events')->where('action', ReadLog::ACTION)->count());
        $this->assertNotNull($event);
        $this->assertStringContainsString('"context":"list"', (string) $event->details);
        $this->assertStringContainsString('"count":1', (string) $event->details);
    }

    // ── Planen ───────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_planen_verschluesselt_mit_locking_und_protokoll_nur_ids(): void
    {
        $this->firstDecision($this->student);
        $this->signIn('admin');

        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();
        $plan = $this->plan();
        $this->assertSame(1, $plan->lock_version);
        $this->assertSame('Erfundene Sek-Lehrperson', $plan->secondary_teacher_name);
        $this->assertSame('14:30', $plan->scheduled_at?->format('H:i'));
        $this->assertSame('00', $plan->scheduled_at?->format('s'));
        $raw = (array) DB::table('second_talk_plans')->where('id', $plan->id)->first();
        $this->assertNotSame(self::SEK_EMAIL, $raw['secondary_teacher_email']);
        $this->assertSame(self::SEK_EMAIL, Crypt::decryptString((string) $raw['secondary_teacher_email']));

        // zweites Fenster mit veraltetem Stand
        $this->put($this->planUrl(), $this->planData(0, ['place' => 'Anderer Ort']))->assertSessionHasErrors('lock_version');
        $this->put($this->planUrl(), $this->planData(1, ['place' => 'Anderer Ort']))->assertSessionHasNoErrors();
        $this->assertSame('Anderer Ort', $this->plan()->place);
        $this->assertSame(2, $this->plan()->lock_version);

        // Datum ohne Zeit
        $this->put($this->planUrl(), $this->planData(2, ['time' => '']))->assertSessionHasErrors('time');

        $event = DB::table('security_events')->where('action', 'second_talk.planned')->orderByDesc('occurred_at')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString($this->student->id, (string) $event->details);
        foreach (['Erfundene Sek-Lehrperson', self::SEK_EMAIL, 'Anderer Ort', 'Bärtschi'] as $value) {
            $this->assertStringNotContainsString($value, (string) $event->details);
        }
    }

    public function test_adresse_nur_aus_erlaubter_domain(): void
    {
        $this->firstDecision($this->student);
        $this->signIn('admin');
        $this->put($this->planUrl(), $this->planData(0, ['secondary_teacher_email' => 'privat@freemail.example']))
            ->assertSessionHasErrors('secondary_teacher_email');
        // Subdomain der erlaubten Domain
        $this->put($this->planUrl(), $this->planData(0, ['secondary_teacher_email' => 'sek@schule.example.org']))->assertSessionHasNoErrors();
    }

    public function test_nur_bei_ze1_nicht_einverstanden_und_offener_einschulung(): void
    {
        $this->firstDecision($this->student, 'agreed');
        $this->signIn('admin');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasErrors(['plan' => SecondTalkPlanning::NOT_ELIGIBLE]);
        $this->assertSame(0, SecondTalkPlan::query()->count());

        $this->firstDecision($this->foreignStudent);
        $this->round->forceFill(['status' => RoundStatus::Closed->value, 'closed_at' => now()])->save();
        $this->put($this->planUrl($this->foreignStudent), $this->planData())->assertSessionHasErrors('plan');
        $this->assertSame(0, SecondTalkPlan::query()->count());
    }

    // ── Mitteilung ───────────────────────────────────────────────────────────────────────────────────────────────

    public function test_mitteilung_ohne_link_und_ohne_sensible_angaben(): void
    {
        $this->firstDecision($this->student);
        // zweite KLP mit Adresse ausserhalb der erlaubten Domains: wird nicht angeschrieben
        // (fester Name: er steht als Kontakt in der Mail und darf nicht zufällig wie das Kind heissen)
        $outside = TransitionTeacher::factory()->create([
            'transition_round_id' => $this->round->id, 'email' => 'klp.privat@freemail.example',
            'family_name' => 'Zweitlehrperson', 'given_name' => 'Karin',
        ]);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $this->class->id, 'transition_teacher_id' => $outside->id]);
        $this->signIn('admin');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();

        $this->post($this->planUrl().'/mitteilung')->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, '2 Lehrperson') && str_contains($s, '1 Adresse'));

        Mail::assertSent(SecondTalkNoticeMail::class, 2);
        Mail::assertSent(SecondTalkNoticeMail::class, fn (SecondTalkNoticeMail $m): bool => $m->hasTo(self::SEK_EMAIL));
        Mail::assertSent(SecondTalkNoticeMail::class, fn (SecondTalkNoticeMail $m): bool => $m->hasTo('klp.6a@example.org'));
        Mail::assertNotSent(SecondTalkNoticeMail::class, fn (SecondTalkNoticeMail $m): bool => $m->hasTo('klp.privat@freemail.example'));

        Mail::assertSent(SecondTalkNoticeMail::class, function (SecondTalkNoticeMail $mail): bool {
            $subject = (string) $mail->envelope()->subject;
            $this->assertStringStartsWith('Zweites Übertrittsgespräch – Klasse 6a, Schulhaus', $subject);
            $this->assertStringNotContainsString('Zoë', $subject);
            $mail->assertSeeInText('Zoë B.');
            $mail->assertSeeInText('Klasse: 6a');
            $mail->assertSeeInText('14:30 Uhr');
            // Wochentag deutsch (Locale am Termin)
            $mail->assertSeeInText(now()->addDays(10)->locale('de')->isoFormat('dddd, DD.MM.YYYY'));
            $mail->assertSeeInText('Schulhaus Beispiel, Zimmer 12');
            $mail->assertSeeInText('Erfundene Sek-Lehrperson');
            $mail->assertSeeInText('Für das zweite Übertrittsgespräch ist folgender Termin geplant');
            foreach (['Bärtschi', 'ZE2', 'Zuteilungsentscheid', 'Abteilung', 'einverstanden', 'Erfundene Gesprächsbemerkung', 'http', 'klp.privat@freemail.example'] as $forbidden) {
                $mail->assertDontSeeInText($forbidden);
            }

            return true;
        });
        // Kontakt für das Vorgespräch (#215, Auflage 678): je die dienstliche Adresse der anderen Lehrperson
        Mail::assertSent(SecondTalkNoticeMail::class, function (SecondTalkNoticeMail $mail): bool {
            if (! $mail->hasTo(self::SEK_EMAIL)) {
                return false;
            }
            $mail->assertSeeInText('Klassenlehrperson für das Vorgespräch');
            $mail->assertSeeInText('klp.6a@example.org');
            $mail->assertDontSeeInText(self::SEK_EMAIL);

            return true;
        });
        Mail::assertSent(SecondTalkNoticeMail::class, function (SecondTalkNoticeMail $mail): bool {
            if (! $mail->hasTo('klp.6a@example.org')) {
                return false;
            }
            $mail->assertSeeInText('Kontakt der Lehrperson Sekundarschule für das Vorgespräch');
            $mail->assertSeeInText(self::SEK_EMAIL);

            return true;
        });

        $plan = $this->plan();
        $this->assertNotNull($plan->notified_at);
        $this->assertSame($plan->lock_version, $plan->notified_version);
        $this->assertFalse($plan->changedSinceNotice());
        $event = DB::table('security_events')->where('action', 'second_talk.notified')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('"recipients":2', (string) $event->details);
        $this->assertStringNotContainsString(self::SEK_EMAIL, (string) $event->details);
        $this->assertStringNotContainsString('klp.6a', (string) $event->details);
    }

    public function test_geaendert_seit_mitteilung_und_erneuter_versand(): void
    {
        $this->firstDecision($this->student);
        $this->signIn('admin');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();
        $this->post($this->planUrl().'/mitteilung')->assertSessionHasNoErrors();
        $this->put($this->planUrl(), $this->planData($this->plan()->lock_version, ['time' => '16:00']))->assertSessionHasNoErrors();

        $this->assertTrue($this->plan()->changedSinceNotice());
        $this->get($this->listUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.plan.changed_since_notice', true)
            ->where('students.0.plan.time', '16:00'));

        Mail::fake();
        $this->post($this->planUrl().'/mitteilung')->assertSessionHasNoErrors();
        Mail::assertSent(SecondTalkNoticeMail::class, function (SecondTalkNoticeMail $mail): bool {
            $mail->assertSeeInText('Die Angaben zum zweiten Übertrittsgespräch haben sich geändert. Aktuelle Angaben:');
            $mail->assertSeeInText('16:00 Uhr');

            return $mail->changed;
        });
        $this->assertFalse($this->plan()->changedSinceNotice());
    }

    public function test_erneuter_versand_ohne_aenderung_meldet_keine_aenderung(): void
    {
        $this->firstDecision($this->student);
        $this->signIn('admin');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();
        $this->post($this->planUrl().'/mitteilung')->assertSessionHasNoErrors();
        Mail::fake();
        $this->post($this->planUrl().'/mitteilung')->assertSessionHasNoErrors();
        Mail::assertSent(SecondTalkNoticeMail::class, function (SecondTalkNoticeMail $mail): bool {
            $mail->assertSeeInText('Für das zweite Übertrittsgespräch ist folgender Termin geplant');
            $mail->assertDontSeeInText('geändert');

            return ! $mail->changed;
        });
    }

    public function test_veralteter_auftrag_sendet_nicht(): void
    {
        $this->firstDecision($this->student);
        $this->signIn('admin');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();
        $plan = $this->plan();
        $notified = $plan->lock_version;
        // nach dem Auslösen geändert, ohne neue Mitteilung: alter Auftrag sendet nichts (nur IDs im Protokoll)
        $this->put($this->planUrl(), $this->planData($plan->lock_version, ['time' => '16:00']))->assertSessionHasNoErrors();
        (new SendSecondTalkNotice($plan->id, $plan->organization_id, SendSecondTalkNotice::SECONDARY, false, $notified))->handle();
        Mail::assertNothingSent();
        $event = DB::table('security_events')->where('action', 'second_talk.notice_skipped')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('"reason":"stale"', (string) $event->details);
        $this->assertStringNotContainsString(self::SEK_EMAIL, (string) $event->details);
        $this->assertSame(0, DB::table('email_dispatches')->count());

        // aktueller Stand: wird gesendet
        (new SendSecondTalkNotice($plan->id, $plan->organization_id, SendSecondTalkNotice::SECONDARY, false, $this->plan()->lock_version))->handle();
        Mail::assertSent(SecondTalkNoticeMail::class, 1);
    }

    public function test_versandprotokoll_versendet_und_fehlgeschlagen(): void
    {
        $this->firstDecision($this->student);
        $this->signIn('admin');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();
        $this->post($this->planUrl().'/mitteilung')->assertSessionHasNoErrors();

        $rows = DB::table('email_dispatches')->where('message_type', 'second_talk_notice')->orderBy('recipient_email')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['klp.6a@example.org', self::SEK_EMAIL], $rows->pluck('recipient_email')->all());
        foreach ($rows as $row) {
            $this->assertSame('sent', $row->status);
            // Versandweg wie bei SendTransitionMail (#107): hier die Server-Einstellung aus phpunit.xml
            $this->assertSame('array', $row->mailer);
            $this->assertNotNull($row->sent_at);
            $this->assertNull($row->access_link_id);
            $this->assertSame($this->round->id, $row->transition_round_id);
        }
        // kein Bezug zum Kind
        $dump = json_encode($rows, JSON_UNESCAPED_UNICODE);
        foreach ([$this->student->id, $this->plan()->id, 'Zoë', 'Bärtschi'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, (string) $dump);
        }

        // letzter Fehlversuch: Eintrag «failed»
        $plan = $this->plan();
        (new SendSecondTalkNotice($plan->id, $plan->organization_id, SendSecondTalkNotice::SECONDARY, false, $plan->lock_version))
            ->failed(new \RuntimeException('SMTP nicht erreichbar'));
        $failed = DB::table('email_dispatches')->where('status', 'failed')->first();
        $this->assertNotNull($failed);
        $this->assertSame('second_talk_notice', $failed->message_type);
        $this->assertSame(self::SEK_EMAIL, $failed->recipient_email);
        $this->assertSame('RuntimeException', $failed->error_code);
        $this->assertNull($failed->sent_at);
        $this->assertNull($failed->mailer);

        // Mail-Protokoll (Mail - Kommunikation, #315) zeigt die Art lesbar
        $this->get('/admin/mail/protokoll')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mails', fn ($mails): bool => collect($mails)->contains('type', 'Zweites Gespräch')));
    }

    public function test_planung_einer_anderen_organisation_nicht_erreichbar(): void
    {
        $this->firstDecision($this->student);
        $this->signIn('admin');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();
        $plan = $this->plan();
        config(['registry.organization_id' => '01937a00-0000-7000-8000-0000000000b2']);

        $this->put($this->planUrl(), $this->planData($plan->lock_version, ['place' => 'Fremd']))->assertNotFound();
        $this->post($this->planUrl().'/mitteilung')->assertNotFound();
        $this->get($this->listUrl())->assertNotFound();
        $this->post($this->listUrl().'/mitteilungen')->assertNotFound();

        config(['registry.organization_id' => $plan->organization_id]);
        $this->assertSame('Schulhaus Beispiel, Zimmer 12', $this->plan()->place);
        $this->assertNull($this->plan()->notified_at);
        Mail::assertNothingSent();
    }

    public function test_alle_offenen_mitteilungen_senden(): void
    {
        $this->firstDecision($this->student);
        $this->firstDecision($this->foreignStudent);
        $this->signIn('school_head');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();
        // ohne Termin (#215): ebenfalls mitgeteilt («vorgesehen», den Termin legt die KLP fest)
        $this->put($this->planUrl($this->foreignStudent), $this->planData(0, ['date' => '', 'time' => '']))->assertSessionHasNoErrors();
        $this->get($this->listUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('pending', 2));

        $this->post($this->listUrl().'/mitteilungen')->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $s): bool => str_contains($s, '2 Gespräch'));
        $this->assertNotNull($this->plan()->notified_at);
        $this->assertNotNull(SecondTalkPlan::query()->where('transition_student_id', $this->foreignStudent->id)->value('notified_at'));
        Mail::assertSent(SecondTalkNoticeMail::class, fn (SecondTalkNoticeMail $m): bool => $m->scheduledLabel === null
            && str_contains($m->render(), 'Termin: wird von der Klassenlehrperson festgelegt'));
        $this->get($this->listUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('pending', 0));
    }

    /** #856: ganze Sätze statt «Gespräch(e)». */
    public function test_meldung_nach_dem_sammelversand_in_einzahl_und_mehrzahl(): void
    {
        $this->firstDecision($this->student);
        $this->firstDecision($this->foreignStudent);
        $this->signIn('school_head');
        // die fremde Klasse hat keine Klassenlehrperson: nur die Lehrperson der Sek
        $this->put($this->planUrl($this->foreignStudent), $this->planData())->assertSessionHasNoErrors();
        $this->post($this->listUrl().'/mitteilungen')->assertSessionHas('status', 'Mitteilung für 1 Gespräch an 1 Lehrperson versendet.');

        SecondTalkPlan::query()->where('transition_student_id', $this->foreignStudent->id)->delete();
        foreach ([$this->student, $this->foreignStudent] as $student) {
            $this->put($this->planUrl($student), $this->planData())->assertSessionHasNoErrors();
        }
        $this->post($this->listUrl().'/mitteilungen')->assertSessionHas('status', 'Mitteilungen für 2 Gespräche an 3 Lehrpersonen versendet.');
    }

    public function test_versand_entfaellt_bei_zustimmung_oder_nicht_eintretend(): void
    {
        $this->firstDecision($this->student);
        $this->signIn('admin');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();
        $plan = $this->plan();

        // Eltern stimmen dem ZE1 doch zu: Auftrag in der Warteschlange sendet nichts (Auflage 262)
        $first = PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 1)->firstOrFail();
        $first->forceFill(['parent_consent' => ParentConsent::Agreed->value])->save();
        (new SendSecondTalkNotice($plan->id, $plan->organization_id, SendSecondTalkNotice::SECONDARY))->handle();
        Mail::assertNothingSent();
        $this->assertTrue(DB::table('security_events')->where('action', 'second_talk.notice_skipped')->exists());
        // Liste zeigt «entfällt», Mitteilen und Ändern abgelehnt
        $this->get($this->listUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('students.0.cancelled', true)->where('pending', 0));
        $this->post($this->planUrl().'/mitteilung')->assertSessionHasErrors(['plan' => SecondTalkPlanning::CANCELLED]);
        $this->put($this->planUrl(), $this->planData($plan->lock_version))->assertSessionHasErrors('plan');

        // nicht eintretend: Planung gelöscht, Auftrag sendet nichts
        $first->forceFill(['parent_consent' => ParentConsent::Disagreed->value])->save();
        app(NotEnteringService::class)->mark($this->student);
        $this->assertSame(0, SecondTalkPlan::query()->count());
        (new SendSecondTalkNotice($plan->id, $plan->organization_id, SendSecondTalkNotice::SECONDARY))->handle();
        Mail::assertNothingSent();
    }

    public function test_auftrag_sendet_nicht_an_fremde_lehrperson(): void
    {
        $this->firstDecision($this->student);
        $this->signIn('admin');
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();
        $plan = $this->plan();
        // Lehrperson einer anderen Klasse
        $other = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'email' => 'klp.6b@example.org']);
        (new SendSecondTalkNotice($plan->id, $plan->organization_id, $other->id))->handle();
        Mail::assertNothingSent();
    }

    // ── Formular der Klassenlehrperson ───────────────────────────────────────────────────────────────────────────

    public function test_vorausfuellen_ohne_ueberschreiben_und_hinweis_nur_eigene_klasse(): void
    {
        $this->firstDecision($this->student, 'disagreed', false);
        $this->signIn('admin');
        SendingMunicipality::query()->findOrFail($this->student->sending_municipality_id)->forceFill(['domain' => 'primar.example', 'teacher_email_domains' => 'example.org'])->save();
        SendingSchoolHead::query()->create(['transition_round_id' => $this->round->id, 'sending_school_id' => $this->class->sending_school_id,
            'given_name' => 'Beliebig', 'family_name' => 'Muster', 'email' => 'schulleitung@example.org']);
        $this->put($this->planUrl(), $this->planData())->assertSessionHasNoErrors();

        $this->signInTeacher();
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ze2.secondary_teacher_name', 'Erfundene Sek-Lehrperson')
            ->where('ze2.secondary_teacher_email', self::SEK_EMAIL)
            // ebenso die erfasste Schulleitung des Schulhauses (Schlusstest)
            ->where('ze2.school_head_name', 'Beliebig Muster')->where('ze2.school_head_email', 'schulleitung@example.org')
            // vorausgefüllt, noch nicht gespeichert: «Entwurf speichern» bleibt aktiv (#598)
            ->where('ze2_prefilled', true)
            ->where('second_talk.place', 'Schulhaus Beispiel, Zimmer 12')
            ->where('second_talk.secondary_teacher_name', 'Erfundene Sek-Lehrperson')
            ->where('second_talk.scheduled_at', fn (string $at): bool => str_contains($at, 'T14:30:00'))
            ->where('second_talk.date', now()->addDays(10)->toDateString())
            ->where('second_talk.time', '14:30'));

        // eigene Eingaben der KLP bleiben
        PlacementDecision::factory()->create([
            'transition_student_id' => $this->student->id, 'stage' => 2, 'status' => 'draft', 'parent_consent' => null,
            'secondary_teacher_name' => 'Eigene Eingabe KLP', 'secondary_teacher_email' => 'eigene.eingabe@example.org',
        ]);
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ze2.secondary_teacher_name', 'Eigene Eingabe KLP')
            ->where('ze2.secondary_teacher_email', 'eigene.eingabe@example.org')
            ->where('ze2_prefilled', true));
        $this->assertSame('Eigene Eingabe KLP', PlacementDecision::query()->where('transition_student_id', $this->student->id)->where('stage', 2)->value('secondary_teacher_name'));

        // Kind einer anderen Klasse: kein Zugriff (Auflage 264)
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id)->assertNotFound();
        // ohne Planung kein Hinweis
        $other = TransitionStudent::query()->where('transition_class_id', $this->class->id)->whereKeyNot($this->student->id)->firstOrFail();
        $this->get('/uebertritt/kinder/'.$other->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('second_talk', null)->where('ze2.secondary_teacher_name', '')->where('ze2_prefilled', false));
    }

    public function test_link_auf_der_einschulung_nur_mit_recht(): void
    {
        $this->signIn('secretariat');
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can', fn ($can): bool => $can['second_talks.write'] === false && $can['placement_wishes.write'] === true));
        $this->signIn('school_head');
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.can', fn ($can): bool => $can['second_talks.write'] === true && $can['placement_decisions.read_sensitive'] === true));
    }
}
