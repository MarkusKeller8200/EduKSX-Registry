<?php

namespace App\Transition\Import;

use App\Models\ImportRow;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Transition\Delivery\DeliveryFields;
use App\Transition\Form\FormReviewService;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Handover\HandoverFields;
use App\Transition\NameKey;
use App\Transition\RelationshipType;
use App\Transition\SocialSecurityNumberNotes;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\SocialSecurityNumber;

/**
 * Erneuter Import (Schlusstest): füllt bei einem schon erfassten Kind die leeren Angaben aus der Liste, zum Beispiel
 * fehlende AHV-Nummern. Vorhandene Angaben bleiben immer, auch wenn die Liste anders lautet; Klasse und Lehrperson ändert
 * er nie. Nur bei gleichem Namen, Vornamen und Geburtsdatum; bei einer blossen Ähnlichkeit passiert nichts. Die Meldung an
 * die Person nennt nur die Anzahl, nie welche verborgenen Angaben schon da waren. Was die Sekundarschule entfernt hat, bringt eine
 * Liste der Primarschule nicht zurück (#905, Auflage 2401).
 */
final class ExistingStudentFiller
{
    private const STUDENT = [
        'social_security_number', 'nationality_code', 'first_language_code', 'street_address', 'postal_code', 'locality', 'phone', 'external_ref',
    ];

    /** @return bool wurde etwas ergänzt? */
    public static function fill(ImportRow $row): bool
    {
        $student = TransitionStudent::query()->whereKey($row->existing_student_id)->lockForUpdate()->first();
        /** @var array<string, string> $v */
        $v = array_filter(array_map(fn (string|int|null $value): string => trim((string) $value), $row->values), fn (string $value): bool => $value !== '');
        if (! SocialSecurityNumbers::enabled()) {
            unset($v['social_security_number']);
        }
        // «nicht eintretend»: Angaben wurden gelöscht und kommen mit einer Liste nicht zurück (Auflagen 93, 456)
        if ($student === null || $student->not_entering_at !== null || ! self::same($student, $v)) {
            return false;
        }
        $changed = false;
        // Adresse nur als Ganzes: Strasse der Liste nie zum erfassten Ort
        $address = ['street_address', 'postal_code', 'locality'];
        $hasAddress = array_filter($address, fn (string $key): bool => self::filled($student->getAttribute($key)) || DeliveryFields::blocked($student, $key)) !== [];
        $new = [];
        foreach (self::STUDENT as $key) {
            if (isset($v[$key]) && ! self::filled($student->getAttribute($key)) && ! DeliveryFields::blocked($student, $key) && ! ($hasAddress && in_array($key, $address, true))) {
                $new[$key] = $v[$key];
            }
        }
        if ($new !== []) {
            $student->forceFill($new)->save();
            $changed = true;
        }
        // gesperrte Nummer: nie überschreiben, aber gleich gezählt und danach gleich dargestellt wie ein gefülltes leeres Feld (#1081, Auflage 2754)
        if (isset($v['social_security_number']) && ! SocialSecurityNumbers::answered($student) && self::filled($student->social_security_number)
            && SocialSecurityNumber::problem($v['social_security_number']) === null && ! DeliveryFields::blocked($student, 'social_security_number')) {
            SocialSecurityNumberNotes::deliveryIgnored($student, null);
            $changed = true;
        }

        $details = self::details($student, $v);
        $guardians = self::guardians($student, $row, $v);

        // Angaben auf dem Formular haben sich geändert: geprüfte Formulare erneut prüfen (Auflage 1905)
        if ($details || $guardians || array_diff(array_keys($new), ['social_security_number', 'external_ref']) !== []) {
            FormReviewService::outdated($student->id);
        }

        return $changed || $details || $guardians;
    }

    /** @param  array<string, string>  $v */
    private static function same(TransitionStudent $student, array $v): bool
    {
        return NameKey::normalize($student->family_name) === NameKey::normalize($v['family_name'] ?? '')
            && NameKey::normalize($student->given_name) === NameKey::normalize($v['given_name'] ?? '')
            && $student->born_on->toDateString() === ($v['born_on'] ?? '');
    }

    private static function filled(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }

    /** @param  array<string, string>  $v */
    private static function details(TransitionStudent $student, array $v): bool
    {
        $detail = TransitionStudentDetail::query()->where('transition_student_id', $student->id)->lockForUpdate()->first()
            ?? new TransitionStudentDetail(['transition_student_id' => $student->id]);
        $new = [];
        // nach einem Nein oder dem Löschen kommen weitere Angaben nicht zurück (#1081)
        $open = HandoverConsent::collects($student);
        foreach (['gender', 'isr'] as $key) {
            if (isset($v[$key]) && ($open || ! HandoverFields::needsConsent('transition_student_details', $key)) && ! self::filled($detail->getAttribute($key))) {
                $new[$key] = $v[$key];
            }
        }
        $blocks = [
            'personal' => [...self::pick('personal', $v), ...self::texts($v, ['nationality_text' => 'nationality_code_text', 'first_language_text' => 'first_language_code_text'])],
            'special' => [...self::pick('special', $v), ...self::texts($v, ['isr_text' => 'isr_text'])],
            'schooling' => self::pick('schooling', $v),
        ];
        foreach ($blocks as $store => $values) {
            $values = $open ? $values : array_filter($values, fn (string $key): bool => ! HandoverFields::needsConsent('transition_student_details.'.$store, $key), ARRAY_FILTER_USE_KEY);
            $current = array_filter((array) ($detail->getAttribute($store) ?? []), self::filled(...));
            if (array_diff_key($values, $current) !== []) {
                $new[$store] = $current + $values;
            }
        }
        if ($new === []) {
            return false;
        }
        $detail->fill($new)->save();

        return true;
    }

    /**
     * Fehlende Person ganz, sonst nur leere Kontaktangaben derselben Person.
     *
     * @param  array<string, string>  $v
     */
    private static function guardians(TransitionStudent $student, ImportRow $row, array $v): bool
    {
        $existing = $student->guardians()->lockForUpdate()->get();
        $changed = false;
        foreach ([1, 2] as $position) {
            $prefix = 'guardian'.$position.'_';
            if (! isset($v[$prefix.'last_name'])) {
                continue;
            }
            $key = NameKey::normalize($v[$prefix.'last_name'].($v[$prefix.'first_name'] ?? ''));
            $guardian = $existing->first(fn (TransitionGuardian $g): bool => NameKey::normalize($g->last_name.$g->first_name) === $key);
            $details = [];
            foreach (ImportFields::GUARDIAN_FIELDS as $name) {
                if (isset($v[$prefix.$name]) && ImportFields::all()[$prefix.$name]['store'] === 'guardian_details') {
                    $details[$name] = $v[$prefix.$name];
                }
            }
            if ($guardian === null) {
                if ($existing->contains('position', $position) || DeliveryFields::blocked($student, 'guardian_'.$position)) {
                    continue;   // eine andere Person ist erfasst oder wurde entfernt: nichts raten
                }
                TransitionGuardian::query()->create([
                    'transition_student_id' => $student->id,
                    'import_run_id' => $row->import_run_id,
                    'position' => $position,
                    'relationship_type' => $v[$prefix.'relationship'] ?? RelationshipType::Guardian->value,
                    'last_name' => $v[$prefix.'last_name'],
                    'first_name' => $v[$prefix.'first_name'] ?? null,
                    'email' => $v[$prefix.'email'] ?? null,
                    'mobile_phone' => $v[$prefix.'mobile_phone'] ?? null,
                    'details' => $details === [] ? null : $details,
                ]);
                $changed = true;

                continue;
            }
            $new = [];
            foreach (['email', 'mobile_phone'] as $name) {
                if (isset($v[$prefix.$name]) && ! self::filled($guardian->getAttribute($name)) && ! DeliveryFields::blocked($guardian, $name)) {
                    $new[$name] = $v[$prefix.$name];
                }
            }
            $current = array_filter((array) ($guardian->details ?? []), self::filled(...));
            if (array_diff_key($details, $current) !== []) {
                $new['details'] = $current + $details;
            }
            if ($new !== []) {
                $guardian->fill($new)->save();
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * @param  array<string, string>  $v
     * @return array<string, string>
     */
    private static function pick(string $store, array $v): array
    {
        return array_intersect_key($v, array_flip(ImportFields::stored($store)));
    }

    /**
     * @param  array<string, string>  $v
     * @param  array<string, string>  $map  gespeicherter Name → Spalte
     * @return array<string, string>
     */
    private static function texts(array $v, array $map): array
    {
        return array_filter(array_map(fn (string $column): string => $v[$column] ?? '', $map), fn (string $value): bool => $value !== '');
    }
}
