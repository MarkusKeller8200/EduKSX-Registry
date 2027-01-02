<?php

namespace App\Transition\Delivery;

use App\Models\MunicipalityDelivery;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Features;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\ContactProtection;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Was die Primarverwaltung von einem Kind sieht (DB-Standard B2b RS9, Auflage 1421): nur Angaben, die sie in der laufenden
 * Lieferung selbst erfasst und seither niemand geändert hat. `delivery_fields` am Kind und an den Erziehungsberechtigten hält
 * dafür die Feldnamen fest. Jedes andere Speichern eines geänderten Werts nimmt den Vermerk weg, der Abschluss der Lieferung
 * alle. Name, Vorname und Geburtsdatum des Kindes bleiben sichtbar, sonst liesse es sich nicht erkennen.
 *
 * Ob die Sekundarschule etwas entfernt hat, bleibt verborgen (#905, Auflage 2401): `delivery_withheld` hält die geleerten Felder fest,
 * sie erscheinen wie jede andere fremde Angabe. Bei «nicht eintretend» gilt das für alle Angaben, damit weder leere Felder noch der
 * Vergleich mit der Liste («nichts nachzutragen», Auflage 1435) den Stand verraten und nichts Gelöschtes zurückkommt. Auch ein
 * Import der Primarschule bringt Entferntes nicht zurück ({@see blocked()}).
 */
final class DeliveryFields
{
    public const STUDENT = ['external_ref', 'nationality_code', 'first_language_code', 'street_address', 'postal_code', 'locality', 'phone'];

    public const GUARDIAN = ['authority', 'relationship_type', 'last_name', 'first_name', 'email', 'mobile_phone'];

    /** Kontaktangaben beider Listen */
    private const CONTACT = ['street_address', 'postal_code', 'locality', 'phone', 'email', 'mobile_phone'];

    /** Fehlt eine dieser Angaben, verlangt sie die Liste; die Seite zeigt darum wie sie, dass sie fehlt. */
    private const REQUESTED = ['nationality_code', 'first_language_code'];

    private static bool $recording = false;

    /**
     * Eingabe der Primarverwaltung: gespeicherte Werte erhalten den Vermerk.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function record(Closure $callback): mixed
    {
        $before = self::$recording;
        self::$recording = true;
        try {
            return $callback();
        } finally {
            self::$recording = $before;
        }
    }

    /** Läuft gerade eine Eingabe der Primarverwaltung? */
    public static function recording(): bool
    {
        return self::$recording;
    }

    /** Vermerk vor dem Speichern nachführen (Ereignis `saving` der beiden Modelle). */
    public static function track(TransitionStudent|TransitionGuardian $model): void
    {
        $tracked = $model instanceof TransitionStudent ? self::STUDENT : self::GUARDIAN;
        $changed = array_values(array_filter($tracked, fn (string $field): bool => $model->isDirty($field)));
        $fields = $model->delivery_fields ?? [];
        // andere Gemeinde: Sie hat nichts davon erfasst
        if ($model instanceof TransitionStudent && $model->exists && $model->isDirty('sending_municipality_id')) {
            $fields = [];
        }
        $fields = array_diff($fields, $changed);
        if (self::$recording) {
            $fields = [...$fields, ...array_filter($changed, fn (string $field): bool => self::filled($model, $field))];
        }
        $fields = array_values(array_intersect($tracked, $fields));
        if ($fields !== ($model->delivery_fields ?? [])) {
            $model->delivery_fields = $fields === [] ? null : $fields;
        }
        self::withhold($model, $tracked, $changed);
    }

    /**
     * Von anderer Seite geleerte Felder festhalten, bis wieder ein Wert da ist.
     *
     * @param  list<string>  $tracked
     * @param  list<string>  $changed
     */
    private static function withhold(TransitionStudent|TransitionGuardian $model, array $tracked, array $changed): void
    {
        $student = $model instanceof TransitionStudent;
        $fields = $model->delivery_withheld ?? [];
        // «nicht eintretend» verbirgt ohnehin alles; eine andere Gemeinde hat nichts davon erfasst
        if ($student && ($model->not_entering_at !== null || ($model->exists && $model->isDirty('sending_municipality_id')))) {
            $fields = [];
        } elseif ($model->exists && ! self::$recording) {
            $fields = [...$fields, ...array_diff($changed, $student ? self::REQUESTED : [])];
        }
        $fields = array_values(array_filter($tracked, fn (string $field): bool => in_array($field, $fields, true) && ! self::filled($model, $field)));
        if ($student && $model->exists && $model->not_entering_at === null && ! $model->isDirty('sending_municipality_id')) {
            $fields = [...$fields, ...self::removedGuardians($model->delivery_withheld)];
        }
        if ($fields !== ($model->delivery_withheld ?? [])) {
            $model->delivery_withheld = $fields === [] ? null : $fields;
        }
    }

    /**
     * Entfernte Person: Ihr Platz bleibt am Kind festgehalten (`guardian_1`, `guardian_2`), sonst fiele sie der Gemeinde als leerer
     * Platz auf (Ereignis `deleted`). Eine neue Person auf dem Platz löst den Vermerk ab.
     */
    public static function trackGuardian(TransitionGuardian $guardian, bool $deleted): void
    {
        $student = TransitionStudent::query()->whereKey($guardian->transition_student_id)->first(['id', 'not_entering_at', 'delivery_withheld']);
        $place = 'guardian_'.$guardian->position;
        if ($student === null || ($deleted && (self::$recording || $student->not_entering_at !== null))) {
            return;
        }
        $before = $student->delivery_withheld ?? [];
        $fields = array_values(array_diff($before, [$place]));
        if ($deleted) {
            $fields[] = $place;
        }
        if ($fields === $before) {
            return;
        }
        // ohne Version und Historie: nur ein Vermerk
        TransitionStudent::query()->whereKey($student->id)->toBase()->update(['delivery_withheld' => $fields === [] ? null : json_encode($fields)]);
        if ($guardian->relationLoaded('student')) {
            $guardian->student->delivery_withheld = $fields === [] ? null : $fields;
            $guardian->student->syncOriginalAttribute('delivery_withheld');
        }
    }

    /**
     * Darf die laufende Eingabe der Primarschule dieses leere Feld (bzw. diesen Platz `guardian_1`) nicht füllen, weil es jemand
     * anders entfernt hat? Für die Sekundarschule immer nein.
     */
    public static function blocked(TransitionStudent|TransitionGuardian $model, string $field): bool
    {
        return self::$recording && in_array($field, $model->delivery_withheld ?? [], true);
    }

    /**
     * @param  list<string>|null  $withheld
     * @return list<string>
     */
    private static function removedGuardians(?array $withheld): array
    {
        return array_values(array_intersect(['guardian_1', 'guardian_2'], $withheld ?? []));
    }

    /**
     * Felder, die die Primarverwaltung nicht sieht und nicht überschreibt. Ob ein Wert da ist, sagt das nicht.
     *
     * @return list<string>
     */
    public static function hidden(TransitionStudent|TransitionGuardian $model): array
    {
        [$tracked, $student] = $model instanceof TransitionStudent ? [self::STUDENT, $model] : [self::GUARDIAN, $model->student];
        // in die Schullaufbahn übernommen: Die Lieferung ist für dieses Kind zu Ende
        $visible = $student->career_transferred_at === null ? ($model->delivery_fields ?? []) : [];

        $withheld = $student->not_entering_at !== null ? $tracked : ($model->delivery_withheld ?? []);
        // mit den Listen (#1031) verriete der Vergleich mit dieser Seite einen Schutz der Kontaktangaben (Auflage 2698)
        if (Features::deliveryLists() && ContactProtection::applies($student)) {
            $withheld = [...$withheld, ...self::CONTACT];
        }

        return array_values(array_filter($tracked, fn (string $field): bool => in_array($field, $withheld, true)
            || (self::filled($model, $field) && ! in_array($field, $visible, true))));
    }

    /**
     * Plätze für Erziehungsberechtigte (1, 2), welche die Primarverwaltung selbst belegen kann; bei «nicht eintretend» keiner.
     *
     * @param  iterable<TransitionGuardian>  $guardians
     * @return list<int>
     */
    public static function freePositions(TransitionStudent $student, iterable $guardians): array
    {
        $taken = array_map(fn (string $place): int => (int) substr($place, -1), self::removedGuardians($student->delivery_withheld));
        foreach ($guardians as $guardian) {
            if (self::hiddenPerson($guardian)) {
                $taken[] = $guardian->position;
            }
        }

        return $student->not_entering_at !== null ? [] : array_values(array_diff([1, 2], $taken));
    }

    /** Ist die Person selbst (Name, Vorname, Beziehung) von anderer Seite erfasst oder geändert? Dann zeigt die Seite nichts von ihr. */
    public static function hiddenPerson(TransitionGuardian $guardian): bool
    {
        return array_intersect(self::hidden($guardian), ['relationship_type', 'last_name', 'first_name']) !== [];
    }

    /**
     * Ende der Sicht: alle Vermerke der Lieferung löschen; ein späteres Öffnen zeigt frühere Angaben nicht wieder.
     * `delivery_withheld` bleibt, sonst fiele Entferntes nach dem Öffnen auf.
     */
    public static function forget(MunicipalityDelivery $delivery): void
    {
        $students = fn () => TransitionStudent::query()->where('transition_round_id', $delivery->transition_round_id)
            ->where('sending_municipality_id', $delivery->sending_municipality_id);
        TransitionGuardian::query()->whereIn('transition_student_id', $students()->select('id'))->whereNotNull('delivery_fields')
            ->toBase()->update(['delivery_fields' => null]);
        $students()->whereNotNull('delivery_fields')->toBase()->update(['delivery_fields' => null]);
    }

    private static function filled(Model $model, string $field): bool
    {
        $value = $model->getAttribute($field);

        // «erziehungsberechtigt» ist die Vorgabe; nur eine Einschränkung ist eine eigene Angabe (#877)
        return $value !== null && $value !== '' && $value !== GuardianAuthority::Parental;
    }
}
