<?php

namespace Tests\Feature;

use App\Mail\InvitationMail;
use App\Mail\ReminderMail;
use App\Mail\TeacherEmailChangedMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Signature\PaperConfirmation;
use App\Transition\Form\TransitionFormService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Übertritt Etappe 2 (#18–#21): E-Mail-Adresse der Klassenlehrperson ändern (C3), Formular wieder öffnen (D4),
 * Erinnerungen (G2), Fristsperre und Abschluss der Einschulung (H1, H2). Erfundene Daten.
 */
final class TransitionWorkflowTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->createClassWithStudents();
        // Rückseite wie bisher: Zusatzformular erforderlich (Z7, #202)
        $this->requireSpecialNeeds($this->student);
    }

    /** @return array<string, mixed> */
    private function payload(string $consent = 'agreed'): array
    {
        return [
            'lock_version' => $this->version(),
            'personal' => [
                'family_name' => 'Bärtschi', 'given_name' => 'Zoë', 'born_on' => '2015-03-12',
                'social_security_number' => '', 'nationality_code' => 'CH', 'first_language_code' => 'de',
                'street_address' => 'Musterweg 1', 'postal_code' => '8000', 'locality' => 'Beispielstadt', 'phone' => '',
                'reviewed' => true,
            ],
            'guardians' => ['1' => ['relationship_type' => 'mother', 'last_name' => 'Bärtschi', 'first_name' => 'Erika', 'email' => '', 'mobile_phone' => '']],
            'ze1' => [
                'division' => 'B', 'is_registered_gymnasium' => false, 'is_registered_private_school' => false,
                'conversation_held_on' => now()->toDateString(), 'parent_consent' => $consent,
            ],
            'ze2' => [],
            'remarks' => ['remarks' => ''],
        ];
    }

    /** Aktueller Stand des Formulars, wie ihn eine frisch geladene Seite kennt (#26). */
    private function version(): int
    {
        return TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id));
    }

    /** Formular des ersten Kindes als Klassenlehrperson vollständig erfassen und abschliessen. */
    private function submitForm(): string
    {
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $this->put($url.'/rueckseite', ['measures' => [], 'disadvantage_compensation' => false, 'special_attention' => false, 'complete' => true, 'lock_version' => $this->version()])
            ->assertSessionHasNoErrors();
        $this->post($url.'/abschliessen', ['lock_version' => $this->version()])->assertRedirect($url);

        return $url;
    }

    // ── #18 E-Mail-Adresse der Klassenlehrperson ändern (C3) ─────────────────────────────────────────────────────

    public function test_adresse_aendern_widerruft_alten_link_und_sendet_neuen(): void
    {
        $oldToken = $this->inviteTeacher();
        $admin = $this->signIn('admin');

        $this->put('/verwaltung/lehrpersonen/'.$this->teacher->id.'/email', ['email' => ' Neu.KLP@example.org '])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('Neu.KLP@example.org', $this->teacher->refresh()->email);
        $this->assertSame('neu.klp@example.org', $this->teacher->email_normalized);
        // alter Link gilt nicht mehr, genau ein neuer ist aktiv
        $this->post('/uebertritt/einladung', ['token' => $oldToken])->assertSessionHasErrors('token');
        $this->assertSame(1, AccessLink::query()->whereNull('revoked_at')->count());
        Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->hasTo('Neu.KLP@example.org'));
        $this->assertSame(1, EmailDispatch::query()->where('recipient_email', 'Neu.KLP@example.org')->count());
        // protokolliert: Sicherheitsprotokoll nur mit IDs, Historie als Änderung
        $event = DB::table('security_events')->where('action', 'teacher.email_changed')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('example.org', (string) json_encode($event));
        $this->assertSame($admin->id, $event->actor_id); // Akteur (#85, #87, Auflage 140)
        // Mitteilung ohne Link an die bisherige Adresse (#85, Auflage 137)
        Mail::assertQueued(TeacherEmailChangedMail::class, function (TeacherEmailChangedMail $mail): bool {
            $this->assertSame('teacher', $mail->recipient);
            $this->assertStringNotContainsString('registry_inv_', $mail->render());
            $this->assertStringNotContainsString('Neu.KLP', $mail->render());

            return $mail->hasTo('klp.6a@example.org');
        });
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'transition_teachers')->where('subject_id', $this->teacher->id)
            ->where('action', 'updated')->exists());
    }

    public function test_adresse_aendern_ohne_bisherige_einladung_sendet_keinen_link(): void
    {
        $this->signIn('admin');
        $this->put('/verwaltung/lehrpersonen/'.$this->teacher->id.'/email', ['email' => 'neu.klp@example.org'])->assertSessionHasNoErrors()->assertRedirect();

        Mail::assertNotSent(InvitationMail::class);
        $this->assertSame(0, AccessLink::query()->count());
    }

    public function test_verwaltung_sieht_ohne_recht_nur_die_frist_der_klasse(): void
    {
        $this->signInTeacher();
        $this->put('/uebertritt/kinder/'.$this->student->id, $this->payload('disagreed'))->assertSessionHasNoErrors();
        $this->round->forceFill(['second_submission_due_on' => now()->addMonths(3)->toDateString()])->save();

        // Entwurf mit Uneinigkeit: die Frist ZE2 würde die Elternerklärung verraten
        $this->signIn('reader');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('due_on', $this->round->submission_due_on->toDateString()));
    }

    public function test_adresse_aendern_nur_mit_recht_und_eindeutig(): void
    {
        $this->signIn('reader');
        $this->put('/verwaltung/lehrpersonen/'.$this->teacher->id.'/email', ['email' => 'neu@example.org'])->assertForbidden();
        // seit #85 (Auflage 137) nur mit transition_rounds.admin
        $this->signIn('editor');
        $this->put('/verwaltung/lehrpersonen/'.$this->teacher->id.'/email', ['email' => 'neu@example.org'])->assertForbidden();

        TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id, 'email' => 'besetzt@example.org']);
        $this->signIn('admin');
        $this->put('/verwaltung/lehrpersonen/'.$this->teacher->id.'/email', ['email' => 'BESETZT@example.org'])->assertSessionHasErrors('email');
        $this->put('/verwaltung/lehrpersonen/'.$this->teacher->id.'/email', ['email' => 'keine-adresse'])->assertSessionHasErrors('email');
        $this->assertSame('klp.6a@example.org', $this->teacher->refresh()->email);
    }

    // ── #19 Abgeschlossenes Formular wieder öffnen (D4) ─────────────────────────────────────────────────────────

    public function test_formular_wieder_oeffnen_mit_begruendung(): void
    {
        $this->signInTeacher();
        $url = $this->submitForm();
        $firstSubmit = TransitionForm::query()->firstOrFail()->submitted_at;
        $this->assertNotNull($firstSubmit);

        $this->signIn('reader');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])->assertForbidden();

        $editor = $this->signIn('editor');
        // Rückseite auf Papier: ohne Recht dafür nicht auf der Seite des Kindes (Z7, Auflage 632), sondern über den Code
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift-bestaetigen', ['confirm' => true])->assertNotFound();
        app(PaperConfirmation::class)->confirm(TransitionStudent::query()->findOrFail($this->student->id), $editor, 'code');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => ''])->assertSessionHasErrors('reason');
        // Freitext statt Kategorie wird abgelehnt (#86, Auflage 139)
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'Abteilung falsch erfasst'])->assertSessionHasErrors('reason');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])->assertSessionHasNoErrors();

        $form = TransitionForm::query()->firstOrFail();
        $this->assertNull($form->submitted_at);
        $this->assertNull($form->paper_signature_confirmed_at);
        $this->assertNotNull($form->reopened_at);
        $this->assertSame('incorrect_data', $form->reopen_reason_category);
        $this->assertNull($form->reopen_reason);
        // Kategorie und Akteur im Sicherheitsprotokoll (Auflage 140)
        $event = DB::table('security_events')->where('action', 'form.reopened')->first();
        $this->assertNotNull($event);
        $this->assertSame($editor->id, $event->actor_id);
        $this->assertStringNotContainsString('incorrect_data', (string) $event->details); // Grund nicht im Protokoll (Auflage 171)
        // Grund nur mit read_sensitive sichtbar
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('reopen_reason', null));
        $this->signIn('admin');
        $this->get('/verwaltung/kinder/'.$this->student->id)->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('reopen_reason', 'Angaben fehlerhaft oder unvollständig'));
        $this->signIn('editor');

        // Klassenlehrperson kann wieder bearbeiten; erneuter Abschluss setzt neuen Zeitstempel
        $this->travel(5)->minutes();
        $this->put($url, $this->payload())->assertSessionHasNoErrors();
        $this->post($url.'/abschliessen', ['lock_version' => $this->version()])->assertRedirect($url);
        $this->assertTrue($form->refresh()->submitted_at?->greaterThan($firstSubmit));
    }

    public function test_nur_abgeschlossenes_formular_laesst_sich_wieder_oeffnen(): void
    {
        $this->signIn('editor');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])
            ->assertSessionHasErrors('reason');
    }

    // ── #20 Erinnerungen an Klassenlehrpersonen (G2) ────────────────────────────────────────────────────────────

    public function test_erinnerung_vor_der_frist_nur_bei_offenen_formularen(): void
    {
        $this->inviteTeacher();
        $this->round->forceFill(['submission_due_on' => now()->addDays(3)->toDateString(), 'reminder_days_before' => 5])->save();

        $this->artisan('registry:erinnerungen')->assertSuccessful();
        Mail::assertSent(ReminderMail::class, function (ReminderMail $mail): bool {
            $this->assertTrue($mail->hasTo('klp.6a@example.org'));
            $mail->assertDontSeeInText('Bärtschi');
            $mail->assertDontSeeInText('Zoë');
            $mail->assertDontSeeInText('registry_inv_');

            return true;
        });
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'reminder')->count());

        // kein zweites Mal (am selben Tag und in derselben Frist)
        $this->artisan('registry:erinnerungen')->assertSuccessful();
        $this->travel(1)->days();
        $this->artisan('registry:erinnerungen')->assertSuccessful();
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'reminder')->count());
    }

    public function test_keine_erinnerung_ausserhalb_des_zeitpunkts_oder_ohne_offene_formulare(): void
    {
        $this->inviteTeacher();
        // zu früh: Frist in 20 Tagen, Erinnerung 5 Tage vorher
        $this->round->forceFill(['submission_due_on' => now()->addDays(20)->toDateString(), 'reminder_days_before' => 5])->save();
        $this->artisan('registry:erinnerungen')->assertSuccessful();
        // keine Einstellung: keine automatische Erinnerung
        $this->round->forceFill(['submission_due_on' => now()->addDays(3)->toDateString(), 'reminder_days_before' => null])->save();
        $this->artisan('registry:erinnerungen')->assertSuccessful();
        // alle Formulare abgeschlossen
        $this->round->forceFill(['reminder_days_before' => 5])->save();
        TransitionStudent::query()->where('transition_class_id', $this->class->id)->get()
            ->each(fn (TransitionStudent $s) => TransitionForm::factory()->create(['transition_student_id' => $s->id, 'submitted_at' => now()]));
        $this->artisan('registry:erinnerungen')->assertSuccessful();

        Mail::assertNotSent(ReminderMail::class);
    }

    public function test_erinnerung_von_hand_hoechstens_einmal_am_tag(): void
    {
        $this->inviteTeacher();
        $this->signIn('reader');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/erinnerung')->assertForbidden();

        $this->signIn('editor');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/erinnerung')->assertRedirect();
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/erinnerungen')->assertRedirect();
        $this->assertSame(1, EmailDispatch::query()->where('message_type', 'reminder')->count());

        // am nächsten Tag wieder möglich: die erste Erinnerung auf gestern legen (Zeitreise würde die Anmeldung beenden)
        EmailDispatch::query()->where('message_type', 'reminder')->update(['created_at' => now()->subDay()]);
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/erinnerungen')->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2, EmailDispatch::query()->where('message_type', 'reminder')->count());
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/klassen')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->whereNot('classes.0.teachers.0.link.last_reminder_at', null));
    }

    public function test_erinnerung_zeitpunkt_je_einschulung_einstellbar(): void
    {
        $this->signIn('editor');
        $data = [
            'school_year_start' => $this->round->school_year_start,
            'submission_due_on' => $this->round->submission_due_on->toDateString(),
            'links_valid_until_on' => $this->round->links_valid_until_on->toDateString(),
            'reminder_days_before' => 7,
            'status' => 'open',
            'lock_version' => $this->round->lock_version,
        ];
        $this->put('/verwaltung/einschulungen/'.$this->round->id, $data)->assertSessionHasNoErrors();
        $this->assertSame(7, $this->round->refresh()->reminder_days_before);

        $this->put('/verwaltung/einschulungen/'.$this->round->id, ['reminder_days_before' => 99, 'lock_version' => $this->round->lock_version] + $data)
            ->assertSessionHasErrors('reminder_days_before');
    }

    // ── #21 Fristsperre (H1) und Abschluss der Einschulung (H2) ─────────────────────────────────────────────────

    public function test_nach_fristende_kein_bearbeiten_bis_zur_verlaengerung(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->requireSpecialNeeds($this->student, true);
        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString()])->save();

        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('student.locked', true)
            ->where('student.locked_message', fn (string $m): bool => str_contains($m, 'abgelaufen') && str_contains($m, 'Schulverwaltung')));
        $this->put($url, $this->payload())->assertSessionHasErrors('form');
        $this->get($url.'/rueckseite')->assertRedirect($url);
        $this->get($url.'/rueckseite.pdf')->assertRedirect($url);
        $this->get('/uebertritt/klasse')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('class.locked', true));

        $this->signIn('reader');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/frist', ['deadline_extended_until' => now()->addWeek()->toDateString()])->assertForbidden();

        $this->signIn('editor');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/frist', ['deadline_extended_until' => now()->subDays(2)->toDateString()])
            ->assertSessionHasErrors('deadline_extended_until');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/frist', ['deadline_extended_until' => $this->round->links_valid_until_on->copy()->addDay()->toDateString()])
            ->assertSessionHasErrors('deadline_extended_until');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/frist', ['deadline_extended_until' => now()->addWeek()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertTrue(DB::table('security_events')->where('action', 'class.deadline_changed')->exists());

        $this->put($url, $this->payload())->assertSessionHasNoErrors();
    }

    public function test_frist_ze2_gilt_fuer_kinder_ohne_einigung(): void
    {
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->put($url, $this->payload('disagreed'))->assertSessionHasNoErrors();
        $this->round->forceFill([
            'submission_due_on' => now()->subDay()->toDateString(),
            'second_submission_due_on' => now()->addWeek()->toDateString(),
        ])->save();

        $this->put($url, $this->payload('disagreed'))->assertSessionHasNoErrors();
        $other = TransitionStudent::query()->where('transition_class_id', $this->class->id)->whereKeyNot($this->student->id)->firstOrFail();
        $this->get('/uebertritt/kinder/'.$other->id)->assertInertia(fn (AssertableInertia $page) => $page->where('student.locked', true));
    }

    public function test_einschulung_abschliessen_widerruft_alle_links_und_sperrt(): void
    {
        $token = $this->inviteTeacher();
        $this->signIn('editor');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->lock_version])
            ->assertForbidden();

        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen/'.$this->round->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round.open_students_count', 3));
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['lock_version' => $this->round->lock_version])
            ->assertSessionHasErrors('confirm');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->lock_version])
            ->assertRedirect('/verwaltung/einschulungen/'.$this->round->id);

        $round = $this->round->refresh();
        $this->assertSame('closed', $round->status->value);
        $this->assertNotNull($round->closed_at);
        $this->assertSame(0, AccessLink::query()->whereNull('revoked_at')->count());
        $this->assertTrue(DB::table('security_events')->where('action', 'round.closed')->exists());
        $this->post('/uebertritt/einladung', ['token' => $token])->assertSessionHasErrors('token');

        // schreibgeschützt: lesen ja, ändern nein
        $this->get('/verwaltung/einschulungen/'.$round->id.'/klassen')->assertOk();
        $this->put('/verwaltung/lehrpersonen/'.$this->teacher->id.'/email', ['email' => 'neu@example.org'])->assertSessionHasErrors('email');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/frist', ['deadline_extended_until' => now()->addWeek()->toDateString()])
            ->assertSessionHasErrors('deadline_extended_until');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/wieder-oeffnen', ['reason' => 'incorrect_data'])->assertSessionHasErrors('reason');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/erinnerung')->assertSessionHasErrors('reminder');
        $this->put('/verwaltung/einschulungen/'.$round->id, [
            'school_year_start' => $round->school_year_start, 'name' => 'Geändert',
            'submission_due_on' => $round->submission_due_on->toDateString(),
            'links_valid_until_on' => $round->links_valid_until_on->toDateString(),
            'status' => 'closed', 'lock_version' => $round->lock_version,
        ])->assertSessionHasErrors('status');
        $this->post('/verwaltung/kinder/'.$this->student->id.'/unterschrift-bestaetigen')->assertNotFound();
        $this->assertNotSame('Geändert', $round->refresh()->name);
        $this->assertSame('klp.6a@example.org', $this->teacher->refresh()->email);
    }

    public function test_wiederoeffnen_der_einschulung_nur_mit_recht_und_protokolliert(): void
    {
        $this->round->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        $data = [
            'school_year_start' => $this->round->school_year_start,
            'submission_due_on' => $this->round->submission_due_on->toDateString(),
            'links_valid_until_on' => $this->round->links_valid_until_on->toDateString(),
            'status' => 'open',
            'lock_version' => $this->round->lock_version,
        ];
        $this->signIn('editor');
        $this->put('/verwaltung/einschulungen/'.$this->round->id, $data)->assertForbidden();

        $this->signIn('admin');
        $this->put('/verwaltung/einschulungen/'.$this->round->id, $data)->assertRedirect();
        $this->assertSame('open', $this->round->refresh()->status->value);
        $this->assertNull($this->round->closed_at);
        $this->assertTrue(DB::table('security_events')->where('action', 'round.reopened')->exists());
    }
}
