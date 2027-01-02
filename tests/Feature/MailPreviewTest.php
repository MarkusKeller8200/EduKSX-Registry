<?php

namespace Tests\Feature;

use App\Http\Controllers\MailPreviewController;
use App\Mail\ParentConfirmMail;
use App\Mail\ParentInvitationMail;
use App\Mail\Templates\MailPreview;
use App\Mail\Templates\MailTemplateCatalog;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\ParentAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\TransitionFixtures;
use Tests\TestCase;

/** Knopf «Vorschau» vor jedem Versand und Druck (#837, Auflage 2199) */
class MailPreviewTest extends TestCase
{
    use RefreshDatabase;
    use TransitionFixtures;

    public function test_jede_vorlage_hat_eine_vorschau_ohne_offene_platzhalter(): void
    {
        foreach (MailTemplateCatalog::all() as $key => $template) {
            foreach (array_keys($template['variants']) as $variant) {
                $preview = MailPreview::of($key, $variant);
                $this->assertNotNull($preview, $key);
                $this->assertNotSame('', $preview['subject'], $key);
                $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}/', (string) json_encode($preview, JSON_UNESCAPED_UNICODE), $key.'/'.$variant);
            }
        }
    }

    public function test_vorschau_setzt_angaben_der_seite_ein_aber_nie_link_code_oder_signatur(): void
    {
        $this->signIn('secretariat');
        Mail::fake();
        $answer = $this->postJson('/vorschau/mail/zugang-klp', ['values' => [
            'name' => 'Petra Beispiel', 'klasse' => '6x', 'zugang' => 'https://boese.example', 'signatur' => 'Falsche Signatur', 'schule' => 'Falsche Schule',
        ]])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $text = (string) $answer->getContent();
        $this->assertStringContainsString('Petra Beispiel', $text);
        $this->assertStringContainsString('6x', $text);
        foreach (['boese.example', 'Falsche Signatur', 'Falsche Schule'] as $wrong) {
            $this->assertStringNotContainsString($wrong, $text);
        }
        Mail::assertNothingOutgoing();
    }

    public function test_eigener_text_gilt_nur_bei_einladungen_die_ihn_zulassen(): void
    {
        $this->signIn('secretariat');
        $data = ['subject' => 'Eigener Betreff', 'body' => "Guten Tag {name}\n\nEigener Text\n\n{zugang}"];
        $this->postJson('/vorschau/mail/einladung-primar', $data)->assertOk()->assertJsonPath('subject', 'Eigener Betreff')->assertSee('Eigener Text');
        $this->postJson('/vorschau/mail/erinnerung-klp', $data)->assertOk()->assertDontSee('Eigener');
        $this->postJson('/vorschau/mail/gibt-es-nicht')->assertNotFound();
    }

    public function test_leere_angaben_bleiben_leer_und_ohne_brief_gilt_der_neutrale_text(): void
    {
        $this->signIn('secretariat');
        $data = ['subject' => 'Eigener Betreff', 'values' => ['einladungstext' => 'Eigene Einleitung', 'hinweis_aenderung' => '', 'hinweis_provisorisch' => '']];
        $text = $this->preview('eltern-einladung', $data);
        $this->assertStringContainsString('Eigener Betreff', $text);
        $this->assertStringContainsString('Eigene Einleitung', $text);
        $this->assertStringNotContainsString('hat sich geändert', $text);
        $this->assertStringNotContainsString('provisorische', $text);
        $text = $this->preview('eltern-einladung/ohne_brief', $data);
        $this->assertStringContainsString(ParentInvitationMail::NEUTRAL_INTRO, $text);
        $this->assertStringNotContainsString('Eigene', $text);
    }

    public function test_zweitgespraech_zeigt_dieselben_saetze_wie_der_versand(): void
    {
        $this->signIn('secretariat');
        $text = $this->preview('zweites-gespraech/secondary', ['values' => ['termin' => '']]);
        $this->assertStringContainsString('wird von der Klassenlehrperson festgelegt', $text);
        $this->assertStringContainsString('nimmt für ein Vorgespräch', $text);
        $text = $this->preview('zweites-gespraech/secondary', ['values' => ['termin' => 'Montag, 01.02.2027, 17:00 Uhr', 'von_klassenlehrperson' => 'ja']]);
        $this->assertStringContainsString('Die Klassenlehrperson hat den Termin', $text);
        $this->assertStringContainsString('01.02.2027', $text);
        $this->assertStringContainsString('wird noch mitgeteilt', $text);
        $this->assertStringContainsString('dient Ihrer Information', $this->preview('zweites-gespraech/primary_head', ['values' => ['termin' => 'Montag', 'geaendert' => 'ja']]));
    }

    /** @param  array<string, mixed>  $data */
    private function preview(string $path, array $data): string
    {
        return (string) json_encode($this->postJson('/vorschau/mail/'.$path, $data)->assertOk()->json(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function test_ohne_anmeldung_keine_vorschau_und_klassenlehrperson_nur_eigene(): void
    {
        $this->postJson('/vorschau/mail/zugang-klp')->assertUnauthorized();
        $this->post('/uebertritt/vorschau/mail/eltern-einladung')->assertRedirect();

        Mail::fake();
        $this->createClassWithStudents();
        $this->signInTeacher();
        $this->postJson('/uebertritt/vorschau/mail/eltern-einladung')->assertOk();
        $this->postJson('/uebertritt/vorschau/mail/konto-loeschung/deleted')->assertNotFound();
        foreach (MailPreviewController::TEACHER as $key) {
            $this->assertNotNull(MailTemplateCatalog::get($key), $key);
        }
    }

    public function test_vorschau_der_elternbriefe_erzeugt_keinen_code(): void
    {
        Mail::fake();
        config(['registry.parents.enabled' => true]);
        $this->createClassWithStudents();
        $guardian = $this->guardian($this->student);
        $foreign = $this->guardian($this->foreignStudent);
        $this->signInTeacher();
        app(EmailConfirmations::class)->request($guardian);
        $link = Mail::sent(ParentConfirmMail::class)->last()?->link ?? '';
        $this->assertTrue(app(EmailConfirmations::class)->confirm(substr($link, (int) strpos($link, '#t=') + 3)));
        app(ParentAccessService::class)->issueCode($guardian, false);
        $hash = DB::table('guest_access_codes')->where('reusable', true)->value('code_hash');
        $this->assertNotNull($hash);

        foreach (["/uebertritt/eltern/{$guardian->id}/brief/vorschau.pdf", '/uebertritt/eltern/briefe/vorschau.pdf?neu=1'] as $url) {
            $answer = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('inline', (string) $answer->headers->get('Content-Disposition'));
        }
        // der gedruckte Brief gilt weiter
        $this->assertSame([$hash], DB::table('guest_access_codes')->where('reusable', true)->pluck('code_hash')->all());
        $this->assertSame(2, DB::table('security_events')->where('action', 'parent_access.letters_previewed')->count());
        $this->assertStringNotContainsString('eltern.example', (string) DB::table('security_events')->where('action', 'parent_access.letters_previewed')->value('details'));

        $this->get("/uebertritt/eltern/{$foreign->id}/brief/vorschau.pdf")->assertNotFound();
        $guardian->forceFill(['no_delivery_at' => now()])->save();
        $this->get("/uebertritt/eltern/{$guardian->id}/brief/vorschau.pdf")->assertNotFound();
    }

    private function guardian(TransitionStudent $student): TransitionGuardian
    {
        return TransitionGuardian::factory()->create(['transition_student_id' => $student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => $student->id.'@eltern.example']);
    }
}
