<?php

namespace App\Transition\Parents\Access;

use App\Jobs\SendParentLoginCode;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Parents\ContactProtection;
use App\Transition\Parents\Pending\PendingSubmissions;
use App\Transition\RoundLock;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anmeldung im Elternzugang ohne Brief (#745, U113, vorläufige Lösung der Registry bis zum Baustein des Core): Statt des Codes vom
 * Brief fordert die Person auf der Seite einen Einmalcode an ihre bestätigte Adresse an.
 *
 * - Nur mit dem Systemschalter (Vorgabe aus) und je Person einzeln durch die Klassenlehrperson, die bestätigt, was die Person ihr
 *   selbst gesagt hat. Ausschalten wirkt sofort, auch auf laufende Sitzungen ({@see holds()} in ParentAccessService::usable()).
 * - Die Person sieht dasselbe wie mit Brief (RO21 c, #1046). Weil nur das Postfach ausweist, gelten Gesuche, Rückzüge und Erklärungen
 *   erst nach der Bestätigung durch die Schule ({@see PendingSubmissions}); Adresse, Telefon und E-Mail lassen sich hier nicht melden.
 * - Nie bei gleicher Adresse einer anderen Person, «kein Elternzugang», «keine Zustellung» oder Schutzvermerk; höchstens {@see MAX_DAYS} Tage.
 * - Der Knopf antwortet immer gleich; erst der Auftrag prüft den Zugang, drosselt und sendet.
 */
final class LoginWithoutLetter
{
    public const LETTER = 'letter';

    public const MAIL = 'mail';

    public const BLOCKED = 'Die Anmeldung ohne Brief ist für diese Person zurzeit nicht möglich. Bitte zuerst auf Brief umstellen.';

    public const UNAVAILABLE = 'Für diese Person ist die Anmeldung ohne Brief nicht möglich. Bitte verwenden Sie den Brief.';

    /** Was die Klassenlehrperson bestätigt */
    public const STATEMENT = 'Die Person hat mir diese Adresse selbst genannt, wünscht die Anmeldung ohne Brief und sagt, dass nur sie das Postfach liest. Wunsch und Adresse hat sie mir persönlich oder über eine bereits bekannte Telefonnummer bestätigt, nicht per E-Mail oder im Elternzugang. Ich habe sie informiert: Wer das Postfach öffnen kann, sieht auch die Zuteilung und die Gesuche. Sie kann jederzeit ohne Nachteil wieder den Brief verwenden.';

    /** Höchstdauer ab der Bestätigung, danach bestätigt die Klassenlehrperson neu (RO21 b) */
    public const MAX_DAYS = 90;

    /**
     * Seiten und Aktionen, die für die Anmeldung ohne Brief geprüft sind (RO21 c); alles andere und alles Neue gibt 404. Bewusst nicht
     * dabei: zweite Person melden oder einladen und Adresse vorschlagen (Angaben Dritter bzw. Kontaktangaben bei nur einem Faktor).
     */
    public const ROUTES = [
        'eltern.overview', 'eltern.class', 'eltern.details', 'eltern.details.confirm', 'eltern.details.report', 'eltern.details.share', 'eltern.details.images',
        'eltern.booking', 'eltern.booking.calendar', 'eltern.booking.store', 'eltern.booking.destroy', 'eltern.booking.waive', 'eltern.booking.waive.withdraw',
        'eltern.response', 'eltern.response.update', 'eltern.wishes', 'eltern.wishes.store', 'eltern.wishes.destroy',
    ];

    /** Kontaktangaben der Person: sichtbar, aber ohne Brief nicht meldbar, sonst liesse sich das Postfach darüber austauschen */
    public const FIXED = ['email', 'work_email', 'phone', 'mobile_phone', 'work_phone', 'street_address', 'postal_code', 'locality', 'care_of', 'address_type'];

    /** So lange (Sekunden) bleibt eine angeforderte Bestätigung in der Sitzung: etwas mehr als die Drossel von 1 Minute */
    public const KEEP_SECONDS = 75;

    public static function allowed(): bool
    {
        return RegistrySettings::parentLoginWithoutLetter();
    }

    /** Meldet sich diese Person ohne Brief an (und gelten ihre Eingaben darum erst nach Bestätigung)? */
    public static function applies(ParentAccess $access): bool
    {
        return $access->login_mode === self::MAIL;
    }

    /** Gilt die Anmeldung ohne Brief noch? Bei jeder Anfrage geprüft, weil sich Schalter, Vermerk und Adressen später ändern. */
    public static function holds(ParentAccess $access, TransitionGuardian $guardian): bool
    {
        return self::applies($access)
            && $access->login_mode_confirmed_at !== null
            && self::allowed()
            && ! self::expired($access)
            && ! $guardian->blocked()
            && ! self::sharesAddress($guardian)
            && ! ContactProtection::applies($guardian->student);
    }

    public static function expired(ParentAccess $access): bool
    {
        return $access->login_mode_confirmed_at?->copy()->addDays(self::MAX_DAYS)->isPast() ?? true;
    }

    /** Ohne Brief eingerichtet, aber zurzeit nicht möglich: Ein Link würde nicht hineinführen. */
    public static function blocked(ParentAccess $access, TransitionGuardian $guardian): bool
    {
        return self::applies($access) && ! self::holds($access, $guardian);
    }

    /** Zugang in der laufenden Transaktion sperren und neu lesen: Eine gleichzeitige Umstellung geht sonst unbemerkt durch. */
    public static function lock(ParentAccess $access): void
    {
        ParentAccess::query()->whereKey($access->id)->lockForUpdate()->value('id');
        $access->refresh();
    }

    /**
     * Online-Buchung gesperrt (RO21 c, EduKSX-Architektur #538)? Bei geschützten Kontaktangaben vereinbart die Klassenlehrperson den Termin;
     * die Seite zeigt dasselbe wie ohne freie Zeiten. Meist endet die Anmeldung dann schon vorher ({@see holds()}); das hier gilt auch, wenn
     * der Schutz während einer Anfrage dazukommt.
     */
    public static function bookingLocked(ParentAccess $access): bool
    {
        return self::applies($access) && ContactProtection::applies($access->student()->firstOrFail());
    }

    /**
     * Zurück auf Brief (auch bei neuer Adresse, Widerruf, «kein Elternzugang»). Unbestätigte Eingaben löscht {@see ParentAccess} dabei.
     *
     * @return array<string, mixed>
     */
    public static function reset(ParentAccess $access): array
    {
        return ['login_mode' => self::LETTER, 'login_mode_confirmed_at' => null, 'contact_shared_at' => null];
    }

    /** Warum sich die Anmeldung ohne Brief nicht einrichten lässt; null = möglich. */
    public static function problem(?ParentAccess $access, TransitionGuardian $guardian): ?string
    {
        return match (true) {
            ! self::allowed() => 'Die Anmeldung ohne Brief ist nicht eingeschaltet.',
            $access === null || ! ParentAccessService::confirmed($access, $guardian) => 'Die E-Mail-Adresse ist noch nicht bestätigt.',
            $guardian->blocked() => $guardian->blockedReason(),
            $access->no_access_at !== null => 'Für diese Person ist «kein Elternzugang» vermerkt.',
            $access->revoked_at !== null => ParentAccessService::REVOKED,
            $access->locked_at !== null => 'Der Zugang ist gesperrt. Entsperren kann nur die Verwaltung der Sekundarschule.',
            // gleiche Adresse und Schutz mit demselben Text: Der Schutz ist auch für die Klassenlehrperson nicht erkennbar (Auflage 2214)
            self::sharesAddress($guardian), ContactProtection::applies($guardian->student) => self::UNAVAILABLE,
            default => null,
        };
    }

    /**
     * Klassenlehrperson richtet die Anmeldung ohne Brief ein. Code, Link und laufende Sitzungen gelten danach nicht mehr.
     *
     * @throws ValidationException
     */
    public function enable(TransitionGuardian $guardian, bool $knowsReset, ParentAccessService $accesses, ?Actor $actor = null): void
    {
        $accesses->assertWritable($guardian->student);
        $access = ParentAccessService::find($guardian);
        self::assertPossible($access, $guardian);
        if ($access === null || (self::applies($access) && ! self::expired($access))) {
            return;
        }
        $reset = $access->login_mode_reset_at !== null;
        if ($reset && ! $knowsReset) {
            throw ValidationException::withMessages(['parent_access' => 'Die Verwaltung hat diese Person auf Brief zurückgestellt. Bitte klären Sie das zuerst mit ihr.']);
        }
        $this->change($access, ['login_mode' => self::MAIL, 'login_mode_confirmed_at' => now(), 'login_mode_reset_at' => null,
            // eine Freigabe mit Brief gilt nicht weiter (Auflage 2216)
            'contact_shared_at' => null],
            function () use ($access, $guardian): void {
                self::assertPossible($access, $guardian->refresh());
                // erneuert nach Ablauf: Früheres lebt nicht wieder auf
                PendingSubmissions::forget($access);
            });
        SecurityLog::record('parent_access.login_without_letter', Organization::id(), [
            'parent_access_id' => $access->id, 'student_id' => $access->transition_student_id, 'after_reset' => $reset,
        ], null, $actor);
    }

    /**
     * Zurück auf Brief (Klassenlehrperson, Verwaltung). Stellt die Verwaltung zurück, bleibt das für die Klassenlehrperson sichtbar.
     *
     * @throws ValidationException
     */
    public function disable(ParentAccess $access, bool $byOffice, ParentAccessService $accesses, ?Actor $actor = null): void
    {
        $accesses->assertWritable($access->student);
        if (! self::applies($access)) {
            return;
        }
        $this->change($access, self::reset($access) + ($byOffice ? ['login_mode_reset_at' => now()] : []));
        SecurityLog::record('parent_access.login_with_letter', Organization::id(), [
            'parent_access_id' => $access->id, 'student_id' => $access->transition_student_id,
        ], null, $actor);
    }

    /**
     * «Code per E-Mail anfordern»: immer derselbe Auftrag, egal ob es den Link gibt. Gibt die Bestätigung für die Sitzung zurück.
     */
    public static function request(string $linkHash): string
    {
        ['challenge' => $challenge, 'hash' => $hash] = ParentOneTimeCode::challenge();
        SendParentLoginCode::dispatch(Organization::id(), $linkHash, $hash);

        return $challenge;
    }

    /** Hat eine andere erziehungsberechtigte Person des Kindes dieselbe Adresse, bestätigt oder nicht? */
    private static function sharesAddress(TransitionGuardian $guardian): bool
    {
        $hash = ParentAccessService::emailHash((string) $guardian->email);
        // Listen haben die Personen schon geladen (keine Abfrage je Person)
        $all = $guardian->relationLoaded('student') && $guardian->student->relationLoaded('guardians') ? $guardian->student->guardians
            : TransitionGuardian::query()->where('transition_student_id', $guardian->transition_student_id)->get();

        return $all->contains(fn (TransitionGuardian $other): bool => $other->id !== $guardian->id && ParentAccessService::emailHash((string) $other->email) === $hash);
    }

    /**
     * Einen Brief mit Code gibt es nur für Personen, die sich mit Brief anmelden.
     *
     * @throws ValidationException
     */
    public static function assertLetter(?string $mode): void
    {
        if ($mode === self::MAIL) {
            throw ValidationException::withMessages(['parent_access' => 'Diese Person meldet sich ohne Brief an. Für einen Brief mit Code zuerst auf Brief umstellen.']);
        }
    }

    /** @throws ValidationException */
    private static function assertPossible(?ParentAccess $access, TransitionGuardian $guardian): void
    {
        $problem = self::problem($access, $guardian);
        if ($problem !== null) {
            throw ValidationException::withMessages(['parent_access' => $problem]);
        }
    }

    /**
     * @param  array<string, mixed>  $mode
     * @param  (Closure(): void)|null  $check  prüft den gesperrten, neu gelesenen Zugang nochmals
     */
    private function change(ParentAccess $access, array $mode, ?Closure $check = null): void
    {
        DB::transaction(function () use ($access, $mode, $check): void {
            RoundLock::assertAccessible($access->student->transition_round_id, 'parent_access');
            self::lock($access);
            if ($check !== null) {
                $check();
            }
            $access->forceFill($mode + [
                'code_hash' => null,
                'code_issued_at' => null, 'code_issued_by_office_at' => null,
                'link_token_hash' => null,
                'link_expires_at' => null,
            ] + ParentOneTimeCode::CLEARED)->save();
            ParentAccessService::endSessions($access);
        });
    }
}
