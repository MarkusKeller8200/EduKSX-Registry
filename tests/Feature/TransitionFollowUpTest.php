<?php

namespace Tests\Feature;

use App\Mail\InvitationMail;
use App\Mail\ReminderMail;
use App\Mail\TeacherEmailChangedMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\PlacementDecision;
use App\Models\SendingMunicipality;
use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Deadline;
use App\Transition\Form\TransitionFormService;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Nacharbeit zum Übertritt Etappe 2 (#85–#90): Adressänderung nur mit transition_rounds.admin und erlaubten Domains,
 * Akteur im Sicherheitsprotokoll, Zeitzone Europe/Zurich, Testlücken aus dem Review zu PR #78. Erfundene Daten.
 */
final class TransitionFollowUpTest extends TestCase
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

    private function emailUrl(): string
    {
        return '/verwaltung/lehrpersonen/'.$this->teacher->id.'/email';
    }

    // ── #85 Adressänderung absichern (Auflage 137) ──────────────────────────────────────────────────────────────

    public function test_adresse_nur_aus_erlaubten_domains(): void
    {
        $this->signIn('admin');
        // ohne freigegebene Domain: auch die bisherige Domain zählt nicht von selbst (Auflage 170)
        $this->put($this->emailUrl(), ['email' => 'neu@example.org'])
            ->assertSessionHasErrors(['email' => 'Für Klassenlehrpersonen ist noch keine Domain freigegeben. Bitte die Administration informieren.']);

        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        // fremde Domain: abgelehnt, Meldung nennt die erlaubten Domains
        $this->put($this->emailUrl(), ['email' => 'klp@fremd.example'])
            ->assertSessionHasErrors(['email' => 'Diese Domain ist für Klassenlehrpersonen nicht erlaubt. Erlaubt: example.org.']);
        // ähnlich klingende Domain ist keine Subdomain
        $this->put($this->emailUrl(), ['email' => 'klp@evilexample.org'])->assertSessionHasErrors('email');
        $this->assertSame('klp.6a@example.org', $this->teacher->refresh()->email);

        // Subdomain einer erlaubten Domain ist erlaubt
        $this->put($this->emailUrl(), ['email' => 'klp@ps.example.org'])->assertSessionHasNoErrors();
        $this->assertSame('klp@ps.example.org', $this->teacher->refresh()->email);
    }

    public function test_domains_aus_konfiguration_und_funktionsadresse_der_gemeinde(): void
    {
        $this->signIn('admin');
        // Rückfall: Gemeinde ohne eigene Domain → Vorgabe aus der Konfiguration
        config(['registry.teacher_email.allowed_domains' => ['schule-a.example']]);
        $this->put($this->emailUrl(), ['email' => 'klp@schule-a.example'])->assertSessionHasNoErrors();

        // Funktionsadresse der Primarschulgemeinde der Klasse: ab jetzt gilt die Gemeinde, nicht mehr der Rückfall (#320)
        $municipality = SendingMunicipality::query()->findOrFail($this->class->school->sending_municipality_id);
        $municipality->forceFill(['contact_email' => 'sekretariat@ps-gemeinde.example'])->save();
        $this->put($this->emailUrl(), ['email' => 'klp@ps-gemeinde.example'])->assertSessionHasNoErrors();
        $this->assertSame('klp@ps-gemeinde.example', $this->teacher->refresh()->email);
        $this->put($this->emailUrl(), ['email' => 'klp2@schule-a.example'])
            ->assertSessionHasErrors(['email' => 'Diese Domain ist für Klassenlehrpersonen nicht erlaubt. Erlaubt: ps-gemeinde.example.']);
    }

    /** #320: E-Mail-Domains der Lehrpersonen je Gemeinde, Freemail nie, Rückfall nur ohne eigene Angaben. */
    public function test_domains_der_lehrpersonen_je_gemeinde(): void
    {
        $this->signIn('admin');
        config(['registry.teacher_email.allowed_domains' => ['sek.example']]);
        $municipality = SendingMunicipality::query()->findOrFail($this->class->school->sending_municipality_id);
        $municipality->forceFill(['contact_email' => 'info@gmail.com', 'domain' => null, 'teacher_email_domains' => 'schule-ps.example,ps-zwei.example'])->save();

        $this->assertSame(['schule-ps.example', 'ps-zwei.example'], TeacherEmailDomains::ofMunicipality($municipality));
        $this->put($this->emailUrl(), ['email' => 'klp@ps-zwei.example'])->assertSessionHasNoErrors();
        $this->put($this->emailUrl(), ['email' => 'klp@sek.example'])->assertSessionHasErrors('email');
        $this->put($this->emailUrl(), ['email' => 'klp@gmail.com'])->assertSessionHasErrors('email');

        // ohne eigene Angaben (Freemail zählt nicht): Rückfall
        $municipality->forceFill(['teacher_email_domains' => null])->save();
        $this->assertSame(['sek.example'], TeacherEmailDomains::ofMunicipality($municipality->refresh()));
    }

    public function test_mitteilung_an_die_verwaltung_ohne_link_mit_handelnder_person(): void
    {
        config(['registry.teacher_email.office_email' => 'verwaltung@sek.example', 'registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->inviteTeacher();
        $admin = $this->signIn('admin');
        // fester Name: ein zufälliger Name könnte den Familiennamen des Kindes enthalten (Prüfung unten)
        $admin->forceFill(['name' => 'Erika Verwaltung'])->save();
        $this->put($this->emailUrl(), ['email' => 'neu.klp@example.org'])->assertSessionHasNoErrors();

        Mail::assertQueued(TeacherEmailChangedMail::class, 2);
        Mail::assertQueued(TeacherEmailChangedMail::class, function (TeacherEmailChangedMail $mail) use ($admin): bool {
            if (! $mail->hasTo('verwaltung@sek.example')) {
                return false;
            }
            $text = $mail->render();
            $this->assertStringContainsString($admin->name, $text);
            $this->assertStringContainsString('Klasse 6a', $text);
            $this->assertStringContainsString('Ein neuer Link ging an die neue Adresse.', $text);
            $this->assertStringNotContainsString('neu.klp', $text);
            $this->assertStringNotContainsString('registry_inv_', $text);
            $this->assertStringNotContainsString($this->student->family_name, $text);

            return true;
        });
    }

    // ── #87 Handelnde Person im Sicherheitsprotokoll (Auflage 140) ──────────────────────────────────────────────

    public function test_ereignisse_nennen_die_handelnde_person(): void
    {
        $editor = $this->signIn('editor');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/frist', ['deadline_extended_until' => $this->round->submission_due_on->copy()->addWeek()->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame($editor->id, DB::table('security_events')->where('action', 'class.deadline_changed')->value('actor_id'));

        $admin = $this->signIn('admin');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame($admin->id, DB::table('security_events')->where('action', 'round.closed')->value('actor_id'));

        $round = $this->round->refresh();
        $this->put('/verwaltung/einschulungen/'.$round->id, [
            'school_year_start' => $round->school_year_start,
            'submission_due_on' => $round->submission_due_on->toDateString(),
            'links_valid_until_on' => $round->links_valid_until_on->toDateString(),
            'status' => 'open', 'lock_version' => $round->lock_version,
        ])->assertSessionHasNoErrors();
        $this->assertSame($admin->id, DB::table('security_events')->where('action', 'round.reopened')->value('actor_id'));
        $this->assertSame('user', DB::table('security_events')->where('action', 'round.reopened')->value('actor_type'));
    }

    // ── #89 Zeitzone Europe/Zurich ─────────────────────────────────────────────────────────────────────────────

    public function test_frist_endet_um_mitternacht_schweizer_zeit(): void
    {
        $this->assertSame('Europe/Zurich', config('app.timezone'));
        $deadline = Carbon::parse('2027-01-14');

        // Winter (UTC+1): 23:59 Ortszeit noch offen, 00:00 gesperrt
        $this->assertFalse(Deadline::passed($deadline, Carbon::parse('2027-01-14 23:59:00', 'Europe/Zurich')));
        $this->assertTrue(Deadline::passed($deadline, Carbon::parse('2027-01-15 00:00:01', 'Europe/Zurich')));
        // gleicher Zeitpunkt in UTC: 23:30 UTC ist schon 00:30 Ortszeit
        $this->assertTrue(Deadline::passed($deadline, Carbon::parse('2027-01-14 23:30:00', 'UTC')));
        // Sommer (UTC+2)
        $this->assertTrue(Deadline::passed(Carbon::parse('2027-06-14'), Carbon::parse('2027-06-14 22:30:00', 'UTC')));
    }

    public function test_erinnerungen_laufen_nach_ortszeit(): void
    {
        /** @var Event $event */
        $event = collect(app(Schedule::class)->events())->first(fn (Event $e): bool => str_contains((string) $e->command, 'registry:erinnerungen'));
        $this->assertNotNull($event);
        $this->assertSame('10 7 * * *', $event->expression);
        // ohne eigene Zeitzone gilt die der App
        $timezone = $event->timezone ?? config('app.schedule_timezone') ?? config('app.timezone');
        $this->assertSame('Europe/Zurich', is_string($timezone) ? $timezone : $timezone->getName());
    }

    public function test_migration_rechnet_bestehende_zeitstempel_von_utc_um(): void
    {
        DB::table('transition_forms')->insert([
            'id' => '0193b2c4-7a10-7d3e-9f21-2b8c4a6d9001', 'organization_id' => $this->round->organization_id,
            'transition_student_id' => $this->student->id, 'is_registered_gymnasium' => false, 'is_registered_private_school' => false,
            'lock_version' => 0, 'submitted_at' => '2026-07-01 10:00:00', 'reopened_at' => '2026-12-01 10:00:00',
            'created_at' => '2026-12-01 23:30:00', 'updated_at' => '2026-12-01 23:30:00',
        ]);
        $dueOn = DB::table('transition_rounds')->value('submission_due_on');
        $migration = require database_path('migrations/2026_12_08_010100_convert_timestamps_to_europe_zurich.php');
        $migration->up();

        $row = DB::table('transition_forms')->where('id', '0193b2c4-7a10-7d3e-9f21-2b8c4a6d9001')->first();
        $this->assertSame('2026-07-01 12:00:00', $row->submitted_at); // Sommerzeit +2
        $this->assertSame('2026-12-01 11:00:00', $row->reopened_at);  // Winterzeit +1
        $this->assertSame('2026-12-02 00:30:00', $row->created_at);   // über Mitternacht
        // Datumsspalten bleiben
        $this->assertSame($dueOn, DB::table('transition_rounds')->value('submission_due_on'));

        $migration->down();
        $this->assertSame('2026-07-01 10:00:00', DB::table('transition_forms')->where('id', '0193b2c4-7a10-7d3e-9f21-2b8c4a6d9001')->value('submitted_at'));
    }

    // ── #90 Testlücken aus dem Review zu PR #78 ─────────────────────────────────────────────────────────────────

    public function test_nach_fristende_kein_klassenabschluss_und_keine_rueckseite(): void
    {
        $this->requireSpecialNeeds($this->student, true);
        $this->signInTeacher();
        $url = '/uebertritt/kinder/'.$this->student->id;
        $this->round->forceFill(['submission_due_on' => now()->subDay()->toDateString()])->save();
        $version = TransitionFormService::version(TransitionStudent::query()->with('form')->findOrFail($this->student->id));

        $this->put($url.'/rueckseite', ['measures' => [], 'disadvantage_compensation' => false, 'special_attention' => false, 'complete' => true, 'lock_version' => $version])
            ->assertRedirect();
        $this->assertNull(TransitionForm::query()->where('transition_student_id', $this->student->id)->value('special_needs_completed_at'));
        $this->post('/uebertritt/klasse/abschliessen')->assertSessionHasErrors();
        $this->assertSame(0, TransitionForm::query()->whereNotNull('submitted_at')->count());
    }

    public function test_adresse_aendern_bei_vorbereiteter_einschulung_sendet_keinen_link(): void
    {
        $this->inviteTeacher();
        $this->round->forceFill(['status' => 'draft'])->save();
        config(['registry.teacher_email.office_email' => 'verwaltung@sek.example', 'registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->signIn('admin');

        $this->put($this->emailUrl(), ['email' => 'neu.klp@example.org'])->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Adresse geändert. Frühere Links gelten nicht mehr.');
        Mail::assertSent(InvitationMail::class, 1); // nur die ursprüngliche Einladung
        $this->assertSame(0, AccessLink::query()->whereNull('revoked_at')->count());
        Mail::assertQueued(TeacherEmailChangedMail::class, fn (TeacherEmailChangedMail $m): bool => $m->hasTo('klp.6a@example.org'));
        // Verwaltung: kein Satz über einen neuen Link, wenn keiner ging
        Mail::assertQueued(TeacherEmailChangedMail::class, fn (TeacherEmailChangedMail $m): bool => $m->hasTo('verwaltung@sek.example')
            && ! str_contains($m->render(), 'neuer Link'));
    }

    public function test_keine_erinnerung_bei_gesperrtem_oder_widerrufenem_link(): void
    {
        $this->inviteTeacher();
        $this->signIn('editor');
        $link = AccessLink::query()->whereNull('revoked_at')->firstOrFail();

        $link->forceFill(['locked_at' => now()])->save();
        $this->post('/verwaltung/klassen/'.$this->class->id.'/erinnerung')->assertRedirect();
        $link->forceFill(['locked_at' => null, 'revoked_at' => now()])->save();
        $this->post('/verwaltung/klassen/'.$this->class->id.'/erinnerung')->assertRedirect();
        $this->round->forceFill(['submission_due_on' => now()->addDays(2)->toDateString(), 'reminder_days_before' => 5])->save();
        $this->artisan('registry:erinnerungen')->assertSuccessful();

        Mail::assertNotSent(ReminderMail::class);
        $this->assertSame(0, EmailDispatch::query()->where('message_type', 'reminder')->count());
    }

    public function test_automatische_erinnerung_richtet_sich_nach_frist_ze2(): void
    {
        $this->inviteTeacher();
        // alle Kinder abgeschlossen ausser einem ohne Einigung (ZE1 abgelaufen, ZE2 in 3 Tagen)
        TransitionStudent::query()->where('transition_class_id', $this->class->id)->whereKeyNot($this->student->id)->get()
            ->each(fn (TransitionStudent $s) => TransitionForm::factory()->create(['transition_student_id' => $s->id, 'submitted_at' => now()]));
        PlacementDecision::query()->where('transition_student_id', $this->student->id)->delete();
        PlacementDecision::factory()->create(['transition_student_id' => $this->student->id, 'stage' => 1, 'parent_consent' => 'disagreed']);
        $ze2 = now()->addDays(3)->toDateString();
        $this->round->forceFill([
            'submission_due_on' => now()->subDay()->toDateString(), 'second_submission_due_on' => $ze2, 'reminder_days_before' => 5,
        ])->save();

        $this->artisan('registry:erinnerungen')->assertSuccessful();
        Mail::assertSent(ReminderMail::class, fn (ReminderMail $mail): bool => $mail->dueOn === Carbon::parse($ze2)->format('d.m.Y'));
    }

    public function test_gleichzeitige_adressaenderung_gibt_verstaendliche_meldung(): void
    {
        config(['registry.teacher_email.allowed_domains' => ['example.org']]);
        $this->signIn('admin');
        // Zwischen Prüfung und Speichern legt eine andere Anfrage dieselbe Adresse an (Unique-Index)
        $inserted = false;
        TransitionTeacher::updating(function (TransitionTeacher $teacher) use (&$inserted): void {
            if (! $inserted) {
                $inserted = true;
                TransitionTeacher::factory()->create(['transition_round_id' => $teacher->transition_round_id, 'email' => 'gleichzeitig@example.org']);
            }
        });

        $this->put($this->emailUrl(), ['email' => 'gleichzeitig@example.org'])
            ->assertSessionHasErrors(['email' => 'Diese Adresse gehört in dieser Einschulung schon zu einer anderen Lehrperson.']);
        $this->assertSame('klp.6a@example.org', $this->teacher->refresh()->email);
        Mail::assertNotQueued(TeacherEmailChangedMail::class);
    }
}
