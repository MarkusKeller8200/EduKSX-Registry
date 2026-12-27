<?php

namespace Tests\Feature;

use App\Mail\ParentConfirmMail;
use App\Mail\ParentInvitationMail;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Letter\ParentLetterPdf;
use EduKSX\Core\Settings\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\ParentAccessFixtures;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/**
 * «Elterninfo» in drei Registern (#682, U84, Auflagen 1860–1863): Bestätigung bei der ganzen Klasse anfordern, Anzahl
 * Briefe wie im PDF, Vorschau aus der versendeten Mail. Nur erfundene Daten.
 */
final class ParentCockpitTest extends TestCase
{
    use ParentAccessFixtures, RefreshDatabase, TransitionFixtures;

    private TransitionGuardian $other;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->createClassWithStudents();
        $this->createGuardians();
        $student = $this->class->students()->where('given_name', 'Léa')->sole();
        $this->other = TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Testmutter', 'first_name' => 'Tina', 'email' => 'tina.test@eltern.example']);
    }

    private function confirmable(int $expected): void
    {
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('confirmable', $expected));
    }

    public function test_alle_anfragen_nur_wo_die_anfrage_fehlt(): void
    {
        // Mutter bestätigt, Vater schon angefragt: nur Tina fehlt
        $this->confirmAddress($this->mother);
        app(EmailConfirmations::class)->request($this->father);
        $pending = ParentAccess::query()->where('transition_guardian_id', $this->father->id)->sole()->confirm_token_hash;
        $this->travel(2)->minutes();
        Mail::fake();
        $this->signInTeacher();
        $this->confirmable(1);

        $this->post('/uebertritt/eltern/bestaetigungen')->assertSessionHasNoErrors()->assertSessionHas('status', 'Die Anfrage ist unterwegs (1 E-Mail).');
        Mail::assertSent(ParentConfirmMail::class, 1);
        Mail::assertSent(ParentConfirmMail::class, fn (ParentConfirmMail $m): bool => $m->hasTo('tina.test@eltern.example'));
        // die offene Anfrage des Vaters bleibt gültig
        $this->assertSame($pending, ParentAccess::query()->where('transition_guardian_id', $this->father->id)->sole()->confirm_token_hash);
        $this->confirmable(0);

        // nichts mehr offen
        $this->post('/uebertritt/eltern/bestaetigungen')->assertSessionHasErrors('parent_access');
        Mail::assertSent(ParentConfirmMail::class, 1);
    }

    public function test_alle_anfragen_ohne_vermerke_ohne_adresse_und_ohne_fremde_klasse(): void
    {
        $this->mother->forceFill(['no_delivery_at' => now()])->save();
        app(ParentAccessService::class)->setNoAccess($this->father, true);
        $this->other->forceFill(['email' => null])->save();
        $this->signInTeacher();
        $this->confirmable(0);
        $this->post('/uebertritt/eltern/bestaetigungen')->assertSessionHasErrors('parent_access');

        $this->other->forceFill(['email' => 'tina.test@eltern.example'])->save();
        $this->confirmable(1);
        $this->post('/uebertritt/eltern/bestaetigungen')->assertSessionHasNoErrors();
        Mail::assertSent(ParentConfirmMail::class, 1);
        Mail::assertNotSent(ParentConfirmMail::class, fn (ParentConfirmMail $m): bool => $m->hasTo('frida.fremd@eltern.example'));
    }

    public function test_alle_anfragen_nur_mit_elternzugang_und_anmeldung(): void
    {
        $this->post('/uebertritt/eltern/bestaetigungen')->assertRedirect();
        $this->signInTeacher();
        config(['registry.parents.enabled' => false]);
        $this->post('/uebertritt/eltern/bestaetigungen')->assertNotFound();
        Mail::assertNotSent(ParentConfirmMail::class);
    }

    public function test_anzahl_briefe_entspricht_dem_pdf(): void
    {
        $spy = new class extends ParentLetterPdf
        {
            /** @var list<array{guardian: string, code: bool}> */
            public array $letters = [];

            public function classBytes(#[\SensitiveParameter] array $letters): string
            {
                $this->letters = array_map(fn (array $l): array => ['guardian' => $l['guardian']->first_name, 'code' => $l['code'] !== null], $letters);

                return parent::classBytes($letters);
            }
        };
        $this->app->instance(ParentLetterPdf::class, $spy);
        $this->confirmAddress($this->mother);
        $this->confirmAddress($this->father);
        // bestätigt, aber «keine Zustellung»: weder gezählt noch gedruckt, und der Sammeldruck scheitert nicht
        $this->father->forceFill(['no_delivery_at' => now()])->save();
        $this->signInTeacher();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('preview.letters', 1)
            ->where('preview.code_letters', 1));

        $this->postJson('/uebertritt/eltern/briefe')->assertOk();
        $this->assertEqualsCanonicalizing([['guardian' => 'Erika', 'code' => true], ['guardian' => 'Tina', 'code' => false]], $spy->letters);
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('preview.letters', 1)
            ->where('preview.code_letters', 0));

        // widerrufen: kein neuer Code im Sammeldruck
        app(ParentAccessService::class)->revoke(ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole());
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('preview.code_letters', 0));
        $this->postJson('/uebertritt/eltern/briefe', ['new_code' => true])->assertOk();
        $this->assertSame([['guardian' => 'Tina', 'code' => false]], $spy->letters);
    }

    public function test_vorschau_aus_der_versendeten_mail_ohne_personendaten(): void
    {
        app(Settings::class)->set([RegistrySettings::PARENT_PROVISIONAL => 'true'], null);
        $this->signInTeacher();
        $this->put('/uebertritt/eltern/text', ['lock_version' => 0, 'subject' => 'Eigener Betreff', 'intro' => 'Eigener Text'])->assertSessionHasNoErrors();
        $info = $this->get('/uebertritt/eltern')->assertOk()->viewData('page')['props']['info'];
        $runs = array_merge(...array_column($info['preview']['blocks'], 'runs'));
        $text = implode("\n", array_column($runs, 'text'));

        // Vorgaben für leere Felder, nicht der gespeicherte Text
        $this->assertSame(ParentInvitationMail::SUBJECT, $info['preview']['subject']);
        $this->assertSame(ParentInvitationMail::INTRO, $info['preview']['intro']);
        $this->assertCount(1, array_filter($runs, fn (array $run): bool => $run['intro']));
        $this->assertCount(1, array_filter($runs, fn (array $run): bool => $run['link']));
        $this->assertStringContainsString('Guten Tag Vorname', $text);
        $this->assertStringContainsString('Bitte leiten Sie diese E-Mail nicht weiter.', $text);
        $this->assertStringNotContainsString('provisorische Zuteilung', $text);
        foreach (['https://', '#t=', 'Erika', 'Elternteil', $this->student->given_name, $this->student->family_name] as $hidden) {
            $this->assertStringNotContainsString($hidden, $text);
        }

        $this->put('/uebertritt/eltern/freigabe', ['lock_version' => $this->lockVersion(), 'released' => true])->assertSessionHasNoErrors();
        $this->assertStringContainsString('provisorische Zuteilung', (string) json_encode(
            $this->get('/uebertritt/eltern')->viewData('page')['props']['info']['preview'], JSON_UNESCAPED_UNICODE));
    }

    public function test_widerrufen_mit_neuer_adresse_weder_anfrage_noch_brief(): void
    {
        $this->confirmAddress($this->mother);
        app(ParentAccessService::class)->revoke(ParentAccess::query()->where('transition_guardian_id', $this->mother->id)->sole());
        $this->mother->forceFill(['email' => 'erika.neu@eltern.example'])->save();
        $this->travel(2)->minutes();
        Mail::fake();
        $this->signInTeacher();
        // Vater und Tina
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('confirmable', 2)
            ->where('preview.letters', 2));
        $this->post('/uebertritt/eltern/bestaetigungen')->assertSessionHasNoErrors();
        $this->post('/uebertritt/eltern/'.$this->mother->id.'/bestaetigung')->assertSessionHasErrors('parent_access');
        Mail::assertSent(ParentConfirmMail::class, 2);
        Mail::assertNotSent(ParentConfirmMail::class, fn (ParentConfirmMail $m): bool => $m->hasTo('erika.neu@eltern.example'));
        $this->assertDatabaseMissing('parent_accesses', ['transition_guardian_id' => $this->mother->id, 'email_hash' => ParentAccessService::emailHash('erika.neu@eltern.example')]);
    }

    public function test_keine_zustellung_kein_einzelbrief_und_nicht_als_gedruckter_code_gezaehlt(): void
    {
        $this->confirmAddress($this->mother);
        $this->signInTeacher();
        $this->postJson('/uebertritt/eltern/'.$this->mother->id.'/brief')->assertOk();
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('preview.codes_printed', 1));

        TransitionGuardian::query()->whereKey([$this->mother->id, $this->father->id])->update(['no_delivery_at' => now()]);
        $this->get('/uebertritt/eltern')->assertInertia(fn (AssertableInertia $page) => $page->where('preview.codes_printed', 0));
        $this->postJson('/uebertritt/eltern/'.$this->mother->id.'/brief', ['new_code' => true])->assertJsonValidationErrors('parent_access');
        $this->postJson('/uebertritt/eltern/'.$this->father->id.'/brief')->assertJsonValidationErrors('parent_access');
    }

    private function lockVersion(): int
    {
        return (int) $this->get('/uebertritt/eltern')->viewData('page')['props']['info']['lock_version'];
    }
}
