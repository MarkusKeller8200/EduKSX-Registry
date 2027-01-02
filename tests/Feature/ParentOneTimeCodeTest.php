<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\AccessController as ParentLoginController;
use App\Jobs\SendParentMail;
use App\Mail\ParentOneTimeCodeMail;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentSession;
use EduKSX\Core\Access\GuestAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Einmalcode je Anmeldung im Elternzugang (#322, EduKSX-Architektur RO21 a/b, Core-Rollenkonzept E103, Auflagen
 * 1278–1282). Nur erfundene Daten.
 */
final class ParentOneTimeCodeTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private const FAILED = 'Das hat nicht geklappt. Der Code passt nicht oder gilt nicht mehr. Bitte prüfen Sie den Code aus der E-Mail. Sie können auch einen neuen Code anfordern.';

    private string $token;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        ['token' => $this->token, 'code' => $this->code] = $this->prepareAccess();
    }

    private function access(): ParentAccess
    {
        return ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
    }

    /** Schritt 1 in frischer Sitzung. */
    private function stepOne(?string $code = null): TestResponse
    {
        $this->clearOneTimeCodeLimits();
        $this->post('/eltern', ['token' => $this->token])->assertRedirect('/eltern/code');

        return $this->post('/eltern/code', ['code' => $code ?? $this->code]);
    }

    public function test_papiercode_allein_oeffnet_keine_sitzung(): void
    {
        $this->stepOne()->assertRedirect('/eltern/einmalcode');
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        $this->assertNull($this->access()->last_used_at);

        $page = $this->get('/eltern/einmalcode')->assertOk();
        $page->assertInertia(fn (AssertableInertia $p) => $p->component('eltern/einmalcode')->where('maskedEmail', 'e…@eltern.example')->where('minutes', 10));
        foreach (['Zoë', 'Bärtschi', '6a', 'Erika', 'erika.elternteil'] as $value) {
            $this->assertStringNotContainsString($value, (string) json_encode($page->viewData('page')['props']));
        }
        $this->assertSame(self::FAILED, ParentLoginController::ONE_TIME_FAILED);
    }

    public function test_ablauf_mit_einmalcode_neue_sitzungs_id(): void
    {
        $this->stepOne()->assertRedirect('/eltern/einmalcode');
        $before = session()->getId();
        $this->post('/eltern/einmalcode', ['code' => strtolower($this->lastOneTimeCode())])->assertRedirect('/eltern/uebersicht');
        $this->assertNotSame($before, session()->getId());
        $this->assertNull(session(ParentSession::CHALLENGE));
        $this->get('/eltern/uebersicht')->assertOk();
        $access = $this->access();
        $this->assertNull($this->openOneTimeCode($access->guest_access_id));
        $this->assertNotNull($access->last_used_at);
        $this->assertTrue(DB::table('security_events')->where('action', 'login.succeeded')->pluck('details')->contains(fn ($d): bool => str_contains((string) $d, 'second_factor')));
    }

    public function test_einmalcode_gilt_nur_einmal_und_nur_zehn_minuten(): void
    {
        $this->stepOne();
        $code = $this->lastOneTimeCode();
        $this->post('/eltern/einmalcode', ['code' => $code])->assertRedirect('/eltern/uebersicht');
        // zweite Sitzung mit demselben Code: nach Schritt 1 neu, alter Code gilt nicht
        $this->flushSession();
        $this->stepOne();
        $this->post('/eltern/einmalcode', ['code' => $code])->assertSessionHasErrors(['code' => self::FAILED]);

        // abgelaufen
        $this->flushSession();
        $this->stepOne();
        $fresh = $this->lastOneTimeCode();
        $this->travel(11)->minutes();
        $this->get('/eltern/einmalcode')->assertRedirect('/eltern/code');
        $this->post('/eltern/einmalcode', ['code' => $fresh])->assertSessionHasErrors(['code' => self::FAILED]);
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
    }

    public function test_code_aus_dem_postfach_ohne_sitzung_aus_schritt_1_genuegt_nicht(): void
    {
        $this->stepOne();
        $code = $this->lastOneTimeCode();
        $token = session(ParentSession::TOKEN);
        // andere Sitzung mit Link, aber ohne Bestätigung aus Schritt 1
        $this->flushSession();
        $this->post('/eltern', ['token' => $this->token]);
        $this->post('/eltern/einmalcode', ['code' => $code])->assertSessionHasErrors(['code' => self::FAILED]);
        // fremde Bestätigung
        $this->withSession([ParentSession::TOKEN => $token, ParentSession::CHALLENGE => ['challenge' => GuestAccess::CHALLENGE_PREFIX.str_repeat('A', 43), 'at' => now()->getTimestamp(), 'masked' => '']]);
        $this->post('/eltern/einmalcode', ['code' => $code])->assertSessionHasErrors(['code' => self::FAILED]);
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        // ohne passende Bestätigung gelingt kein Versuch, darum zählt er auch nicht: Wer nur den Link hat, sperrt niemanden aus
        $this->assertSame(0, $this->access()->failed_attempts);
    }

    public function test_beide_schritte_zaehlen_auf_dieselbe_sperre_schritt_1_setzt_nicht_zurueck(): void
    {
        $this->stepOne($this->otherPaperCode());
        $this->assertSame(1, $this->access()->failed_attempts);
        // Schritt 1 richtig: Zähler bleibt
        $this->stepOne()->assertRedirect('/eltern/einmalcode');
        $this->assertSame(1, $this->access()->failed_attempts);
        // falscher Einmalcode zählt mit; nach 3 Versuchen ist der Code ungültig
        $right = $this->lastOneTimeCode();
        for ($i = 0; $i < 3; $i++) {
            $this->post('/eltern/einmalcode', ['code' => $right === 'AAAAAAAA' ? 'BBBBBBBB' : 'AAAAAAAA'])->assertSessionHasErrors(['code' => self::FAILED]);
        }
        $this->assertSame(4, $this->access()->failed_attempts);
        $this->assertNull($this->openOneTimeCode($this->access()->guest_access_id));
        $this->post('/eltern/einmalcode', ['code' => $right])->assertSessionHasErrors(['code' => self::FAILED]);
        // Tippfehler (falsche Länge) zählt nicht
        $this->post('/eltern/einmalcode', ['code' => 'ABC'])->assertSessionHasErrors('code');
        $this->assertSame(5, $this->access()->failed_attempts);

        // bis zur Sperre; danach hilft auch der richtige Ablauf nicht (IP-Grenze 10 je Minute: Zeit vorstellen)
        $this->travel(61)->seconds();
        for ($i = 5; $i < 10; $i++) {
            $this->clearOneTimeCodeLimits();
            $this->stepOne($this->otherPaperCode());
        }
        $access = $this->access();
        $this->assertNotNull($access->locked_at);
        $this->assertNotNull(DB::table('guest_accesses')->where('id', $access->guest_access_id)->value('locked_at'));
        $this->travel(61)->seconds();
        $this->stepOne()->assertSessionHasErrors(['code' => ParentLoginController::FAILED]);
        $this->assertTrue(DB::table('security_events')->where('action', 'login.failed')->pluck('details')->contains(fn ($d): bool => str_contains(str_replace(' ', '', (string) $d), '"step":2')));
    }

    public function test_unbestaetigte_adresse_gleiche_antwort_kein_versand(): void
    {
        $this->mother->forceFill(['email' => 'andere.adresse@eltern.example'])->save();
        $sent = Mail::sent(ParentOneTimeCodeMail::class)->count();
        $this->stepOne()->assertSessionHasErrors(['code' => ParentLoginController::FAILED]);
        $this->assertSame($sent, Mail::sent(ParentOneTimeCodeMail::class)->count());
        $this->assertNull($this->openOneTimeCode($this->access()->guest_access_id));
    }

    public function test_fremde_versuche_ohne_bestaetigung_entwerten_den_code_nicht(): void
    {
        $this->stepOne();
        $code = $this->lastOneTimeCode();
        $own = [ParentSession::TOKEN => session(ParentSession::TOKEN), ParentSession::CHALLENGE => session(ParentSession::CHALLENGE)];
        // jemand mit dem Link, aber ohne Sitzung aus Schritt 1
        $this->flushSession();
        $this->post('/eltern', ['token' => $this->token]);
        for ($i = 0; $i < 3; $i++) {
            $this->post('/eltern/einmalcode', ['code' => 'AAAAAAAA'])->assertSessionHasErrors('code');
        }
        $this->assertSame(0, (int) $this->openOneTimeCode($this->access()->guest_access_id)?->attempts);
        // die Eltern in ihrer Sitzung kommen weiter an
        $this->withSession($own);
        $this->post('/eltern/einmalcode', ['code' => $code])->assertRedirect('/eltern/uebersicht');
    }

    public function test_keine_zustellung_kein_einmalcode_gleiche_antwort(): void
    {
        $this->mother->forceFill(['no_delivery_at' => now()])->save();
        $this->stepOne()->assertSessionHasErrors(['code' => ParentLoginController::FAILED]);
        Mail::assertNotSent(ParentOneTimeCodeMail::class);
        $this->assertNull($this->openOneTimeCode($this->access()->guest_access_id));
    }

    public function test_einmalcode_nie_im_auftrag(): void
    {
        Queue::fake();
        $this->stepOne()->assertRedirect('/eltern/einmalcode');
        Queue::assertPushed(SendParentMail::class, function (SendParentMail $job): bool {
            $code = $this->openOneTimeCode($this->access()->guest_access_id);
            $this->assertSame(SendParentMail::ONE_TIME_CODE, $job->type);
            // nur die Referenz auf den Eintrag im Core; der Code entsteht erst beim Senden
            $this->assertSame($code?->id, $job->token);

            return true;
        });
    }

    public function test_auftrag_nach_ablauf_oder_mit_neuerer_bestaetigung_sendet_nichts(): void
    {
        Queue::fake();
        $this->stepOne();
        $access = $this->access();
        $old = (string) $this->openOneTimeCode($access->guest_access_id)?->id;
        $dispatch = EmailDispatch::query()->where('message_type', SendParentMail::ONE_TIME_CODE)->latest('created_at')->firstOrFail();
        $this->travel(11)->minutes();
        (new SendParentMail($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::ONE_TIME_CODE, $old))->handle();
        $this->assertSame('skipped_stale', $dispatch->refresh()->error_code);
        Mail::assertNotSent(ParentOneTimeCodeMail::class);
    }

    public function test_einmalcode_mail_ohne_personendaten(): void
    {
        $this->stepOne();
        $mail = Mail::sent(ParentOneTimeCodeMail::class)->last();
        $this->assertInstanceOf(ParentOneTimeCodeMail::class, $mail);
        $this->assertTrue($mail->hasTo('erika.elternteil@eltern.example'));
        $rendered = $mail->render();
        $subject = (string) $mail->envelope()->subject;
        $this->assertStringContainsString($mail->code, $rendered);
        $this->assertStringNotContainsString($mail->code, $subject);
        $this->assertStringNotContainsString(str_replace(' ', '', $mail->code), $subject);
        foreach (['Zoë', 'Bärtschi', '6a', '/eltern', $this->code] as $value) {
            $this->assertStringNotContainsString($value, $rendered.$subject, $value);
        }
        $this->assertStringContainsString('fragt Sie nie', $rendered);
        $dispatch = EmailDispatch::query()->where('message_type', SendParentMail::ONE_TIME_CODE)->sole();
        $this->assertSame('e…@eltern.example', $dispatch->recipient_email);

        // weder Protokolle noch Datenbank noch Sitzung enthalten den Einmalcode
        $plain = str_replace(' ', '', $mail->code);
        $all = DB::table('security_events')->get()->toJson(JSON_UNESCAPED_UNICODE)
            .DB::table('data_changes')->get()->toJson(JSON_UNESCAPED_UNICODE)
            .DB::table('email_dispatches')->get()->toJson(JSON_UNESCAPED_UNICODE)
            .DB::table('parent_accesses')->get()->toJson(JSON_UNESCAPED_UNICODE)
            .DB::table('guest_access_codes')->get()->toJson(JSON_UNESCAPED_UNICODE)
            .json_encode(session()->all());
        $this->assertStringNotContainsString($plain, $all);
        $this->assertTrue(DB::table('security_events')->where('action', 'parent_access.one_time_code_issued')->exists());
    }

    public function test_drosselung_je_zugang(): void
    {
        $this->stepOne()->assertRedirect('/eltern/einmalcode');
        // ohne Aufheben der Drosselung: kein zweiter Code in derselben Minute, der erste gilt weiter, auch nach erneutem Öffnen des Links
        $this->post('/eltern', ['token' => $this->token])->assertRedirect('/eltern/code');
        $this->post('/eltern/code', ['code' => $this->code])->assertRedirect('/eltern/einmalcode')->assertSessionHas('status')->assertSessionHasNoErrors();
        $this->assertSame(1, Mail::sent(ParentOneTimeCodeMail::class)->count());
        // in einer anderen Sitzung: Hinweis zum Warten, kein Fehler am Code
        $this->flushSession();
        $this->post('/eltern', ['token' => $this->token])->assertRedirect('/eltern/code');
        $this->post('/eltern/code', ['code' => $this->code])->assertSessionHasErrors('wait')->assertSessionDoesntHaveErrors('code');
        $this->travel(61)->seconds();
        $this->post('/eltern/code', ['code' => $this->code])->assertRedirect('/eltern/einmalcode');
        $this->assertSame(2, Mail::sent(ParentOneTimeCodeMail::class)->count());
    }

    public function test_nach_drei_falschen_codes_kein_verweis_auf_den_verbrauchten_code(): void
    {
        $this->stepOne()->assertRedirect('/eltern/einmalcode');
        foreach (range(1, 3) as $_) {
            $this->post('/eltern/einmalcode', ['code' => 'AAAAAAAA'])->assertSessionHasErrors('code');
        }
        // der erste Code ist verbraucht: warten statt «Der Code ist schon unterwegs»
        $this->post('/eltern', ['token' => $this->token]);
        $this->post('/eltern/code', ['code' => $this->code])->assertSessionHasErrors('wait');
    }

    public function test_widerruf_neuer_code_und_aufraeumen_leeren_den_einmalcode(): void
    {
        $this->stepOne();
        $code = $this->lastOneTimeCode();
        app(ParentAccessService::class)->issueCode($this->mother, true);
        $this->assertNull($this->openOneTimeCode($this->access()->guest_access_id));
        $this->post('/eltern/einmalcode', ['code' => $code])->assertSessionHasErrors(['code' => self::FAILED]);

        $this->flushSession();
        $this->clearOneTimeCodeLimits();
        $this->stepOne((string) $this->newPaperCode());
        $guest = $this->access()->guest_access_id;
        $code = $this->lastOneTimeCode();
        app(ParentAccessService::class)->revoke($this->access());
        $this->assertNull($this->access()->guest_access_id);
        $this->assertNotNull(DB::table('guest_accesses')->where('id', $guest)->value('revoked_at'));
        $this->post('/eltern/einmalcode', ['code' => $code])->assertSessionHasErrors(['code' => self::FAILED]);
    }

    private function newPaperCode(): string
    {
        $this->travel(2)->minutes();

        return $this->code = app(ParentAccessService::class)->issueCode($this->mother, true);
    }

    private function otherPaperCode(): string
    {
        do {
            $other = self::paperCode();
        } while ($other === $this->code);

        return $other;
    }
}
