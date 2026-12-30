<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Approvals\SchoolApprovals;
use App\Documents\DocumentTemplateCatalog;
use App\Documents\DocumentTemplates;
use App\Documents\Letters;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\ClassAssignment\ClassLetters;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\ReadLog;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lernende einteilen › Briefe an die Eltern (#739): Klasse wählen, sehen, wer einen Brief erhält und wer nicht, dann alle Briefe als PDF
 * zum Drucken. Rechte wie die Einteilung und zusätzlich die Personalien der Eltern (Route); der Download braucht den frischen zweiten Faktor.
 */
class ClassLettersController extends Controller
{
    public function index(Request $request, TransitionRound $round): Response
    {
        $refusal = ClassLetters::refusal($round);
        $classes = $refusal === null ? ClassLetters::classes($round, self::sight($request), $request->user()) : [];
        $id = $request->query('klasse');
        $selected = is_string($id) ? ClassLetters::select($classes, $id) : null;
        if ($selected !== null) {
            // Namen erst für die gewählte Klasse, dann mit Leseprotokoll; der Stand verrät offene Verfahren (Auflage 196)
            self::log('list', $selected, $round);
        }

        return Inertia::render('verwaltung/runden/klassenbriefe', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'refusal' => $refusal,
            'classes' => array_values(array_map(fn (array $class): array => [
                'id' => $class['id'],
                'name' => $class['name'],
                'place' => $class['place'],
                'children' => count($class['entries']),
                'letters' => ClassLetters::count([$class]),
                'clarify' => count(array_filter($class['entries'], fn (array $e): bool => ! in_array($e['state'], [...ClassLetters::DONE, ClassLetters::PROTECTED], true))),
            ], $classes)),
            'selected' => $selected === null ? null : [
                'id' => $id,
                'version' => ClassLetters::version($selected),
                'letters' => ClassLetters::count($selected),
                'children' => array_merge(...array_map(fn (array $class): array => array_map(fn (array $e): array => [
                    'id' => $e['student']->id,
                    'name' => trim($e['student']->family_name.' '.$e['student']->given_name),
                    'class' => $class['name'],
                    'place' => $class['place'],
                    'letters' => count($e['letters']),
                    'state' => $e['state'],
                    'label' => ClassLetters::LABELS[$e['state']],
                    // schon gedruckte Briefe stimmen nach einer Umteilung nicht mehr
                    'moved' => $e['student']->classAssignment?->changed_after_completion_at !== null,
                ], $class['entries']), $selected)),
                'without_teacher' => array_values(array_map(fn (array $c): string => $c['name'], array_filter($selected, fn (array $c): bool => $c['teacher'] === '' && ClassLetters::count([$c]) > 0))),
            ],
            // Solange der Text offene Punkte hat oder nicht bestätigt ist (#780), tragen die Briefe «ENTWURF»
            'approved' => SchoolApprovals::templateApproved(DocumentTemplateCatalog::CLASS_ASSIGNMENT),
            'open_points' => count(DocumentTemplates::openPoints(DocumentTemplates::text(DocumentTemplateCatalog::CLASS_ASSIGNMENT))),
            'gaps' => $refusal === null ? ClassLetters::gaps($round) : [],
            // Ohne Elternzugang gibt es keinen Vermerk «kein Elternzugang»: vor dem Druck selbst prüfen (Auflage 2040)
            'confirm' => ! ParentAccessService::enabled(),
        ]);
    }

    /** Kinder, deren Brief das Konto drucken darf: mit allen Rechten dieser Adressen (#439) */
    private static function sight(Request $request): HouseSight
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return HouseScope::sight($user, 'class_assignments.write', 'placement_decisions.read_sensitive', 'transition_students.read_personal');
    }

    public function download(Request $request, TransitionRound $round, ClassLetters $letters): HttpResponse
    {
        $refusal = ClassLetters::refusal($round);
        abort_if($refusal !== null, 409, (string) $refusal);
        $data = $request->validate([
            'klasse' => ['required', 'string', 'max:36'],
            'stand' => ['required', 'string', 'size:64'],
            'geprueft' => ParentAccessService::enabled() ? ['nullable', 'boolean'] : ['accepted'],
        ], ['geprueft.accepted' => 'Bitte zuerst bestätigen, dass die Zustellung geprüft ist.']);
        $selected = ClassLetters::select(ClassLetters::classes($round, self::sight($request), $request->user()), $data['klasse']);
        abort_if($selected === null, 404);
        abort_unless(hash_equals(ClassLetters::version($selected), $data['stand']), 409, 'Der Stand hat sich geändert. Bitte die Seite neu laden, die Liste nochmals prüfen und dann herunterladen.');
        $count = ClassLetters::count($selected);
        abort_if($count === 0, 404);

        $content = $letters->pdf($round, $selected);
        self::log('pdf', array_map(fn (array $class): array => ['entries' => array_values(array_filter($class['entries'], fn (array $e): bool => $e['letters'] !== []))] + $class, $selected), $round);
        SecurityLog::record('class_letters.exported', Organization::id(), [
            'round_id' => $round->id,
            'class_id' => $data['klasse'],
            'count' => $count,
        ]);

        return new HttpResponse($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.ClassLetters::FILENAME.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /** Vorschau des Briefs mit Beispielangaben (#837): ohne Angaben eines Kindes, darum ohne Bestätigung und ohne Leseprotokoll. */
    public function example(TransitionRound $round, Letters $letters): HttpResponse
    {
        return new HttpResponse($letters->example(DocumentTemplateCatalog::CLASS_ASSIGNMENT, logo: true), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="vorschau.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** @param  list<array{entries: list<array{student: TransitionStudent, ...}>, ...}>  $classes */
    private static function log(string $context, array $classes, TransitionRound $round): void
    {
        $ids = [];
        foreach ($classes as $class) {
            foreach ($class['entries'] as $entry) {
                $ids[] = $entry['student']->id;
            }
        }
        if ($ids !== []) {
            ReadLog::placementDecisions($context, $ids, $round->id);
            ReadLog::classAssignments($context, $ids, $round->id);
        }
    }
}
