<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\AccessController as ParentLoginController;
use App\Http\Controllers\Eltern\OverviewController;
use App\Jobs\SendParentMail;
use App\Mail\MailGroup;
use App\Mail\ParentAccessMail;
use App\Mail\ParentConfirmMail;
use App\Models\ConversationAppointment;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\SendingSchool;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentCode;
use App\Transition\Parents\Letter\ParentLetterPdf;
use App\Transition\Process\NotEnteringService;
use App\Transition\RestoreHold;
use App\Transition\RoundStatus;
use EduKSX\Core\Access\GuestAccess;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\ParentOneTimeCodes;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Elternzugang ohne Konto (#224 E1a–E1c, Entscheid U55, Auflagen 730–750): Schalter, Bestätigung der Adresse, Link und
 * Papiercode, gleiche Meldung für alle Fehler, Sperre, Widerruf, Sitzung, Mails und Protokoll ohne Personendaten,
 * Prop-Allowlist, Rechte (eigene Klasse, Verwaltung) und Löschen. Nur erfundene Daten, Adressen auf .example.
 */
final class ParentAccessTest extends TestCase
{
    use ParentOneTimeCodes, RefreshDatabase, TransitionFixtures;

    private const FAILED = 'Das hat nicht geklappt. Der Code passt nicht, oder der Zugang gilt nicht mehr. Bitte prüfen Sie den Code und versuchen Sie es nochmals. Hilfe erhalten Sie bei der Klassenlehrperson, nach dem Übertritt bei der Sekundarschule.';

    private TransitionGuardian $mother;

    private TransitionGuardian $father;

    private TransitionGuardian $foreignGuardian;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.parents.enabled' => true]);
        $this->createClassWithStudents();
        $this->mother = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example', 'mobile_phone' => '+41 79 000 00 01']);
        $this->father = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father', 'last_name' => 'Vaterteil', 'first_name' => 'Emil', 'email' => 'emil.vaterteil@eltern.example']);
        $this->foreignGuardian = TransitionGuardian::factory()->create(['transition_student_id' => $this->foreignStudent->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Fremd', 'first_name' => 'Frida', 'email' => 'frida.fremd@eltern.example']);
    }

    // ── Hilfen ───────────────────────────────────────────────────────────────────────────────────────────────────────

    private static function token(string $link): string
    {
        return substr($link, (int) strpos($link, '#t=') + 3);
    }

    private function lastConfirmToken(): string
    {
        $mail = Mail::sent(ParentConfirmMail::class)->last();
        $this->assertInstanceOf(ParentConfirmMail::class, $mail);

        return self::token($mail->link);
    }

    private function lastLinkToken(): string
    {
        $mail = Mail::sent(ParentAccessMail::class)->last();
        $this->assertInstanceOf(ParentAccessMail::class, $mail);

        return self::token($mail->link);
    }

    /** Adresse bestätigen, Code drucken, Link senden (über die Dienste); gibt Token und Code zurück. */
    private function prepare(?TransitionGuardian $guardian = null): array
    {
        $guardian ??= $this->mother;
        app(EmailConfirmations::class)->request($guardian);
        $this->assertTrue(app(EmailConfirmations::class)->confirm($this->lastConfirmToken()));
        $this->travel(2)->minutes();
        $code = app(ParentAccessService::class)->issueCode($guardian, false);
        app(ParentAccessService::class)->sendLink($guardian);

        return ['token' => $this->lastLinkToken(), 'code' => $code];
    }

    private function login(string $token, string $code): TestResponse
    {
        $this->clearOneTimeCodeLimits();
        $this->post('/eltern', ['token' => $token])->assertRedirect('/eltern/code');

        // Schritt 2 (#322): bei Erfolg von Schritt 1 gleich den Einmalcode aus der Mail eingeben
        return $this->finishParentLogin($this->post('/eltern/code', ['code' => $code]));
    }

    /** Anderer gültiger Code (stimmt im Format, passt aber nicht). */
    private static function otherCode(string $code): string
    {
        do {
            $other = self::paperCode();
        } while ($other === $code);

        return $other;
    }

    // ── Schalter ─────────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_schalter_aus_alle_adressen_404_kein_menue_keine_props(): void
    {
        $this->assertFalse((bool) env('REGISTRY_PARENT_ACCESS', false), 'Vorgabe aus');
        config(['registry.parents.enabled' => false]);
        $this->assertFalse(ParentAccessService::enabled());

        foreach (['/eltern', '/eltern/code', '/eltern/adresse', '/eltern/abgemeldet', '/eltern/uebersicht', '/eltern/irgendwas'] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post('/eltern', ['token' => 'eduksx_ga_x'])->assertNotFound();
        $this->post('/eltern/code', ['code' => 'ABCDE-FGHJK-MNP'])->assertNotFound();
        $this->post('/eltern/adresse', ['token' => 'registry_pec_x'])->assertNotFound();
        $this->post('/eltern/abmelden')->assertNotFound();

        $this->signInTeacher();
        $this->get('/uebertritt/eltern')->assertNotFound();
        foreach (['bestaetigung', 'zugang', 'brief', 'widerruf', 'widerruf-aufheben', 'kein-zugang'] as $action) {
            $this->post('/uebertritt/eltern/'.$this->mother->id.'/'.$action)->assertNotFound();
        }
        $this->get('/uebertritt/uebersicht')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->missing('parentAccess'));
        $this->assertSame(0, ParentAccess::query()->count());
        Mail::assertNotSent(ParentConfirmMail::class);
        Mail::assertNotSent(ParentAccessMail::class);

        $this->flushSession();
        $this->signIn('secretariat');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternzugaenge')->assertNotFound();
        $this->get('/verwaltung/einschulung/elternzugaenge')->assertNotFound();
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.can', fn ($can): bool => $can['parent_access.write'] === false));
    }

    public function test_schalter_an_menue_fuer_klp_und_verwaltung(): void
    {
        $this->signInTeacher();
        $this->get('/uebertritt/uebersicht')->assertInertia(fn (AssertableInertia $page) => $page->where('parentAccess', true));
        $this->get('/uebertritt/eltern')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('uebertritt/eltern')
            ->where('students.0.family_name', 'Bärtschi')
            ->where('students.0.guardians.0.state', 'unconfirmed')
            ->where('students.0.guardians.0.masked_email', 'e…@eltern.example')
            ->has('students', 2));

        $this->flushSession();
        $this->signIn('secretariat');
        $this->get('/verwaltung/einschulungen')->assertInertia(fn (AssertableInertia $page) => $page->where('auth.can', fn ($can): bool => $can['parent_access.write'] === true));
        $this->get('/verwaltung/einschulung/elternzugaenge')->assertRedirect('/verwaltung/einschulungen/'.$this->round->id.'/elternzugaenge');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternzugaenge')->assertOk();
        // nicht für editor (Auflage 742)
        $this->flushSession();
        $this->signIn('editor');
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternzugaenge')->assertForbidden();
    }

    // ── E1a Bestätigung ──────────────────────────────────────────────────────────────────────────────────────────────

    public function test_bestaetigung_erst_per_knopf_und_adressaenderung_macht_unbestaetigt(): void
    {
        $this->signInTeacher();
        $this->post('/uebertritt/eltern/'.$this->mother->id.'/bestaetigung')->assertRedirect()->assertSessionHasNoErrors();
        $token = $this->lastConfirmToken();
        $this->assertStringStartsWith('registry_pec_', $token);
        $access = ParentAccess::query()->sole();
        $this->assertNull($access->email_confirmed_at);

        // Öffnen der Seite bestätigt nichts (Linkprüfer)
        $this->flushSession();
        $this->get('/eltern/adresse')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('eltern/adresse'));
        $this->assertNull($access->refresh()->email_confirmed_at);
        // falsches Token: gleiche Meldung, nichts bestätigt
        $this->post('/eltern/adresse', ['token' => 'registry_pec_'.str_repeat('A', 43)])->assertRedirect('/eltern/adresse')->assertSessionHasErrors('token');
        $this->post('/eltern/adresse', ['token' => $token])->assertRedirect('/eltern/adresse')->assertSessionHasNoErrors();
        $this->assertNotNull($access->refresh()->email_confirmed_at);
        $this->assertNull($access->confirm_token_hash);
        $this->assertTrue(ParentAccessService::confirmed($access, $this->mother));
        // nur einmal verwendbar
        $this->post('/eltern/adresse', ['token' => $token])->assertSessionHasErrors('token');

        // Adresse ändert sich (z. B. Korrektur der Personalien): unbestätigt, kein Zugangslink
        $this->mother->forceFill(['email' => 'erika.neu@eltern.example'])->save();
        $this->assertFalse(ParentAccessService::confirmed($access->refresh(), $this->mother->refresh()));
        $this->assertSame('unconfirmed', ParentAccessService::status($access, $this->mother)['state']);
        $this->travel(2)->minutes();
        try {
            app(ParentAccessService::class)->sendLink($this->mother);
            $this->fail('Link an unbestätigte Adresse');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        Mail::assertNotSent(ParentAccessMail::class);
    }

    public function test_bestaetigungslink_laeuft_ab(): void
    {
        app(EmailConfirmations::class)->request($this->mother);
        $token = $this->lastConfirmToken();
        $this->travel(73)->hours();
        $this->post('/eltern/adresse', ['token' => $token])->assertSessionHasErrors('token');
        $this->assertNull(ParentAccess::query()->sole()->email_confirmed_at);
    }

    // ── E1b Anmelden ─────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_elternseiten_mit_strenger_csp(): void
    {
        // Auflage 734: script-src mit Nonce nur auf den Elternseiten, die Vorgaben von eduksx/core bleiben
        $response = $this->get('/eltern')->assertOk();
        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $policy);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=_-]+)'/", $policy);
        preg_match("/'nonce-([^']+)'/", $policy, $match);
        $this->assertStringContainsString('nonce="'.$match[1].'"', (string) $response->getContent());
        $this->assertStringContainsString("script-src-attr 'none'", $policy);

        // andere Seiten unverändert
        $this->assertStringNotContainsString('script-src', (string) $this->get('/info')->headers->get('Content-Security-Policy'));
    }

    public function test_ablauf_link_und_code_oeffnen_den_zugang(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        $this->assertStringStartsWith(GuestAccess::TOKEN_PREFIX, $token);
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{5}-[0-9A-HJKMNP-TV-Z]{5}-[0-9A-HJKMNP-TV-Z]{3}$/', $code);

        // Code-Seite ohne Personendaten, gleich vor und nach dem Link
        $this->get('/eltern')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (AssertableInertia $page) => $page->component('eltern/code')->where('pending', false));
        $this->post('/eltern', ['token' => $token])->assertRedirect('/eltern/code');
        $codePage = $this->get('/eltern/code')->assertOk();
        $codePage->assertInertia(fn (AssertableInertia $page) => $page->component('eltern/code')->where('pending', true));
        foreach (['Zoë', 'Bärtschi', '6a', 'Erika', 'Elternteil'] as $value) {
            $this->assertStringNotContainsString($value, (string) json_encode($codePage->viewData('page')['props']));
        }

        // Kleinschreibung und Leerzeichen sind egal
        $this->post('/eltern/code', ['code' => strtolower(str_replace('-', ' ', $code))])->assertRedirect('/eltern/einmalcode');
        // ohne Einmalcode keine Sitzung (#322, RO21 b)
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        $this->post('/eltern/einmalcode', ['code' => strtolower($this->lastOneTimeCode())])->assertRedirect('/eltern/uebersicht');
        $this->get('/eltern/uebersicht')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('eltern/uebersicht')
            ->where('portal', ['given_name' => 'Zoë', 'school_year' => $this->round->schoolYearLabel('lang')])
            ->where('person.first_name', 'Erika')
            ->where('other_person.recorded', true));
        $this->assertNotNull(ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole()->last_used_at);
    }

    public function test_nur_link_oder_nur_code_gleiche_meldung(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        $unknown = GuestAccess::TOKEN_PREFIX.str_repeat('B', 43);

        // Link richtig, Code falsch
        $this->login($token, self::otherCode($code))->assertSessionHasErrors(['code' => self::FAILED]);
        // Link unbekannt, Code richtig
        $this->login($unknown, $code)->assertSessionHasErrors(['code' => self::FAILED]);
        // Code ohne Link
        $this->flushSession();
        $this->post('/eltern/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        // Tippfehler im Prüfzeichen zählt nicht als Versuch
        $typo = substr($code, 0, -1).($code[strlen($code) - 1] === '0' ? '1' : '0');
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code', ['code' => $typo])->assertSessionHasErrors('code');
        $this->assertSame(1, ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->value('failed_attempts'));
        $this->assertSame(self::FAILED, ParentLoginController::FAILED);
    }

    public function test_sperre_nach_zehn_fehlversuchen_entsperren_nur_verwaltung(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        $wrong = self::otherCode($code);
        for ($i = 1; $i <= 10; $i++) {
            $this->travel(61)->seconds();
            $this->login($token, $wrong)->assertSessionHasErrors(['code' => self::FAILED]);
        }
        $access = ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
        $this->assertNotNull($access->locked_at);
        $this->assertSame(10, $access->failed_attempts);
        // gesperrt: auch der richtige Code ergibt dieselbe Meldung
        $this->travel(61)->seconds();
        $this->login($token, $code)->assertSessionHasErrors(['code' => self::FAILED]);
        $this->assertTrue(DB::table('security_events')->where('action', 'parent_access.locked')->exists());

        // KLP sieht «gesperrt», kann nicht entsperren (keine Route), nur widerrufen
        $this->flushSession();
        $this->signInTeacher();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.guardians.0.state', 'locked'));

        // Verwaltung: ohne frischen zweiten Faktor nicht
        $this->flushSession();
        $this->signIn('secretariat');
        $this->travel(61)->minutes();
        $this->post('/verwaltung/elternzugaenge/'.$access->id.'/entsperren')->assertRedirect('/bestaetigen');
        $this->assertNotNull($access->refresh()->locked_at);
        $this->flushSession();
        $secretary = $this->signIn('secretariat');
        $this->post('/verwaltung/elternzugaenge/'.$access->id.'/entsperren')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($access->refresh()->locked_at);
        $this->assertSame(0, $access->failed_attempts);
        // Handelnde Person im Protokoll ist die angemeldete Person der Verwaltung (R4)
        $this->assertSame(['actor_type' => 'user', 'actor_id' => $secretary->id], (array) DB::table('security_events')->where('action', 'parent_access.unlocked')->select('actor_type', 'actor_id')->sole());
        // Sperre und neue Sitzungsversion stehen in der Historie (DB4)
        foreach (['%locked_at%', '%session_version%'] as $change) {
            $this->assertTrue(DB::table('data_changes')->where('subject_type', 'parent_accesses')->where('subject_id', $access->id)->where('changes', 'like', $change)->exists());
        }

        $this->flushSession();
        $this->login($token, $code)->assertRedirect('/eltern/uebersicht');
    }

    /** Stand in der Liste der Verwaltung (#635): «aktiv» nur, wenn die Anmeldung jetzt möglich ist; nur nötige Felder. */
    public function test_liste_der_verwaltung_zeigt_den_stand_ohne_adresse(): void
    {
        $this->prepare();
        $access = ParentAccess::query()->sole();
        $this->signIn('secretariat');
        $status = function (array $values) use ($access): string {
            $access->refresh()->forceFill($values)->save();
            $seen = '';
            $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternzugaenge')->assertOk()
                ->assertInertia(function (AssertableInertia $page) use (&$seen): void {
                    $row = $page->toArray()['props']['accesses'][0];
                    $this->assertEqualsCanonicalizing(['id', 'guardian_id', 'class_name', 'school', 'can', 'student', 'person', 'status', 'state', 'label', 'link_active', 'has_code', 'locked', 'no_access', 'last_used_on', 'usable', 'without_letter'], array_keys($row));
                    $seen = $row['status'];
                });

            return $seen;
        };

        $this->assertSame('never', $status([]));
        $this->assertSame('active', $status(['last_used_at' => now()]));
        // Einschulung gesperrt nach dem Zurückspielen einer Sicherung: niemand kann sich anmelden
        RestoreHold::hold();
        $this->assertSame('unusable', $status([]));
        RestoreHold::confirm($this->round->refresh());
        $this->assertSame('active', $status([]));
        // Link abgelaufen: eine frühere Anmeldung allein macht den Zugang nicht aktiv
        $this->assertSame('unusable', $status(['link_expires_at' => now()->subMinute()]));
        $this->assertSame('locked', $status(['link_expires_at' => now()->addDay(), 'locked_at' => now()]));
        $this->assertSame('revoked', $status(['locked_at' => null, 'revoked_at' => now(), 'link_token_hash' => null, 'code_expires_at' => null]));
        $this->assertSame('no_access', $status(['no_access_at' => now()]));
    }

    public function test_liste_nennt_immer_das_schulhaus(): void
    {
        $this->prepare();
        $url = '/verwaltung/einschulungen/'.$this->round->id.'/elternzugaenge';
        $this->signIn('secretariat');
        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('accesses.0.class_name', $this->class->name)->where('accesses.0.school', $this->class->school->name));

        app(ParentAccessService::class)->accessFor($this->foreignGuardian);
        $other = $this->foreignStudent->transitionClass;
        $this->assertNotNull($other);
        $school = SendingSchool::factory()->create(['name' => 'Schulhaus Beispiel', 'sending_municipality_id' => $other->sending_municipality_id]);
        $other->forceFill(['sending_school_id' => $school->id, 'name' => $this->class->name])->save();
        $names = [];
        $this->get($url)->assertInertia(function (AssertableInertia $page) use (&$names): void {
            $names = array_map(fn (array $a): string => $a['class_name'].', '.$a['school'], $page->toArray()['props']['accesses']);
        });
        $this->assertEqualsCanonicalizing([$this->class->name.', '.$this->class->school->name, $this->class->name.', Schulhaus Beispiel'], $names);
    }

    public function test_neu_senden_macht_alten_link_ungueltig(): void
    {
        ['token' => $old, 'code' => $code] = $this->prepare();
        $this->travel(2)->minutes();
        app(ParentAccessService::class)->sendLink($this->mother);
        $new = $this->lastLinkToken();
        $this->assertNotSame($old, $new);

        $this->login($old, $code)->assertSessionHasErrors(['code' => self::FAILED]);
        $this->login($new, $code)->assertRedirect('/eltern/uebersicht');
    }

    public function test_neuer_code_nur_mit_rueckfrage_alter_brief_ungueltig(): void
    {
        ['token' => $token, 'code' => $old] = $this->prepare();
        $this->login($token, $old)->assertRedirect('/eltern/uebersicht');

        $this->flushSession();
        $this->signInTeacher();
        $url = '/uebertritt/eltern/'.$this->mother->id.'/brief';
        // ohne Rückfrage kein zweiter Code (Entscheid F5)
        $this->postJson($url)->assertStatus(422)->assertJsonValidationErrors('parent_access');
        $letter = $this->spyLetter();
        $this->postJson($url, ['new_code' => true])->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private');
        $new = (string) $letter->code;
        $this->assertNotSame($old, $new);
        $this->assertTrue(DB::table('security_events')->where('action', 'parent_access.letter_printed')->where('details', 'like', '%"new_code":true%')->exists());

        $this->flushSession();
        $this->login($token, $old)->assertSessionHasErrors(['code' => self::FAILED]);
        $this->login($token, $new)->assertRedirect('/eltern/uebersicht');
    }

    public function test_brief_ohne_bestaetigte_adresse_ohne_code(): void
    {
        ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => now()->addWeek(), 'place' => 'Zimmer 12']);
        $this->signInTeacher();
        $letter = $this->spyLetter();
        $response = $this->postJson('/uebertritt/eltern/'.$this->father->id.'/brief')->assertOk();
        $this->assertNull($letter->code);
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertStringContainsString(ParentLetterPdf::FILENAME, (string) $response->headers->get('Content-Disposition'));
        $this->assertNull(ParentAccess::query()->where('transition_guardian_id', $this->father->id)->first()?->code_expires_at);
        $this->assertStringContainsString('Zimmer 12', (string) ParentLetterPdf::appointment($this->student->refresh(), $this->father));
    }

    // ── E1c Widerruf, Vermerk, Rechte ────────────────────────────────────────────────────────────────────────────────

    public function test_widerruf_durch_klp_beendet_sitzung_und_zugang(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        $this->login($token, $code)->assertRedirect('/eltern/uebersicht');
        $parentSession = session()->all();

        $this->flushSession();
        $this->signInTeacher();
        $this->post('/uebertritt/eltern/'.$this->mother->id.'/widerruf')->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.guardians.0.state', 'revoked'));

        // laufende Sitzung der Eltern endet sofort (session_version)
        $this->flushSession();
        $this->withSession($parentSession)->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        $this->flushSession();
        $this->login($token, $code)->assertSessionHasErrors(['code' => self::FAILED]);
    }

    /** #694: Widerruf, neue Adresse, Widerruf aufheben, Bestätigung anfordern – die E-Mail kommt an */
    public function test_widerruf_aufheben_macht_neue_adresse_wieder_bestaetigbar(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        $this->flushSession();
        $this->signInTeacher();
        $url = '/uebertritt/eltern/'.$this->mother->id;
        $this->post($url.'/widerruf')->assertSessionHasNoErrors();
        $this->mother->forceFill(['email' => 'neu@eltern.example'])->save();
        $this->travel(2)->minutes();
        $this->post($url.'/bestaetigung')->assertSessionHasErrors('parent_access');

        $this->post($url.'/zugang')->assertSessionHasErrors('parent_access');
        $this->post($url.'/brief', ['new_code' => true])->assertSessionHasErrors('parent_access');

        $this->post($url.'/widerruf-aufheben')->assertRedirect()->assertSessionHasNoErrors();
        $access = ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
        $this->assertNull($access->revoked_at);
        $this->assertSame(['access_link'], DB::table('security_events')->where('action', 'parent_access.restored')->pluck('actor_type')->all());
        $this->assertFalse(ParentAccessService::usable($access));
        // zweimal aufheben: kein zweiter Eintrag
        $this->post($url.'/widerruf-aufheben')->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('security_events')->where('action', 'parent_access.restored')->count());

        Mail::fake();
        $this->post($url.'/bestaetigung')->assertSessionHasNoErrors();
        Mail::assertSent(ParentConfirmMail::class, fn (ParentConfirmMail $mail): bool => $mail->hasTo('neu@eltern.example'));
        // der frühere Link und Code leben nicht auf
        $this->flushSession();
        $this->login($token, $code)->assertSessionHasErrors(['code' => self::FAILED]);
    }

    public function test_widerruf_aufheben_durch_verwaltung_nicht_bei_vermerk_oder_beendeter_einschulung(): void
    {
        $this->prepare();
        $access = ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
        $service = new ParentAccessService;
        $service->revoke($access);
        $url = '/verwaltung/elternzugaenge/'.$access->id.'/widerruf-aufheben';
        $this->signIn('reader');
        $this->post($url)->assertForbidden();
        $this->flushSession();
        $this->signIn('secretariat');
        $this->travel(11)->minutes();
        $this->post($url)->assertRedirect('/bestaetigen');
        $this->assertNotNull($access->refresh()->revoked_at);
        $this->flushSession();
        $admin = $this->signIn('secretariat');
        $this->post($url)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($access->refresh()->revoked_at);
        $this->assertSame(['actor_type' => 'user', 'actor_id' => $admin->id], (array) DB::table('security_events')->where('action', 'parent_access.restored')->select('actor_type', 'actor_id')->sole());

        // der Vermerk «kein Elternzugang» bleibt
        $service->setNoAccess($this->mother->refresh(), true);
        $service->revoke($access->refresh());
        $this->post($url)->assertSessionHasNoErrors();
        $this->assertNotNull($access->refresh()->no_access_at);

        $service->revoke($access);
        foreach ([['status' => RoundStatus::Closed], ['restored_at' => now()], ['reopened_at' => now()]] as $state) {
            $before = $this->round->refresh()->only(array_keys($state));
            $this->round->forceFill($state)->save();
            $this->post($url)->assertSessionHasErrors('parent_access');
            $this->round->forceFill($before)->save();
        }
        $this->student->forceFill(['not_entering_at' => now()])->save();
        $this->post($url)->assertSessionHasErrors('parent_access');
        $this->assertNotNull($access->refresh()->revoked_at);
    }

    public function test_vermerk_kein_elternzugang_ohne_grund(): void
    {
        $this->signInTeacher();
        $this->post('/uebertritt/eltern/'.$this->mother->id.'/kein-zugang')->assertRedirect()->assertSessionHasNoErrors();
        $access = ParentAccess::query()->sole();
        $this->assertNotNull($access->no_access_at);
        $this->post('/uebertritt/eltern/'.$this->mother->id.'/bestaetigung')->assertSessionHasErrors('parent_access');
        Mail::assertNotSent(ParentConfirmMail::class);
        $this->assertSame('no_access', ParentAccessService::status($access, $this->mother)['state']);
        // kein Grund gespeichert: keine Spalte dafür
        $this->assertFalse(Schema::hasColumn('parent_accesses', 'no_access_reason'));

        // Entfernen kann die KLP nicht (Auflage 755): keine Route
        $this->delete('/uebertritt/eltern/'.$this->mother->id.'/kein-zugang')->assertNotFound();
        $this->assertNotNull($access->refresh()->no_access_at);

        // nur die Verwaltung, mit frischem zweitem Faktor
        $this->flushSession();
        $this->signIn('reader');
        $this->post('/verwaltung/elternzugaenge/'.$access->id.'/vermerk-entfernen')->assertForbidden();
        $this->flushSession();
        $this->signIn('secretariat');
        $this->travel(11)->minutes();
        $this->post('/verwaltung/elternzugaenge/'.$access->id.'/vermerk-entfernen')->assertRedirect('/bestaetigen');
        $this->assertNotNull($access->refresh()->no_access_at);
        $this->flushSession();
        $this->signIn('secretariat');
        $this->post('/verwaltung/elternzugaenge/'.$access->id.'/vermerk-entfernen')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($access->refresh()->no_access_at);
        $this->assertSame(1, DB::table('security_events')->where('action', 'parent_access.no_access_removed')->count());

        $this->flushSession();
        $this->signInTeacher();
        $this->post('/uebertritt/eltern/'.$this->mother->id.'/bestaetigung')->assertSessionHasNoErrors();
        Mail::assertSent(ParentConfirmMail::class);
    }

    public function test_fremde_klasse_404(): void
    {
        $this->signInTeacher();
        foreach (['bestaetigung', 'zugang', 'brief', 'widerruf', 'widerruf-aufheben', 'kein-zugang'] as $action) {
            $this->post('/uebertritt/eltern/'.$this->foreignGuardian->id.'/'.$action)->assertNotFound();
        }
        $this->assertSame(0, ParentAccess::query()->count());

        // Elternseiten tragen keine Kind-ID: eine Adresse mit fremder ID gibt es nicht
        $this->flushSession();
        ['token' => $token, 'code' => $code] = $this->prepare();
        $this->login($token, $code)->assertRedirect('/eltern/uebersicht');
        $this->get('/eltern/uebersicht/'.$this->foreignStudent->id)->assertNotFound();
        $this->get('/eltern/kinder/'.$this->foreignStudent->id)->assertNotFound();
    }

    public function test_klp_mehrere_mails_gedrosselt(): void
    {
        $this->signInTeacher();
        $this->post('/uebertritt/eltern/'.$this->mother->id.'/bestaetigung')->assertSessionHasNoErrors();
        $this->post('/uebertritt/eltern/'.$this->mother->id.'/bestaetigung')->assertSessionHasErrors('parent_access');
        Mail::assertSent(ParentConfirmMail::class, 1);
    }

    // ── Sitzung ──────────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_sitzung_leerlauf_und_absolute_dauer(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        $this->login($token, $code)->assertRedirect('/eltern/uebersicht');
        $this->travel(14)->minutes();
        $this->get('/eltern/uebersicht')->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('session.idle_seconds', 900));
        $this->travel(16)->minutes();
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        $this->assertTrue(DB::table('security_events')->where('action', 'session.expired')->where('details', 'like', '%parents%')->exists());

        // absolute Dauer: trotz Aktivität nach einer Stunde zu Ende
        $this->travel(2)->minutes();
        $this->login($token, $code)->assertRedirect('/eltern/uebersicht');
        for ($i = 0; $i < 4; $i++) {
            $this->travel(14)->minutes();
            $this->get('/eltern/uebersicht')->assertOk();
        }
        $this->travel(5)->minutes();
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
    }

    public function test_abmelden_leert_sitzung_und_historie(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        $this->login($token, $code)->assertRedirect('/eltern/uebersicht');
        $page = fn (TestResponse $response): array => (array) json_decode((string) json_encode($response->assertOk()->viewData('page')), true);
        $overview = $page($this->get('/eltern/uebersicht')->assertHeader('Cache-Control', 'no-store, private'));
        $this->assertTrue($overview['encryptHistory'] ?? false);
        $this->assertArrayNotHasKey('clearHistory', $overview);
        $this->post('/eltern/abmelden')->assertRedirect('/eltern/abgemeldet');
        $signedOut = $page($this->get('/eltern/abgemeldet'));
        $this->assertSame('eltern/abgemeldet', $signedOut['component']);
        $this->assertTrue($signedOut['clearHistory'] ?? false);
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
    }

    // ── Datenschutz: Props, Mails, Protokoll ─────────────────────────────────────────────────────────────────────────

    public function test_prop_allowlist_ohne_ahv_und_ohne_fremde_daten(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        $this->login($token, $code);
        $response = $this->get('/eltern/uebersicht')->assertOk();
        $props = $response->viewData('page')['props'];
        $allowed = ['errors', 'name', 'auth', 'testMode', 'demo', 'flash', 'footer', 'shell', 'appearance', 'titlePictures', 'parentReadOnly', 'parentLanguages', ...OverviewController::PROPS];
        $this->assertSame([], array_values(array_diff(array_keys($props), $allowed)));
        // Klassenlehrperson nur mit Name und dienstlicher Adresse (#838, Auflage 2210)
        $this->assertSame([['name' => 'Klara Lehrperson', 'email' => 'klp.6a@example.org']], $props['teachers']);
        $json = (string) json_encode(array_diff_key($props, ['teachers' => true]), JSON_UNESCAPED_UNICODE);
        $ahv = (string) $this->student->refresh()->social_security_number;
        $this->assertNotSame('', $ahv);
        foreach ([$ahv, 'Bärtschi', '6a', 'Klara', 'Vaterteil', 'Emil', 'emil.vaterteil', 'erika.elternteil', '+41 79', 'Léa', 'Fremdklasse', $this->student->id, $this->class->id] as $value) {
            $this->assertStringNotContainsString($value, $json, $value);
        }
        $this->assertNull($props['auth']);
        $this->assertNull($props['shell']);
    }

    public function test_mails_ohne_kindname_code_und_ortsname(): void
    {
        ['code' => $code] = $this->prepare();
        $confirm = Mail::sent(ParentConfirmMail::class)->last();
        $access = Mail::sent(ParentAccessMail::class)->last();
        $this->assertInstanceOf(ParentConfirmMail::class, $confirm);
        $this->assertInstanceOf(ParentAccessMail::class, $access);
        foreach ([$confirm, $access] as $mail) {
            $this->assertSame(MailGroup::ParentAccess, $mail->mailGroup());
            $mail->assertSeeInText('Guten Tag Erika');
            // zufällige Tokens entfernen, sonst trifft «6a» bzw. der Code gelegentlich darin
            $plain = (string) preg_replace('/registry_pa[rc]_[A-Za-z0-9_-]+|registry_pec_[A-Za-z0-9_-]+/', 'TOKEN', $mail->render());
            // Die Signatur (Gemeinde, sonst Sek) nennt Schule und Anschrift: Entscheid 14.12.2026, Auflage 1201
            // ersetzt hier 1171. Kind, Klasse und Code bleiben verboten.
            foreach (['Zoë', 'Bärtschi', '6a', 'Elternteil', $code] as $value) {
                if ($value !== '') {
                    $this->assertStringNotContainsString($value, $plain, $value);
                }
            }
            $this->assertTrue($mail->hasTo('erika.elternteil@eltern.example'));
        }
        $access->assertSeeInText('/eltern#t='.GuestAccess::TOKEN_PREFIX);
        $access->assertSeeInText('Code vom Brief');
        $confirm->assertSeeInText('/eltern/adresse#t=registry_pec_');
    }

    public function test_protokolle_nur_gekuerzt_und_mit_ids(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        $this->login($token, self::otherCode($code));
        $this->login($token, $code);

        $dispatches = EmailDispatch::query()->whereIn('message_type', [SendParentMail::EMAIL_CONFIRM, SendParentMail::ACCESS_LINK])->get();
        $this->assertCount(2, $dispatches);
        $this->assertSame(['e…@eltern.example'], $dispatches->pluck('recipient_email')->unique()->values()->all());
        $this->assertSame(['sent'], $dispatches->pluck('status')->unique()->values()->all());

        $all = DB::table('security_events')->get()->toJson(JSON_UNESCAPED_UNICODE)."\n"
            .DB::table('data_changes')->where('subject_type', 'parent_accesses')->get()->toJson(JSON_UNESCAPED_UNICODE)."\n"
            .DB::table('email_dispatches')->get()->toJson(JSON_UNESCAPED_UNICODE)."\n"
            .DB::table('parent_accesses')->get()->toJson(JSON_UNESCAPED_UNICODE);
        foreach (['erika.elternteil', $token, $code, str_replace('-', '', $code), 'Zoë', 'Bärtschi'] as $value) {
            $this->assertStringNotContainsString($value, $all, $value);
        }
        foreach (['parent_access.confirmation_requested', 'parent_access.email_confirmed', 'parent_access.code_issued', 'parent_access.link_sent', 'parent_access.one_time_code_issued', 'login.failed', 'login.succeeded'] as $action) {
            $this->assertTrue(DB::table('security_events')->where('action', $action)->exists(), $action);
        }
        // Sitzung hält nur den Zugang, nie Token oder Code
        $this->assertStringNotContainsString($token, (string) json_encode(session()->all()));
        $this->assertStringNotContainsString($code, (string) json_encode(session()->all()));
    }

    public function test_versandauftrag_prueft_beim_senden_erneut(): void
    {
        app(EmailConfirmations::class)->request($this->mother);
        $access = ParentAccess::query()->sole();
        $dispatch = ParentAccessService::dispatchRecord($this->student, 'erika.elternteil@eltern.example', SendParentMail::EMAIL_CONFIRM);

        // veraltetes Token (inzwischen ersetzt): nicht senden
        (new SendParentMail($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::EMAIL_CONFIRM, 'registry_pec_'.str_repeat('C', 43)))->handle();
        $this->assertSame('skipped_stale', $dispatch->refresh()->error_code);
        $this->assertSame('failed', $dispatch->status);

        // Schalter inzwischen aus: nicht senden
        config(['registry.parents.enabled' => false]);
        $token = $this->lastConfirmToken();
        (new SendParentMail($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::EMAIL_CONFIRM, $token))->handle();
        $this->assertSame('skipped_disabled', $dispatch->refresh()->error_code);
        config(['registry.parents.enabled' => true]);

        // Vermerk «kein Elternzugang» inzwischen gesetzt: nicht senden
        app(ParentAccessService::class)->setNoAccess($this->mother, true);
        (new SendParentMail($dispatch->id, $dispatch->organization_id, $access->id, SendParentMail::EMAIL_CONFIRM, $token))->handle();
        $this->assertSame('skipped_revoked', $dispatch->refresh()->error_code);
        Mail::assertSent(ParentConfirmMail::class, 1);
        $this->assertTrue(DB::table('security_events')->where('action', 'parent_access.mail_skipped')->exists());
    }

    // ── Löschen ──────────────────────────────────────────────────────────────────────────────────────────────────────

    public function test_nicht_eintretend_und_abschluss_loeschen_zugaenge(): void
    {
        $this->prepare();
        app(EmailConfirmations::class)->request($this->foreignGuardian);
        $this->assertSame(2, ParentAccess::query()->count());

        $result = app(NotEnteringService::class)->mark($this->student);
        $this->assertSame(1, $result['parent_accesses']);
        $this->assertSame(0, ParentAccess::query()->where('transition_student_id', $this->student->id)->count());

        $this->signIn('admin');
        $this->post('/verwaltung/einschulungen/'.$this->round->id.'/abschliessen', ['confirm' => true, 'lock_version' => $this->round->refresh()->lock_version])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, ParentAccess::query()->count());
        $this->assertTrue(DB::table('security_events')->where('action', 'round.closed')->where('details', 'like', '%"deleted_parent_accesses":1%')->exists());
    }

    public function test_loeschen_mit_person_und_kind(): void
    {
        $this->prepare();
        $this->mother->delete();
        $this->assertSame(0, ParentAccess::query()->count());
        app(EmailConfirmations::class)->request($this->father);
        TransitionStudent::query()->whereKey($this->student->id)->delete();
        $this->assertSame(0, ParentAccess::query()->count());
    }

    public function test_widerruf_verwaltung_mit_handelnder_person_und_sitzungsversion_atomar(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        $access = ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
        $before = $access->session_version;
        // eine andere Anfrage hat inzwischen die Version erhöht: der Widerruf darf sie nicht zurücksetzen
        ParentAccess::query()->whereKey($access->id)->toBase()->update(['session_version' => $before + 5]);
        $admin = $this->signIn('secretariat');
        $this->post('/verwaltung/elternzugaenge/'.$access->id.'/widerrufen')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($before + 6, $access->refresh()->session_version);
        $this->assertSame(['actor_type' => 'user', 'actor_id' => $admin->id], (array) DB::table('security_events')->where('action', 'parent_access.revoked')->select('actor_type', 'actor_id')->sole());
        $this->assertTrue(DB::table('data_changes')->where('subject_type', 'parent_accesses')->where('subject_id', $access->id)->where('changes', 'like', '%session_version%')->exists());
        $this->flushSession();
        $this->login($token, $code)->assertSessionHasErrors(['code' => self::FAILED]);
    }

    public function test_gleichzeitiges_anlegen_liest_den_zugang_neu(): void
    {
        // Wettlauf nachstellen: gleich nach der Suche (kein Zugang) legt «eine andere Anfrage» den Zugang an
        $other = null;
        DB::listen(function (QueryExecuted $query) use (&$other): void {
            if ($other === null && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'parent_accesses') && str_contains($query->sql, 'transition_guardian_id')) {
                $other = (string) Str::uuid7();
                DB::table('parent_accesses')->insert(['id' => $other, 'organization_id' => Organization::id(), 'transition_student_id' => $this->student->id, 'transition_guardian_id' => $this->mother->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $access = DB::transaction(fn (): ParentAccess => app(ParentAccessService::class)->accessFor($this->mother));
        $this->assertSame($other, $access->id);
        $this->assertSame(1, ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->count());
    }

    public function test_unbekannter_link_aendert_nichts_und_abgelaufene_links_werden_geleert(): void
    {
        ['token' => $token, 'code' => $code] = $this->prepare();
        // unbekannter Link mit Ersatzabfrage (Auflage 754): keine Änderung an bestehenden Zugängen
        $this->assertNull(app(ParentAccessService::class)->verify(GuestAccess::TOKEN_PREFIX.'unbekannt', (string) ParentCode::normalize($code)));
        $this->assertNull(app(ParentAccessService::class)->verify(null, (string) ParentCode::normalize($code)));
        $access = ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
        $this->assertSame(0, $access->failed_attempts);

        // Bestätigungslink des Vaters läuft ab, Link der Mutter noch nicht
        app(EmailConfirmations::class)->request($this->father);
        $this->travel(4)->days();
        $this->artisan('registry:elternzugaenge-aufraeumen')->assertSuccessful();
        $father = ParentAccess::query()->where('transition_guardian_id', $this->father->id)->sole();
        $this->assertNull($father->confirm_token_hash);
        $this->assertNull($father->confirm_expires_at);
        $this->assertNotNull($access->refresh()->link_token_hash);

        // Link abgelaufen: Hash und Ablauf geleert, Code und Bestätigung bleiben
        $this->travel(40)->days();
        $this->artisan('registry:elternzugaenge-aufraeumen')->assertSuccessful();
        $access->refresh();
        $this->assertNull($access->link_token_hash);
        $this->assertNull($access->link_expires_at);
        $this->assertTrue($access->hasCode());
        $this->assertNotNull($access->email_confirmed_at);
        $this->login($token, $code)->assertSessionHasErrors(['code' => self::FAILED]);
    }

    public function test_brief_scheitert_alter_code_bleibt_gueltig(): void
    {
        ['token' => $token, 'code' => $old] = $this->prepare();
        $hash = self::letterHash($this->mother);
        $this->assertNotNull($hash);
        $this->signInTeacher();
        $this->app->instance(ParentLetterPdf::class, new class extends ParentLetterPdf
        {
            public function bytes(TransitionStudent $student, TransitionGuardian $guardian, ?ParentAccess $access, #[\SensitiveParameter] ?string $code): string
            {
                throw new RuntimeException('PDF kaputt (Test)');
            }

            public function classBytes(#[\SensitiveParameter] array $letters): string
            {
                throw new RuntimeException('PDF kaputt (Test)');
            }
        });
        $this->postJson('/uebertritt/eltern/'.$this->mother->id.'/brief', ['new_code' => true])->assertStatus(500);
        $this->postJson('/uebertritt/eltern/briefe', ['new_code' => true])->assertStatus(500);
        $this->assertSame($hash, self::letterHash($this->mother));
        $this->assertFalse(DB::table('security_events')->where('action', 'parent_access.code_replaced')->exists());

        $this->flushSession();
        $this->login($token, $old)->assertRedirect('/eltern/uebersicht');
    }

    public function test_brief_mit_code_eine_seite_ohne_code_ohne_zugangserklaerung(): void
    {
        ConversationAppointment::factory()->create(['transition_student_id' => $this->student->id, 'scheduled_at' => now()->addWeek(), 'place' => 'Zimmer 12']);
        $pdf = new ParentLetterPdf;
        $with = $pdf->bytes($this->student->refresh(), $this->mother, null, 'ABCDE-FGHJK-MNP');
        $this->assertSame(1, preg_match_all('#/Type /Page\b(?!s)#', $with));
        $classBytes = $pdf->classBytes([
            ['student' => $this->student, 'guardian' => $this->mother, 'access' => null, 'code' => 'ABCDE-FGHJK-MNP'],
            ['student' => $this->student, 'guardian' => $this->father, 'access' => null, 'code' => null],
        ]);
        $this->assertSame(2, preg_match_all('#/Type /Page\b(?!s)#', $classBytes));
        $this->assertStringContainsString('E-Mail-Adresse an', ParentLetterPdf::WITHOUT_CODE);
        $this->assertStringContainsString('keine rechtliche Wirkung', ParentLetterPdf::DATA_TEXT);
    }

    public function test_migrationen_hin_und_zurueck(): void
    {
        /** @var Migration $migration */
        $migration = require base_path('database/migrations/2026_12_16_030200_create_parent_accesses.php');
        app(EmailConfirmations::class)->request($this->mother);
        try {
            $migration->down();
            $this->fail('Rückbau trotz bestehender Zugänge');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        ParentAccess::query()->delete();
        // Klassenzuteilung im Elternzugang (#739) baut auf den Erinnerungen auf: zuerst zurück
        // Hinweis auf neue Elternadressen (#723) baut darauf auf: zuerst zurück
        // Einladung einer zweiten Person (#846) baut darauf auf: zuerst zurück
        (require base_path('database/migrations/2026_12_28_101200_add_person_invitations_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_28_100500_add_parent_new_address_to_email_dispatches.php'))->down();
        // Mails zum Standortgespräch (#744) bauen darauf auf: zuerst zurück
        (require base_path('database/migrations/2026_12_28_100100_add_talk_date_mails.php'))->down();
        (require base_path('database/migrations/2026_12_28_090200_add_access_code_to_email_dispatches.php'))->down();
        (require base_path('database/migrations/2026_12_28_000300_add_class_announcement_for_parents.php'))->down();
        // unbestätigte Eingaben (#1046) verweisen auf den Zugang: zuerst zurück
        (require base_path('database/migrations/2027_01_02_200000_create_parent_pending_submissions_table.php'))->down();
        // abhängige Tabellen zuerst zurück (PostgreSQL verweigert sonst das Löschen wegen der Fremdschlüssel)
        $dependents = array_map(fn (string $name): Migration => require base_path("database/migrations/{$name}.php"), [
            '2026_12_28_101100_create_parent_person_invitations',
            '2026_12_16_030800_add_student_unique_to_parent_accesses',
            '2026_12_16_030700_add_open_unique_to_parent_report_items',
            '2026_12_16_030500_create_parent_preliminary_responses',
            '2026_12_16_030300_create_parent_report_items',
        ]);
        foreach ($dependents as $dependent) {
            $dependent->down();
        }
        $migration->down();
        $migration->up();
        foreach (array_reverse($dependents) as $dependent) {
            $dependent->up();
        }

        /** @var Migration $dispatches */
        $dispatches = require base_path('database/migrations/2026_12_16_030600_add_parent_access_to_email_dispatches.php');
        try {
            $dispatches->down();
            $this->fail('Rückbau trotz Einträgen');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
        EmailDispatch::query()->delete();
        // Terminbestätigung (#292) baut auf diesem CHECK auf: zuerst zurück, danach wieder hin
        /** @var Migration $appointments */
        $appointments = require base_path('database/migrations/2026_12_18_020400_add_parent_appointment_to_email_dispatches.php');
        /** @var Migration $signatureReminders */
        $signatureReminders = require base_path('database/migrations/2026_12_20_010600_add_signature_reminder_to_email_dispatches.php');
        /** @var Migration $oneTimeCodes Einmalcode (#322) baut auf der Erinnerung auf */
        (require base_path('database/migrations/2026_12_27_016000_add_task_reminder_to_email_dispatches.php'))->down();
        $oneTimeCodes = require base_path('database/migrations/2026_12_21_010200_add_one_time_code_to_email_dispatches.php');
        $oneTimeCodes->down();
        $signatureReminders->down();
        $appointments->down();
        $dispatches->down();
        $dispatches->up();
        $appointments->up();
        $signatureReminders->up();
        $oneTimeCodes->up();
    }

    private function spyLetter(): object
    {
        $spy = new class extends ParentLetterPdf
        {
            public ?string $code = null;

            public function bytes(TransitionStudent $student, TransitionGuardian $guardian, ?ParentAccess $access, #[\SensitiveParameter] ?string $code): string
            {
                $this->code = $code;

                return parent::bytes($student, $guardian, $access, $code);
            }
        };
        $this->app->instance(ParentLetterPdf::class, $spy);

        return $spy;
    }
}
