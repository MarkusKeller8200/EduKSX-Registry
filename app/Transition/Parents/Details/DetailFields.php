<?php

namespace App\Transition\Parents\Details;

use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Support\CodeNames;
use App\Transition\GuardianAuthority;
use App\Transition\Handover\HandoverConsent;
use App\Transition\Handover\HandoverFields;
use App\Transition\Import\CodeLists;
use App\Transition\RelationshipType;
use EduKSX\Core\Data\SocialSecurityNumber;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Felder der Vorlage V8, zu denen Eltern im Elternzugang melden dürfen (#841, U121), mit Bereich, Eingabe und Ablageort. Nie dabei:
 * besondere Angaben (K5), Abteilung, Externe ID, Titel und BISTA-Code (Auflagen 737, 2213). Wer welches Feld sieht, regelt
 * {@see DetailRights}.
 *
 * Ablage: column (Spalte), details (verschlüsselter Block), gender (Spalte der weiteren Angaben), note (Hinweis, ändert nichts).
 */
final class DetailFields
{
    public const STUDENT = 'student';

    public const GUARDIAN = 'guardian';

    public const CHILD = 'child';

    public const CONTACT = 'contact';

    public const SCHOOL = 'school';

    public const GUARDIANS = 'guardians';

    public const EMERGENCY = 'emergency';

    public const SOCIAL_SECURITY_NUMBER = 'social_security_number';

    /** @var array<string, string> Bereiche, welche die Person prüft, in der Reihenfolge der Seite */
    public const AREAS = [
        self::CHILD => 'Personalien des Kindes',
        self::CONTACT => 'Adresse und Kontakt des Kindes',
        self::SCHOOL => 'Schule und Unterricht',
        self::GUARDIANS => 'Erziehungsberechtigte',
        self::EMERGENCY => 'Notfallkontakte',
    ];

    /** @var array<string, array{string, string, string, string, int}> Feld → Bezeichnung, Bereich, Eingabe, Ablage, Höchstlänge */
    private const STUDENT_FIELDS = [
        'family_name' => ['Name', self::CHILD, 'text', 'column', 100],
        'given_name' => ['Vorname', self::CHILD, 'text', 'column', 100],
        'call_name' => ['Rufname', self::CHILD, 'text', 'details', 100],
        'all_given_names' => ['Alle Vornamen', self::CHILD, 'text', 'details', 200],
        'salutation' => ['Anrede', self::CHILD, 'text', 'details', 40],
        'gender' => ['Geschlecht', self::CHILD, 'gender', 'gender', 10],
        'born_on' => ['Geburtsdatum', self::CHILD, 'birth', 'column', 10],
        'nationality_code' => ['Nationalität', self::CHILD, 'country', 'column', 60],
        'origin_country' => ['Herkunftsland', self::CHILD, 'text', 'details', 60],
        'place_of_origin' => ['Heimatort', self::CHILD, 'text', 'details', 100],
        'first_language_code' => ['Erstsprache', self::CHILD, 'language', 'column', 60],
        'colloquial_language' => ['Umgangssprache', self::CHILD, 'text', 'details', 60],
        self::SOCIAL_SECURITY_NUMBER => ['AHV-Nummer', self::CHILD, 'ahv', 'column', 20],
        'image_note' => ['Hinweis zur Bildverwendung', self::CHILD, 'note', 'note', 300],
        'street_address' => ['Strasse und Nummer', self::CONTACT, 'text', 'column', 200],
        'postal_code' => ['PLZ', self::CONTACT, 'text', 'column', 10],
        'locality' => ['Ort', self::CONTACT, 'text', 'column', 100],
        'address_type' => ['Adressart', self::CONTACT, 'text', 'details', 40],
        'country' => ['Land', self::CONTACT, 'text', 'details', 60],
        'moved_in_on' => ['Zuzugsdatum', self::CONTACT, 'past', 'details', 10],
        'phone' => ['Telefon', self::CONTACT, 'tel', 'column', 40],
        'mobile_phone' => ['Telefon mobil', self::CONTACT, 'tel', 'details', 40],
        'email' => ['E-Mail', self::CONTACT, 'email', 'details', 254],
        'school_note' => ['Hinweis zu Schule und Unterricht', self::SCHOOL, 'note', 'note', 300],
        'emergency1_person' => ['Notfall 1: Person', self::EMERGENCY, 'text', 'details', 120],
        'emergency1_phone' => ['Notfall 1: Telefon', self::EMERGENCY, 'tel', 'details', 40],
        'emergency2_person' => ['Notfall 2: Person', self::EMERGENCY, 'text', 'details', 120],
        'emergency2_phone' => ['Notfall 2: Telefon', self::EMERGENCY, 'tel', 'details', 40],
    ];

    /** @var array<string, array{string, string, string, string, int}> */
    private const GUARDIAN_FIELDS = [
        'last_name' => ['Name', self::GUARDIANS, 'text', 'column', 100],
        'first_name' => ['Vorname', self::GUARDIANS, 'text', 'column', 100],
        'authority' => ['Erziehungsberechtigt', self::GUARDIANS, 'authority', 'column', 20],
        'relationship_type' => ['Beziehung zum Kind', self::GUARDIANS, 'relationship', 'column', 20],
        'email' => ['E-Mail', self::GUARDIANS, 'email', 'column', 254],
        'mobile_phone' => ['Telefon mobil', self::GUARDIANS, 'tel', 'column', 40],
        'call_name' => ['Rufname', self::GUARDIANS, 'text', 'details', 100],
        'all_given_names' => ['Alle Vornamen', self::GUARDIANS, 'text', 'details', 200],
        'salutation' => ['Anrede', self::GUARDIANS, 'text', 'details', 40],
        'gender' => ['Geschlecht', self::GUARDIANS, 'gender', 'details', 10],
        'born_on' => ['Geburtsdatum', self::GUARDIANS, 'past', 'details', 10],
        'street_address' => ['Strasse und Nummer', self::GUARDIANS, 'text', 'details', 200],
        'postal_code' => ['PLZ', self::GUARDIANS, 'text', 'details', 10],
        'locality' => ['Ort', self::GUARDIANS, 'text', 'details', 100],
        'care_of' => ['c/o', self::GUARDIANS, 'text', 'details', 100],
        'address_type' => ['Adressart', self::GUARDIANS, 'text', 'details', 40],
        'phone' => ['Telefon privat', self::GUARDIANS, 'tel', 'details', 40],
        'work_phone' => ['Telefon Geschäft', self::GUARDIANS, 'tel', 'details', 40],
        'work_email' => ['E-Mail Geschäft', self::GUARDIANS, 'email', 'details', 254],
        'custody_note' => ['Hinweis zur Sorge- oder Korrespondenzberechtigung', self::GUARDIANS, 'note', 'note', 300],
    ];

    private const AHV_RIGHTS = ['transition_students.read_ahv_sensitive', 'transition_students.write_ahv_sensitive'];

    private const ORIGIN_RIGHTS = ['student_origins.read_protected', 'student_origins.write_protected'];

    private const LANGUAGE_RIGHTS = ['student_languages.read_protected', 'student_languages.write_protected'];

    /** @var array<string, array{string, string}> Felder des Kindes, die auch in der Verwaltung eigene Rechte zum Lesen und Schreiben verlangen (Auflage 2215) */
    private const RIGHTS = [
        self::SOCIAL_SECURITY_NUMBER => self::AHV_RIGHTS,
        'nationality_code' => self::ORIGIN_RIGHTS,
        'origin_country' => self::ORIGIN_RIGHTS,
        'place_of_origin' => self::ORIGIN_RIGHTS,
        'first_language_code' => self::LANGUAGE_RIGHTS,
        'colloquial_language' => self::LANGUAGE_RIGHTS,
    ];

    /** @return array<string, array{string, string, string, string, int}> */
    private static function of(string $target): array
    {
        return $target === self::STUDENT ? self::STUDENT_FIELDS : self::GUARDIAN_FIELDS;
    }

    /** @return array<string, string> Feld → Bezeichnung */
    public static function labels(string $target): array
    {
        return array_map(fn (array $f): string => $f[0], self::of($target));
    }

    /** @return list<string> */
    public static function inArea(string $target, string $area): array
    {
        return array_keys(array_filter(self::of($target), fn (array $f): bool => $f[1] === $area));
    }

    public static function area(string $target, string $field): ?string
    {
        return self::of($target)[$field][1] ?? null;
    }

    /** Eingabe: text, tel, email, birth, past, gender, relationship, authority, country, language, ahv, note */
    public static function type(string $target, string $field): string
    {
        return self::of($target)[$field][2] ?? 'text';
    }

    /** Hinweis: Die Verwaltung nimmt ihn zur Kenntnis, die Personalien ändern sich nicht. */
    public static function isNote(string $target, string $field): bool
    {
        return self::type($target, $field) === 'note';
    }

    /** @return array{string, string}|null Rechte zum Lesen und Schreiben, welche die Verwaltung für dieses Feld zusätzlich braucht */
    public static function rights(string $target, string $field): ?array
    {
        return $target === self::STUDENT ? self::RIGHTS[$field] ?? null : null;
    }

    /**
     * Prüfregeln je Feld (wie das Formular der KLP).
     *
     * @return list<mixed>
     */
    public static function rules(string $target, string $field): array
    {
        [, , $type, , $max] = self::of($target)[$field] ?? [null, null, null, null, 0];

        return match ($type) {
            null => ['prohibited'],
            'birth' => ['required', 'date_format:Y-m-d', 'before:today', 'after:'.now()->subYears(25)->toDateString()],
            'past' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'email' => ['required', 'email', 'max:'.$max],
            'tel' => ['required', 'string', 'max:'.$max, 'regex:/^(?:\+|00|0(?=(?:[ ().\/-]*\d){9})|(?=[1-9(]))(?:[ ().\/-]*\d){9,}[ ().\/-]*$/'],
            'gender' => ['required', Rule::in(['female', 'male', 'diverse'])],
            // die andere Beziehung erfasst nur die Schule (#877)
            'relationship' => ['required', Rule::in(array_column(RelationshipType::parentOptions(), 'value'))],
            'authority' => ['required', Rule::enum(GuardianAuthority::class)],
            'ahv' => ['required', 'string', 'max:'.$max, function (string $attribute, mixed $value, callable $fail): void {
                if (SocialSecurityNumber::problem((string) $value) !== null) {
                    $fail('Bitte die AHV-Nummer prüfen. Sie steht auf der Krankenkassenkarte und beginnt mit 756.');
                }
            }],
            default => ['required', 'string', 'max:'.$max],
        };
    }

    /** Gespeicherter Wert; bei der AHV-Nummer nur für die Prüfung, ob sie fehlt. */
    public static function current(string $target, string $field, TransitionStudent $student, ?TransitionGuardian $guardian): ?string
    {
        $store = self::of($target)[$field][3] ?? null;
        $personal = $student->details->personal ?? [];
        $value = match (true) {
            $store === 'note' || $store === null => null,
            $target === self::GUARDIAN => $store === 'column' ? $guardian?->getAttribute($field) : (is_array($guardian?->details) ? $guardian->details[$field] ?? null : null),
            $store === 'gender' => $student->details?->gender,
            $store === 'details' => $personal[$field] ?? null,
            // Name statt Kürzel erfasst, weil die Liste der Gemeinde keines hatte
            $field === 'nationality_code' && ($personal['nationality_text'] ?? '') !== '' => $personal['nationality_text'],
            $field === 'first_language_code' && ($personal['first_language_text'] ?? '') !== '' => $personal['first_language_text'],
            default => $student->getAttribute($field),
        };
        if ($value instanceof RelationshipType || $value instanceof GuardianAuthority) {
            return $value->value;
        }
        if ($value instanceof Carbon) {
            return $value->toDateString();
        }

        return is_scalar($value) && trim((string) $value) !== '' ? (string) $value : null;
    }

    /** Wert zur Anzeige: Kürzel als Name, Datum in Schweizer Schreibweise. */
    public static function display(string $target, string $field, ?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return match (self::type($target, $field)) {
            'relationship' => RelationshipType::tryFrom($value)?->label() ?? $value,
            'authority' => GuardianAuthority::tryFrom($value)?->label() ?? $value,
            'birth', 'past' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? Carbon::createFromFormat('Y-m-d', $value)?->format('d.m.Y') ?? $value : $value,
            'gender' => match ($value) {
                'female' => 'weiblich', 'male' => 'männlich', 'diverse' => 'divers', default => $value
            },
            'country' => CodeNames::country($value),
            'language' => CodeNames::language($value),
            default => $value,
        };
    }

    /** Gemeldeten Wert in die Personalien schreiben; die Datensätze sind gesperrt. */
    public static function write(string $target, string $field, string $value, TransitionStudent|TransitionGuardian $record): void
    {
        [, , $type, $store] = self::of($target)[$field];
        if ($store === 'note') {
            return;
        }
        if ($record instanceof TransitionGuardian) {
            $record->forceFill($store === 'column' ? [$field => $value] : ['details' => [$field => $value] + (array) ($record->details ?? [])])->save();

            return;
        }
        if ($type === 'country' || $type === 'language') {
            // bekannter Name: als Kürzel wie beim Import, sonst als Text
            $code = $type === 'country' ? CodeLists::country($value) : CodeLists::language($value);
            $record->forceFill([$field => $code])->save();
            self::personal($record, $type === 'country' ? 'nationality_text' : 'first_language_text', $code === null ? $value : null);
            // bei der Schweiz gibt es kein Herkunftsland (#874)
            if ($code === 'CH' && $type === 'country') {
                self::personal($record, 'origin_country', null);
            }

            return;
        }
        if ($store === 'column') {
            $record->forceFill([$field => $type === 'ahv' ? SocialSecurityNumber::format($value) : $value])->save();

            return;
        }
        if ($store === 'gender') {
            self::details($record)->forceFill(['gender' => $value])->save();

            return;
        }
        self::personal($record, $field, $value);
    }

    private static function personal(TransitionStudent $student, string $key, ?string $value): void
    {
        if ($value !== null && HandoverFields::needsConsent('transition_student_details.personal', $key) && ! HandoverConsent::collects($student)) {
            return;   // nach einem Nein zu den weiteren Angaben (#1081)
        }
        $details = self::details($student);
        $personal = $details->personal ?? [];
        unset($personal[$key]);
        if ($value !== null) {
            $personal[$key] = $value;
        }
        if ($personal !== ($details->personal ?? [])) {
            $details->forceFill(['personal' => $personal === [] ? null : $personal])->save();
        }
    }

    private static function details(TransitionStudent $student): TransitionStudentDetail
    {
        $details = TransitionStudentDetail::query()->where('transition_student_id', $student->id)->lockForUpdate()->first();
        if ($details === null) {
            $details = new TransitionStudentDetail;
            $details->forceFill(['transition_student_id' => $student->id]);
        }

        return $details;
    }
}
