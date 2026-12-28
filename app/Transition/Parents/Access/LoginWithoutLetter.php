<?php

namespace App\Transition\Parents\Access;

use App\Jobs\SendParentLoginCode;
use App\Models\ParentAccess;
use App\Models\TransitionGuardian;
use App\Support\Organization;
use App\Support\RegistrySettings;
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
 * - Nur ein Faktor, das Postfach: Darum sieht die Person weniger ({@see ROUTES}, {@see FIELDS}).
 * - Der Knopf antwortet immer gleich; erst der Auftrag prüft den Zugang, drosselt und sendet.
 */
final class LoginWithoutLetter
{
    public const LETTER = 'letter';

    public const MAIL = 'mail';

    public const BLOCKED = 'Die Anmeldung ohne Brief ist für diese Person zurzeit nicht möglich. Bitte zuerst auf Brief umstellen.';

    /** Was die Klassenlehrperson bestätigt */
    public const STATEMENT = 'Die Person hat mir diese Adresse selbst genannt, wünscht die Anmeldung ohne Brief und sagt, dass nur sie das Postfach liest.';

    /** Einzige Seiten und Aktionen ohne Brief; alles andere und alles Neue gibt 404 */
    public const ROUTES = [
        'eltern.overview', 'eltern.class', 'eltern.details', 'eltern.details.confirm', 'eltern.details.report',
        'eltern.booking', 'eltern.booking.calendar', 'eltern.booking.store', 'eltern.booking.destroy', 'eltern.booking.waive', 'eltern.booking.waive.withdraw',
    ];

    /** Einzige Felder unter «Angaben» ohne Brief, nach Ziel der Meldung */
    public const FIELDS = [
        'student' => ['family_name', 'given_name'],
        'guardian' => ['last_name', 'first_name', 'email', 'mobile_phone'],
    ];

    /** So lange (Sekunden) bleibt eine angeforderte Bestätigung in der Sitzung: etwas mehr als die Drossel von 1 Minute */
    public const KEEP_SECONDS = 75;

    public static function allowed(): bool
    {
        return RegistrySettings::parentLoginWithoutLetter();
    }

    /** Meldet sich diese Person ohne Brief an (und sieht darum weniger)? */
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
            && $guardian->no_delivery_at === null
            && ! self::sharesAddress($guardian);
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
     * Zurück auf Brief (auch bei neuer Adresse, Widerruf, «kein Elternzugang»). «Angaben stimmen» galt nur für die gezeigten Felder, darum
     * bestätigt die Person mit Brief nochmals.
     *
     * @return array<string, mixed>
     */
    public static function reset(ParentAccess $access): array
    {
        return ['login_mode' => self::LETTER, 'login_mode_confirmed_at' => null, 'contact_shared_at' => null] + (self::applies($access) ? ['personal_data_confirmed_at' => null, 'confirmed_areas' => null] : []);
    }

    /** Warum sich die Anmeldung ohne Brief nicht einrichten lässt; null = möglich. */
    public static function problem(?ParentAccess $access, TransitionGuardian $guardian): ?string
    {
        return match (true) {
            ! self::allowed() => 'Die Anmeldung ohne Brief ist nicht eingeschaltet.',
            $access === null || ! ParentAccessService::confirmed($access, $guardian) => 'Die E-Mail-Adresse ist noch nicht bestätigt.',
            $guardian->no_delivery_at !== null => 'Für diese Person ist «keine Zustellung» vermerkt.',
            $access->no_access_at !== null => 'Für diese Person ist «kein Elternzugang» vermerkt.',
            $access->revoked_at !== null => ParentAccessService::REVOKED,
            $access->locked_at !== null => 'Der Zugang ist gesperrt. Entsperren kann nur die Verwaltung der Sekundarschule.',
            self::sharesAddress($guardian) => 'Die andere erziehungsberechtigte Person hat dieselbe E-Mail-Adresse. Ohne Brief wäre nicht klar, wer sich anmeldet.',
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
        if ($access === null || self::applies($access)) {
            return;
        }
        $reset = $access->login_mode_reset_at !== null;
        if ($reset && ! $knowsReset) {
            throw ValidationException::withMessages(['parent_access' => 'Die Verwaltung hat diese Person auf Brief zurückgestellt. Bitte klären Sie das zuerst mit ihr.']);
        }
        $this->change($access, ['login_mode' => self::MAIL, 'login_mode_confirmed_at' => now(), 'login_mode_reset_at' => null,
            // ohne Brief liesse sich die Freigabe nicht widerrufen (Auflage 2216)
            'contact_shared_at' => null],
            fn () => self::assertPossible($access, $guardian->refresh()));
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

    /** Telefonnummer gekürzt: nur die letzten zwei Ziffern. */
    public static function maskedPhone(?string $phone): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $phone);

        return $digits === '' ? null : '… '.substr($digits, -2);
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
                'code_issued_at' => null,
                'link_token_hash' => null,
                'link_expires_at' => null,
            ] + ParentOneTimeCode::CLEARED)->save();
            ParentAccessService::endSessions($access);
        });
    }
}
