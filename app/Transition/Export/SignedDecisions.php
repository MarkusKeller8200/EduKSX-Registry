<?php

namespace App\Transition\Export;

use App\Access\HouseSight;
use App\Models\DocumentCode;
use App\Models\PaperScan;
use App\Models\SignatureRequest;
use App\Models\SignedDocument;
use App\Models\SignedOriginal;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\OnsiteSignatures;
use App\Signature\PaperConfirmation;
use App\Signature\SignatureWorkflow;
use App\Signature\SignedOriginals;
use App\Support\Features;
use App\Support\MemoryZip;
use App\Support\SchoolYear;
use App\Transition\Form\DocumentCodes;
use App\Transition\Form\FormPdf;
use App\Transition\Form\FormsV8;
use App\Transition\Form\Templates\FormTemplateIncomplete;
use App\Transition\Form\Templates\FormTemplateWithdrawn;
use App\Transition\Parents\ContactProtection;
use App\Transition\StudentView;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Unterschriebene Entscheide einer Klasse als ZIP für die Ablage im Schülerdossier (#732): je Kind höchstens ein PDF, und zwar
 * der letzte Entscheid mit Unterschrift. Mit Formular der Sekundarschule ist das dieses Formular, sonst bei Nichteinigung
 * der ZE2, sonst der ZE1. Fehlt der ZE2, steht das da; der ZE1 ersetzt ihn nie still.
 *
 * Quelle in dieser Reihenfolge: Original von Deepsign, Scan des Blatts, PDF mit den Unterschriften vor Ort. Nie dabei:
 * Rückseite, Entscheid der Schulpflege und Scans, auf denen die AHV-Nummer stehen kann (Auflagen 1990–1994).
 */
final class SignedDecisions
{
    public const BY_CLASS = 'klasse';

    public const BY_SECONDARY_CLASS = 'sek-klasse';

    /** Kinder ohne Klasse bzw. noch ohne Sek-Klasse */
    public const WITHOUT = 'ohne';

    public const SIGNED = 'signed';

    public const SCAN = 'scan';

    public const ONSITE = 'onsite';

    /** Mit diesen Ständen liegt ein PDF im ZIP. */
    public const READY = [self::SIGNED, self::SCAN, self::ONSITE];

    public const LABELS = [
        self::SIGNED => 'Digital unterschrieben (Deepsign)',
        self::SCAN => 'Scan des unterschriebenen Blatts',
        self::ONSITE => 'Vor Ort unterschrieben',
        'single' => 'Nur einzeln laden: Auf dem Scan kann die AHV-Nummer stehen',
        'fetching' => 'Unterschrieben, das Original wird noch bei Deepsign geholt',
        'removed' => 'Unterschrieben, die Kopie ist in der Registry nicht mehr vorhanden',
        'paper' => 'Nur auf Papier: Das Blatt ist nicht eingescannt',
        'outdated' => 'Unterschrieben ist nur der Stand vor dem Zuteilungsentscheid 2',
        'withdrawn' => 'Unterschrieben, die Fassung des Formulars wurde gelöscht',
        'missing' => 'Unterschrift fehlt',
        // für die Schulleitung (#1012, Auflage 2523)
        'protected' => 'Kontaktangaben geschützt: Das Blatt lädt das Sekretariat oder die Administration',
    ];

    /** Geschätzte Grösse eines PDF mit Unterschriften vor Ort; es entsteht erst beim Laden. */
    private const ONSITE_BYTES = 1024 * 1024;

    public function __construct(private readonly FormPdf $pdf) {}

    /**
     * Einteilung der Übersicht: Sek-Klassen nur, wenn die Klasseneinteilung über die Registry läuft (#344).
     *
     * @return list<string>
     */
    public static function groupings(): array
    {
        return Features::enabled(Features::CLASS_ASSIGNMENT) ? [self::BY_CLASS, self::BY_SECONDARY_CLASS] : [self::BY_CLASS];
    }

    /**
     * Klassen der Einschulung mit ihren Einträgen, sortiert nach Schule bzw. Schulhaus und Klasse, zuletzt die Kinder ohne Klasse.
     *
     * @param  User|null  $viewer  wer die Datei lädt; null nur ausserhalb einer Anfrage
     * @return array<string, array{id: string, name: string, place: string, entries: list<array{student: TransitionStudent, document: string, state: string, source: string|null, bytes: int}>}>
     */
    public function classes(TransitionRound $round, string $grouping, HouseSight $sight, ?User $viewer): array
    {
        $students = $sight->students(TransitionStudent::query())->where('transition_round_id', $round->id)->entering()
            ->with(['transitionClass.school', 'transitionClass.teachers', 'placementDecisions', 'form', 'guardians', 'round',
                'onsiteSignatures' => fn ($q) => $q->select(OnsiteSignatures::LIST_COLUMNS), 'classAssignment.secondaryClass.house'])
            ->get()->reject(fn (TransitionStudent $s): bool => $s->isNotPlaced());
        $sources = $this->sources($students);
        $classes = [];
        foreach ($students as $student) {
            $class = $grouping === self::BY_SECONDARY_CLASS ? $student->classAssignment?->secondaryClass : $student->transitionClass;
            $id = $class->id ?? self::WITHOUT;
            $classes[$id] ??= [
                'id' => $id,
                'name' => $class->name ?? ($grouping === self::BY_SECONDARY_CLASS ? 'Noch ohne Sek-Klasse' : 'Ohne Klasse'),
                'place' => $grouping === self::BY_SECONDARY_CLASS ? (string) $student->classAssignment?->secondaryClass?->house->name : $student->schoolName(),
                'entries' => [],
            ];
            $classes[$id]['entries'][] = ['student' => $student] + self::shield($student, self::entry($student, $sources), $viewer);
        }
        foreach ($classes as &$class) {
            usort($class['entries'], fn (array $a, array $b): int => self::sortKey($a['student']) <=> self::sortKey($b['student']));
        }
        unset($class);
        uasort($classes, fn (array $a, array $b): int => [$a['id'] === self::WITHOUT, Str::lower(Str::ascii($a['place'])), 0] <=> [$b['id'] === self::WITHOUT, Str::lower(Str::ascii($b['place'])), 0]
            ?: strnatcasecmp($a['name'], $b['name']));

        return $classes;
    }

    /**
     * Prüfwert über Kinder, Stände und Dateien. Der Download verlangt denselben Wert wie die Anzeige: Was fehlt, stand so
     * vorher da.
     *
     * @param  list<array{student: TransitionStudent, document: string, state: string, source: string|null, bytes: int}>  $entries
     */
    public static function version(array $entries): string
    {
        return hash('sha256', implode('|', array_map(fn (array $e): string => implode(':', [$e['student']->id, $e['document'], $e['state'], $e['source']]), $entries)));
    }

    /**
     * Einträge mit PDF, auf Dateien verteilt, damit keine die Grenze überschreitet.
     *
     * @param  list<array{student: TransitionStudent, document: string, state: string, source: string|null, bytes: int}>  $entries
     * @return list<list<array{student: TransitionStudent, document: string, state: string, source: string|null, bytes: int}>>
     */
    public static function parts(array $entries): array
    {
        $limit = max(1, (int) config('registry.signed_decisions.max_mb', 25)) * 1024 * 1024;
        $parts = [];
        $size = 0;
        foreach ($entries as $entry) {
            if (! in_array($entry['state'], self::READY, true)) {
                continue;
            }
            if ($parts === [] || $size + $entry['bytes'] > $limit) {
                $parts[] = [];
                $size = 0;
            }
            $parts[count($parts) - 1][] = $entry;
            $size += $entry['bytes'];
        }

        return $parts;
    }

    /**
     * ZIP im Arbeitsspeicher, jede Kopie einzeln entschlüsselt. Fehlt eine Kopie inzwischen oder stimmt ihre Prüfsumme nicht,
     * entsteht keine Datei (null).
     *
     * Der Name des Kindes steht im Namen der einzelnen PDF, damit die Schule sie dem Dossier zuordnen kann; der Name des
     * ZIP bleibt neutral (Auflage 1992).
     *
     * @param  list<array{student: TransitionStudent, document: string, state: string, source: string|null, bytes: int}>  $entries
     * @param  array<string, string>  $names  aus {@see names()}
     */
    public function zip(array $entries, array $names): ?string
    {
        $zip = new MemoryZip;
        foreach ($entries as $entry) {
            $bytes = $this->bytes($entry);
            if ($bytes === null) {
                return null;
            }
            $zip->add($names[$entry['student']->id], $bytes);
        }

        return $zip->bytes();
    }

    /**
     * Name des PDF je Kind, eindeutig über alle Teile der Klasse. Heissen zwei Kinder gleich, steht zusätzlich das
     * Geburtsdatum da, damit die Schule sie unterscheiden kann.
     *
     * @param  list<array{student: TransitionStudent, document: string, state: string, source: string|null, bytes: int}>  $entries
     * @return array<string, string> ID des Kindes → Name
     */
    public static function names(array $entries): array
    {
        $clean = fn (string $value): string => trim((string) preg_replace('/[^\pL\pN]+/u', '-', $value), '-');
        $person = fn (TransitionStudent $s): string => $clean($s->family_name).'_'.$clean($s->given_name);
        $same = array_count_values(array_map(fn (array $e): string => Str::lower($person($e['student'])), $entries));
        $names = [];
        $used = [];
        foreach ($entries as $entry) {
            $student = $entry['student'];
            $name = $person($student).($same[Str::lower($person($student))] > 1 ? '_'.$student->born_on->format('Y-m-d') : '');
            $key = Str::lower($name);
            $used[$key] = ($used[$key] ?? 0) + 1;
            $names[$student->id] = $name.($used[$key] > 1 ? '_'.$used[$key] : '').'_'.$clean(DocumentCodes::LABELS[$entry['document']]).'.pdf';
        }

        return $names;
    }

    public static function fileName(TransitionRound $round, string $className, int $part, int $parts): string
    {
        return Str::slug('unterschriebene-entscheide-'.str_replace(['/', "\u{00A0}"], ['-', ' '], SchoolYear::format($round->school_year_start)).'-'.$className.($parts > 1 ? '-teil-'.$part : '')).'.zip';
    }

    /**
     * Gespeicherte Originale und Scans der Kinder, ohne Inhalt.
     *
     * @param  Collection<int, TransitionStudent>  $students
     * @return array{requests: array<string, array<string, SignatureRequest>>, signed: array<string, SignedDocument>, scans: array<string, array<string, PaperScan>>, ahv: array<string, bool>, originals: array<string, array<string, int>>, withdrawn: array<string, array<string, true>>}
     */
    private function sources(Collection $students): array
    {
        $ids = $students->modelKeys();
        $sources = ['requests' => [], 'signed' => [], 'scans' => [], 'ahv' => [], 'originals' => [], 'withdrawn' => FormsV8::withdrawnSheets($ids)];
        foreach (SignatureRequest::query()->whereIn('transition_student_id', $ids)->whereIn('status', ['completed', 'stored'])
            ->whereIn('document_kind', [SignatureRequest::KIND_FORM, SignatureRequest::KIND_SECOND_DECISION])->get() as $request) {
            $sources['requests'][$request->transition_student_id][$request->document_kind] = $request;
        }
        $requestIds = array_merge(...array_values(array_map(fn (array $kinds): array => array_values(array_map(fn (SignatureRequest $r): string => $r->id, $kinds)), $sources['requests'])));
        foreach (SignedDocument::query()->withoutContent()->whereIn('signature_request_id', $requestIds)->get() as $document) {
            $sources['signed'][$document->signature_request_id] = $document;
        }
        $scans = PaperScan::query()->withoutContent()->whereIn('transition_student_id', $ids)->where('document', '!=', DocumentCodes::SPECIAL_NEEDS)->get();
        // Regel wie PaperScan::mayShowSocialSecurityNumber, für die ganze Einschulung mit einer Abfrage
        $flagged = DocumentCode::query()->whereIn('id', $scans->pluck('document_code_id')->filter()->all())->where('may_show_social_security_number', true)->pluck('id')->flip();
        foreach ($scans as $scan) {
            $sources['scans'][$scan->transition_student_id][$scan->document] = $scan;
            $sources['ahv'][$scan->id] = $scan->may_show_social_security_number || $flagged->has((string) $scan->document_code_id);
        }

        // vor Ort unterschriebene Originale (#833); bei geschützten Kontaktangaben entsteht das Blatt neu, ohne sie
        $protected = ContactProtection::among($ids);
        foreach (SignedOriginal::query()->whereIn('transition_student_id', array_values(array_filter($ids, fn ($id): bool => ! isset($protected[(string) $id]))))->whereNull('superseded_at')->where('document', '!=', DocumentCodes::SPECIAL_NEEDS)->get(['transition_student_id', 'document', 'size_bytes']) as $original) {
            $sources['originals'][$original->transition_student_id][$original->document] = $original->size_bytes;
        }

        return $sources;
    }

    /**
     * @param  array{requests: array<string, array<string, SignatureRequest>>, signed: array<string, SignedDocument>, scans: array<string, array<string, PaperScan>>, ahv: array<string, bool>, originals: array<string, array<string, int>>, withdrawn: array<string, array<string, true>>}  $sources
     * @return array{document: string, state: string, source: string|null, bytes: int}
     */
    private static function entry(TransitionStudent $student, array $sources): array
    {
        $kind = SignatureWorkflow::separateSecondDecision($student) ? SignatureRequest::KIND_SECOND_DECISION : SignatureRequest::KIND_FORM;
        $document = OnsiteSignatures::documentFor($student, $kind);
        $entry = fn (string $state, ?string $source = null, int $bytes = 0): array => ['document' => $document, 'state' => $state, 'source' => $source, 'bytes' => $bytes];

        $request = $sources['requests'][$student->id][$kind] ?? null;
        // Formular der Sekundarschule: vor dem ZE2 unterschrieben, gilt es nach dem Zweitgespräch nicht mehr als letzter Entscheid
        $outdated = $request !== null && $document === DocumentCodes::FORM && ! $request->includes_second_stage && OnsiteSignatures::withSecondTalk($student, $document);
        $signed = $request !== null && ! $outdated ? $sources['signed'][$request->id] ?? null : null;
        if ($signed !== null) {
            return $entry(self::SIGNED, $signed->id, $signed->size_bytes);
        }
        $scan = $sources['scans'][$student->id][$document] ?? null;
        if ($scan !== null) {
            return $sources['ahv'][$scan->id] ? $entry('single') : $entry(self::SCAN, $scan->id, $scan->size_bytes);
        }
        $onsite = self::onsiteAt($student, $document);
        if ($onsite !== null) {
            // im Original gespeichert (#833): bleibt ausgebbar, auch wenn die Fassung des Formulars gelöscht ist
            $size = $sources['originals'][$student->id][$document] ?? null;

            return $size === null && isset($sources['withdrawn'][$student->id][$document]) ? $entry('withdrawn') : $entry(self::ONSITE, $onsite, $size ?? self::ONSITE_BYTES);
        }

        return $entry(match (true) {
            $request !== null && ! $outdated => $request->status === 'stored' ? 'removed' : 'fetching',
            PaperConfirmation::confirmedOn($student, $document) !== null => 'paper',
            $outdated => 'outdated',
            default => 'missing',
        });
    }

    /**
     * Ein Blatt mit geschützten Kontaktangaben kommt nur in die Datei von Konten, die sie sehen dürfen (#1012, Auflage 2523).
     * Vor Ort Unterschriebenes entsteht bei Schutz neu, ohne Kontaktangaben, und bleibt darum dabei (Auflage 2521).
     *
     * @param  array{document: string, state: string, source: string|null, bytes: int}  $entry
     * @return array{document: string, state: string, source: string|null, bytes: int}
     */
    private static function shield(TransitionStudent $student, array $entry, ?User $viewer): array
    {
        return $viewer !== null && in_array($entry['state'], [self::SIGNED, self::SCAN, 'single'], true) && StudentView::sheetHidden($viewer, $student, $entry['document'])
            ? ['document' => $entry['document'], 'state' => 'protected', 'source' => null, 'bytes' => 0]
            : $entry;
    }

    /** @param  array{student: TransitionStudent, document: string, state: string, source: string|null, bytes: int}  $entry */
    private function bytes(array $entry): ?string
    {
        if ($entry['state'] === self::ONSITE) {
            // neu laden: die Liste kennt die Unterschriften nur ohne Bild und Name
            $student = TransitionStudent::query()->find($entry['student']->id);
            if ($student === null) {
                return null;
            }
            try {
                $bytes = SignedOriginals::deliverable($student, $entry['document'])?->pdf() ?? match ($entry['document']) {
                    DocumentCodes::FORM => $this->pdf->formBytes($student),
                    DocumentCodes::FIRST_DECISION => $this->pdf->placementDecisionBytes($student, 1),
                    DocumentCodes::SECOND_DECISION => $this->pdf->placementDecisionBytes($student, 2),
                    default => throw new InvalidArgumentException('Kein Entscheid.'),
                };
            } catch (FormTemplateWithdrawn|FormTemplateIncomplete|InvalidArgumentException|DecryptException) {
                // Fassung des Formulars seit der Anzeige gelöscht (#933), dann steht es beim Neuladen in der Liste, oder Original nicht lesbar
                return null;
            }
            // Wurde das Formular inzwischen wieder geöffnet, sind die Unterschriften gelöscht: lieber keine Datei als ein Blatt ohne sie
            $after = TransitionStudent::query()->find($student->id);

            return $after !== null && self::onsiteAt($after, $entry['document']) === $entry['source'] ? $bytes : null;
        }
        $copy = $entry['state'] === self::SIGNED
            ? SignedDocument::query()->whereKey($entry['source'])->first()
            : PaperScan::query()->whereKey($entry['source'])->first();
        try {
            return $copy?->pdf();
        } catch (InvalidArgumentException|DecryptException) {
            return null;
        }
    }

    /** Zeitpunkt der letzten Unterschrift vor Ort, wenn das abgeschlossene Dokument vollständig unterschrieben ist. */
    private static function onsiteAt(TransitionStudent $student, string $document): ?string
    {
        return $student->form?->submitted_at !== null ? OnsiteSignatures::completedAt($student, $document)?->toIso8601String() : null;
    }

    /** @return array{string, string, string} */
    private static function sortKey(TransitionStudent $student): array
    {
        return [Str::lower(Str::ascii($student->family_name)), Str::lower(Str::ascii($student->given_name)), $student->id];
    }
}
