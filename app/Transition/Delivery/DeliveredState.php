<?php

namespace App\Transition\Delivery;

use App\Models\DeliveredStudent;
use App\Models\MunicipalityDelivery;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use App\Support\Features;
use App\Transition\Import\ImportFields;
use App\Transition\NameKey;
use App\Transition\Parents\ContactProtection;
use Illuminate\Database\Eloquent\Builder;

/**
 * Gelieferter Stand der Primarschulgemeinde (#1031, DB-Standard RS12 b, Auflagen 2698–2707), die einzige Quelle ihrer Listen.
 *
 * - Er entsteht nur aus dem, was die Gemeinde selbst eingibt (Datei, Formular), nie aus den geltenden Angaben, und fliesst nie dorthin
 *   zurück. Darum bleibt unsichtbar, was die Sekundarschule ergänzt, ändert oder als «nicht eintretend» vermerkt. Ein Kind, das die
 *   Sekundarschule erfasst hat, fehlt; Klasse und Teilangaben allein legen keinen Eintrag an.
 * - Nur Felder aus {@see FIELDS} und {@see GUARDIAN}: nie AHV-Nummer, Herkunft, Sprache, besondere Angaben, Schulfelder mit Hinweis auf
 *   Förderung und nie die Berechtigung der Eltern.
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

    /** Adressen und Kommunikationswege, auch der Eltern und für den Notfall: leer, sobald ein Schutz gilt (SV7, Auflage 2698) */
    private const CONTACT = '/^(street_address|postal_code|locality|country|phone|mobile_phone|email|emergency[12]_(person|phone)|guardian[12]_(mobile_phone|phone|work_phone|email|work_email|street_address|postal_code|locality))$/';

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
     * auf freiem Platz oder bei gleichem Namen. Ob sie im Bestand etwas ändert, spielt keine Rolle.
     *
     * @param  array<array-key, mixed>  $values
     */
    public function repeated(TransitionStudent $student, array $values): void
    {
        $values = self::clean($values);
        $entry = $this->of($student);
        if ($entry === null) {
            $this->save($this->entry($student), $values);

            return;
        }
        $old = $entry->payload;
        // Klasse und Schulhaus ändert ein erneuter Import nie
        unset($values['class'], $values['school']);
        foreach (['', 'guardian1_', 'guardian2_'] as $prefix) {
            if (array_filter(['street_address', 'postal_code', 'locality'], fn (string $key): bool => isset($old[$prefix.$key])) !== []) {
                unset($values[$prefix.'street_address'], $values[$prefix.'postal_code'], $values[$prefix.'locality']);
            }
        }
        foreach ([1, 2] as $position) {
            $name = fn (array $from): string => NameKey::normalize(($from["guardian{$position}_last_name"] ?? '').($from["guardian{$position}_first_name"] ?? ''));
            if (isset($old["guardian{$position}_last_name"]) && $name($old) !== $name($values)) {
                $values = array_filter($values, fn (string $key): bool => ! str_starts_with($key, "guardian{$position}_"), ARRAY_FILTER_USE_KEY);
            }
        }
        $this->save($entry, array_filter($values, fn (?string $value, string $key): bool => $value !== null && ! isset($old[$key]), ARRAY_FILTER_USE_BOTH));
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

    /** @return array{class: string|null, school: string|null} */
    public static function place(?TransitionClass $class): array
    {
        return ['class' => $class?->name, 'school' => $class?->school->name];
    }

    /**
     * Die Gemeinde benennt Klasse oder Schulhaus um oder löscht die Klasse: Einträge mit der bisherigen Bezeichnung ziehen mit.
     *
     * @param  array{class: string|null, school: string|null}  $before
     * @param  array{class: string|null, school: string|null}  $after
     */
    public function renamedClass(array $before, array $after): void
    {
        $this->relabel($before, $after);
    }

    public function renamedSchool(string $before, SendingSchool $after): void
    {
        $this->relabel(['school' => $before], ['school' => $after->name]);
    }

    /**
     * @param  array<string, string|null>  $before
     * @param  array<string, string|null>  $after
     */
    private function relabel(array $before, array $after): void
    {
        foreach (self::entries($this->delivery)->lazyById(200) as $entry) {
            if (array_intersect_key($entry->payload, $before) == $before) {
                $this->save($entry, $after);
            }
        }
    }

    /**
     * Kontaktangaben dauerhaft weglassen, bevor der Vermerk, der sie schützt, mit der Person oder mit «nicht eintretend» gelöscht wird.
     */
    public static function keepProtection(string $studentId): void
    {
        $student = TransitionStudent::query()->find($studentId);
        if ($student === null || ! DeliveredStudent::query()->where('transition_student_id', $studentId)->exists() || ! ContactProtection::applies($student)) {
            return;
        }
        foreach (DeliveredStudent::query()->where('transition_student_id', $studentId)->lockForUpdate()->get() as $entry) {
            $entry->payload = self::withoutContacts($entry->payload) + [self::WITHHELD => true];
            $entry->save();
        }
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
        unset($payload[self::WITHHELD]);

        return array_map(fn (string|bool|null $value): ?string => is_string($value) ? $value : null, $payload);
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
        $payload = array_filter(array_replace($entry->payload, self::clean($values)), fn (mixed $value): bool => $value !== null);
        $entry->payload = ($payload[self::WITHHELD] ?? false) === true ? self::withoutContacts($payload) : $payload;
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
        $keys = self::FIELDS;
        foreach ([1, 2] as $position) {
            foreach (self::GUARDIAN as $key) {
                $keys[] = "guardian{$position}_{$key}";
            }
        }

        return array_map(fn (mixed $value): ?string => is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null, array_intersect_key($values, array_flip($keys)));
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
