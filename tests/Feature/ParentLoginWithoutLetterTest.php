<?php

namespace Tests\Feature;

use App\Http\Controllers\Eltern\AccessController as ParentLoginController;
use App\Http\Controllers\Eltern\OverviewController;
use App\Jobs\SendParentMail;
use App\Mail\ParentAccessMail;
use App\Mail\ParentAppointmentMail;
use App\Mail\ParentBookingMail;
use App\Mail\ParentInvitationMail;
use App\Mail\ParentOneTimeCodeMail;
use App\Models\ParentAccess;
use App\Models\ParentReportItem;
use App\Models\TransitionStudent;
use App\Support\RegistrySettings;
use App\Transition\Access\GuestAccesses;
use App\Transition\ClassAssignment\ClassAnnouncement;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentSession;
use App\Transition\Parents\Invitations\ParentInvitations;
use App\Transition\Parents\Slots\AppointmentIcs;
use App\Transition\Process\TalkDateMails;
use EduKSX\Core\Access\GuestAccess;
use EduKSX\Core\Settings\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Anmeldung im Elternzugang ohne Brief, Einmalcode auf Anforderung (#745, U113, Auflagen 2184–2189). Nur erfundene Daten. */
final class ParentLoginWithoutLetterTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        $this->allow(true);
    }

    private function allow(bool $on): void
    {
        app(Settings::class)->set([RegistrySettings::PARENT_LOGIN_WITHOUT_LETTER => $on], null);
    }

    private function access(): ParentAccess
    {
        return ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
    }

    private function enable(bool $knowsReset = false): void
    {
        app(LoginWithoutLetter::class)->enable($this->mother->fresh() ?? $this->mother, $knowsReset, app(ParentAccessService::class));
    }

    /** Adresse bestätigt, ohne Brief eingerichtet, Link gesendet: Token. */
    private function prepareWithoutLetter(): string
    {
        $this->confirmAddress($this->mother);
        $this->enable();
        $this->travel(2)->minutes();
        app(ParentAccessService::class)->sendLink($this->mother);
        $mail = Mail::sent(ParentAccessMail::class)->last();
        $this->assertInstanceOf(ParentAccessMail::class, $mail);

        return self::fragmentToken($mail->link);
    }

    private function askForCode(string $token): TestResponse
    {
        $this->flushSession();
        $this->clearOneTimeCodeLimits();
        $this->post('/eltern', ['token' => $token])->assertRedirect('/eltern/code');

        return $this->post('/eltern/code/anfordern');
    }

    private function signInWithoutLetter(): void
    {
        $this->askForCode($this->prepareWithoutLetter())->assertRedirect('/eltern/einmalcode');
        $this->post('/eltern/einmalcode', ['code' => $this->lastOneTimeCode()])->assertRedirect('/eltern/uebersicht');
    }

    public function test_ablauf_ohne_brief(): void
    {
        $token = $this->prepareWithoutLetter();
        $this->askForCode($token)->assertRedirect('/eltern/einmalcode')->assertSessionHas('status', ParentLoginController::REQUESTED);
        // die Adresse steht auf diesem Weg nie auf der Seite, auch nicht gekürzt
        $this->get('/eltern/einmalcode')->assertInertia(fn (AssertableInertia $p) => $p->where('maskedEmail', '')->where('withoutLetter', true));
        $this->post('/eltern/einmalcode', ['code' => $this->lastOneTimeCode()])->assertRedirect('/eltern/uebersicht');
        $this->get('/eltern/uebersicht')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('parentLimited', true));
        $this->assertSame(0, $this->access()->failed_attempts);
        // der Weg mit dem Code vom Brief führt nicht hinein
        $this->flushSession();
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code', ['code' => self::paperCode()])->assertSessionHasErrors('code');
    }

    public function test_antwort_und_auftrag_fuer_jeden_link_gleich(): void
    {
        $token = $this->prepareWithoutLetter();
        ['token' => $letter] = $this->prepareAccess($this->father);
        $sent = Mail::sent(ParentOneTimeCodeMail::class)->count();
        $answers = $queued = [];
        foreach (['ohne Brief' => $token, 'mit Brief' => $letter, 'unbekannt' => 'eduksx_ga_'.str_repeat('A', 43)] as $name => $link) {
            Queue::fake();
            $response = $this->askForCode($link);
            $queued[$name] = Queue::pushed(SendParentMail::class)->count();
            $answers[$name] = [$response->getStatusCode(), $response->headers->get('Location'), session('status'), array_keys((array) session(ParentSession::CHALLENGE))];
            $page = $this->get('/eltern/einmalcode')->viewData('page')['props'];
            $answers[$name][] = [$page['maskedEmail'], $page['minutes'], $page['withoutLetter']];
        }
        $this->assertCount(1, array_unique(array_map(serialize(...), $answers)));
        $this->assertSame(['ohne Brief' => 1, 'mit Brief' => 0, 'unbekannt' => 0], $queued);
        $this->assertSame($sent, Mail::sent(ParentOneTimeCodeMail::class)->count());
    }

    public function test_nur_zugaenge_ohne_brief_erhalten_auf_anforderung_einen_code(): void
    {
        ['token' => $letter] = $this->prepareAccess($this->father);
        $this->askForCode($letter)->assertRedirect('/eltern/einmalcode');
        $this->askForCode('eduksx_ga_'.str_repeat('A', 43))->assertRedirect('/eltern/einmalcode');
        Mail::assertNotSent(ParentOneTimeCodeMail::class);

        $token = $this->prepareWithoutLetter();
        $this->access()->forceFill(['locked_at' => now()])->save();
        $this->askForCode($token)->assertRedirect('/eltern/einmalcode');
        Mail::assertNotSent(ParentOneTimeCodeMail::class);
    }

    public function test_erneut_anfordern_behaelt_die_bestaetigung_und_drossel_bleibt_still(): void
    {
        $token = $this->prepareWithoutLetter();
        $this->askForCode($token);
        $code = $this->lastOneTimeCode();
        $this->post('/eltern/code/anfordern')->assertRedirect('/eltern/einmalcode')->assertSessionHasNoErrors();
        Mail::assertSent(ParentOneTimeCodeMail::class, 1);
        // anderes Gerät in derselben Minute: gleiche Antwort, kein zweiter Code, der erste gilt weiter
        $own = [ParentSession::TOKEN => session(ParentSession::TOKEN), ParentSession::CHALLENGE => session(ParentSession::CHALLENGE)];
        $this->flushSession();
        $this->post('/eltern', ['token' => $token]);
        $this->post('/eltern/code/anfordern')->assertRedirect('/eltern/einmalcode')->assertSessionHas('status', ParentLoginController::REQUESTED)->assertSessionHasNoErrors();
        Mail::assertSent(ParentOneTimeCodeMail::class, 1);
        $this->withSession($own);
        $this->post('/eltern/einmalcode', ['code' => $code])->assertRedirect('/eltern/uebersicht');
    }

    public function test_schalter_aus_schliesst_weg_und_laufende_sitzung(): void
    {
        $this->signInWithoutLetter();
        $this->get('/eltern/uebersicht')->assertOk();
        $this->allow(false);
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        $this->post('/eltern/code/anfordern')->assertNotFound();
        $this->get('/eltern/code')->assertInertia(fn (AssertableInertia $p) => $p->where('withoutLetter', false));
        $this->assertSame('blocked', ParentAccessService::status($this->access(), $this->mother)['state']);
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>}> */
    public static function endings(): array
    {
        return [
            'keine Zustellung' => [[], ['no_delivery_at' => '2027-01-10 08:00:00']],
            'neue Adresse' => [[], ['email' => 'neu@eltern.example']],
            'gesperrt' => [['locked_at' => '2027-01-10 08:00:00'], []],
            'widerrufen' => [['revoked_at' => '2027-01-10 08:00:00'], []],
        ];
    }

    /**
     * @param  array<string, mixed>  $access
     * @param  array<string, mixed>  $guardian
     */
    #[DataProvider('endings')]
    public function test_zugang_endet_sobald_eine_bedingung_wegfaellt(array $access, array $guardian): void
    {
        $this->signInWithoutLetter();
        $this->access()->forceFill($access)->save();
        $this->mother->forceFill($guardian)->save();
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
    }

    public function test_gleiche_adresse_der_anderen_person_sperrt_auch_nachtraeglich(): void
    {
        $this->signInWithoutLetter();
        // unbestätigt und anders geschrieben genügt
        $this->father->forceFill(['email' => ' Erika.Elternteil@eltern.example'])->save();
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        app(LoginWithoutLetter::class)->disable($this->access(), false, app(ParentAccessService::class));
        $this->expectException(ValidationException::class);
        $this->enable();
    }

    public function test_bedingungen_beim_einrichten(): void
    {
        $denied = function (): void {
            try {
                $this->enable();
                $this->fail('Anmeldung ohne Brief liess sich einrichten.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('parent_access', $e->errors());
            }
        };
        $denied();
        $this->confirmAddress($this->mother);
        foreach (['locked_at', 'revoked_at', 'no_access_at'] as $column) {
            $this->access()->forceFill([$column => now()])->save();
            $denied();
            $this->access()->forceFill([$column => null])->save();
        }
        $this->mother->forceFill(['no_delivery_at' => now()])->save();
        $denied();
        $this->mother->forceFill(['no_delivery_at' => null])->save();
        $this->allow(false);
        $denied();
        $this->allow(true);
        $this->enable();
        $this->assertSame(LoginWithoutLetter::MAIL, $this->access()->login_mode);
    }

    public function test_klp_richtet_ein_und_stellt_zurueck_nur_eigene_klasse(): void
    {
        ['code' => $code, 'token' => $token] = $this->prepareAccess();
        $this->loginParent($token, $code);
        $version = $this->access()->session_version;
        $this->flushSession();
        $this->signInTeacher();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $p) => $p->where('without_letter_statement', LoginWithoutLetter::STATEMENT)
            ->where('students', fn ($students): bool => collect($students)->flatMap(fn ($s) => $s['guardians'])->firstWhere('id', $this->mother->id)['without_letter_email'] === 'erika.elternteil@eltern.example'
                && collect($students)->flatMap(fn ($s) => $s['guardians'])->firstWhere('id', $this->father->id)['without_letter_email'] === null));
        $url = "/uebertritt/eltern/{$this->mother->id}/anmeldung";
        $this->post($url, ['mode' => 'mail'])->assertSessionHasErrors('statement');
        $this->post("/uebertritt/eltern/{$this->foreignGuardian->id}/anmeldung", ['mode' => 'mail', 'statement' => true])->assertNotFound();
        $this->post($url, ['mode' => 'mail', 'statement' => true])->assertSessionHasNoErrors();
        $access = $this->access();
        $this->assertSame([LoginWithoutLetter::MAIL, null, null], [$access->login_mode, $access->code_expires_at, $access->link_token_hash]);
        $this->assertNotNull($access->login_mode_confirmed_at);
        $this->assertGreaterThan($version, $access->session_version);
        $event = (string) DB::table('security_events')->where('action', 'parent_access.login_without_letter')->value('details');
        $this->assertStringContainsString($access->id, $event);
        $this->assertStringNotContainsString('eltern.example', $event);
        // kein Brief mit Code, weder einzeln noch im Sammeldruck
        $this->postJson("/uebertritt/eltern/{$this->mother->id}/brief")->assertJsonValidationErrors('parent_access');
        $this->assertNull(ParentInvitations::classLetter($access, $this->mother, true));

        $this->post($url, ['mode' => 'letter'])->assertSessionHasNoErrors();
        $this->assertSame([LoginWithoutLetter::LETTER, null], [$this->access()->login_mode, $this->access()->login_mode_confirmed_at]);
    }

    public function test_verwaltung_stellt_zurueck_und_klp_kehrt_es_nicht_unbemerkt_um(): void
    {
        $this->prepareWithoutLetter();
        $this->signIn('secretariat');
        $this->post("/verwaltung/elternzugaenge/{$this->access()->id}/auf-brief")->assertSessionHasNoErrors();
        $this->assertSame(LoginWithoutLetter::LETTER, $this->access()->login_mode);
        $this->assertNotNull($this->access()->login_mode_reset_at);
        try {
            $this->enable();
            $this->fail('Rückstellung der Verwaltung übergangen.');
        } catch (ValidationException) {
        }
        $this->enable(knowsReset: true);
        $this->assertStringContainsString('"after_reset":true', str_replace(' ', '', (string) DB::table('security_events')->where('action', 'parent_access.login_without_letter')->orderByDesc('occurred_at')->orderByDesc('id')->pluck('details')->implode('|')));
    }

    public function test_neue_adresse_widerruf_und_vermerk_fuehren_zurueck_auf_brief(): void
    {
        $service = app(ParentAccessService::class);
        $ways = [
            function (): void {
                $this->mother->forceFill(['email' => 'neu@eltern.example'])->save();
                app(EmailConfirmations::class)->request($this->mother);
            },
            fn () => $service->revoke($this->access()),
            fn () => $service->setNoAccess($this->mother, true),
        ];
        foreach ($ways as $way) {
            $this->travel(1)->days();
            ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->get()->each->delete();
            $this->mother->forceFill(['email' => 'erika.elternteil@eltern.example'])->save();
            $this->prepareWithoutLetter();
            $this->travel(2)->minutes();
            $way();
            $this->assertSame([LoginWithoutLetter::LETTER, null], [$this->access()->login_mode, $this->access()->login_mode_confirmed_at]);
        }
    }

    public function test_nur_geprueft_freigegebene_seiten_sind_ohne_brief_offen(): void
    {
        app(Settings::class)->set([RegistrySettings::PARENT_WISHES => true], null);
        $this->signInWithoutLetter();
        // jede Route des Elternzugangs mit Sitzung, die nicht auf der Liste steht, gibt 404
        $closed = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (! str_starts_with($name, 'eltern.') || ! in_array('App\Http\Middleware\EnsureParentSession', $route->gatherMiddleware(), true) || in_array($name, LoginWithoutLetter::ROUTES, true)) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $this->call($method, '/'.$route->uri())->assertNotFound();
            }
            $closed[] = $name;
        }
        // zweite Person und Adresse bleiben mit nur einem Faktor zu (Auflage 2217)
        $this->assertSame([], array_diff(['eltern.details.address', 'eltern.details.second', 'eltern.details.invitation'], $closed));
    }

    public function test_gleiche_sicht_wie_mit_brief_aber_kontaktangaben_nur_zum_lesen(): void
    {
        app(Settings::class)->set([RegistrySettings::PARENT_WISHES => true], null);
        $page = fn (string $url): array => $this->get($url)->assertOk()->viewData('page')['props'];
        $this->signInParent();
        $overview = $page('/eltern/uebersicht');
        $details = $page('/eltern/angaben');
        $this->travel(2)->minutes();
        $this->enable();
        app(ParentAccessService::class)->sendLink($this->mother);
        $mail = Mail::sent(ParentAccessMail::class)->last();
        $this->assertInstanceOf(ParentAccessMail::class, $mail);
        $this->flushSession();
        $this->askForCode(self::fragmentToken($mail->link));
        $this->post('/eltern/einmalcode', ['code' => $this->lastOneTimeCode()])->assertRedirect('/eltern/uebersicht');

        $this->assertEquals(array_diff_key(array_intersect_key($overview, array_flip(OverviewController::PROPS)), ['session' => 1]),
            array_diff_key(array_intersect_key($page('/eltern/uebersicht'), array_flip(OverviewController::PROPS)), ['session' => 1]));
        $rows = fn (array $props): array => collect($props['areas'])->flatMap(fn (array $a): array => $a['rows'])->map(fn (array $row): array => [$row['target'], $row['field'], $row['label'], $row['value']])->all();
        $now = $page('/eltern/angaben');
        $this->assertTrue($now['limited']);
        $this->assertSame($rows($details), $rows($now));
        $correctable = collect($now['areas'])->flatMap(fn (array $a): array => $a['rows'])->filter(fn (array $row): bool => $row['correctable'])->map(fn (array $row): string => $row['target'].'.'.$row['field']);
        $this->assertContains('student.born_on', $correctable);
        foreach (['guardian.email', 'guardian.mobile_phone', 'guardian.street_address', 'student.street_address', 'student.emergency1_phone'] as $field) {
            $this->assertNotContains($field, $correctable);
            [$target, $name] = explode('.', $field);
            $this->post('/eltern/angaben/korrektur', ['target' => $target, 'values' => [$name => '079 000 00 77']])->assertNotFound();
        }
        $this->post('/eltern/angaben/korrektur', ['target' => 'student', 'values' => ['born_on' => '2015-03-13']])->assertSessionHasNoErrors();
        $this->assertTrue(ParentReportItem::query()->sole()->without_letter);
        // die Meldung allein bestätigt den Bereich nicht
        $this->assertNull($this->access()->confirmed_areas);
        $this->assertGreaterThan(0, DB::table('security_events')->where('action', 'parent_access.viewed')->count());
        $this->assertStringNotContainsString('eltern.example', (string) DB::table('security_events')->where('action', 'parent_access.viewed')->pluck('details')->implode('|'));
    }

    public function test_klassenzuteilung_auch_ohne_brief_und_mail_nennt_sie_nicht(): void
    {
        $this->prepareWithoutLetter();
        $student = TransitionStudent::query()->with('guardians')->findOrFail($this->student->id);
        $person = fn (bool $protected): array => (new \ReflectionMethod(ClassAnnouncement::class, 'person'))->invoke(null, $student, $this->mother, $this->access(), null, $protected);
        $this->assertSame('open', $person(false)['state']);
        $this->assertSame(['none', 'per Brief'], [$person(true)['state'], $person(true)['label']]);
        // ausserhalb des Fensters geht eine eingereihte Mail nicht hinaus
        $this->assertSame('stale', $this->skipReason(SendParentMail::CLASS_ANNOUNCEMENT));
    }

    private function skipReason(string $type, string $variant = ''): ?string
    {
        $token = GuestAccess::TOKEN_PREFIX.str_repeat('C', 43);
        $this->access()->forceFill(['link_token_hash' => GuestAccesses::hash($token), 'link_expires_at' => now()->addDay()])->save();
        $job = new SendParentMail('x', 'x', 'x', $type, $token, $variant);

        return (new \ReflectionMethod($job, 'skipReason'))->invoke($job, $this->access());
    }

    public function test_schutzvermerk_sperrt_ohne_den_grund_zu_nennen(): void
    {
        $this->signInWithoutLetter();
        $this->student->forceFill(['contact_protected_at' => now()])->save();
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');
        app(LoginWithoutLetter::class)->disable($this->access(), false, app(ParentAccessService::class));
        try {
            $this->enable();
            $this->fail('Trotz Schutzvermerk eingerichtet.');
        } catch (ValidationException $e) {
            $this->assertSame([LoginWithoutLetter::UNAVAILABLE], $e->errors()['parent_access']);
            $this->assertStringNotContainsString('chutz', LoginWithoutLetter::UNAVAILABLE);
        }
    }

    public function test_hoechstens_90_tage_danach_neu_bestaetigen(): void
    {
        $this->prepareWithoutLetter();
        $this->travel(LoginWithoutLetter::MAX_DAYS - 1)->days();
        $this->assertTrue(LoginWithoutLetter::holds($this->access(), $this->mother));
        $this->travel(2)->days();
        $this->assertFalse(LoginWithoutLetter::holds($this->access(), $this->mother));
        $this->assertFalse(ParentAccessService::usable($this->access()));
        $this->assertSame('blocked', ParentAccessService::status($this->access(), $this->mother)['state']);
        $this->enable();
        $this->assertTrue($this->access()->login_mode_confirmed_at?->isToday());
        $this->assertTrue(LoginWithoutLetter::holds($this->access(), $this->mother));
    }

    public function test_wortlaut_nennt_bestaetigung_postfach_und_rueckkehr(): void
    {
        foreach (['persönlich oder über eine bereits bekannte Telefonnummer', 'nicht per E-Mail', 'nur sie das Postfach liest', 'die Zuteilung und die Gesuche', 'jederzeit ohne Nachteil'] as $part) {
            $this->assertStringContainsString($part, LoginWithoutLetter::STATEMENT);
        }
    }

    public function test_kein_link_und_keine_einladung_solange_der_weg_nicht_moeglich_ist(): void
    {
        $this->prepareWithoutLetter();
        $ways = [
            'Schalter aus' => [fn () => $this->allow(false), fn () => $this->allow(true)],
            'gleiche Adresse' => [fn () => $this->father->forceFill(['email' => $this->mother->email])->save(), fn () => $this->father->forceFill(['email' => null])->save()],
        ];
        foreach ($ways as $name => [$block, $free]) {
            $this->assertTrue(ParentInvitations::invitable($this->access(), $this->mother->fresh()), $name);
            $this->travel(5)->minutes();
            $block();
            $this->assertFalse(ParentInvitations::invitable($this->access(), $this->mother->fresh()), $name);
            $this->assertSame('revoked', $this->skipReason(SendParentMail::ACCESS_LINK), $name);
            $this->assertSame('revoked', $this->skipReason(SendParentMail::INVITATION), $name);
            foreach ([fn () => app(ParentAccessService::class)->sendLink($this->mother->fresh()), fn () => app(ParentInvitations::class)->invite($this->student->fresh())] as $send) {
                try {
                    $send();
                    $this->fail('Mail trotz: '.$name);
                } catch (ValidationException $e) {
                    $this->assertSame([LoginWithoutLetter::BLOCKED], $e->errors()['parent_access']);
                }
            }
            $free();
        }
        Mail::assertNotSent(ParentInvitationMail::class);
    }

    public function test_standortgespraech_nicht_per_mail_ohne_brief(): void
    {
        app(Settings::class)->set([RegistrySettings::TALK_DATE_MAILS => true], null);
        $this->prepareWithoutLetter();
        $props = TalkDateMails::props($this->student->fresh());
        $this->assertSame('ohne Brief, bitte selbst informieren', collect($props['parents'] ?? [])->firstWhere('name', 'Erika Elternteil')['reason'] ?? null);
        $this->assertSame([0, []], (new \ReflectionMethod(TalkDateMails::class, 'sendParents'))->invoke(app(TalkDateMails::class), $this->student->fresh(), '2027-02-01'));
        $this->assertSame('stale', $this->skipReason(SendParentMail::TALK_DATE, '2027-02-01'));
    }

    public function test_terminmails_und_kalenderdatei_nennen_den_zweck_nicht(): void
    {
        $ics = AppointmentIcs::build(now(), 30, null, 'abc', 0, neutral: true);
        $this->assertStringNotContainsString('Übertritt', $ics);
        foreach ([new ParentAppointmentMail('Erika', 'Montag', $ics, true), new ParentBookingMail('Erika', 'Montag', false, 24, $ics, true), new ParentBookingMail('Erika', null, true, 24, null, true)] as $mail) {
            $text = $mail->envelope()->subject."\n".preg_replace('/Freundliche Grüsse.*/s', '', $mail->render());
            $this->assertStringNotContainsString('Übertritt', $text);
            foreach ($mail->attachments() as $file) {
                $this->assertSame(AppointmentIcs::NEUTRAL_FILENAME, $file->as);
            }
        }
    }

    public function test_tagesgrenze_entwertet_den_laufenden_code_nicht(): void
    {
        config(['eduksx.guest_access.codes_per_day' => 1]);
        $this->askForCode($this->prepareWithoutLetter());
        $code = $this->lastOneTimeCode();
        foreach ([1, 2] as $ignored) {
            $this->travel(2)->minutes();
            $this->post('/eltern/code/anfordern')->assertRedirect('/eltern/einmalcode')->assertSessionHasNoErrors();
        }
        Mail::assertSent(ParentOneTimeCodeMail::class, 1);
        $this->assertSame(2, DB::table('security_events')->where('action', 'parent_access.one_time_code_throttled')->count());
        $this->post('/eltern/einmalcode', ['code' => $code])->assertRedirect('/eltern/uebersicht');
        $details = (string) DB::table('security_events')->where('action', 'login.succeeded')->value('details');
        $this->assertStringContainsString('mail_only', $details);
        $this->assertStringNotContainsString('second_factor', $details);
    }

    public function test_liste_fragt_die_personen_nicht_einzeln_ab(): void
    {
        $this->confirmAddress($this->mother);
        $this->confirmAddress($this->father);
        $this->signInTeacher();
        $count = 0;
        DB::listen(function ($query) use (&$count): void {
            $count += str_contains($query->sql, 'from "transition_guardians"') ? 1 : 0;
        });
        $this->get('/uebertritt/eltern')->assertOk();
        $this->assertSame(1, $count);

        $this->enable();
        $this->flushSession();
        $this->signIn('secretariat');
        $count = 0;
        $this->get("/verwaltung/einschulungen/{$this->round->id}/elternzugaenge")->assertOk();
        $this->assertSame(2, $count);
    }

    public function test_mails_nennen_weder_kind_noch_zweck_und_code_steht_nie_im_betreff(): void
    {
        $token = $this->prepareWithoutLetter();
        $this->askForCode($token);
        $this->travel(2)->minutes();
        app(ParentInvitations::class)->invite($this->student->refresh());
        foreach ([ParentAccessMail::class, ParentOneTimeCodeMail::class, ParentInvitationMail::class] as $class) {
            $mail = Mail::sent($class)->last();
            $text = $mail->envelope()->subject."\n".$mail->render();
            $body = (string) preg_replace('/Freundliche Grüsse.*/s', '', $text);
            foreach (['Übertritt', 'Zoë', 'Bärtschi'] as $word) {
                $this->assertStringNotContainsString($word, $body, $class);
            }
        }
        $code = Mail::sent(ParentOneTimeCodeMail::class)->last();
        $this->assertInstanceOf(ParentOneTimeCodeMail::class, $code);
        $this->assertStringNotContainsString($code->code, (string) $code->envelope()->subject);
        $this->assertStringContainsString('nicht angefordert', $code->render());
    }

    public function test_datenbank_verlangt_bestaetigung_und_verbietet_code(): void
    {
        $this->prepareWithoutLetter();
        foreach ([['login_mode_confirmed_at' => null], ['code_hash' => str_repeat('a', 64), 'code_issued_at' => now()], ['login_mode' => 'x']] as $values) {
            try {
                DB::transaction(fn () => DB::table('parent_accesses')->where('id', $this->access()->id)->update($values));
                $this->fail('CHECK fehlt: '.array_key_first($values));
            } catch (QueryException) {
            }
        }
        $this->assertSame(LoginWithoutLetter::MAIL, $this->access()->login_mode);
        $migration = require database_path('migrations/2026_12_28_100800_add_login_mode_to_parent_accesses.php');
        try {
            $migration->down();
            $this->fail('Rückbau trotz Zugang ohne Brief.');
        } catch (\RuntimeException) {
        }
        app(LoginWithoutLetter::class)->disable($this->access(), false, app(ParentAccessService::class));
        $migration->down();
        $migration->up();
        $this->assertSame(LoginWithoutLetter::LETTER, $this->access()->login_mode);
    }
}
