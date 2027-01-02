<?php

namespace Tests\Concerns;

use App\Mail\ParentOneTimeCodeMail;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Transition\Parents\Access\ParentCode;
use EduKSX\Core\Access\GuestAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use stdClass;

/**
 * Schritt 2 der Eltern-Anmeldung in Tests (#322, RO21 b): Nach Link und Papiercode den Einmalcode aus der (gefälschten)
 * Mail eingeben. Voraussetzung: Mail::fake() und Warteschlange `sync`.
 */
trait ParentOneTimeCodes
{
    /** Drosselung der Einmalcodes aufheben, damit Tests mehrere Anmeldungen kurz nacheinander machen können. */
    protected function clearOneTimeCodeLimits(): void
    {
        DB::table('guest_access_codes')->where('reusable', false)->update(['created_at' => now('UTC')->subDays(2)->format('Y-m-d H:i:s')]);
    }

    /** Offener Einmalcode dieses Zugangs im Core; null = keiner (mehr) einlösbar. */
    protected function openOneTimeCode(?string $guestAccessId): ?stdClass
    {
        $code = DB::table('guest_access_codes')->where('guest_access_id', $guestAccessId)->where('reusable', false)->whereNull('consumed_at')
            ->where('attempts', '<', 3)->where('expires_at', '>', now('UTC')->format('Y-m-d H:i:s'))->first();

        return $code instanceof stdClass ? $code : null;
    }

    /** Erfundener Zugangscode in richtiger Form, der zu keinem Zugang gehört. */
    protected static function paperCode(): string
    {
        do {
            $code = GuestAccess::random(GuestAccess::ACCESS_CODE_LENGTH);
        } while (GuestAccess::typo($code));

        return ParentCode::format($code);
    }

    /** Hash des geltenden Briefcodes im Core. */
    protected static function letterHash(TransitionGuardian $guardian): ?string
    {
        $hash = DB::table('guest_access_codes')->where('reusable', true)->whereNull('consumed_at')->where('expires_at', '>', now('UTC')->format('Y-m-d H:i:s'))
            ->where('guest_access_id', ParentAccess::query()->where('transition_guardian_id', $guardian->id)->value('guest_access_id'))->value('code_hash');

        return is_string($hash) ? $hash : null;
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
