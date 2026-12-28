<?php

namespace App\Transition\Manual;

use App\Models\AccessLink;
use App\Models\MunicipalityDelivery;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Access\TransitionAccesses;
use App\Transition\Access\TransitionCodes;
use App\Transition\ClassStatus;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\Delivery\MunicipalityDeliveries;
use Closure;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Erfassen und Korrigieren von Hand durch die Primar-Verwaltung (#180, Plan p180): Schulhäuser, Klassen der
 * Einschulung mit Klassenlehrperson(en) und Kinder – mit demselben Ergebnis wie ein Import. Die Gemeinde kommt immer
 * aus dem Konto (MunicipalityDeliveries::openFor), nie aus der Anfrage; fremde Datensätze ergeben 404 (Auflage 500).
 *
 * Jede Eingabe läuft in einer Transaktion, die zuerst die Lieferungszeile sperrt und danach Einschulung und Abschluss
 * neu prüft: Ein gleichzeitiger Abschluss oder das Schliessen der Einschulung gewinnt immer. Die Historie schreibt mit
 * der Quelle «web» (die Datenbankregel kennt keine eigene Quelle); Herkunft «von Hand» = import_run_id leer.
 * Sicherheitsereignisse nur mit IDs, Anzahl und Feldnamen (Auflage 510).
 */
final class ManualEntry
{
    public const COMPLETED = 'Die Lieferung ist abgeschlossen. Änderungen sind nicht mehr möglich; mit einer neu hochgeladenen Liste ist sie wieder offen. Ein einzelnes Kind, das neu zuzieht, können Sie auch der Sekundarschule melden: telefonisch, nicht per E-Mail.';

    public const EXPIRED = 'Die Frist dieser Lieferung ist abgelaufen, sie ist geschlossen. Für Änderungen braucht es eine neue Frist der Sekundarschule.';

    public const CLASS_INVITED = 'Für diese Klasse ist schon eine Einladung versendet. Ändern oder löschen kann sie nur die Sekundarschule.';

    /** Seit dem ersten Vorschlag für einen Zugang über EduKSX-Ident, unabhängig davon, was daraus wurde (Auflage 1537) */
    public const FIXED = 'Bestehende Klassen, Zuordnungen und Adressen dieser Einschulung ändert jetzt die Sekundarschule.';

    public const CLASS_NOT_PENDING = 'Die Klasse ist nicht mehr offen. Ändern oder löschen kann sie nur die Sekundarschule.';

    public const STALE = 'Die Angaben wurden gerade geändert. Bitte die Seite neu laden und erneut versuchen.';

    public function __construct(private readonly MunicipalityDeliveries $deliveries) {}

    /** Lieferauftrag der eigenen Gemeinde in offener Einschulung, sonst 404 (Auflage 500). */
    public static function delivery(User $user, TransitionRound $round): MunicipalityDelivery
    {
        $delivery = MunicipalityDeliveries::openFor($user, $round);
        if ($delivery === null) {
            abort(404);
        }

        return $delivery;
    }

    /** Darf die Gemeinde noch von Hand ändern (nur für die Anzeige; geprüft wird in write())? */
    public static function editable(MunicipalityDelivery $delivery): bool
    {
        return ! $delivery->isClosed();
    }

    public static function closedMessage(MunicipalityDelivery $delivery): string
    {
        return $delivery->isExpired() ? self::EXPIRED : self::COMPLETED;
    }

    /**
     * Eingabe unter Sperre der Lieferungszeile. `$deliver`: die Eingabe gilt als Lieferung (erstes Kind) – setzt
     * «geliefert» höchstens einmal, mit Mitteilung an die Sek (Auflage 512). Gespeicherte Werte gelten als selbst erfasst (RS9).
     *
     * @template T
     *
     * @param  Closure(MunicipalityDelivery): T  $callback
     * @return T
     */
    public function write(User $user, MunicipalityDelivery $delivery, Closure $callback, bool $deliver = false): mixed
    {
        try {
            /** @var array{0: T, 1: MunicipalityDelivery|null} $outcome */
            $outcome = DB::transaction(function () use ($user, $delivery, $callback, $deliver): array {
                // Einschulung zuerst sperren, in derselben Reihenfolge wie beim Abschluss
                $round = TransitionRound::query()->whereKey($delivery->transition_round_id)->sharedLock()->first();
                $locked = MunicipalityDelivery::query()->whereKey($delivery->id)->lockForUpdate()->first();
                if (! $locked instanceof MunicipalityDelivery || ! $round instanceof TransitionRound || ! $locked->grants($user)
                    || MunicipalityDeliveries::municipalityOf($user)?->id !== $locked->sending_municipality_id) {
                    abort(404);
                }
                if ($locked->isClosed()) {
                    throw ValidationException::withMessages(['delivery' => self::closedMessage($locked)]);
                }

                // die Prüfung auf Dubletten wartet auf einen laufenden Import der Sek (#630)
                SendingMunicipality::lockForNewStudents($locked->sending_municipality_id);

                return [DeliveryFields::record(fn (): mixed => $callback($locked)), $deliver && $locked->delivered_at === null ? $locked : null];
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['delivery' => self::STALE]);
        }
        // erst nach dem Commit: Mitteilung und Sicherheitsereignis nicht innerhalb der Sperre; delivered() sperrt selbst
        // neu und setzt «geliefert» höchstens einmal (Auflage 512)
        if ($outcome[1] !== null) {
            $this->deliveries->delivered($outcome[1], null, $user);
        }

        return $outcome[0];
    }

    /**
     * Sicherheitsereignis nur mit IDs, Anzahl und Feldnamen (Auflage 510).
     *
     * @param  array<string, mixed>  $details
     */
    public static function log(string $action, User $user, MunicipalityDelivery $delivery, array $details): void
    {
        SecurityLog::record('delivery.'.$action, $delivery->organization_id, ['delivery_id' => $delivery->id] + $details, actor: new Actor('user', $user->id));
    }

    /** Schulhaus der eigenen Gemeinde, sonst 404. */
    public static function school(MunicipalityDelivery $delivery, string $id): SendingSchool
    {
        return SendingSchool::query()->where('sending_municipality_id', $delivery->sending_municipality_id)->whereKey($id)->firstOrFail();
    }

    /** @return Builder<TransitionClass> Klassen der Gemeinde in dieser Einschulung */
    public static function classes(MunicipalityDelivery $delivery): Builder
    {
        return TransitionClass::query()->where('transition_round_id', $delivery->transition_round_id)
            ->where('sending_municipality_id', $delivery->sending_municipality_id);
    }

    /** Klasse der Gemeinde in dieser Einschulung, sonst 404. */
    public static function transitionClass(MunicipalityDelivery $delivery, string $id): TransitionClass
    {
        return self::classes($delivery)->whereKey($id)->firstOrFail();
    }

    /**
     * Lehrpersonen der Gemeinde in dieser Einschulung: an die Gemeinde gebunden oder (ältere Daten ohne Gemeinde) einer
     * Klasse der Gemeinde zugeordnet. LP anderer Gemeinden gehören nie dazu (Auflage 502).
     *
     * @return Builder<TransitionTeacher>
     */
    public static function teachers(MunicipalityDelivery $delivery): Builder
    {
        return TransitionTeacher::query()->where('transition_round_id', $delivery->transition_round_id)
            ->where(fn (Builder $q) => $q->where('sending_municipality_id', $delivery->sending_municipality_id)
                ->orWhere(fn (Builder $q) => $q->whereNull('sending_municipality_id')
                    ->whereIn('id', TransitionClassTeacher::query()->whereIn('transition_class_id', self::classes($delivery)->select('id'))->select('transition_teacher_id'))
                    // LP ohne Gemeinde, die auch einer Klasse einer anderen Gemeinde zugeordnet ist: wie fremde LP (Auflage 515)
                    ->whereNotIn('id', self::foreignClassTeachers($delivery))));
    }

    /**
     * Ist die Lehrperson einer Klasse einer anderen Gemeinde zugeordnet? Dann wird eine LP ohne Gemeinde nicht an die
     * eigene Gemeinde gebunden und nicht angezeigt oder geändert (Auflage 515).
     */
    public static function assignedElsewhere(MunicipalityDelivery $delivery, TransitionTeacher $teacher): bool
    {
        return TransitionClassTeacher::query()->where('transition_teacher_id', $teacher->id)
            ->whereIn('transition_class_id', self::foreignClasses($delivery))->exists();
    }

    /** @return Builder<TransitionClass> Klassen anderer Gemeinden (Spalte id) */
    private static function foreignClasses(MunicipalityDelivery $delivery): Builder
    {
        return TransitionClass::query()->where('sending_municipality_id', '!=', $delivery->sending_municipality_id)->select('id');
    }

    /** @return Builder<TransitionClassTeacher> Lehrpersonen in Klassen anderer Gemeinden (Spalte transition_teacher_id) */
    private static function foreignClassTeachers(MunicipalityDelivery $delivery): Builder
    {
        return TransitionClassTeacher::query()->whereIn('transition_class_id', self::foreignClasses($delivery))->select('transition_teacher_id');
    }

    /** Lehrperson der Gemeinde, sonst 404. */
    public static function teacher(MunicipalityDelivery $delivery, string $id): TransitionTeacher
    {
        return self::teachers($delivery)->whereKey($id)->firstOrFail();
    }

    /** @return Builder<TransitionStudent> Kinder der Gemeinde in dieser Einschulung */
    public static function students(MunicipalityDelivery $delivery): Builder
    {
        return TransitionStudent::query()->where('transition_round_id', $delivery->transition_round_id)
            ->where('sending_municipality_id', $delivery->sending_municipality_id);
    }

    /**
     * Grund, weshalb die Gemeinde eine Klasse nicht mehr ändern oder löschen darf, oder null: Status nicht «offen» oder
     * schon ein Zugang (Einladung) für die Klasse (Auflage 509). Den Rest erledigt die Sek.
     */
    public static function classLocked(TransitionClass $class): ?string
    {
        if (AccessLink::query()->where('transition_class_id', $class->id)->exists()) {
            return TransitionCodes::wanted() ? self::CLASS_NOT_PENDING : self::CLASS_INVITED;
        }
        if ($class->status !== ClassStatus::Pending) {
            return self::CLASS_NOT_PENDING;
        }

        return null;
    }

    /** Ändert die Klassen, Zuordnungen und Adressen dieser Gemeinde nur noch die Sek (Auflage 1537)? */
    public static function fixed(MunicipalityDelivery $delivery): bool
    {
        return TransitionAccesses::municipalityFixed($delivery->transition_round_id, $delivery->sending_municipality_id);
    }

    public static function assertNotFixed(MunicipalityDelivery $delivery, string $field): void
    {
        if (self::fixed($delivery)) {
            throw ValidationException::withMessages([$field => self::FIXED]);
        }
    }

    /** Hat die Lehrperson einen Zugang (auch widerrufen)? Dann ändert nur die Sek die Adresse (Auflage 502, 509). */
    public static function invited(TransitionTeacher $teacher): bool
    {
        return AccessLink::query()->where('transition_teacher_id', $teacher->id)->exists();
    }

    /**
     * Erlaubte Domains für eine neue Adresse einer LP der Gemeinde: Domains der Gemeinde (#320, wie TeacherEmailDomains
     * für LP der Gemeinde), ohne eigene Angaben die Liste der Konfiguration. Leer = keine Einschränkung, wie
     * beim Import; die Sek prüft die Domains vor dem Versand der Einladungen (Prüfliste).
     *
     * @return list<string>
     */
    public static function allowedDomains(MunicipalityDelivery $delivery): array
    {
        return TeacherEmailDomains::ofMunicipality($delivery->municipality);
    }

    /** Fehlermeldung zur Domain einer Adresse oder null, wenn sie erlaubt ist. */
    public static function domainError(MunicipalityDelivery $delivery, string $email): ?string
    {
        $allowed = self::allowedDomains($delivery);
        if ($allowed === []) {
            return null;
        }
        $domain = TeacherEmailDomains::domain($email);
        foreach ($allowed as $a) {
            if ($domain === $a || str_ends_with($domain, '.'.$a)) {
                return null;
            }
        }

        return 'Bitte die dienstliche Adresse verwenden. Erlaubt: '.implode(', ', $allowed).'.';
    }

    /**
     * Eindeutigkeit der Datenbank als Fehler am Feld (422) statt Fehler 500, z. B. bei gleichzeitiger Eingabe.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function unique(string $field, string $message, Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
