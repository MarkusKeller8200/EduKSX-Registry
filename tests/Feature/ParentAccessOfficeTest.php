<?php

namespace Tests\Feature;

use App\Auth\TwoFactor;
use App\Mail\ParentAccessMail;
use App\Mail\ParentConfirmMail;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Access\ParentCode;
use App\Transition\RestoreHold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentOneTimeCodes;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * Elternzugang durch die Verwaltung (#916, Auflagen 2310–2313): ansehen, Verlauf, Bestätigung, Link und Brief neu auslösen.
 */
final class ParentAccessOfficeTest extends TestCase
{
    use ParentOneTimeCodes, RefreshDatabase, TransitionFixtures;

    private TransitionGuardian $mother;

    private TransitionGuardian $father;

    private ParentAccess $access;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['registry.parents.enabled' => true]);
        $this->createClassWithStudents();
        $this->mother = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example']);
        $this->father = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father', 'last_name' => 'Vaterteil', 'first_name' => 'Emil', 'email' => 'emil.vaterteil@eltern.example']);
        $this->access = app(ParentAccessService::class)->accessFor($this->mother);
        $this->url = '/verwaltung/elternzugaenge/'.$this->access->id;
    }

    private function confirmAddress(): void
    {
        app(EmailConfirmations::class)->request($this->mother);
        $mail = Mail::sent(ParentConfirmMail::class)->last();
        $this->assertInstanceOf(ParentConfirmMail::class, $mail);
        $this->assertTrue(app(EmailConfirmations::class)->confirm(substr($mail->link, (int) strpos($mail->link, '#t=') + 3)));
        $this->travel(2)->minutes();
        $this->access->refresh();
    }

    public function test_einzelheiten_nur_tage_und_zahlen_ohne_adresse(): void
    {
        $this->confirmAddress();
        $this->signIn('secretariat');
        $response = $this->getJson($this->url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertEqualsCanonicalizing(['confirmed_on', 'confirmation_requested_on', 'link_sent_on', 'link_valid_until', 'code_issued_on', 'code_valid_until', 'code_issued_by_office', 'without_letter',
            'last_used_on', 'failed_attempts', 'lock_after', 'locked_on', 'revoked_on', 'blocked'], array_keys((array) $response->json()));
        $response->assertJsonPath('confirmed_on', now('Europe/Zurich')->toDateString())->assertJsonPath('failed_attempts', 0)->assertJsonPath('lock_after', 10);
        $this->assertStringNotContainsString('eltern.example', (string) $response->getContent());
    }

    public function test_verlauf_nur_dieser_zugang_nur_tag_und_art_ohne_anmeldungen(): void
    {
        $this->confirmAddress();
        $other = app(ParentAccessService::class)->accessFor($this->father);
        app(EmailConfirmations::class)->request($this->father);
        $this->signIn('secretariat');
        $this->post($this->url.'/link')->assertSessionHasNoErrors();
        // Anmeldeversuche gehören nicht in den Verlauf
        app(ParentAccessService::class)->verify('unbekannt', self::paperCode());
        app(ParentAccessService::class)->issueCode($this->mother->refresh(), false, byOffice: true);
        DB::table('guest_accesses')->where('id', $this->access->refresh()->guest_access_id)->update(['failed_attempts' => 9]);
        $mail = Mail::sent(ParentAccessMail::class)->last();
        $this->assertInstanceOf(ParentAccessMail::class, $mail);
        app(ParentAccessService::class)->verify(substr($mail->link, (int) strpos($mail->link, '#t=') + 3), (string) ParentCode::normalize(self::paperCode()));
        $this->assertNotNull($this->access->refresh()->locked_at);

        $response = $this->getJson($this->url.'/verlauf')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('more', false);
        $entries = (array) $response->json('entries');
        $this->assertSame([
            ['Nach zu vielen Fehlversuchen gesperrt', 'automatisch'],
            ['Brief mit Code gedruckt', 'Schule'],
            ['Link gesendet', 'Schule'],
            ['E-Mail-Adresse bestätigt', 'Elternzugang'],
            ['Bestätigung der E-Mail-Adresse angefordert', 'System'],
        ], array_map(fn (array $e): array => [$e['event'], $e['by']], $entries));
        foreach ($entries as $entry) {
            $this->assertSame(['on', 'event', 'by'], array_keys($entry));
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $entry['on']);
        }
        $this->getJson('/verwaltung/elternzugaenge/'.$other->id.'/verlauf')->assertJsonCount(1, 'entries');
    }

    public function test_verlauf_hoechstens_50_eintraege(): void
    {
        for ($i = 0; $i < 51; $i++) {
            app(ParentAccessService::class)->unlock($this->access);
        }
        $this->signIn('secretariat');
        $this->getJson($this->url.'/verlauf')->assertJsonCount(50, 'entries')->assertJsonPath('more', true);
    }

    public function test_bestaetigung_und_link_durch_die_verwaltung(): void
    {
        $user = $this->signIn('secretariat');
        $this->post($this->url.'/link')->assertSessionHasErrors('parent_access');
        $this->post($this->url.'/bestaetigung')->assertSessionHasNoErrors();
        Mail::assertSent(ParentConfirmMail::class, 1);
        $this->assertSame($user->id, DB::table('security_events')->where('action', 'parent_access.confirmation_requested')->value('actor_id'));
        // Drosselung je Zugang gilt auch hier
        $this->post($this->url.'/bestaetigung')->assertSessionHasErrors('parent_access');

        $this->travel(2)->minutes();
        $this->confirmAddress();
        $this->post($this->url.'/bestaetigung')->assertSessionHasErrors('parent_access');
        $this->post($this->url.'/link')->assertSessionHasNoErrors();
        $first = $this->access->refresh()->link_token_hash;
        $this->travel(2)->minutes();
        $this->post($this->url.'/link')->assertSessionHasNoErrors();
        $this->assertNotSame($first, $this->access->refresh()->link_token_hash);
        Mail::assertSent(ParentAccessMail::class, 2);
    }

    public function test_brief_mit_code_neuer_code_nur_mit_rueckfrage_klassenlehrperson_sieht_es(): void
    {
        $this->signIn('secretariat');
        // ohne bestätigte Adresse kein Brief durch die Verwaltung
        $this->postJson($this->url.'/brief')->assertStatus(422);
        $this->get($this->url.'/brief/vorschau.pdf')->assertNotFound();
        $this->assertNull(self::letterHash($this->mother));

        $this->confirmAddress();
        $this->get($this->url.'/brief/vorschau.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertNull(self::letterHash($this->mother));
        $response = $this->postJson($this->url.'/brief')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $first = self::letterHash($this->mother);
        $this->assertNotNull($first);
        $this->postJson($this->url.'/brief')->assertStatus(422);
        $this->assertSame($first, self::letterHash($this->mother));
        $this->postJson($this->url.'/brief', ['new_code' => true])->assertOk();
        $this->assertNotSame($first, self::letterHash($this->mother));
        $log = DB::table('security_events')->where('action', 'like', 'parent_access.%')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('eltern.example', $log);
        $this->assertStringNotContainsString((string) self::letterHash($this->mother), $log);

        $this->flushSession();
        $this->signInTeacher();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.guardians.0.code_by_office', true));
        // druckt sie selbst einen neuen, gilt wieder ihrer
        app(ParentAccessService::class)->issueCode($this->mother->refresh(), true);
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('students.0.guardians.0.code_by_office', false));
    }

    public function test_jede_sperre_weist_alle_drei_aktionen_ab(): void
    {
        $this->confirmAddress();
        app(ParentAccessService::class)->issueCode($this->mother->refresh(), false, byOffice: true);
        $this->signIn('secretariat');
        $check = function (string $case): void {
            Mail::fake();
            $hash = self::letterHash($this->mother);
            $this->assertNotNull($hash);
            foreach (['bestaetigung', 'link', 'brief'] as $action) {
                $this->postJson("{$this->url}/{$action}", ['new_code' => true])->assertStatus(422);
            }
            foreach (['confirm', 'link', 'letter'] as $key) {
                $this->assertNotNull($this->getJson($this->url)->json("blocked.{$key}"), "{$case}: {$key}");
            }
            Mail::assertNothingSent();
            $this->assertSame($hash, self::letterHash($this->mother), $case);
        };
        foreach (['locked_at', 'revoked_at', 'no_access_at'] as $field) {
            $this->access->refresh()->forceFill([$field => now()])->save();
            $check($field);
            $this->access->refresh()->forceFill([$field => null])->save();
        }
        $this->mother->forceFill(['no_delivery_at' => now()])->save();
        $check('keine Zustellung');
        $this->mother->forceFill(['no_delivery_at' => null, 'authority' => 'none'])->save();
        $check('nicht berechtigt');
        $this->mother->forceFill(['authority' => 'parental'])->save();
        $this->student->forceFill(['not_entering_at' => now()])->save();
        $check('nicht eintretend');
        $this->student->forceFill(['not_entering_at' => null])->save();
        RestoreHold::hold();
        $check('nach dem Zurückspielen');
        RestoreHold::confirm($this->round->refresh());
        $this->round->refresh()->forceFill(['reopened_at' => now()])->save();
        $check('wieder geöffnet');
    }

    public function test_ohne_brief_kein_brief_und_datum_faellt_mit_dem_code(): void
    {
        $this->confirmAddress();
        $service = app(ParentAccessService::class);
        $service->issueCode($this->mother->refresh(), false, byOffice: true);
        $this->assertNotNull($this->access->refresh()->code_issued_by_office_at);
        $service->revoke($this->access);
        $this->assertNull($this->access->refresh()->code_issued_by_office_at);
        $service->restore($this->access);
        $service->issueCode($this->mother->refresh(), false, byOffice: true);
        $service->setNoAccess($this->mother, true);
        $this->assertNull($this->access->refresh()->code_issued_by_office_at);
        $service->setNoAccess($this->mother, false);

        $this->travel(2)->minutes();
        $this->confirmAddress();
        $this->access->forceFill(['login_mode_confirmed_at' => now(), 'login_mode' => 'mail'])->save();
        $this->signIn('secretariat');
        $this->postJson($this->url.'/brief')->assertStatus(422);
        // Schalter aus: Auch ein Link führte nicht hinein
        $this->postJson($this->url.'/link')->assertStatus(422);
        $this->getJson($this->url)->assertJsonPath('blocked.letter', 'Diese Person meldet sich ohne Brief an.');
    }

    public function test_rechte_schalter_fremde_schule_und_zweiter_faktor(): void
    {
        $this->confirmAddress();
        $reads = ['', '/verlauf', '/brief/vorschau.pdf'];
        $writes = ['/bestaetigung', '/link', '/brief'];

        $this->signIn('editor');
        foreach ($reads as $path) {
            $this->getJson($this->url.$path)->assertForbidden();
        }
        foreach ($writes as $path) {
            $this->postJson($this->url.$path)->assertForbidden();
        }

        $this->signIn('secretariat');
        $this->withSession([TwoFactor::SESSION_CONFIRMED => now()->subMinutes(11)->getTimestamp()]);
        foreach ($writes as $path) {
            $this->postJson($this->url.$path)->assertStatus(423);
        }

        $this->signIn('secretariat');
        $home = config('registry.organization_id');
        config(['registry.organization_id' => '019a0000-0000-7000-8000-0000000000ff']);
        $this->assertNull(ParentAccess::query()->find($this->access->id));
        foreach ($reads as $path) {
            $this->getJson($this->url.$path)->assertNotFound();
        }
        $this->postJson($this->url.'/link')->assertNotFound();
        config(['registry.organization_id' => $home]);

        config(['registry.parents.enabled' => false]);
        foreach ($reads as $path) {
            $this->getJson($this->url.$path)->assertNotFound();
        }
        $this->postJson($this->url.'/link')->assertNotFound();
    }
}
