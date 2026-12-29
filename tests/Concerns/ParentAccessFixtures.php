<?php

namespace Tests\Concerns;

use App\Mail\ParentAccessMail;
use App\Mail\ParentConfirmMail;
use App\Models\TransitionGuardian;
use App\Transition\Parents\Access\EmailConfirmations;
use App\Transition\Parents\Access\ParentAccessService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/**
 * Elternzugang für die Tests der Elternfunktionen (#225–#228): erfundene Erziehungsberechtigte (feste Namen, Adressen
 * auf .example), Zugang vorbereiten (Adresse bestätigt, Code gedruckt, Link gesendet) und anmelden. Voraussetzung:
 * TransitionFixtures::createClassWithStudents() und Mail::fake().
 */
trait ParentAccessFixtures
{
    use ParentOneTimeCodes;

    protected TransitionGuardian $mother;

    protected TransitionGuardian $father;

    protected TransitionGuardian $foreignGuardian;

    protected function createGuardians(): void
    {
        config(['registry.parents.enabled' => true]);
        $this->mother = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Elternteil', 'first_name' => 'Erika', 'email' => 'erika.elternteil@eltern.example', 'mobile_phone' => '+41 79 000 00 01']);
        $this->father = TransitionGuardian::factory()->create(['transition_student_id' => $this->student->id, 'position' => 2, 'relationship_type' => 'father', 'last_name' => 'Vaterteil', 'first_name' => 'Emil', 'email' => 'emil.vaterteil@eltern.example', 'mobile_phone' => '+41 79 000 00 02']);
        $this->foreignGuardian = TransitionGuardian::factory()->create(['transition_student_id' => $this->foreignStudent->id, 'position' => 1, 'relationship_type' => 'mother', 'last_name' => 'Fremd', 'first_name' => 'Frida', 'email' => 'frida.fremd@eltern.example']);
    }

    protected static function fragmentToken(string $link): string
    {
        return substr($link, (int) strpos($link, '#t=') + 3);
    }

    /** Adresse bestätigen (ohne Link und Code). */
    protected function confirmAddress(TransitionGuardian $guardian): void
    {
        app(EmailConfirmations::class)->request($guardian);
        $mail = Mail::sent(ParentConfirmMail::class)->last();
        $this->assertInstanceOf(ParentConfirmMail::class, $mail);
        $this->assertTrue(app(EmailConfirmations::class)->confirm(self::fragmentToken($mail->link)));
    }

    /**
     * Adresse bestätigen, Code drucken, Link senden; gibt Token und Code zurück.
     *
     * @return array{token: string, code: string}
     */
    protected function prepareAccess(?TransitionGuardian $guardian = null): array
    {
        $guardian ??= $this->mother;
        $this->confirmAddress($guardian);
        $this->travel(2)->minutes();
        $code = app(ParentAccessService::class)->issueCode($guardian, false);
        app(ParentAccessService::class)->sendLink($guardian);
        $mail = Mail::sent(ParentAccessMail::class)->last();
        $this->assertInstanceOf(ParentAccessMail::class, $mail);

        return ['token' => self::fragmentToken($mail->link), 'code' => $code];
    }

    /** Zugang vorbereiten und als Elternteil anmelden (frische Sitzung). */
    protected function signInParent(?TransitionGuardian $guardian = null): void
    {
        ['token' => $token, 'code' => $code] = $this->prepareAccess($guardian);
        $this->loginParent($token, $code);
    }

    /** Erneut anmelden (Adresse schon bestätigt): neuer Code, neuer Link. */
    protected function signInParentAgain(?TransitionGuardian $guardian = null): void
    {
        $guardian ??= $this->mother;
        $this->travel(2)->minutes();
        $code = app(ParentAccessService::class)->issueCode($guardian, true);
        app(ParentAccessService::class)->sendLink($guardian);
        $mail = Mail::sent(ParentAccessMail::class)->last();
        $this->assertInstanceOf(ParentAccessMail::class, $mail);
        $this->loginParent(self::fragmentToken($mail->link), $code);
    }

    protected function loginParent(string $token, string $code): TestResponse
    {
        $this->flushSession();
        $this->clearOneTimeCodeLimits();
        $this->post('/eltern', ['token' => $token])->assertRedirect('/eltern/code');

        return $this->finishParentLogin($this->post('/eltern/code', ['code' => $code])->assertRedirect('/eltern/einmalcode'))->assertRedirect('/eltern/uebersicht');
    }

    /**
     * Props einer Elternseite: nur die gemeinsamen Angaben und die Allowlist der Seite (Auflage 737).
     *
     * @param  list<string>  $allowed
     * @return array<string, mixed>
     */
    protected function assertParentProps(TestResponse $response, array $allowed): array
    {
        $props = $response->viewData('page')['props'];
        $shared = ['errors', 'name', 'auth', 'testMode', 'demo', 'flash', 'footer', 'shell', 'appearance', 'titlePictures', 'parentReadOnly', 'parentLanguages'];
        $this->assertSame([], array_values(array_diff(array_keys($props), [...$shared, ...$allowed])));
        $this->assertNull($props['auth']);
        $this->assertNull($props['shell']);

        return $props;
    }
}
