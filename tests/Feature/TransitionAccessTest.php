<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Middleware\HandleInertiaRequests;
use App\Mail\InvitationMail;
use App\Mail\OneTimeCodeMail;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Transition\Access\InvitationService;
use App\Transition\Access\OneTimeCodes;
use EduKSX\Core\Access\GuestSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Einladung und Zugang der Primar-Klassenlehrperson (Stories C1–C3, Konzept §3, Auflagen 4, 5, 7, 9). Erfundene Daten.
 */
final class TransitionAccessTest extends TestCase
{
    use RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
    }

    public function test_einladung_durch_die_verwaltung_ohne_kindernamen(): void
    {
        $this->signIn('editor');

        $this->post('/verwaltung/klassen/'.$this->class->id.'/einladungen', ['teacher_id' => $this->teacher->id])->assertRedirect();

        Mail::assertSent(InvitationMail::class, function (InvitationMail $mail): bool {
            $this->assertTrue($mail->hasTo('klp.6a@example.org'));
            $this->assertStringContainsString('6a', $mail->envelope()->subject ?? '');
            $mail->assertSeeInText('/uebertritt#t=eduksx_ga_');
            $mail->assertDontSeeInText('Bärtschi');
            $mail->assertDontSeeInText('Zoë');
            $mail->assertDontSeeInText('Testerin');

            return true;
        });
        $dispatch = EmailDispatch::query()->firstOrFail();
        $this->assertSame('sent', $dispatch->status);
        $this->assertSame('access_link', $dispatch->message_type);
        $this->assertSame('link_sent', $this->class->refresh()->status->value);
        // nur der Hash des Tokens ist gespeichert
        $link = AccessLink::query()->firstOrFail();
        $this->assertSame(64, strlen($link->token_hash));
        $this->assertTrue(DB::table('security_events')->where('action', 'invitation.sent')->exists());
    }

    public function test_einladung_nur_bei_offener_runde_und_mit_recht(): void
    {
        $this->signIn('reader');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/einladungen', ['teacher_id' => $this->teacher->id])->assertForbidden();

        $this->round->forceFill(['status' => 'draft'])->save();
        $this->signIn('editor');
        $this->post('/verwaltung/klassen/'.$this->class->id.'/einladungen', ['teacher_id' => $this->teacher->id])
            ->assertSessionHasErrors('teacher_id');
        Mail::assertNothingSent();
    }

    public function test_neu_senden_macht_den_alten_link_ungueltig(): void
    {
        $old = $this->inviteTeacher();
        $this->inviteTeacher();

        $this->post('/uebertritt/einladung', ['token' => $old])->assertSessionHasErrors('token');
        $this->assertSame(1, AccessLink::query()->whereNull('revoked_at')->count());
    }

    public function test_anmeldung_mit_link_und_code(): void
    {
        $token = $this->inviteTeacher();

        // Startseite ohne Personendaten
        $start = $this->get('/uebertritt')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('uebertritt/start'));
        $this->assertStringNotContainsString('Bärtschi', (string) $start->getContent());

        $this->post('/uebertritt/einladung', ['token' => $token])->assertRedirect('/uebertritt/code');
        $code = $this->get('/uebertritt/code')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/code')
            ->where('className', '6a')
            ->where('maskedEmail', 'k…@example.org'));
        $this->assertStringNotContainsString('Bärtschi', (string) $code->getContent());
        // vor dem Code keine Klasse
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');

        $plain = $this->requestCode();
        Mail::assertSent(OneTimeCodeMail::class, function (OneTimeCodeMail $mail) use ($plain): bool {
            $this->assertStringNotContainsString($plain, $mail->envelope()->subject ?? '');
            $mail->assertSeeInText($plain);
            $mail->assertDontSeeInText('http');
            $mail->assertDontSeeInText('6a');

            return true;
        });
        $this->assertNotSame($plain, DB::table('guest_access_codes')->value('code_hash'));

        $this->post('/uebertritt/code', ['code' => $plain === 'AAAAAAAA' ? 'BBBBBBBB' : 'AAAAAAAA'])->assertSessionHasErrors('code');
        $this->post('/uebertritt/code', ['code' => $plain])->assertRedirect('/uebertritt/uebersicht');

        $this->get('/uebertritt/uebersicht')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/uebersicht')
            ->has('students', 2));
        $this->assertTrue(DB::table('security_events')->where('action', 'login.succeeded')->where('actor_type', 'access_link')->exists());
    }

    /** Im Netz einer Schule melden sich viele Lehrpersonen über dieselbe Adresse an: Erfolgreiche Codes zählen nicht. */
    public function test_nur_fehlversuche_zaehlen_gegen_die_grenze_je_netz(): void
    {
        $token = $this->inviteTeacher();
        $this->post('/uebertritt/einladung', ['token' => $token]);
        for ($i = 0; $i < 9; $i++) {
            $this->post('/uebertritt/code', ['code' => 'ZZZZZZZZ']);
        }
        // zehnter Versuch richtig: zählt nicht, der nächste Fehlversuch ist noch der zehnte
        $this->post('/uebertritt/code', ['code' => $this->requestCode()])->assertRedirect('/uebertritt/uebersicht');
        $this->post('/uebertritt/code', ['code' => 'ZZZZZZZZ'])->assertSessionHasErrors(['code' => 'Der Code stimmt nicht oder ist abgelaufen. Prüfen Sie die Zeichen oder fordern Sie einen neuen Code an.']);
        $this->post('/uebertritt/code', ['code' => 'ZZZZZZZZ'])->assertSessionHasErrors(['code' => 'Zu viele Versuche. Bitte warten Sie eine Minute.']);
    }

    public function test_nur_die_eigene_klasse(): void
    {
        $this->signInTeacher();

        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk();
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id)->assertNotFound();
        $this->put('/uebertritt/kinder/'.$this->foreignStudent->id, [])->assertNotFound();
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id.'/formular.pdf')->assertNotFound();
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id.'/rueckseite')->assertNotFound();
        $this->put('/uebertritt/kinder/'.$this->foreignStudent->id.'/rueckseite', ['complete' => true])->assertNotFound();
        $this->get('/uebertritt/kinder/'.$this->foreignStudent->id.'/rueckseite.pdf')->assertNotFound();
        $this->post('/uebertritt/kinder/'.$this->foreignStudent->id.'/abschliessen')->assertNotFound();
    }

    public function test_sitzung_endet_nach_vier_stunden(): void
    {
        $this->signInTeacher();
        for ($i = 0; $i < 8; $i++) {
            $this->travel(28)->minutes();
            $this->get('/uebertritt/uebersicht')->assertOk();
        }

        $this->travel(20)->minutes();
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
    }

    public function test_widerruf_und_sperre_beenden_die_laufende_sitzung(): void
    {
        $link = $this->signInTeacher();
        $this->get('/uebertritt/uebersicht')->assertOk();

        $link->forceFill(['locked_at' => now()])->save();
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');

        $link = $this->signInTeacher();
        app(InvitationService::class)->revoke($link);
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertRedirect('/uebertritt');
    }

    public function test_startseite_leitet_nicht_um_und_neuer_link_beendet_sitzung(): void
    {
        $this->signInTeacher();
        // keine serverseitige Umleitung, damit ein Token im Fragment nicht in der Adresszeile bleibt
        $this->get('/uebertritt')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/start')
            ->where('signedIn', true));

        $otherClass = TransitionClass::factory()->create(['transition_round_id' => $this->round->id, 'name' => '6c']);
        $otherTeacher = TransitionTeacher::factory()->create(['transition_round_id' => $this->round->id]);
        TransitionClassTeacher::factory()->create(['transition_class_id' => $otherClass->id, 'transition_teacher_id' => $otherTeacher->id]);
        app(InvitationService::class)->issue($otherClass, $otherTeacher);
        $token = null;
        Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) use (&$token, $otherTeacher): bool {
            if ($mail->hasTo($otherTeacher->email)) {
                $token = substr($mail->link, (int) strpos($mail->link, '#t=') + 3);
            }

            return true;
        });

        $this->post('/uebertritt/einladung', ['token' => (string) $token])->assertRedirect('/uebertritt/code');
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
    }

    public function test_ungueltige_links_erhalten_dieselbe_meldung(): void
    {
        $token = $this->inviteTeacher();
        $message = 'Dieser Link ist nicht mehr gültig. Bitte melden Sie sich bei der Verwaltung der Sekundarschule.';

        $this->post('/uebertritt/einladung', ['token' => 'eduksx_ga_'.str_repeat('x', 43)])->assertSessionHasErrors(['token' => $message]);
        AccessLink::query()->update(['revoked_at' => now()]);
        $this->post('/uebertritt/einladung', ['token' => $token])->assertSessionHasErrors(['token' => $message]);
    }

    public function test_alte_sitzung_gilt_nach_an_und_abmelden_nicht_weiter(): void
    {
        $token = $this->inviteTeacher();
        $handler = session()->driver()->getHandler();
        $this->post('/uebertritt/einladung', ['token' => $token]);
        $code = $this->requestCode();
        $before = session()->getId();
        $this->assertNotSame('', $handler->read($before));

        $this->withCookie(session()->getName(), $before)->post('/uebertritt/code', ['code' => $code])->assertRedirect('/uebertritt/uebersicht');
        $signedIn = session()->getId();
        $this->assertNotSame($before, $signedIn);
        $this->assertSame('', $handler->read($before), 'Datensatz vor dem Code gelöscht');
        $this->assertNotSame('', $handler->read($signedIn));

        $this->withCookie(session()->getName(), $signedIn)->post('/uebertritt/abmelden')->assertRedirect('/uebertritt');
        $this->assertNotSame($signedIn, session()->getId());
        $this->assertSame('', $handler->read($signedIn), 'Datensatz der Klassenlehrperson gelöscht');
    }

    public function test_code_gilt_einmal_und_zehn_minuten(): void
    {
        $token = $this->inviteTeacher();
        $this->post('/uebertritt/einladung', ['token' => $token]);
        $code = $this->requestCode();

        $this->travel(11)->minutes();
        $this->post('/uebertritt/code', ['code' => $code])->assertSessionHasErrors('code');

        $this->travel(2)->minutes();
        $fresh = $this->requestCode();
        $this->post('/uebertritt/code', ['code' => $fresh])->assertRedirect('/uebertritt/uebersicht');
        $this->post('/uebertritt/abmelden')->assertRedirect('/uebertritt');

        $this->post('/uebertritt/einladung', ['token' => $token]);
        $this->post('/uebertritt/code', ['code' => $fresh])->assertSessionHasErrors('code');
    }

    public function test_sperre_nach_zehn_fehlversuchen_und_entsperren(): void
    {
        $token = $this->inviteTeacher();
        $this->post('/uebertritt/einladung', ['token' => $token]);
        for ($i = 1; $i <= 10; $i++) {
            $this->travel(7)->seconds();
            if ($i % 5 === 1) {
                // höchstens 5 Versuche je Code
                $this->travel(61)->seconds();
                $this->requestCode();
            }
            $response = $this->post('/uebertritt/code', ['code' => 'ZZZZZZZZ']);
        }
        $response->assertRedirect('/uebertritt');
        $link = AccessLink::query()->firstOrFail();
        $this->assertNotNull($link->locked_at);
        $this->assertTrue(DB::table('security_events')->where('action', 'invitation.locked')->exists());
        $this->post('/uebertritt/einladung', ['token' => $token])->assertSessionHasErrors('token');

        $this->signIn('editor');
        $this->post('/verwaltung/zugaenge/'.$link->id.'/entsperren')->assertRedirect();
        $this->assertNull($link->refresh()->locked_at);
        $this->post('/uebertritt/einladung', ['token' => $token])->assertRedirect('/uebertritt/code');
    }

    /** #440, Auflage 1976: wie bei den Eltern und im Core */
    public function test_erfolg_setzt_die_fehlversuche_zurueck_und_ein_code_oeffnet_nur_eine_sitzung(): void
    {
        $token = $this->inviteTeacher();
        $codes = new OneTimeCodes;
        $stale = AccessLink::query()->firstOrFail();
        $second = AccessLink::query()->firstOrFail();
        $send = function () use ($codes, $token): array {
            $sent = $codes->send(AccessLink::query()->firstOrFail(), $token);
            $this->assertSame(OneTimeCodes::SENT, $sent['result']);
            $mail = Mail::sent(OneTimeCodeMail::class)->last();
            $this->assertInstanceOf(OneTimeCodeMail::class, $mail);

            return [$mail->code, $sent['challenge']];
        };
        [$code, $challenge] = $send();
        // zwei gleichzeitig gelesene Stände: kein Fehlversuch geht verloren
        $this->assertSame(OneTimeCodes::WRONG, $codes->verify($stale, $token, 'ZZZZZZZZ', $challenge));
        $this->assertSame(OneTimeCodes::WRONG, $codes->verify($second, $token, 'ZZZZZZZZ', $challenge));
        $this->assertSame(2, AccessLink::query()->value('failed_code_attempts'));
        // der richtige Code ohne die Bestätigung aus der eigenen Sitzung öffnet nichts und zählt nicht
        $this->assertSame(OneTimeCodes::WRONG, $codes->verify($second, $token, $code, null));
        $this->assertSame(2, AccessLink::query()->value('failed_code_attempts'));

        $session = $codes->verify($second, $token, $code, $challenge);
        $this->assertInstanceOf(GuestSession::class, $session);
        $this->assertSame($second->refresh()->guest_access_id, $session->accessId);
        $this->assertSame(0, AccessLink::query()->value('failed_code_attempts'));
        $this->assertSame(OneTimeCodes::WRONG, $codes->verify($stale, $token, $code, $challenge));

        // inzwischen gesperrt oder widerrufen: Auch der richtige Code öffnet nichts
        foreach (['locked_at', 'revoked_at'] as $column) {
            AccessLink::query()->firstOrFail()->forceFill(['locked_at' => null, 'revoked_at' => null])->save();
            $this->travel(2)->minutes();
            [$next, $challenge] = $send();
            $fresh = AccessLink::query()->firstOrFail();
            AccessLink::query()->firstOrFail()->forceFill([$column => now()])->save();
            $this->assertSame(OneTimeCodes::LOCKED, $codes->verify($fresh, $token, $next, $challenge), $column);
            $this->assertSame(1, DB::table('guest_access_sessions')->count(), $column);
        }
    }

    public function test_hoechstens_zehn_codes_am_tag(): void
    {
        $this->post('/uebertritt/einladung', ['token' => $this->inviteTeacher()]);
        for ($i = 0; $i < 10; $i++) {
            $this->post('/uebertritt/code/senden')->assertSessionHasNoErrors();
            $this->travel(61)->seconds();
        }
        $this->post('/uebertritt/code/senden')->assertSessionHasErrors('code');
        Mail::assertSent(OneTimeCodeMail::class, 10);
    }

    /** Seitenwechsel von Inertia ohne Referrer: back() führt zur gezeigten Seite, nicht zur zuletzt ganz geladenen. */
    public function test_nach_dem_code_bleibt_das_feld_fuer_den_code_offen(): void
    {
        $token = $this->inviteTeacher();
        $this->get('/uebertritt')->assertOk();
        $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];
        $this->post('/uebertritt/einladung', ['token' => $token], $inertia)->assertRedirect('/uebertritt/code');
        $version = (string) app(HandleInertiaRequests::class)->version(request());
        $this->get('/uebertritt/code', [...$inertia, 'X-Inertia-Version' => $version])->assertOk();

        $this->post('/uebertritt/code/senden', [], $inertia)->assertSessionHasNoErrors()->assertRedirect('/uebertritt/code');
    }

    public function test_neuer_code_fruehestens_nach_einer_minute(): void
    {
        $this->post('/uebertritt/einladung', ['token' => $this->inviteTeacher()]);
        $this->post('/uebertritt/code/senden')->assertSessionHasNoErrors();
        $this->post('/uebertritt/code/senden')->assertSessionHasErrors('code');
    }

    public function test_sitzung_endet_nach_30_minuten_leerlauf(): void
    {
        $this->signInTeacher();
        $this->get('/uebertritt/uebersicht')->assertOk();

        $this->travel(31)->minutes();
        $this->get('/uebertritt/uebersicht')->assertRedirect('/uebertritt');
        $this->assertTrue(DB::table('security_events')->where('action', 'session.expired')->exists());
    }

    public function test_kopfzeilen_und_referrer(): void
    {
        $response = $this->get('/uebertritt')->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('<meta name="referrer" content="no-referrer">', (string) $response->getContent());
    }

    public function test_token_und_code_nicht_in_protokollen(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'registry-log-');
        $this->assertIsString($file);
        config(['logging.default' => 'single', 'logging.channels.single.path' => $file]);

        $token = $this->inviteTeacher();
        $this->post('/uebertritt/einladung', ['token' => $token]);
        $code = $this->requestCode();
        $this->post('/uebertritt/code', ['code' => $code]);
        $this->get('/uebertritt/kinder/'.$this->student->id)->assertOk();

        $log = (string) file_get_contents($file);
        @unlink($file);
        $this->assertStringNotContainsString($token, $log);
        $this->assertStringNotContainsString(substr($token, 13), $log);
        $this->assertStringNotContainsString('Bärtschi', $log);
        foreach (['security_events', 'email_dispatches', 'data_changes'] as $table) {
            foreach (DB::table($table)->get() as $row) {
                $json = (string) json_encode($row, JSON_UNESCAPED_UNICODE);
                $this->assertStringNotContainsString(substr($token, 13), $json, $table);
                $this->assertStringNotContainsString('"'.$code.'"', $json, $table);
            }
        }
        // AHV-Nummer nie im Protokoll
        $this->assertStringNotContainsString((string) TransitionStudent::query()->findOrFail($this->student->id)->social_security_number, $log);
    }

    public function test_leitfaden_nur_nach_anmeldung(): void
    {
        // #152: Ausführlicher Leitfaden für die KLP nur mit Link und Code, Kontakt aus den Einstellungen
        $this->get('/uebertritt/leitfaden')->assertRedirect();

        $this->signInTeacher();
        $this->withoutVite()->get('/uebertritt/leitfaden')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/leitfaden')
            ->hasAll(['school.name', 'school.email'])
            ->missing('school.requests_address'));
    }

    public function test_leitfaden_zeigt_die_termine_der_eigenen_einschulung_ohne_angaben_zu_kindern(): void
    {
        // #685, Auflage 1881: dieselben Termine wie auf der Seite «Terminplan», nur aus der Positivliste, nie interne Hinweise
        $year = $this->round->school_year_start;
        $this->round->forceFill([
            'assessment_due_on' => $year.'-03-02', 'second_talk_report_due_on' => $year.'-01-29',
            'schedule_notes' => ['assessment_due_on' => 'Interner Hinweis'],
        ])->save();
        $this->signInTeacher();
        $schedule = null;
        $this->withoutVite()->get('/uebertritt/terminplan')->assertInertia(function (AssertableInertia $page) use (&$schedule): void {
            $schedule = $page->toArray()['props']['entries'];
        });

        $response = $this->get('/uebertritt/leitfaden')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('round', $this->round->name)
            ->where('entries', $schedule)
            ->missing('students'));
        $this->assertContains('assessment_due_on', array_column($schedule, 'key'));
        $this->assertNotContains('second_talk_report_due_on', array_column($schedule, 'key'));
        foreach (['Interner Hinweis', 'Bärtschi', $this->student->id] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, (string) $response->getContent());
        }
    }

    /** Wie im Register der Benutzerverwaltung (#1051, Auflage 1602): frische Bestätigung, gilt 60 Minuten */
    public function test_widerrufen_und_entsperren_verlangen_den_zweiten_faktor_frisch(): void
    {
        $this->inviteTeacher();
        $link = AccessLink::query()->sole();
        $link->forceFill(['locked_at' => now()])->save();
        $this->signIn('secretariat');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(61)->getTimestamp()]);
        foreach (['entsperren', 'widerrufen'] as $action) {
            $this->post('/verwaltung/zugaenge/'.$link->id.'/'.$action, [], ['X-Inertia' => 'true'])->assertStatus(423);
        }
        $this->assertSame([false, true], [$link->refresh()->locked_at === null, $link->revoked_at === null]);

        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(59)->getTimestamp()]);
        $this->post('/verwaltung/zugaenge/'.$link->id.'/widerrufen')->assertRedirect();
        $this->assertNotNull($link->refresh()->revoked_at);
    }
}
