<?php

namespace App\Transition\SubjectAccess;

use App\Documents\OperatingContractDocument;
use App\Models\AccessLink;
use App\Models\OperatingContractPerson;
use App\Models\SecondTalkTeacher;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\SignatureSignee;
use App\Models\TeacherCalendarSubscription;
use App\Models\TransitionAssignmentBinding;
use App\Models\TransitionAssignmentProposal;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Support\DisclosureSections;
use App\Transition\Access\GuestAccesses;
use App\Transition\NameKey;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Auskunft nach § 20 IDG zu Personen, die ohne Konto erfasst sind (#1025, Entscheid U186, Auflagen 2625–2629): Klassenlehrpersonen und
 * Schulleitungen der Primarschule, Lehrpersonen für Zweitgespräche, Personen im Betriebsvertrag (#1061). Feste Feldliste, nie `toArray()`, ohne Kinder, Eltern und andere
 * Personen. Alle Einträge derselben Art mit gleicher Adresse und gleichem Namen gehören zur selben Person; die Adresse allein genügt
 * nicht, sie kann einer Stelle gehören. Neue Spalten gehören hierher oder begründet nach {@see NOT_DISCLOSED}.
 *
 * @phpstan-import-type Section from DisclosureSections
 *
 * @phpstan-type Contact TransitionTeacher|SecondTalkTeacher|SendingSchoolHead|OperatingContractPerson
 */
final class ContactDisclosure
{
    /** Zugleich Teil der Adresse `/admin/personen/{kind}/…` */
    public const TEACHER = 'lehrperson';

    public const SECOND_TALK = 'zweitgespraech';

    public const HEAD = 'schulleitung';

    public const CONTRACT = 'vertrag';

    /** Art → Rechte neben der Zusatzrolle «Auskunft»: wie dort, wo diese Angaben sonst stehen (Auflage 2625) */
    public const RIGHTS = [
        self::TEACHER => ['invitations.write'],
        self::SECOND_TALK => ['second_talk_teachers.write'],
        self::HEAD => ['organizations.write', 'invitations.write'],
        self::CONTRACT => ['settings.write', 'users.manage'],
    ];

    /** Spalten, deren Wert nicht in der Auskunft steht, mit Grund (alle vier Tabellen) */
    public const NOT_DISCLOSED = [
        'id' => 'interne Kennung ohne Aussage zur Person',
        'organization_id' => 'gleich für alle Einträge dieser Installation',
        'lock_version' => 'Zähler gegen gleichzeitige Änderungen',
        'email_normalized' => 'dieselbe Adresse in Kleinbuchstaben',
        'email_hash' => 'Prüfwert derselben Adresse',
    ];

    private const BASIS = '§ 8 IDG (gesetzliche Aufgabe der Schule)';

    /** Für die betroffene Person verständlich, inhaltlich wie App\Data\Purposes: Zweck, Grundlage, Aufbewahrung */
    private const PURPOSES = [
        self::TEACHER => ['Kontakt und Zugang der Klassenlehrpersonen der Primarschule beim Übertritt.', self::BASIS, 'Bis 3 Monate nach Beginn des Schuljahrs in der Sekundarschule, länger nur bei einem laufenden Rekurs oder solange Unterschriften, ein gültiger Link oder das Versandprotokoll darauf verweisen.'],
        self::SECOND_TALK => ['Auswahl der Lehrpersonen der Sekundarschule für Zweitgespräche und, wo freigegeben, für Standortgespräche.', self::BASIS, 'Bis die Schulleitung den Eintrag entfernt, längstens bis 3 Monate nach Beginn des Schuljahrs in der Sekundarschule.'],
        self::HEAD => ['Kontakt der Schulleitungen der Primarschulhäuser für Einladungen zu Gesprächen und für die Unterschrift des Zuteilungsentscheids 2.', self::BASIS, 'Bis 3 Monate nach Beginn des Schuljahrs in der Sekundarschule, spätestens mit der Einschulung.'],
        self::CONTRACT => ['Unterschrift und Kontakt bei Vorfällen im Betriebsvertrag der Registry; beim Kontakt der Firma auch ihr Name und ihre Adresse.', '§ 6 IDG und § 25 IDV (Bearbeiten im Auftrag), § 12a IDG (Meldung von Vorfällen)', 'Bis die Administration den Eintrag entfernt, längstens bis 30 Tage nach dem Ende des Vertrags.'],
        'classes' => ['Die Klassenlehrperson ihrer Klasse zuordnen.', self::BASIS, 'Bis die Zuordnung endet, spätestens mit dem Eintrag der Klassenlehrperson.'],
        'links' => ['Persönlicher Zugang zur eigenen Klasse mit Link und Code.', self::BASIS, '30 Tage nach Ablauf oder Widerruf, länger nur, solange das Versandprotokoll oder eine Unterschrift darauf verweist.'],
        'ident' => ['Zugang zur eigenen Klasse über EduKSX-Ident.', self::BASIS, 'Bis der Zugang endet, Vorschläge bis zum Entscheid, höchstens 14 Tage.'],
        'signatures' => ['Dokumente des Übertritts digital unterschreiben.', self::BASIS, 'Mit den Angaben des Kindes, zu dem das Dokument gehört.'],
    ];

    /** @return Collection<int, covariant Contact> alle Einträge dieser Art, die neusten zuerst */
    public static function all(string $kind): Collection
    {
        return (match ($kind) {
            self::TEACHER => TransitionTeacher::query(),
            self::SECOND_TALK => SecondTalkTeacher::query(),
            self::HEAD => SendingSchoolHead::query(),
            self::CONTRACT => OperatingContractPerson::query(),
            default => throw new InvalidArgumentException('Unbekannte Datensatzart'),
        })->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    /** @param Contact $record */
    public static function name(TransitionTeacher|SecondTalkTeacher|SendingSchoolHead|OperatingContractPerson $record): string
    {
        return $record instanceof SecondTalkTeacher || $record instanceof OperatingContractPerson ? $record->name : $record->given_name.' '.$record->family_name;
    }

    /**
     * Gleicher Schlüssel = dieselbe Person.
     *
     * @param  Contact  $record
     */
    public static function key(TransitionTeacher|SecondTalkTeacher|SendingSchoolHead|OperatingContractPerson $record): string
    {
        // im Betriebsvertrag gibt es keine Adresse; bei höchstens fünf Einträgen genügt der Name
        $address = match (true) {
            $record instanceof OperatingContractPerson => '',
            $record instanceof SecondTalkTeacher => $record->email_hash,
            default => $record->email_normalized,
        };

        return $address.'|'.NameKey::normalize(self::name($record));
    }

    /** @return non-empty-list<Contact>|null alle Einträge der Person, zu der diese ID gehört */
    public static function find(string $kind, string $id): ?array
    {
        $all = self::all($kind);
        $record = $all->firstWhere('id', $id);
        if ($record === null) {
            return null;
        }
        $key = self::key($record);
        $records = array_values($all->filter(fn (TransitionTeacher|SecondTalkTeacher|SendingSchoolHead|OperatingContractPerson $other): bool => self::key($other) === $key)->all());

        return $records === [] ? null : $records;
    }

    /**
     * @param  non-empty-list<Contact>  $records
     * @param  bool  $freeText  Notiz und Erreichbarkeit im Klartext, nur mit eigener Bestätigung (Auflagen 951, 2627)
     * @return list<Section> nur Gruppen mit Angaben
     */
    public static function of(string $kind, array $records, bool $freeText = false): array
    {
        $rounds = TransitionRound::query()->withTrashed()->whereKey(array_filter(array_map(fn (TransitionTeacher|SecondTalkTeacher|SendingSchoolHead|OperatingContractPerson $r): ?string => $r instanceof OperatingContractPerson ? null : $r->transition_round_id, $records)))->pluck('name', 'id')->all();
        $entries = [];
        $teachers = [];
        foreach ($records as $record) {
            $entries[] = ($record instanceof OperatingContractPerson ? [] : ['Einschulung' => (string) ($rounds[$record->transition_round_id] ?? '')]) + match (true) {
                $record instanceof TransitionTeacher => self::teacher($record, $freeText),
                $record instanceof SecondTalkTeacher => self::secondTalk($record, $freeText),
                $record instanceof OperatingContractPerson => ['Aufgabe' => OperatingContractPerson::TASKS[$record->task][0], 'Name' => $record->name, 'Telefon' => $record->phone] + self::company($record),
                default => self::head($record),
            } + ['Erfasst am' => DisclosureSections::time($record->created_at), 'Zuletzt geändert am' => DisclosureSections::time($record->updated_at)];
            if ($record instanceof TransitionTeacher) {
                $teachers[] = $record->id;
            }
        }
        $sections = [DisclosureSections::make($kind, 'Angaben zur Person', self::PURPOSES[$kind], $entries)];
        if ($teachers !== []) {
            $sections[] = DisclosureSections::make('classes', 'Klassen', self::PURPOSES['classes'], self::classes($teachers));
            $sections[] = DisclosureSections::make('links', 'Zugang mit Link und Code', self::PURPOSES['links'], self::links($teachers));
            $sections[] = DisclosureSections::make('ident', 'Zugang über EduKSX-Ident', self::PURPOSES['ident'], self::ident($teachers));
            $sections[] = DisclosureSections::make('signatures', 'Digitale Unterschriften', self::PURPOSES['signatures'], self::signatures($teachers));
        }

        return array_values(array_filter($sections, fn (?array $section): bool => $section !== null));
    }

    private static function freeText(?string $text, bool $shown): ?string
    {
        return $text === null || trim($text) === '' || $shown ? $text : SubjectAccessReport::FREE_TEXT_HIDDEN;
    }

    /** @return array<string, string|null> */
    private static function teacher(TransitionTeacher $teacher, bool $freeText): array
    {
        return [
            'Vorname' => $teacher->given_name,
            'Name' => $teacher->family_name,
            'E-Mail-Adresse' => $teacher->email,
            'Telefon' => $teacher->phone,
            'Schulgemeinde' => $teacher->sending_municipality_id !== null ? SendingMunicipality::query()->whereKey($teacher->sending_municipality_id)->value('name') : null,
            'Notiz' => self::freeText($teacher->note, $freeText),
            'Eigener Kalender, Adresse des Abos' => $teacher->calendar_feed_url !== null ? 'hinterlegt (geheim, nur verschlüsselt gespeichert)' : null,
            'Kennung der Person in EduKSX' => $teacher->platform_id,
            'Austritt gemeldet am' => $teacher->departed_at?->format('d.m.Y, H:i'),
        ];
    }

    /** @return array<string, string|null> */
    private static function secondTalk(SecondTalkTeacher $teacher, bool $freeText): array
    {
        return [
            'Name' => $teacher->name,
            'E-Mail-Adresse' => $teacher->email,
            'Telefon' => $teacher->phone,
            'Erreichbarkeit' => self::freeText($teacher->availability, $freeText),
            'Schulhaus' => $teacher->secondary_school_house_id !== null ? $teacher->house?->name : null,
            'Abteilungen' => $teacher->divisions !== null ? implode(', ', $teacher->divisionValues()) : null,
            'Übernimmt nach den Sommerferien eine 1. Klasse' => $teacher->takes_first_class ? 'ja' : 'nein',
            'Für Standortgespräche freigegeben' => $teacher->joins_location_talks ? 'ja' : 'nein',
        ];
    }

    /**
     * Bei einer Einzelfirma sind Name und Adresse der Firma Angaben zur Person.
     *
     * @return array<string, string|null>
     */
    private static function company(OperatingContractPerson $person): array
    {
        if ($person->task !== OperatingContractPerson::COMPANY) {
            return [];
        }
        $details = OperatingContractDocument::contract()->details ?? [];

        return ['Firma' => $details['firma'] ?? null, 'Adresse der Firma' => implode(', ', array_filter([$details['firma_strasse'] ?? '', $details['firma_plz_ort'] ?? '']))];
    }

    /** @return array<string, string|null> */
    private static function head(SendingSchoolHead $head): array
    {
        $school = SendingSchool::query()->with('municipality')->find($head->sending_school_id);

        return [
            'Vorname' => $head->given_name,
            'Name' => $head->family_name,
            'E-Mail-Adresse' => $head->email,
            'Schulhaus' => $school?->name,
            'Schulgemeinde' => $school?->municipality->name,
        ];
    }

    /**
     * @param  list<string>  $teachers
     * @return list<array<string, string|null>>
     */
    private static function classes(array $teachers): array
    {
        return array_values(TransitionClass::query()->with('school')
            ->whereIn('id', TransitionClassTeacher::query()->whereIn('transition_teacher_id', $teachers)->select('transition_class_id'))->orderBy('created_at')->get()
            ->map(fn (TransitionClass $class): array => self::className($class))->all());
    }

    /** @return array<string, string|null> */
    private static function className(TransitionClass $class): array
    {
        return ['Klasse' => $class->name.' ('.$class->school->name.')'];
    }

    /**
     * Ohne Link, Code und Prüfwerte.
     *
     * @param  list<string>  $teachers
     * @return list<array<string, string|null>>
     */
    private static function links(array $teachers): array
    {
        $links = AccessLink::query()->with('transitionClass.school')->whereIn('transition_teacher_id', $teachers)->orderBy('created_at')->get();
        $calendars = TeacherCalendarSubscription::query()->whereIn('access_link_id', $links->pluck('id'))->pluck('created_at', 'access_link_id');

        return array_values($links->map(fn (AccessLink $link): array => self::className($link->transitionClass) + [
            'Ausgestellt am' => DisclosureSections::time($link->created_at),
            'Versendet am' => DisclosureSections::time($link->sent_at),
            'Gilt bis' => DisclosureSections::time($link->expires_at),
            'Zuletzt benutzt am' => DisclosureSections::time($link->last_used_at),
            'Anmeldungen der letzten 30 Tage' => implode(', ', array_map(DisclosureSections::time(...), GuestAccesses::logins($link))) ?: null,
            'Widerrufen am' => DisclosureSections::time($link->revoked_at),
            'Gesperrt am' => DisclosureSections::time($link->locked_at),
            'Falsche Codes' => $link->failed_code_attempts > 0 ? (string) $link->failed_code_attempts : null,
            'Kalenderabo seit' => DisclosureSections::time($calendars[$link->id] ?? null),
        ])->all());
    }

    /**
     * @param  list<string>  $teachers
     * @return list<array<string, string|null>>
     */
    private static function ident(array $teachers): array
    {
        $rows = [];
        foreach (TransitionAssignmentProposal::query()->with('transitionClass.school')->whereIn('transition_teacher_id', $teachers)->orderBy('created_at')->get() as $proposal) {
            $rows[] = self::className($proposal->transitionClass) + [
                'Stand' => match ($proposal->state) {
                    TransitionAssignmentProposal::NEW => 'vorgeschlagen, noch nicht bearbeitet',
                    TransitionAssignmentProposal::PURSUED => 'in Bearbeitung',
                    default => 'an EduKSX-Ident übergeben',
                },
                'Vorgeschlagen durch' => 'die Leitung der Primarschulgemeinde',
                'Vorgeschlagen am' => DisclosureSections::time($proposal->created_at),
                'Erneut vorgeschlagen am' => DisclosureSections::time($proposal->proposed_again_at),
                'Vorschlag gilt bis' => DisclosureSections::time($proposal->expires_at),
                'Versendete Codes' => $proposal->codes_sent > 0 ? (string) $proposal->codes_sent : null,
                'Letzter Code versendet am' => DisclosureSections::time($proposal->mail_sent_at),
                'Geprüft am' => DisclosureSections::time($proposal->verified_at),
            ];
        }
        foreach (TransitionAssignmentBinding::query()->with('transitionClass.school')->whereIn('transition_teacher_id', $teachers)->orderBy('created_at')->get() as $binding) {
            $rows[] = self::className($binding->transitionClass) + [
                'Zugang seit' => DisclosureSections::time($binding->created_at),
                'Zugang gilt bis' => DisclosureSections::date($binding->ends_on),
                'Gesperrt nach dem Zurückspielen einer Sicherung seit' => DisclosureSections::time($binding->held_at),
                'Kennung des Zugangs bei EduKSX-Ident' => $binding->assignment_id,
                'Konto in der Registry' => $binding->user_id !== null ? 'ja, seine Angaben zeigt die Seite «Meine Angaben» nach der Anmeldung' : 'noch keines',
            ];
        }

        return $rows;
    }

    /**
     * Nur wann, ohne Dokument und Kind.
     *
     * @param  list<string>  $teachers
     * @return list<array<string, string|null>>
     */
    private static function signatures(array $teachers): array
    {
        $rows = [];
        foreach (SignatureSignee::query()->whereIn('transition_teacher_id', $teachers)->orderBy('created_at')->get() as $signee) {
            $rows[] = [
                'Unterschrift verlangt am' => DisclosureSections::time($signee->getAttribute('created_at')),
                'Unterschrieben am' => DisclosureSections::time($signee->signed_at),
                'Abgelehnt am' => DisclosureSections::time($signee->declined_at),
            ];
        }

        return $rows;
    }
}
