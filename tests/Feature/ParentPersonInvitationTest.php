<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Http\Controllers\Eltern\DetailsController;
use App\Http\Controllers\Eltern\PersonInvitationController;
use App\Jobs\SendPersonInvitationMail;
use App\Mail\ParentPersonCodeMail;
use App\Mail\ParentPersonInvitationMail;
use App\Models\EmailDispatch;
use App\Models\ParentAccess;
use App\Models\ParentPersonInvitation;
use App\Models\ParentReportItem;
use App\Models\TransitionGuardian;
use App\Models\User;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Second\PersonInvitations;
use App\Transition\Process\TransitionDataEraser;
use App\Transition\RoundClosing;
use App\Transition\SubjectAccess\SubjectAccessReport;
use EduKSX\Core\Settings\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Zweite erziehungsberechtigte Person mit Link und Code einladen (#846, U122, Auflagen 2217–2221). Nur erfundene Daten.
 */
final class ParentPersonInvitationTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private const PERSON = ['first_name' => 'Vera', 'last_name' => 'Zweitmuster', 'email' => 'vera@zweit.example', 'email_repeat' => 'vera@zweit.example'];

    private const OWN = ['last_name' => 'Zweitmuster', 'first_name' => 'Vera', 'authority' => 'parental', 'relationship_type' => 'mother', 'street_address' => 'Zweitweg 2', 'postal_code' => '8888',
        'locality' => 'Musterhausen', 'mobile_phone' => '079 000 00 02', 'phone' => ''];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        $this->father->delete();
        $this->switchOn();
    }

    private function switchOn(bool $on = true): void
    {
        app(Settings::class)->set([RegistrySettings::PARENT_PERSON_INVITATIONS => $on], null);
    }

    private function invite(array $person = []): TestResponse
    {
        return $this->from('/eltern/angaben')->post('/eltern/angaben/einladung', $person + self::PERSON);
    }

    private function invitation(): ParentPersonInvitation
    {
        return ParentPersonInvitation::query()->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    /** @return array{token: string, code: string} Link aus der Mail und Code aus dem Elternzugang */
    private function invited(): array
    {
        $this->signInParent();
        $this->invite()->assertSessionHasNoErrors();
        $token = '';
        Mail::assertSent(ParentPersonInvitationMail::class, function (ParentPersonInvitationMail $mail) use (&$token): bool {
            $token = self::fragmentToken($mail->link);

            return true;
        });
        $code = $this->state()['code'];
        $this->flushSession();

        return ['token' => $token, 'code' => $code];
    }

    /** @return array<string, mixed>|null */
    private function state(): ?array
    {
        return $this->assertParentProps($this->get('/eltern/angaben')->assertOk(), DetailsController::PROPS)['invitation'];
    }

    private function open(string $token, string $code): TestResponse
    {
        return $this->from('/eltern/einladung')->post('/eltern/einladung', ['token' => $token, 'code' => $code]);
    }

    private function wrong(string $code): string
    {
        return ($code[0] === 'A' ? 'B' : 'A').substr($code, 1);
    }

    private function assertEmptied(ParentPersonInvitation $invitation, string $status): void
    {
        $row = DB::table('parent_person_invitations')->where('id', $invitation->id)->first();
        $this->assertSame([$status, null, null, null], [$row->status, $row->person, $row->token_hash, $row->code]);
        $this->assertNotNull($row->closed_at);
    }

    public function test_schalter_aus_ist_vorgabe_und_schliesst_alles(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $this->switchOn(false);
        $this->get('/eltern/einladung')->assertNotFound();
        $this->open($token, $code)->assertNotFound();
        $this->get('/eltern/einladung/angaben')->assertNotFound();
        $this->post('/eltern/einladung/angaben', self::OWN)->assertNotFound();
        $this->signInParentAgain();
        $props = $this->assertParentProps($this->get('/eltern/angaben')->assertOk(), DetailsController::PROPS);
        $this->assertNull($props['invitation']);
        $this->assertTrue($props['can_report_second']);
        $this->invite()->assertNotFound();
        $this->delete('/eltern/angaben/einladung')->assertNotFound();
        $this->post('/eltern/angaben/einladung/code')->assertNotFound();
        $this->post('/eltern/vorschau/mail/eltern-person-einladung')->assertNotFound();
        PersonInvitations::prune();
        $this->assertEmptied($this->invitation(), 'expired');
        $this->assertFalse(app(Settings::class)->definition(RegistrySettings::PARENT_PERSON_INVITATIONS)->default);
    }

    public function test_einladen_mail_ohne_code_und_namen_code_nur_im_elternzugang(): void
    {
        $this->signInParent();
        $this->assertTrue($this->state()['possible']);
        // mit Einladung gibt es das alte Melden nicht
        $this->post('/eltern/angaben/zweite-person', ['last_name' => 'Zweitmuster'])->assertNotFound();
        $this->invite()->assertSessionHasNoErrors();
        $state = $this->state();
        $this->assertSame(['open', 'Vera Zweitmuster', 'vera@zweit.example', false], [$state['status'], $state['name'], $state['email'], $state['possible']]);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{4} [A-Z0-9]{4}$/', $state['code']);

        Mail::assertSent(ParentPersonInvitationMail::class, function (ParentPersonInvitationMail $mail) use ($state): bool {
            $text = $mail->render().$mail->subject;
            foreach ([$state['code'], str_replace(' ', '', $state['code']), 'Vera', 'Zweitmuster', $this->mother->last_name, $this->student->given_name, $this->student->family_name, 'Übertritt'] as $never) {
                $this->assertStringNotContainsString($never, $text, $never);
            }
            $this->assertStringContainsString('/eltern/einladung#t=registry_pin_', $mail->link);

            return $mail->hasTo('vera@zweit.example');
        });

        // Datenbank, Versandprotokoll und Sicherheitsprotokoll ohne Klartext
        $row = json_encode(DB::table('parent_person_invitations')->first());
        $logs = json_encode([DB::table('security_events')->get(), DB::table('email_dispatches')->get(), DB::table('data_changes')->get()]);
        foreach (['Zweitmuster', 'vera@zweit.example', str_replace(' ', '', $state['code'])] as $value) {
            $this->assertStringNotContainsString($value, (string) $row);
            $this->assertStringNotContainsString($value, (string) $logs);
        }
        $this->assertSame('sent', EmailDispatch::query()->where('message_type', 'parent_person_invite')->sole()->status);
        $this->invite()->assertSessionHasErrors('invitation');
        $this->assertSame(1, ParentPersonInvitation::query()->count());
    }

    public function test_code_per_mail_nur_an_die_einladende_person(): void
    {
        $this->signInParent();
        $this->invite();
        for ($i = 0; $i < PersonInvitations::MAX_CODE_MAILS; $i++) {
            $this->post('/eltern/angaben/einladung/code')->assertSessionHasNoErrors();
        }
        $this->post('/eltern/angaben/einladung/code')->assertSessionHasErrors('invitation');
        $code = $this->state()['code'];
        Mail::assertSentTimes(ParentPersonCodeMail::class, PersonInvitations::MAX_CODE_MAILS);
        Mail::assertSent(ParentPersonCodeMail::class, function (ParentPersonCodeMail $mail) use ($code): bool {
            $text = $mail->render();
            $this->assertStringContainsString($code, $text);
            $this->assertStringNotContainsString($code, (string) $mail->subject);
            $this->assertStringNotContainsString('Zweitmuster', $text);
            $this->assertStringNotContainsString('#t=', $text);

            return $mail->hasTo($this->mother->email) && ! $mail->hasTo('vera@zweit.example');
        });
    }

    public function test_eingaben_werden_geprueft(): void
    {
        $this->signInParent();
        $this->invite(['email_repeat' => 'vera@zweit.example.ch'])->assertSessionHasErrors('email_repeat');
        $this->invite(['email' => 'kein', 'email_repeat' => 'kein'])->assertSessionHasErrors('email');
        $this->invite(['first_name' => ' '])->assertSessionHasErrors('first_name');
        $this->invite(['email' => strtoupper((string) $this->mother->email), 'email_repeat' => strtoupper((string) $this->mother->email)])->assertSessionHasErrors('email');
        $this->assertSame(0, ParentPersonInvitation::query()->count());
    }

    public function test_link_und_code_oeffnen_nur_die_eigenen_angaben(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $this->get('/eltern/einladung/angaben')->assertRedirect('/eltern/einladung');
        $this->open($token, strtolower($code))->assertRedirect('/eltern/einladung/angaben');
        $response = $this->get('/eltern/einladung/angaben')->assertOk();
        $props = $this->assertParentProps($response, ['person', 'relationships', 'authorities', 'minutes']);
        $this->assertSame(['first_name' => 'Vera', 'last_name' => 'Zweitmuster', 'email' => 'vera@zweit.example'], $props['person']);
        foreach ([$this->student->given_name, $this->student->family_name, $this->mother->last_name, (string) $this->mother->email, $this->student->id] as $never) {
            $this->assertStringNotContainsString($never, (string) $response->getContent());
        }
        // kein Zugang zum Elternzugang
        $this->get('/eltern/uebersicht')->assertRedirect('/eltern/abgemeldet');

        $this->post('/eltern/einladung/angaben', ['relationship_type' => '', 'mobile_phone' => '12'] + self::OWN)->assertSessionHasErrors(['relationship_type', 'mobile_phone']);
        $this->assertSame('open', $this->invitation()->status);
        // die Adresse der Einladung gilt, nicht eine mitgeschickte
        $this->post('/eltern/einladung/angaben', self::OWN + ['email' => 'andere@zweit.example'])->assertRedirect('/eltern/einladung')->assertSessionHasNoErrors();
        $items = ParentReportItem::query()->get();
        $this->assertSame('vera@zweit.example', $items->firstWhere('field', 'email')->new_value);
        $this->assertSame([null], $items->pluck('parent_access_id')->unique()->all());
        $this->assertCount(9, $items);
        $this->assertEmptied($this->invitation(), 'submitted');
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $this->student->id)->count());
        // nur einmal
        $this->get('/eltern/einladung/angaben')->assertRedirect('/eltern/einladung');
        $this->open($token, $code)->assertSessionHasErrors('code');

        // die einladende Person sieht nur den Stand
        $this->signInParentAgain();
        $content = (string) $this->get('/eltern/angaben')->getContent();
        $this->assertSame(['submitted', false], [$this->state()['status'], $this->state()['possible']]);
        foreach (['Zweitweg', 'Zweitmuster', '079 000 00 02'] as $never) {
            $this->assertStringNotContainsString($never, $content);
        }
    }

    public function test_sekretariat_uebernimmt_mit_hinweis(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $this->open($token, $code);
        $this->post('/eltern/einladung/angaben', self::OWN)->assertSessionHasNoErrors();
        $this->flushSession();
        $this->actingAs(User::factory()->role('secretariat')->withTwoFactor()->create())->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $message = $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertOk()->viewData('page')['props']['messages'][0];
        $this->assertTrue($message['invited']);
        $this->assertSame('second_guardian', $message['kind']);
        $this->post($message['url'].'/uebernehmen', ['items' => $message['items']])->assertSessionHasErrors('report');
        $this->post($message['url'].'/uebernehmen', ['items' => $message['items'], 'checked' => true])->assertSessionHasNoErrors();
        $guardian = TransitionGuardian::query()->where('transition_student_id', $this->student->id)->where('last_name', 'Zweitmuster')->sole();
        $this->assertSame(['Vera', 'mother', 'vera@zweit.example', 'Zweitweg 2'], [$guardian->first_name, $guardian->relationship_type->value, $guardian->email, $guardian->details['street_address']]);
        // Übernehmen gibt keinen Elternzugang
        $this->assertSame(0, ParentAccess::query()->where('transition_guardian_id', $guardian->id)->count());
    }

    public function test_falsche_codes_eine_meldung_und_nach_fuenf_ist_schluss(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        // unvollständig zählt nicht
        $this->open($token, 'ABC')->assertSessionHasErrors('code');
        $this->assertSame(0, $this->invitation()->failed_attempts);
        for ($i = 0; $i < PersonInvitations::MAX_ATTEMPTS; $i++) {
            $this->open($token, $this->wrong($code))->assertSessionHasErrors(['code' => PersonInvitationController::FAILED]);
        }
        $this->open('registry_pin_'.str_repeat('x', 43), $code)->assertSessionHasErrors(['code' => PersonInvitationController::FAILED]);
        $this->open($token, $code)->assertSessionHasErrors(['code' => PersonInvitationController::FAILED]);
        $this->assertEmptied($this->invitation(), 'expired');
        $this->signInParentAgain();
        $this->assertSame(['expired', true], [$this->state()['status'], $this->state()['possible']]);
    }

    public function test_ablauf_und_zurueckziehen(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $this->travel(PersonInvitations::DAYS)->days();
        $this->travel(1)->minutes();
        $this->open($token, $code)->assertSessionHasErrors('code');
        $this->artisan('registry:elternmeldungen-aufraeumen')->assertSuccessful();
        $this->assertEmptied($this->invitation(), 'expired');

        $this->signInParentAgain();
        $this->invite()->assertSessionHasNoErrors();
        $this->delete('/eltern/angaben/einladung')->assertSessionHasNoErrors();
        $this->assertSame(1, ParentPersonInvitation::query()->where('status', 'withdrawn')->count());
        $this->assertSame(0, ParentPersonInvitation::query()->whereNotNull('person')->count());
        $this->delete('/eltern/angaben/einladung')->assertSessionHasErrors('invitation');
    }

    public function test_hoechstens_fuenf_je_kind(): void
    {
        $this->signInParent();
        for ($i = 0; $i < PersonInvitations::MAX_PER_STUDENT; $i++) {
            $this->invite()->assertSessionHasNoErrors();
            $this->delete('/eltern/angaben/einladung')->assertSessionHasNoErrors();
            $this->travel(2)->minutes();
        }
        $this->assertFalse($this->state()['possible']);
        $this->invite()->assertSessionHasErrors(['invitation' => PersonInvitations::NOT_POSSIBLE]);
    }

    public function test_schutz_der_kontaktangaben_und_widerruf_beenden_die_einladung(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $this->open($token, $code)->assertRedirect('/eltern/einladung/angaben');
        $this->student->forceFill(['contact_protected_at' => now()])->save();
        $this->get('/eltern/einladung/angaben')->assertRedirect('/eltern/einladung');
        $this->post('/eltern/einladung/angaben', self::OWN)->assertRedirect('/eltern/einladung');
        $this->assertSame(0, ParentReportItem::query()->count());
        $this->open($token, $code)->assertSessionHasErrors(['code' => PersonInvitationController::FAILED]);
        $this->signInParentAgain();
        $this->assertFalse($this->state()['possible']);
        $this->invite()->assertSessionHasErrors(['invitation' => PersonInvitations::NOT_POSSIBLE]);

        $this->student->forceFill(['contact_protected_at' => null])->save();
        ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->update(['revoked_at' => now()]);
        $this->open($token, $code)->assertSessionHasErrors('code');
    }

    public function test_sitzung_laeuft_nach_30_minuten_ab(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $this->open($token, $code);
        $this->travel(PersonInvitations::SESSION_MINUTES + 1)->minutes();
        $this->post('/eltern/einladung/angaben', self::OWN)->assertRedirect('/eltern/einladung')->assertSessionHasErrors('code');
        $this->assertSame(0, ParentReportItem::query()->count());
    }

    public function test_versand_prueft_beim_senden_und_traegt_keine_daten(): void
    {
        $this->signInParent();
        $this->invite();
        $invitation = $this->invitation();
        $job = new SendPersonInvitationMail(EmailDispatch::query()->where('message_type', 'parent_person_invite')->sole()->id, $invitation->organization_id, $invitation->id, SendPersonInvitationMail::INVITE, 'registry_pin_falsch');
        $this->assertStringNotContainsString('Zweitmuster', serialize($job));
        $job->handle();
        $this->assertSame('skipped_stale', EmailDispatch::query()->where('message_type', 'parent_person_invite')->sole()->error_code);
        Mail::assertSentTimes(ParentPersonInvitationMail::class, 1);
    }

    public function test_vorschau_nur_eigene_mails_mit_anmeldung(): void
    {
        $this->postJson('/eltern/vorschau/mail/eltern-person-code')->assertUnauthorized();
        $this->signInParent();
        foreach (['eltern-person-einladung', 'eltern-person-code'] as $key) {
            $this->postJson('/eltern/vorschau/mail/'.$key)->assertOk()->assertJsonStructure(['subject', 'blocks'])->assertSee('Haben Sie ');
        }
        $this->postJson('/eltern/vorschau/mail/eltern-zugang')->assertNotFound();
    }

    public function test_abschluss_loescht_und_datenbank_erzwingt_leeren(): void
    {
        $this->signInParent();
        $this->invite();
        try {
            DB::transaction(fn () => DB::table('parent_person_invitations')->update(['status' => 'expired', 'closed_at' => now()]));
            $this->fail('Beendete Einladung darf keine Angaben behalten');
        } catch (QueryException) {
        }
        app(RoundClosing::class)->close($this->round->refresh());
        $this->assertSame(0, DB::table('parent_person_invitations')->count());
    }

    public function test_abgelaufene_einladung_laesst_schon_vor_dem_aufraeumen_neu_einladen(): void
    {
        $this->invited();
        $this->travel(PersonInvitations::DAYS)->days();
        $this->signInParentAgain();
        // der tägliche Lauf war noch nicht: Anzeige und Absenden müssen trotzdem übereinstimmen
        $this->assertSame('open', $this->invitation()->status);
        $state = $this->state();
        $this->assertSame(['expired', null, null], [$state['status'], $state['name'], $state['code']]);
        $this->assertTrue($state['possible'], 'Nach dem Ablauf muss der Knopf «Zweite Person einladen» erscheinen');
        $this->invite()->assertSessionHasNoErrors();
        $this->assertSame(['expired', 'open'], ParentPersonInvitation::query()->orderBy('status')->pluck('status')->all());
    }

    public function test_zurueckziehen_und_mit_richtiger_adresse_neu_senden(): void
    {
        $this->signInParent();
        $this->invite(['email' => 'vrea@zweit.example', 'email_repeat' => 'vrea@zweit.example'])->assertSessionHasNoErrors();
        $oldCode = $this->state()['code'];
        $this->delete('/eltern/angaben/einladung')->assertSessionHasNoErrors();
        $this->assertEmptied($this->invitation(), 'withdrawn');
        $state = $this->state();
        $this->assertSame(['withdrawn', true, null, null], [$state['status'], $state['possible'], $state['email'], $state['code']]);

        $this->travel(1)->minutes();
        $this->invite()->assertSessionHasNoErrors();
        $state = $this->state();
        $this->assertSame(['open', 'vera@zweit.example'], [$state['status'], $state['email']]);
        $mails = Mail::sent(ParentPersonInvitationMail::class)->values();
        $this->assertCount(2, $mails);
        $this->assertTrue($mails[0]->hasTo('vrea@zweit.example'));
        $this->assertTrue($mails[1]->hasTo('vera@zweit.example') && ! $mails[1]->hasTo('vrea@zweit.example'));
        $oldToken = self::fragmentToken($mails[0]->link);
        $newToken = self::fragmentToken($mails[1]->link);

        // der Link an die falsche Adresse öffnet nichts mehr, auch nicht mit dem neuen Code
        $this->flushSession();
        foreach ([$oldCode, $state['code']] as $code) {
            $this->open($oldToken, $code)->assertSessionHasErrors(['code' => PersonInvitationController::FAILED]);
        }
        $this->assertSame(0, $this->invitation()->failed_attempts);
        $this->open($newToken, $state['code'])->assertRedirect('/eltern/einladung/angaben');
    }

    public function test_falscher_code_zeigt_keine_angaben_und_beendet_auch_offene_eingaben(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        for ($i = 1; $i < PersonInvitations::MAX_ATTEMPTS; $i++) {
            $this->open($token, $this->wrong($code))->assertRedirect('/eltern/einladung');
            $content = (string) $this->get('/eltern/einladung')->assertOk()->getContent();
            foreach (['Vera', 'Zweitmuster', 'vera@zweit.example', $this->mother->last_name, $this->student->given_name] as $never) {
                $this->assertStringNotContainsString($never, $content);
            }
            $this->get('/eltern/einladung/angaben')->assertRedirect('/eltern/einladung');
            $this->assertSame([$i, 'open'], [$this->invitation()->failed_attempts, $this->invitation()->status]);
        }
        // der richtige Code gilt noch, setzt die Zählung aber nicht zurück
        $this->open($token, $code)->assertRedirect('/eltern/einladung/angaben');
        $this->open($token, $this->wrong($code))->assertSessionHasErrors('code');
        $this->assertEmptied($this->invitation(), 'expired');
        $this->post('/eltern/einladung/angaben', self::OWN)->assertRedirect('/eltern/einladung')->assertSessionHasErrors('code');
        $this->assertSame(0, ParentReportItem::query()->count());
    }

    public function test_ohne_anmeldung_und_fuer_eltern_anderer_kinder_gesperrt(): void
    {
        $this->invited();
        $sent = Mail::sent(ParentPersonCodeMail::class)->count();
        foreach (['post' => ['/eltern/angaben/einladung', '/eltern/angaben/einladung/code'], 'delete' => ['/eltern/angaben/einladung']] as $method => $urls) {
            foreach ($urls as $url) {
                $this->{$method}($url, self::PERSON)->assertRedirect('/eltern/abgemeldet');
            }
        }

        $this->signInParent($this->foreignGuardian);
        $response = $this->get('/eltern/angaben')->assertOk();
        $this->assertStringNotContainsString('Zweitmuster', (string) $response->getContent());
        $this->assertSame([null, null], [$this->state()['status'], $this->state()['code']]);
        $this->delete('/eltern/angaben/einladung')->assertSessionHasErrors('invitation');
        $this->post('/eltern/angaben/einladung/code')->assertSessionHasErrors('invitation');
        $this->assertSame('open', $this->invitation()->status);
        $this->assertSame($sent, Mail::sent(ParentPersonCodeMail::class)->count());
        $this->assertSame(1, ParentPersonInvitation::query()->count());
    }

    public function test_keine_einladung_wenn_die_zweite_person_erfasst_ist(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'last_name' => 'Neumuster', 'first_name' => 'Nora', 'email' => 'nora@neu.example']);
        $this->open($token, $code)->assertSessionHasErrors(['code' => PersonInvitationController::FAILED]);
        $this->signInParentAgain();
        $this->assertNull($this->state());
        $this->invite()->assertSessionHasErrors(['invitation' => PersonInvitations::NOT_POSSIBLE]);
        Mail::assertSentTimes(ParentPersonInvitationMail::class, 1);
    }

    public function test_sekretariat_sieht_alle_angaben_und_ablehnen_erfasst_niemanden(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $this->open($token, $code);
        $this->post('/eltern/einladung/angaben', self::OWN)->assertSessionHasNoErrors();
        $this->flushSession();
        $this->actingAs(User::factory()->role('secretariat')->withTwoFactor()->create())->withSession([TwoFactor::SESSION_CONFIRMED => now()->getTimestamp()]);
        $message = $this->get('/verwaltung/einschulungen/'.$this->round->id.'/elternmeldungen')->assertOk()->viewData('page')['props']['messages'][0];
        $reported = array_column($message['changes'], 'reported', 'field');
        $this->assertSame(['Zweitmuster', 'Vera', 'vera@zweit.example', 'Zweitweg 2', '8888', 'Musterhausen'],
            array_map(fn (string $f): ?string => $reported[$f] ?? null, ['last_name', 'first_name', 'email', 'street_address', 'postal_code', 'locality']));
        $this->assertNotEmpty($reported['mobile_phone']);
        $this->post($message['url'].'/verwerfen', ['items' => $message['items']])->assertSessionHasNoErrors();
        $this->assertSame(1, TransitionGuardian::query()->where('transition_student_id', $this->student->id)->count());
        $this->assertSame(0, ParentReportItem::query()->whereNotNull('new_value')->count());

        // danach ist eine neue Einladung möglich
        auth()->logout();
        $this->signInParentAgain();
        $this->assertTrue(PersonInvitations::possible(ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole()));
        $this->invite()->assertSessionHasNoErrors();
        $this->assertSame(2, ParentPersonInvitation::query()->count());
    }

    public function test_ohne_brief_keine_einladung(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole()
            ->forceFill(['login_mode' => LoginWithoutLetter::MAIL, 'login_mode_confirmed_at' => now(), 'code_expires_at' => null, 'link_token_hash' => null])->save();
        $this->open($token, $code)->assertSessionHasErrors(['code' => PersonInvitationController::FAILED]);
        $this->assertFalse(PersonInvitations::possible(ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole()));
        foreach (['eltern.details.invitation', 'eltern.details.invitation.code', 'eltern.details.invitation.destroy'] as $route) {
            $this->assertNotContains($route, LoginWithoutLetter::ROUTES);
        }
    }

    public function test_nicht_eintretend_loescht_die_einladung(): void
    {
        $this->invited();
        TransitionDataEraser::forgetPersonal($this->student->refresh());
        $this->assertSame(0, DB::table('parent_person_invitations')->count());
    }

    public function test_token_nie_in_der_sitzung(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $this->open($token, $this->wrong($code))->assertSessionHasErrors('code');
        $this->assertStringNotContainsString($token, (string) json_encode(session()->all()));
    }

    public function test_gesperrter_zugang_oder_neue_adresse_beendet_die_einladung(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $access = ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole();
        $access->forceFill(['locked_at' => now()])->save();
        $this->open($token, $code)->assertSessionHasErrors('code');
        $access->forceFill(['locked_at' => null])->save();
        $this->mother->refresh()->forceFill(['email' => 'neue.person@eltern.example'])->save();
        $this->open($token, $code)->assertSessionHasErrors('code');
        PersonInvitations::prune();
        $this->assertEmptied($this->invitation(), 'expired');
    }

    public function test_nach_ablehnung_sieht_die_einladende_person_das_ende_der_pruefung(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $this->open($token, $code);
        $this->post('/eltern/einladung/angaben', self::OWN)->assertSessionHasNoErrors();
        app(ParentReports::class)->decideSecondGuardian($this->student, false, ParentReportItem::query()->pluck('id')->all(), null);
        $this->signInParentAgain();
        $this->assertSame([PersonInvitations::CHECKED, true], [$this->state()['status'], $this->state()['possible']]);
    }

    public function test_auskunft_nennt_einladung_ohne_angaben_der_eingeladenen(): void
    {
        ['token' => $token, 'code' => $code] = $this->invited();
        $this->open($token, $code);
        $this->post('/eltern/einladung/angaben', self::OWN)->assertSessionHasNoErrors();
        $report = new \ReflectionClass(SubjectAccessReport::class);
        $items = ParentReportItem::query()->get()->all();
        $entries = $report->getMethod('reports')->invoke($report->newInstanceWithoutConstructor(), $items, $this->mother);
        $this->assertCount(1, $entries);
        $this->assertStringNotContainsString('Telefon', (string) json_encode($entries));
        $fields = $report->getMethod('invitations')->invoke(null, ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole());
        $this->assertStringContainsString('Angaben eingereicht', $fields);
    }
}
