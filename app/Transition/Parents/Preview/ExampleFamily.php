<?php

namespace App\Transition\Parents\Preview;

use App\Http\Controllers\Eltern\OverviewController;
use App\Support\CodeNames;
use App\Support\RegistrySettings;
use App\Support\SchoolYear;
use App\Transition\GuardianAuthority;
use App\Transition\Parents\Details\DetailFields;
use App\Transition\Parents\Details\DetailPage;
use App\Transition\Parents\Wishes\ParentWishes;
use App\Transition\Process\ConversationAppointments;
use App\Transition\Process\PlacementWishes;
use App\Transition\Process\WishReason;
use App\Transition\RelationshipType;
use Illuminate\Support\Facades\Date;

/**
 * Erfundene Familie für «Ansicht der Eltern» (#913, U141, Auflage 2300): dieselben Angaben wie die Seiten des Elternzugangs, aber fest
 * im Code. Liest nie Kinder, Erziehungsberechtigte oder Zugänge; echt sind nur Angaben der Schule (Sekretariat, Schulhäuser, Fristen in
 * Stunden). Neue Props einer Elternseite hier ergänzen, sonst scheitert ParentPreviewTest.
 *
 * @phpstan-import-type Area from DetailPage
 * @phpstan-import-type Row from DetailPage
 */
final class ExampleFamily
{
    private const CHILD = 'Mia';

    private const PARENT = 'Andrea';

    /** @var array<string, string> gespeicherte Werte wie in der Datenbank; was fehlt, erscheint als «nicht erfasst» */
    private const STUDENT = [
        'family_name' => 'Muster', 'given_name' => self::CHILD, 'gender' => 'female', 'nationality_code' => 'CH', 'place_of_origin' => 'Musterhausen',
        'first_language_code' => 'de', 'street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen', 'phone' => '044 000 00 00',
        'emergency1_person' => 'Luca Muster (Vater)', 'emergency1_phone' => '079 000 00 02',
    ];

    /** @var array<string, string> */
    private const GUARDIAN = [
        'last_name' => 'Muster', 'first_name' => self::PARENT, 'authority' => 'parental', 'relationship_type' => 'mother', 'email' => 'andrea.muster@familie.example',
        'mobile_phone' => '079 000 00 01', 'street_address' => 'Musterweg 1', 'postal_code' => '8888', 'locality' => 'Musterhausen',
    ];

    /** @return array<string, mixed> */
    public static function overview(): array
    {
        $wishes = RegistrySettings::parentWishes();

        return [
            'portal' => self::portal(),
            'teachers' => self::teachers(),
            'person' => ['first_name' => self::PARENT],
            'other_person' => ['recorded' => true],
            'appointment' => null,
            'preliminary_talk' => null,
            'provisional' => null,
            'sections' => [
                'details' => ['confirmed_on' => null, 'open_reports' => 0],
                'booking' => ['online' => false, 'waived' => false, 'free_slots' => count(self::slots())],
                'response' => ['given' => false, 'editable' => true],
                'wishes' => $wishes ? ['count' => 0, 'open' => true] : null,
            ],
            'read_only' => false,
            'dates' => [
                ['label' => 'Infoveranstaltung', 'from' => self::day(10), 'to' => null, 'place' => '19.00 Uhr, Aula Musterhausen', 'note' => null],
                ['label' => 'Übertrittsgespräche', 'from' => self::day(20), 'to' => self::day(41), 'place' => null, 'note' => null],
                ['label' => 'Einteilungsgesuche bis', 'from' => self::day(30), 'to' => null, 'place' => null, 'note' => OverviewController::wishNote($wishes)],
                ['label' => 'Unterschrift der Eltern bis', 'from' => self::day(55), 'to' => null, 'place' => null, 'note' => null],
            ],
            'session' => self::session(),
        ];
    }

    /** @return array<string, mixed> */
    public static function details(): array
    {
        return [
            'portal' => self::portal(),
            'areas' => self::areas(),
            'decided' => [],
            'other_person' => ['recorded' => true, 'name' => 'Luca Muster', 'email' => 'luca.muster@familie.example'],
            'sharing' => false,
            'confirmed_on' => null,
            'can_report_second' => false,
            'invitation' => null,
            'relationships' => RelationshipType::parentOptions(),
            'authorities' => GuardianAuthority::options(),
            'read_only' => false,
            'suggestions' => ['country' => CodeNames::countries(), 'language' => CodeNames::languages()],
            'birth_month' => self::birthYear().'-01',
            'images' => ['recorded' => null, 'recording' => null, 'sharing' => null, 'answered_on' => null],
            'office' => DetailPage::office(),
            'session' => self::session(),
            'limited' => false,
        ];
    }

    /** @return array<string, mixed> */
    public static function booking(): array
    {
        return [
            'portal' => self::portal(),
            'teachers' => self::teachers(),
            'appointment' => null,
            'booking' => ['online' => false, 'changeable' => false, 'waiver_lifted' => false],
            'slots' => self::slots(),
            'change_hours' => ConversationAppointments::changeHours(),
            'writable' => true,
            'waived' => false,
            'waiver_pending' => null,
            'session' => self::session(),
        ];
    }

    /** @return array<string, mixed> */
    public static function response(): array
    {
        return ['portal' => self::portal(), 'response' => null, 'changed' => false, 'sent_on' => null, 'editable' => true, 'session' => self::session()];
    }

    /** @return array<string, mixed> */
    public static function wishes(): array
    {
        return [
            'portal' => self::portal(),
            'wishes' => [],
            'open' => true,
            'due_on' => self::day(30),
            'kinds' => ParentWishes::kinds(),
            'houses' => PlacementWishes::houseOptions(),
            'reasons' => WishReason::options(),
            'session' => self::session(),
        ];
    }

    /** @return array{given_name: string, school_year: string} */
    private static function portal(): array
    {
        return ['given_name' => self::CHILD, 'school_year' => SchoolYear::format(self::year(), 'lang')];
    }

    /** @return list<array{name: string, email: string}> */
    private static function teachers(): array
    {
        return [['name' => 'Noemi Muster', 'email' => 'noemi.muster@primarschule.example']];
    }

    /** @return list<array{id: string, date: string, time: string, duration: int, place: string}> */
    private static function slots(): array
    {
        $slots = [];
        $first = self::day(21);
        // der zweite Tag zählt ab dem ersten, sonst fallen am Wochenende beide auf denselben Montag
        foreach ([$first => ['16:00', '16:30', '17:00'], Date::parse($first)->addWeekdays(2)->toDateString() => ['15:30', '16:00']] as $date => $times) {
            foreach ($times as $time) {
                $slots[] = ['id' => 'beispiel-'.(count($slots) + 1), 'date' => $date, 'time' => $time, 'duration' => 30, 'place' => 'Schulzimmer 12'];
            }
        }

        return $slots;
    }

    /** @return list<Area> */
    private static function areas(): array
    {
        $areas = [];
        foreach (DetailFields::AREAS as $key => $title) {
            $school = $key === DetailFields::SCHOOL;
            $target = $key === DetailFields::GUARDIANS ? DetailFields::GUARDIAN : DetailFields::STUDENT;
            $rows = $school ? [
                self::row('Schulhaus', 'Schulhaus Musterhausen'),
                self::row('Klasse', '6a'),
                self::row('Klassenlehrperson', 'Noemi Muster, noemi.muster@primarschule.example'),
            ] : [];
            // wie auf der echten Seite: Zur Schule melden Eltern nichts, die Bildverwendung hat eigene Fragen (#878)
            foreach ($school ? [] : DetailFields::inArea($target, $key) as $field) {
                if ($field === 'custody_note') {
                    array_push($rows, self::row('Sorgeberechtigt', 'Ja'), self::row('Korrespondenzberechtigt', 'Ja'));
                }
                if ($field !== 'image_note') {
                    $rows[] = self::row(DetailFields::labels($target)[$field], self::value($target, $field), $target, $field);
                }
            }
            $areas[] = ['key' => $key, 'title' => $title, 'status' => $school ? DetailPage::INFO : DetailPage::CHECK, 'rows' => $rows];
        }

        return $areas;
    }

    private static function value(string $target, string $field): ?string
    {
        // auch in der Vorschau nur der Hinweis, nie eine Nummer (Auflagen 737, 2213)
        if ($field === DetailFields::SOCIAL_SECURITY_NUMBER) {
            return 'Erfasst (hier nicht angezeigt)';
        }
        $born = $target === DetailFields::STUDENT ? ['born_on' => self::birthYear().'-03-14'] : [];

        return DetailFields::display($target, $field, ($born + ($target === DetailFields::STUDENT ? self::STUDENT : self::GUARDIAN))[$field] ?? null);
    }

    /** @return Row */
    private static function row(string $label, ?string $value, string $target = DetailFields::STUDENT, string $field = ''): array
    {
        return ['target' => $target, 'field' => $field, 'label' => $label, 'value' => $value, 'type' => $field === '' ? 'text' : DetailFields::type($target, $field),
            // eine erfasste AHV-Nummer lässt sich nur nachtragen, nicht ändern
            'correctable' => ! in_array($field, ['', DetailFields::SOCIAL_SECURITY_NUMBER], true), 'pending' => false, 'reported' => null];
    }

    /** Eintritt in die Sekundarschule im nächsten Schuljahr */
    private static function year(): int
    {
        return SchoolYear::current() + 1;
    }

    private static function birthYear(): int
    {
        return self::year() - 12;
    }

    /** Werktag in so vielen Tagen, damit die Termine nie vorbei sind */
    private static function day(int $days): string
    {
        $day = now('Europe/Zurich')->addDays($days);

        return ($day->isWeekend() ? $day->nextWeekday() : $day)->toDateString();
    }

    /** @return array{idle_seconds: int, absolute_seconds: int} ohne Wirkung: In der Vorschau läuft keine Sitzung ab */
    private static function session(): array
    {
        return ['idle_seconds' => 900, 'absolute_seconds' => 3600];
    }
}
