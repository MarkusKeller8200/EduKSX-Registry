<?php

namespace App\Transition\Process;

use App\Documents\DocumentDocx;
use App\Documents\DocumentLogo;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\Letterhead;
use App\Mail\Templates\MailTemplates;
use App\Models\ParentAccess;
use App\Models\PlacementDecision;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Division;
use App\Transition\ReadLog;
use App\Transition\SchoolModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Brief «Entscheid der Schulpflege» als Word, je erziehungsberechtigte Person (#740, Auflagen 1986–1989). Nie gespeichert,
 * nie versendet. Die Begründung schreibt die Schule erst in Word; Registry kennt sie nicht. Auf dem Brief steht nur die
 * eigene Adresse der Person, nie jene des Kindes oder der anderen Person (Auflage 751).
 */
final class BoardDecisionLetter
{
    /** Neutral, ohne Hinweis auf Verfahren oder Kind (Auflage 1988). */
    public const FILENAME = 'brief-uebertritt.docx';

    public const NOT_DECIDED = 'Den Brief gibt es, sobald der Entscheid der Schulpflege erfasst ist.';

    /** Lücken, die erst in Word gefüllt werden: hervorgehoben, aber kein Grund für «ENTWURF». */
    private const IN_WORD = ['begruendung', 'eltern_adresse'];

    public function __construct(private readonly DocumentDocx $docx = new DocumentDocx) {}

    /** Entscheid mit Abteilung erfasst und das Kind tritt ein. */
    public static function applies(TransitionStudent $student, ?PlacementDecision $board): bool
    {
        return $student->not_entering_at === null && $board?->decided_on !== null && Division::tryFrom((string) $board->division) !== null;
    }

    /**
     * Ein Brief je Person, für die Seite «Schulpflege und Rekurse».
     *
     * @param  Collection<int, string>|null  $withoutAccess  IDs der Personen mit gesperrtem oder widerrufenem Elternzugang (Liste), null = nachschlagen
     * @return list<array{id: string, name: string, address: bool, clarify: bool}>
     */
    public static function recipients(TransitionStudent $student, ?PlacementDecision $board, ?Collection $withoutAccess = null): array
    {
        if (! self::applies($student, $board)) {
            return [];
        }
        $withoutAccess ??= self::withoutAccess([$student->id]);

        return array_values($student->guardians->sortBy('position')->map(fn (TransitionGuardian $g): array => [
            'id' => $g->id,
            'name' => self::name($g),
            'address' => self::address($g) !== '',
            // ohne Grund: ob jemand den Entscheid erhalten darf, klärt die Schule vor dem Zustellen
            'clarify' => $g->no_delivery_at !== null || $withoutAccess->contains($g->id),
        ])->all());
    }

    /**
     * @param  array<int, string>  $studentIds
     * @return Collection<int, string> IDs der Personen mit Vermerk «kein Elternzugang» oder widerrufenem Zugang
     */
    public static function withoutAccess(array $studentIds): Collection
    {
        return $studentIds === [] ? collect() : ParentAccess::query()->whereIn('transition_student_id', $studentIds)
            ->where(fn (Builder $q) => $q->whereNotNull('no_access_at')->orWhereNotNull('revoked_at'))->pluck('transition_guardian_id')->values();
    }

    /** @throws ValidationException kein Entscheid erfasst oder das Kind tritt nicht ein */
    public function docx(TransitionStudent $student, TransitionGuardian $guardian): string
    {
        $student->loadMissing(['round', 'placementDecisions']);
        $board = BoardDecisionService::decision($student);
        if ($board === null || ! self::applies($student, $board)) {
            throw ValidationException::withMessages(['board' => self::NOT_DECIDED]);
        }
        $values = self::values($student, $guardian, $board);
        $text = DocumentTemplates::text(DocumentTemplateCatalog::BOARD_DECISION);
        $gaps = array_diff(DocumentTemplates::missing($text, $values, false), self::IN_WORD);
        $title = 'Übertritt '.$values['schuljahr'];
        $content = $this->docx->render(DocumentTemplates::blocks($text, $values, false), [
            'title' => $title,
            'sender' => $values['schule'],
            'footer' => $title,
            'draft' => $gaps !== [] || DocumentTemplates::openPoints($text) !== [],
            'parties' => [],
            'logo' => DocumentLogo::current(),
            'paper' => Letterhead::current(),
        ]);
        ReadLog::placementDecisions('pdf', [$student->id], $student->transition_round_id);
        SecurityLog::record('placement.board_letter', Organization::id(), [
            'student_id' => $student->id, 'guardian_id' => $guardian->id, 'round_id' => $student->transition_round_id,
        ]);

        return $content;
    }

    /** @return array<string, string> */
    private static function values(TransitionStudent $student, TransitionGuardian $guardian, PlacementDecision $board): array
    {
        $levels = SchoolModel::describe($board->levels);
        $reference = trim((string) $board->decision_reference);
        $start = $student->round->school_year_start;

        return MailTemplates::schoolValues() + [
            'eltern_name' => self::name($guardian),
            'eltern_adresse' => self::address($guardian),
            'kind_name' => trim($student->given_name.' '.$student->family_name),
            'kind_geburtsdatum' => (string) $student->born_on?->format('d.m.Y'),
            'entscheid' => $board->decided_on?->format('d.m.Y').($reference !== '' ? ', Geschäft '.$reference : ''),
            'zuteilung' => 'Abteilung '.$board->division.($levels !== '' ? ', '.$levels : ''),
            'anhoerung_am' => (string) $board->hearing_held_on?->format('d.m.Y'),
            'schuljahr' => $start.'/'.substr((string) ($start + 1), -2),
            'ort' => trim((string) preg_replace('/^\s*(?:[A-Z]{1,2}-)?\d{4,5}\s+/', '', RegistrySettings::school()['locality'])),
            'datum' => now('Europe/Zurich')->format('d.m.Y'),
        ];
    }

    private static function name(TransitionGuardian $guardian): string
    {
        return trim(($guardian->first_name ?? '').' '.$guardian->last_name);
    }

    /** Nur die eigene Adresse, vollständig; sonst leer. */
    private static function address(TransitionGuardian $guardian): string
    {
        $details = (array) $guardian->details;
        $street = trim((string) ($details['street_address'] ?? ''));
        $locality = trim(trim((string) ($details['postal_code'] ?? '')).' '.trim((string) ($details['locality'] ?? '')));

        return $street !== '' && $locality !== '' ? $street."\n".$locality : '';
    }
}
