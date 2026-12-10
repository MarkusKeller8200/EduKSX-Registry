<?php

namespace App\Transition\Manual;

use App\Models\AccessLink;
use App\Models\MunicipalityDelivery;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Access\TeacherEmailDomains;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\RoundStatus;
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
    public const COMPLETED = 'Die Lieferung ist abgeschlossen. Änderungen sind nicht mehr möglich; mit einer neu hochgeladenen Liste ist sie wieder offen.';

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
        return $delivery->completed_at === null;
    }

    /**
     * Eingabe unter Sperre der Lieferungszeile. `$deliver`: die Eingabe gilt als Lieferung (erstes Kind) – setzt
     * «geliefert» höchstens einmal, mit Mitteilung an die Sek (Auflage 512).
     *
     * @template T
     *
     * @param  Closure(MunicipalityDelivery): T  $callback
     * @return T
     */
    public function write(User $user, MunicipalityDelivery $delivery, Closure $callback, bool $deliver = false): mixed
    {
        try {
            return DB::transaction(function () use ($user, $delivery, $callback, $deliver): mixed {
                $locked = MunicipalityDelivery::query()->whereKey($delivery->id)->lockForUpdate()->first();
                $round = TransitionRound::query()->whereKey($delivery->transition_round_id)->first();
                if (! $locked instanceof MunicipalityDelivery || ! $round instanceof TransitionRound || $round->status === RoundStatus::Closed
                    || MunicipalityDeliveries::municipalityOf($user)?->id !== $locked->sending_municipality_id) {
                    abort(404);
                }
                if ($locked->completed_at !== null) {
                    throw ValidationException::withMessages(['delivery' => self::COMPLETED]);
                }
                $result = $callback($locked);
                if ($deliver && $locked->delivered_at === null) {
                    $this->deliveries->delivered($locked, null, $user);
                }

                return $result;
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['delivery' => self::STALE]);
        }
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
                    ->whereIn('id', TransitionClassTeacher::query()->whereIn('transition_class_id', self::classes($delivery)->select('id'))->select('transition_teacher_id'))));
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

    /** Hat die Lehrperson einen Zugang (auch widerrufen)? Dann ändert nur die Sek die Adresse (Auflage 502, 509). */
    public static function invited(TransitionTeacher $teacher): bool
    {
        return AccessLink::query()->where('transition_teacher_id', $teacher->id)->exists();
    }

    /**
     * Erlaubte Domains für eine neue Adresse einer LP der Gemeinde: Liste der Konfiguration und Domain der
     * Funktionsadresse der Gemeinde (wie TeacherEmailDomains für LP der Gemeinde). Leer = keine Einschränkung, wie
     * beim Import; die Sek prüft die Domains vor dem Versand der Einladungen (Prüfliste).
     *
     * @return list<string>
     */
    public static function allowedDomains(MunicipalityDelivery $delivery): array
    {
        $domains = (array) config('registry.teacher_email.allowed_domains', []);
        $contact = $delivery->municipality->contact_email;
        if (is_string($contact) && $contact !== '') {
            $domains[] = TeacherEmailDomains::domain($contact);
        }

        return array_values(array_unique(array_filter(array_map(fn (mixed $d): string => strtolower(trim((string) $d)), $domains))));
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
