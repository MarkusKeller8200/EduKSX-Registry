<?php

namespace App\Transition\Parents\Details;

use App\Models\ParentAccess;
use App\Models\ParentReportItem;
use App\Models\TransitionTeacher;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\LoginWithoutLetter;
use App\Transition\Parents\Reports\ParentReports;
use Illuminate\Support\Carbon;

/**
 * Bereiche der Seite «Angaben» im Elternzugang (#841, U121): je Bereich Stand und die Angaben, welche die Person sieht. Alles, was sie
 * nicht sieht, fehlt ganz; der Bereich sagt dann immer dasselbe, egal aus welchem Grund (Auflage 2214).
 *
 * @phpstan-type Row array{target: string, field: string, label: string, value: string|null, type: string, correctable: bool, pending: bool, reported: string|null}
 * @phpstan-type Area array{key: string, title: string, status: string, rows: list<Row>}
 * @phpstan-type Report array{id: string, target: string, field: string, label: string, status: string, value: string|null, decided_at: string|null}
 */
final class DetailPage
{
    /** noch zu prüfen, geprüft, Korrektur eingereicht, für diese Person nicht angezeigt */
    public const CHECK = 'check';

    public const CONFIRMED = 'confirmed';

    public const SUBMITTED = 'submitted';

    public const HIDDEN = 'hidden';

    /** nur zur Information, nichts zu prüfen */
    public const INFO = 'info';

    /** @var list<Report> */
    public readonly array $reports;

    public function __construct(private readonly ParentAccess $access, private readonly DetailRights $rights)
    {
        $this->access->student->loadMissing(['details', 'municipality', 'transitionClass.school', 'transitionClass.teachers', 'round']);
        $this->reports = ParentReports::forParent($access, $rights);
    }

    /** @return list<Area> */
    public function areas(): array
    {
        $areas = [];
        foreach (DetailFields::AREAS as $key => $title) {
            if ($this->rights->limited && ! in_array($key, [DetailFields::CHILD, DetailFields::GUARDIANS], true)) {
                continue;
            }
            $hidden = ! $this->rights->limited && ! $this->rights->home && in_array($key, [DetailFields::CONTACT, DetailFields::EMERGENCY], true)
                && ! ($key === DetailFields::CONTACT && ($this->rights->address || $this->rights->released));
            $areas[] = ['key' => $key, 'title' => $title, 'status' => $hidden ? self::HIDDEN : $this->status($key), 'rows' => $hidden ? [] : $this->rows($key)];
        }

        return $areas;
    }

    /** @return list<string> Bereiche, welche die Person bestätigen kann */
    public static function confirmable(DetailRights $rights): array
    {
        return $rights->readOnly ? [] : array_values(array_filter(array_keys(DetailFields::AREAS), fn (string $area): bool => match (true) {
            $rights->limited => in_array($area, [DetailFields::CHILD, DetailFields::GUARDIANS], true),
            $area === DetailFields::SCHOOL => false,
            in_array($area, [DetailFields::CONTACT, DetailFields::EMERGENCY], true) => $rights->home,
            default => true,
        }));
    }

    private function status(string $area): string
    {
        if ($this->rights->readOnly) {
            return self::INFO;
        }
        if ($area === DetailFields::SCHOOL || ($area === DetailFields::CONTACT && ! $this->rights->home)) {
            $open = $area === DetailFields::CONTACT && array_any(DetailRights::ADDRESS, fn (string $field): bool => $this->open(DetailFields::STUDENT, $field) !== null);

            return $open ? self::SUBMITTED : self::INFO;
        }
        $confirmed = $this->access->confirmed_areas[$area] ?? null;
        $rejected = false;
        foreach ($this->reports as $report) {
            if (DetailFields::area($report['target'], $report['field']) !== $area) {
                continue;
            }
            if ($report['status'] === ParentReportItem::OPEN) {
                return self::SUBMITTED;
            }
            // nicht übernommen: Es gilt wieder die bisherige Angabe, die Person prüft sie nochmals
            $rejected = $rejected || ($report['status'] === ParentReportItem::REJECTED && $confirmed !== null && $report['decided_at'] !== null
                && Carbon::parse($report['decided_at'])->greaterThanOrEqualTo(Carbon::parse($confirmed)));
        }

        return $confirmed === null || $rejected ? self::CHECK : self::CONFIRMED;
    }

    /** @return list<Row> */
    private function rows(string $area): array
    {
        /** @var list<Row> $rows */
        $rows = [];
        $target = $area === DetailFields::GUARDIANS ? DetailFields::GUARDIAN : DetailFields::STUDENT;
        foreach (DetailFields::inArea($target, $area) as $field) {
            $number = $field === DetailFields::SOCIAL_SECURITY_NUMBER;
            $allowed = $this->rights->allows($target, $field);
            if (! $this->rights->shows($target, $field) && ! ($number && ! $this->rights->limited)) {
                continue;
            }
            $open = $this->open($target, $field);
            // Bildverwendung hat eigene Fragen (#878); ein früher gemeldeter Hinweis bleibt sichtbar, bis er entschieden ist
            if (($field === 'image_note' && $open === null) || ($this->rights->readOnly && DetailFields::isNote($target, $field) && $field !== 'custody_note')) {
                continue;
            }
            if ($field === 'custody_note') {
                array_push($rows, ...$this->beforeNote());
            }
            $value = DetailFields::current($target, $field, $this->access->student, $this->access->guardian);
            $rows[] = [
                'target' => $target,
                'field' => $field,
                'label' => DetailFields::labels($target)[$field],
                // die AHV-Nummer verlässt den Server nie (Auflagen 737, 2213)
                'value' => match (true) {
                    $number => $value === null ? null : 'Erfasst (hier nicht angezeigt)',
                    $this->masked($field) => LoginWithoutLetter::maskedPhone($value),
                    default => DetailFields::display($target, $field, $value),
                },
                'type' => DetailFields::type($target, $field),
                'correctable' => $allowed,
                'pending' => $open !== null,
                'reported' => $open === null ? null : ($this->masked($field) ? LoginWithoutLetter::maskedPhone($open['value']) : $open['value']),
            ];
        }

        return $area === DetailFields::SCHOOL ? [...$this->school(), ...$rows] : $rows;
    }

    /**
     * Angaben, die Eltern sehen, zu denen sie aber nur einen Hinweis melden.
     *
     * @return list<Row>
     */
    private function beforeNote(): array
    {
        $details = (array) $this->access->guardian->details;
        $yesNo = fn (string $key): ?string => match ($details[$key] ?? null) {
            'yes' => 'Ja', 'no' => 'Nein', default => null
        };

        return [self::fixed('Sorgeberechtigt', $yesNo('custody')), self::fixed('Korrespondenzberechtigt', $yesNo('correspondence'))];
    }

    /**
     * Schule: Schulort und Eintritt verraten den Wohnort, darum nur bei gleicher Adresse; bei Schutz auch ohne Klassenlehrperson (#884).
     *
     * @return list<Row>
     */
    private function school(): array
    {
        $student = $this->access->student;
        $teachers = $student->transitionClass?->teachers->sortBy(['family_name', 'given_name'])
            ->map(fn (TransitionTeacher $t): string => trim($t->given_name.' '.$t->family_name).', '.$t->email)->implode('; ');

        return [
            ...($this->rights->home ? [
                self::fixed('Schulhaus', $student->schoolName()),
                self::fixed('Klasse', $student->transitionClass?->name),
            ] : []),
            // ohne Wert wie bei einer Klasse ohne zugeteilte Lehrperson, der Schutz bleibt unerkannt (Auflage 2214)
            self::fixed('Klassenlehrperson', $this->rights->protected ? null : $teachers),
        ];
    }

    /** @return Row */
    private static function fixed(string $label, ?string $value): array
    {
        return ['target' => DetailFields::STUDENT, 'field' => '', 'label' => $label, 'value' => $value === '' ? null : $value, 'type' => 'text',
            'correctable' => false, 'pending' => false, 'reported' => null];
    }

    private function masked(string $field): bool
    {
        return $this->rights->limited && $field === 'mobile_phone';
    }

    /** @return Report|null */
    private function open(string $target, string $field): ?array
    {
        return array_find($this->reports, fn (array $r): bool => $r['target'] === $target && $r['field'] === $field && $r['status'] === ParentReportItem::OPEN);
    }

    /**
     * Kontakt für besondere Angaben, die Eltern direkt mit dem Sekretariat klären.
     *
     * @return array{name: string, phone: string, email: string}
     */
    public static function office(): array
    {
        $school = RegistrySettings::school();

        return ['name' => trim($school['office'].', '.$school['name'], ', '), 'phone' => $school['phone'], 'email' => $school['email']];
    }
}
