<?php

namespace Tests\Concerns;

use App\Mail\ParentOneTimeCodeMail;
use App\Models\ParentAccess;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

/**
 * Schritt 2 der Eltern-Anmeldung in Tests (#322, RO21 b): Nach Link und Papiercode den Einmalcode aus der (gefälschten)
 * Mail eingeben. Voraussetzung: Mail::fake() und Warteschlange `sync`.
 */
trait ParentOneTimeCodes
{
    /** Drosselung der Einmalcodes aufheben, damit Tests mehrere Anmeldungen kurz nacheinander machen können. */
    protected function clearOneTimeCodeLimits(): void
    {
        foreach (ParentAccess::query()->pluck('id') as $id) {
            RateLimiter::clear('parent-otp:'.$id);
            RateLimiter::clear('parent-otp-day:'.$id);
        }
    }

    /** Zuletzt gesendeter Einmalcode (Klartext, wie in der Mail). */
    protected function lastOneTimeCode(): string
    {
        $mail = Mail::sent(ParentOneTimeCodeMail::class)->last();
        $this->assertInstanceOf(ParentOneTimeCodeMail::class, $mail);

        return $mail->code;
    }

    /**
     * Antwort von Schritt 1 weiterführen: Leitet sie zum Einmalcode, wird der Code aus der Mail eingelöst und die Antwort
     * von Schritt 2 zurückgegeben; sonst bleibt es bei der Antwort von Schritt 1 (Fehler).
     */
    protected function finishParentLogin(TestResponse $step1): TestResponse
    {
        if ($step1->isRedirect() && str_ends_with((string) $step1->headers->get('Location'), '/eltern/einmalcode')) {
            return $this->post('/eltern/einmalcode', ['code' => $this->lastOneTimeCode()]);
        }

        return $step1;
    }
}
