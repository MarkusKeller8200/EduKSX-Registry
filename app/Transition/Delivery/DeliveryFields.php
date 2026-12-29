<?php

namespace App\Transition\Delivery;

use App\Models\MunicipalityDelivery;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Transition\GuardianAuthority;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Was die Primarverwaltung von einem Kind sieht (DB-Standard B2b RS9, Auflage 1421): nur Angaben, die sie in der laufenden
 * Lieferung selbst erfasst und seither niemand geändert hat. `delivery_fields` am Kind und an den Erziehungsberechtigten hält
 * dafür die Feldnamen fest. Jedes andere Speichern eines geänderten Werts nimmt den Vermerk weg, der Abschluss der Lieferung
 * alle. Name, Vorname und Geburtsdatum des Kindes bleiben sichtbar, sonst liesse es sich nicht erkennen.
 */
final class DeliveryFields
{
    public const STUDENT = ['external_ref', 'nationality_code', 'first_language_code', 'street_address', 'postal_code', 'locality', 'phone'];

    public const GUARDIAN = ['authority', 'relationship_type', 'last_name', 'first_name', 'email', 'mobile_phone'];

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
    }

    /**
     * Felder mit einem Wert, den die Primarverwaltung nicht sieht und nicht überschreibt.
     *
     * @return list<string>
     */
    public static function hidden(TransitionStudent|TransitionGuardian $model): array
    {
        [$tracked, $student] = $model instanceof TransitionStudent ? [self::STUDENT, $model] : [self::GUARDIAN, $model->student];
        // in die Schullaufbahn übernommen: Die Lieferung ist für dieses Kind zu Ende
        $visible = $student->career_transferred_at === null ? ($model->delivery_fields ?? []) : [];

        return array_values(array_filter($tracked, fn (string $field): bool => self::filled($model, $field) && ! in_array($field, $visible, true)));
    }

    /** Ist die Person selbst (Name, Vorname, Beziehung) von anderer Seite erfasst oder geändert? Dann zeigt die Seite nichts von ihr. */
    public static function hiddenPerson(TransitionGuardian $guardian): bool
    {
        return array_intersect(self::hidden($guardian), ['relationship_type', 'last_name', 'first_name']) !== [];
    }

    /** Ende der Sicht: alle Vermerke der Lieferung löschen; ein späteres Öffnen zeigt frühere Angaben nicht wieder. */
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
