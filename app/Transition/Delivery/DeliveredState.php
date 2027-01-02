<?php

namespace App\Transition\Delivery;

use App\Models\DeliveredStudent;
use App\Models\MunicipalityDelivery;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Support\Features;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Handover\HandoverFields;
use App\Transition\Import\ImportFields;
use App\Transition\NameKey;
use App\Transition\Parents\ContactProtection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Gelieferter Stand der Primarschulgemeinde (#1031, DB-Standard RS12 b, Auflagen 2698–2707), die einzige Quelle ihrer Listen.
 *
 * - Er entsteht nur aus dem, was die Gemeinde selbst eingibt (Datei, Formular), nie aus den geltenden Angaben, und fliesst nie dorthin
 *   zurück. Darum bleibt unsichtbar, was die Sekundarschule ergänzt, ändert oder als «nicht eintretend» vermerkt. Ein Kind, das die
 *   Sekundarschule erfasst hat, fehlt; Klasse und Teilangaben allein legen keinen Eintrag an.
 * - Nur Felder aus {@see FIELDS} und {@see GUARDIAN}. AHV-Nummer, Herkunft, Sprache, besondere Angaben und Schulfelder mit Hinweis auf
 *   Förderung ({@see SECRET}) stehen in einer eigenen Spalte, nur bei eingeschaltetem zweitem Schalter und nur für {@see DeliveryReviews}.
 *   Nie: Aufenthaltsbewilligung, Rückseite des Formulars und die Berechtigung der Eltern.
 * - Er endet mit der Lieferung: Abschluss, Ablauf, Wiederöffnen, Ende der Einschulung, andere Gemeinde, ausgeschalteter Bereich.
 */
final class DeliveredState
{
    public const FIELDS = [
        'family_name', 'given_name', 'born_on', 'gender', 'external_ref', 'call_name', 'all_given_names', 'street_address', 'postal_code', 'locality', 'country',
        'phone', 'mobile_phone', 'email', 'emergency1_person', 'emergency1_phone', 'emergency2_person', 'emergency2_phone',
        'moved_in_on', 'entry_on', 'kindergarten_entry_on', 'previous_school_location', 'class', 'school',
    ];

    public const GUARDIAN = ['relationship', 'last_name', 'first_name', 'mobile_phone', 'phone', 'work_phone', 'email', 'work_email', 'street_address', 'postal_code', 'locality'];

    /** Gruppe der Freigabe → Felder der geschützten Spalte (Auflage 2723) */
    public const SECRET = [
        'ahv' => ['social_security_number'],
        'special' => ['isr', 'isr_text', 'curriculum', 'curriculum_status', 'external_school', 'bista_school_type', 'religion', 'complaints', 'allergies', 'medication', 'diet', 'no_pork', 'food_allergies', 'diet_remarks', 'remarks'],
        'origins' => ['nationality_code', 'nationality_code_text', 'place_of_origin', 'origin_country'],
        'languages' => ['first_language_code', 'first_language_code_text', 'colloquial_language'],
    ];

    /** Nennen Ort oder Personen und können den Aufenthalt verraten: bei Schutz der Kontaktangaben ebenfalls leer (Auflage 2725) */
    private const SECRET_CONTACT = ['external_school', 'isr_text', 'complaints', 'diet_remarks', 'remarks'];

    private const ADDRESS = ['street_address', 'postal_code', 'locality'];

    /** Zuordnung zu Klasse und Schulhaus, damit Umbenennen auch nach einer Änderung der Sekundarschule ankommt; nie ausgegeben */
    private const PLACE = ['class_id', 'school_id'];

    /** Adressen und Kommunikationswege, auch der Eltern und für den Notfall: leer, sobald ein Schutz gilt (SV7, Auflage 2698) */
    private const CONTACT = '/^(street_address|postal_code|locality|country|phone|mobile_phone|email|previous_school_location|emergency[12]_(person|phone)|guardian[12]_(mobile_phone|phone|work_phone|email|work_email|street_address|postal_code|locality))$/';

    /** Der Schutz überdauert das Löschen seiner Quelle (Auflage 2699) */
    private const WITHHELD = 'contacts_withheld';

    private function __construct(private readonly MunicipalityDelivery $delivery) {}

    /** Nur während einer Eingabe der Gemeinde und bei eingeschaltetem Bereich; sonst null. */
    public static function recording(string $roundId, ?string $municipalityId): ?self
    {
        if (! Features::deliveryLists() || ! DeliveryFields::recording() || $municipalityId === null) {
            return null;
        }
        $delivery = MunicipalityDelivery::query()->where('transition_round_id', $roundId)->where('sending_municipality_id', $municipalityId)->first();

        return $delivery === null ? null : new self($delivery);
    }

    /**
     * Neu geliefertes Kind: Werte nach den Schlüsseln von {@see ImportFields}.
     *
     * @param  array<array-key, mixed>  $values
     */
    public function created(TransitionStudent $student, array $values): void
    {
        $this->save($this->of($student) ?? $this->entry($student), $values);
    }

    /**
     * Eingabe zu einem Kind, das schon geliefert ist; null leert ein Feld. Ohne Eintrag geschieht nichts.
     *
     * @param  array<array-key, mixed>  $values
     */
    public function changed(TransitionStudent $student, array $values): void
    {
        $entry = $this->of($student);
        if ($entry !== null) {
            $this->save($entry, $values);
        }
    }

    /**
     * Erneut gelieferte Zeile zu einem bestehenden Kind: Wie beim Bestand füllt sie nur Leeres, die Adresse nur als Ganzes und eine Person nur
     * auf freiem Platz oder bei gleichem Namen. Ob sie im Bestand etwas ändert, spielt keine Rolle. Ob es dasselbe Kind ist, entscheidet die
     * Kopie, sonst hinge die Liste von einer Namenskorrektur der Sekundarschule ab.
     *
     * @param  array<array-key, mixed>  $values
     */
    public function repeated(TransitionStudent $student, array $values): void
    {
        $values = self::clean($values);
        $entry = $this->of($student);
        $current = ['family_name' => $student->family_name, 'given_name' => $student->given_name, 'born_on' => $student->born_on->toDateString()];
        $name = fn (array $from): array => [NameKey::normalize($from['family_name'] ?? ''), NameKey::normalize($from['given_name'] ?? ''), $from['born_on'] ?? null];
        $sameEntry = $entry !== null && $name($entry->payload) === $name($values);
        if (! $sameEntry && $name($current) !== $name($values)) {
            return;
        }
        if ($entry === null) {
            $this->save($this->entry($student), $values);

            return;
        }
        $old = $entry->payload + ($entry->protected_payload ?? []);
        $new = array_filter($values, fn (string $key): bool => ! str_starts_with($key, 'guardian'), ARRAY_FILTER_USE_KEY);
        // Klasse und Schulhaus ändert ein erneuter Import nie
        unset($new['class'], $new['school'], $new['class_id'], $new['school_id']);
        foreach ([1, 2] as $position) {
            $place = self::guardianPlace($old, $values, $position);
            if ($place !== null) {
                foreach (self::GUARDIAN as $key) {
                    $new["guardian{$place}_{$key}"] ??= $values["guardian{$position}_{$key}"] ?? null;
                }
            }
        }
        foreach (['', 'guardian1_', 'guardian2_'] as $prefix) {
            if (array_filter(self::ADDRESS, fn (string $key): bool => isset($old[$prefix.$key])) !== []) {
                $new = array_diff_key($new, array_flip(array_map(fn (string $key): string => $prefix.$key, self::ADDRESS)));
            }
        }
        $this->save($entry, array_filter($new, fn (?string $value, string $key): bool => $value !== null && ! isset($old[$key]), ARRAY_FILTER_USE_BOTH)
            // die Gemeinde hat eine Korrektur des Namens übernommen und so geliefert
            + ($sameEntry ? [] : array_intersect_key($values, $current)));
    }

    /**
     * Platz in der Kopie für die Person, die in der Zeile auf $position steht: zuerst nach Name, sonst der gleiche Platz, wenn er frei ist.
     *
     * @param  array<string, string|bool>  $old
     * @param  array<string, string|null>  $values
     */
    private static function guardianPlace(array $old, array $values, int $position): ?int
    {
        $name = self::guardianName($values, $position);
        if ($name === '') {
            return null;
        }
        foreach ([1, 2] as $place) {
            if (self::guardianName($old, $place) === $name) {
                return $place;
            }
        }

        return self::guardianName($old, $position) === '' ? $position : null;
    }

    /**
     * Name der Person auf einem Platz zum Vergleichen; leer, wenn er frei ist.
     *
     * @param  array<string, string|bool|null>  $values
     */
    public static function guardianName(array $values, int $position): string
    {
        return NameKey::normalize(($values["guardian{$position}_last_name"] ?? '').($values["guardian{$position}_first_name"] ?? ''));
    }

    /**
     * Person auf diesem Platz, wie eingegeben; null = entfernt. Bei derselben Person bleiben Angaben, die nicht im Formular stehen.
     *
     * @param  array<string, mixed>|null  $values
     */
    public function guardian(TransitionStudent $student, int $position, ?array $values, bool $same): void
    {
        $blank = $same ? [] : array_fill_keys(self::GUARDIAN, null);
        $fields = [];
        foreach (array_replace($blank, $values ?? []) as $key => $value) {
            $fields["guardian{$position}_{$key}"] = $value;
        }
        $this->changed($student, $fields);
    }

    public function placed(TransitionStudent $student, ?TransitionClass $class): void
    {
        $this->changed($student, self::place($class));
    }

    /** @return array{class: string|null, school: string|null, class_id: string|null, school_id: string|null} */
    public static function place(?TransitionClass $class): array
    {
        return ['class' => $class?->name, 'school' => $class?->school->name, 'class_id' => $class?->id, 'school_id' => $class?->sending_school_id];
    }

    /** Die Gemeinde benennt die Klasse um, verschiebt oder löscht sie (null): ihre Kinder ziehen mit. */
    public function renamedClass(string $classId, ?TransitionClass $after): void
    {
        $this->relabel('class_id', $classId, self::place($after));
    }

    public function renamedSchool(SendingSchool $after): void
    {
        $this->relabel('school_id', $after->id, ['school' => $after->name]);
    }

    /**
     * Jeden Eintrag erst unter der Sperre lesen: Ein Schutz, der inzwischen Kontaktangaben entfernt hat, darf nicht verloren gehen (2699).
     *
     * @param  array<string, string|null>  $after
     */
    private function relabel(string $key, string $id, array $after): void
    {
        foreach (self::entries($this->delivery)->orderBy('id')->pluck('id') as $entryId) {
            $entry = DeliveredStudent::query()->whereKey($entryId)->lockForUpdate()->first();
            if ($entry !== null && ($entry->payload[$key] ?? null) === $id) {
                $this->save($entry, $after);
            }
        }
    }

    /**
     * Kontaktangaben dauerhaft aus der Kopie entfernen: sobald ein Vermerk sie schützt (Auflage 2725) und bevor er mit der Person oder
     * mit «nicht eintretend» gelöscht wird. Sie kehren auch nach dem Aufheben nicht zurück.
     */
    public static function keepProtection(string $studentId): void
    {
        $student = TransitionStudent::query()->find($studentId);
        if ($student === null || ! DeliveredStudent::query()->where('transition_student_id', $studentId)->exists() || ! ContactProtection::applies($student)) {
            return;
        }
        DB::transaction(function () use ($studentId): void {
            foreach (DeliveredStudent::query()->where('transition_student_id', $studentId)->orderBy('id')->lockForUpdate()->get() as $entry) {
                $entry->payload = self::withoutContacts($entry->payload) + [self::WITHHELD => true];
                $entry->protected_payload = self::withoutSecretContacts($entry->protected_payload);
                $entry->save();
            }
        });
    }

    /** @return Builder<DeliveredStudent> */
    public static function entries(MunicipalityDelivery $delivery): Builder
    {
        return DeliveredStudent::query()->where('municipality_delivery_id', $delivery->id);
    }

    /** Ende der Lieferung: Eine spätere Öffnung zeigt Früheres nicht wieder (RS12 c). */
    public static function forget(MunicipalityDelivery $delivery): void
    {
        self::entries($delivery)->delete();
        DeliveryReviews::endDelivery($delivery);
    }

    /** Das Kind gehört zu einer anderen Gemeinde. */
    public static function forgetStudent(TransitionStudent $student): void
    {
        DeliveredStudent::query()->where('transition_student_id', $student->id)->delete();
    }

    /** Täglicher Abgleich (Auflage 2703): jede Kopie ohne offene Lieferung löschen, auch nach einer Rücksicherung und bei ausgeschaltetem Bereich. */
    public static function sweep(): int
    {
        $ids = DeliveredStudent::query()->distinct()->pluck('municipality_delivery_id');
        $deleted = 0;
        foreach (MunicipalityDelivery::query()->whereIn('id', $ids)->with(['round', 'municipality'])->get() as $delivery) {
            if (! Features::deliveryLists() || ! self::readable($delivery)) {
                $deleted += (int) self::entries($delivery)->delete();
            } elseif (! Features::deliveryListsProtected()) {
                self::entries($delivery)->whereNotNull('protected_payload')->update(['protected_payload' => null]);
            }
        }

        return $deleted;
    }

    /** Läuft die Lieferung noch? Ab Abschluss oder Ablauf sofort nein, auch vor dem täglichen Lauf. */
    public static function readable(MunicipalityDelivery $delivery): bool
    {
        return ! $delivery->isClosed() && $delivery->ended_at === null && $delivery->round->isAccessible() && $delivery->municipality->archived_at === null;
    }

    /**
     * Angaben ohne Kontakte, wenn für das Kind ein Schutz gilt; ohne Hinweis darauf.
     *
     * @return array<string, string|null>
     */
    public static function visible(DeliveredStudent $entry, bool $protected): array
    {
        $payload = $entry->payload;
        $payload = $protected || ($payload[self::WITHHELD] ?? false) === true ? self::withoutContacts($payload) : $payload;
        unset($payload[self::WITHHELD], $payload['class_id'], $payload['school_id']);

        return array_map(fn (string|bool|null $value): ?string => is_string($value) ? $value : null, $payload);
    }

    /**
     * Geschützte Angaben der gewünschten Gruppen; der Aufrufer prüft Freigabe und Bestätigung und schreibt zuerst das Protokoll.
     *
     * @param  list<string>  $groups  aus {@see SECRET}
     * @return array<string, string|null>
     */
    public static function secret(DeliveredStudent $entry, array $groups, bool $protected): array
    {
        $secret = $entry->protected_payload ?? [];
        if ($protected || ($entry->payload[self::WITHHELD] ?? false) === true) {
            $secret = self::withoutSecretContacts($secret) ?? [];
        }

        return array_intersect_key($secret, array_flip(array_merge(...array_values(array_intersect_key(self::SECRET, array_flip($groups))))));
    }

    /** Nach einem Nein oder ohne Ja der Eltern fallen die weiteren Angaben auch aus dem gelieferten Stand weg (#1081). */
    public static function forgetFurther(string $studentId): void
    {
        $further = array_flip(HandoverFields::delivered());
        foreach (DeliveredStudent::query()->where('transition_student_id', $studentId)->lockForUpdate()->get() as $entry) {
            $secret = array_diff_key($entry->protected_payload ?? [], $further);
            $entry->forceFill(['payload' => array_diff_key($entry->payload, $further), 'protected_payload' => $secret === [] ? null : $secret])->save();
        }
    }

    private function of(TransitionStudent $student): ?DeliveredStudent
    {
        return self::entries($this->delivery)->where('transition_student_id', $student->id)->lockForUpdate()->first();
    }

    private function entry(TransitionStudent $student): DeliveredStudent
    {
        return (new DeliveredStudent)->forceFill(['municipality_delivery_id' => $this->delivery->id, 'transition_student_id' => $student->id, 'payload' => []]);
    }

    /** @param  array<array-key, mixed>  $values */
    private function save(DeliveredStudent $entry, array $values): void
    {
        $further = array_flip(HandoverFields::delivered());
        if (array_filter(array_intersect_key($values, $further), fn (mixed $value): bool => $value !== null) !== []) {
            $student = TransitionStudent::query()->with('guardians')->find($entry->transition_student_id);
            $values = $student !== null && ! HandoverConsent::collects($student) ? array_diff_key($values, $further) : $values;
        }
        $secret = self::only($values, array_merge(...array_values(self::SECRET)));
        $payload = array_filter(array_replace($entry->payload, array_diff_key(self::clean($values), $secret)), fn (mixed $value): bool => $value !== null);
        $withheld = ($payload[self::WITHHELD] ?? false) === true;
        $entry->payload = $withheld ? self::withoutContacts($payload) : $payload;
        if ($secret !== [] && Features::deliveryListsProtected()) {
            $secret = array_filter(array_replace($entry->protected_payload ?? [], $secret), fn (?string $value): bool => $value !== null);
            $secret = $withheld ? self::withoutSecretContacts($secret) : $secret;
            $entry->protected_payload = $secret === [] ? null : $secret;
        }
        $entry->save();
    }

    /**
     * Nur die festen Felder, leere Werte als null (Auflage 2701).
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, string|null>
     */
    private static function clean(array $values): array
    {
        $keys = [...self::FIELDS, ...self::PLACE, ...array_merge(...array_values(self::SECRET))];
        foreach ([1, 2] as $position) {
            foreach (self::GUARDIAN as $key) {
                $keys[] = "guardian{$position}_{$key}";
            }
        }

        return self::only($values, $keys);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  list<string>  $keys
     * @return array<string, string|null>
     */
    private static function only(array $values, array $keys): array
    {
        return array_map(fn (mixed $value): ?string => is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null, array_intersect_key($values, array_flip($keys)));
    }

    /**
     * @param  array<string, string|null>|null  $secret
     * @return array<string, string|null>|null
     */
    private static function withoutSecretContacts(?array $secret): ?array
    {
        return array_diff_key($secret ?? [], array_flip(self::SECRET_CONTACT)) ?: null;
    }

    /**
     * @template T of string|bool|null
     *
     * @param  array<string, T>  $payload
     * @return array<string, T>
     */
    private static function withoutContacts(array $payload): array
    {
        return array_filter($payload, fn (string $key): bool => preg_match(self::CONTACT, $key) !== 1, ARRAY_FILTER_USE_KEY);
    }
}
