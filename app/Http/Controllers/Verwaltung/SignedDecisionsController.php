<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\RoleModel;
use App\Http\Controllers\Controller;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Signature\DigitalSignature;
use App\Support\Organization;
use App\Transition\Export\SignedDecisions;
use App\Transition\Form\DocumentCodes;
use App\Transition\ReadLog;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Abschluss und Datenübernahme › Unterschriebene Entscheide (#732): je Klasse ein ZIP mit einem PDF je Kind, vorher steht, was
 * fehlt. Rechte wie beim einzelnen Original und zusätzlich transition_students.export (Route); das Formular verlangt je Kind
 * auch transition_students.read_protected. Der Download entsteht nur im Arbeitsspeicher und braucht den frischen zweiten Faktor.
 */
class SignedDecisionsController extends Controller
{
    public function index(Request $request, TransitionRound $round, SignedDecisions $decisions): Response
    {
        $groupings = SignedDecisions::groupings();
        $grouping = in_array($request->query('nach'), $groupings, true) ? (string) $request->query('nach') : SignedDecisions::BY_CLASS;
        $classes = $decisions->classes($round, $grouping);
        $id = $request->query('auswahl');
        $selected = is_string($id) ? ($classes[$id] ?? null) : null;
        if ($selected !== null) {
            // Namen und Stand der Kinder erst für die gewählte Klasse, dann mit Leseprotokoll (Auflage 1993)
            $ids = array_map(fn (array $e): string => $e['student']->id, $selected['entries']);
            ReadLog::placementDecisions('list', $ids, $round->id);
            if ($grouping === SignedDecisions::BY_SECONDARY_CLASS) {
                ReadLog::classAssignments('list', $ids, $round->id);
            }
        }

        return Inertia::render('verwaltung/runden/unterschriebene-entscheide', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'held' => $round->isHeld()],
            'rounds' => TransitionRound::query()->orderByDesc('school_year_start')->get()
                ->map(fn (TransitionRound $r): array => ['id' => $r->id, 'school_year' => $r->schoolYearLabel('lang')])->values()->all(),
            'grouping' => $grouping,
            'groupings' => $groupings,
            'classes' => array_values(array_map(fn (array $class): array => [
                'id' => $class['id'],
                'name' => $class['name'],
                'place' => $class['place'],
                'total' => count($class['entries']),
                'ready' => count(array_filter($class['entries'], self::ready(...))),
            ], $classes)),
            'selected' => $selected !== null ? [
                'id' => $selected['id'],
                'name' => $selected['name'],
                'place' => $selected['place'],
                'version' => SignedDecisions::version($selected['entries']),
                // ersetzt die digitale Unterschrift das Papier noch nicht (#731), gehört das Blatt zusätzlich ins Dossier
                'paper_needed' => array_any($selected['entries'], fn (array $e): bool => ($e['state'] === SignedDecisions::SIGNED && ! DigitalSignature::deepsignSufficient())
                    || ($e['state'] === SignedDecisions::ONSITE && ! DigitalSignature::onsiteSufficient())),
                'parts' => array_map(count(...), SignedDecisions::parts($selected['entries'])),
                'children' => array_map(fn (array $e): array => [
                    'id' => $e['student']->id,
                    'name' => trim($e['student']->family_name.' '.$e['student']->given_name),
                    'document' => DocumentCodes::LABELS[$e['document']],
                    'ready' => self::ready($e),
                    'state' => SignedDecisions::LABELS[$e['state']],
                ], $selected['entries']),
            ] : null,
        ]);
    }

    public function download(Request $request, TransitionRound $round, SignedDecisions $decisions): HttpResponse
    {
        abort_if($round->isHeld(), 409, RoundLock::HELD);
        $data = $request->validate([
            'nach' => ['required', Rule::in(SignedDecisions::groupings())],
            'auswahl' => ['required', 'string', 'max:36'],
            'stand' => ['required', 'string', 'size:64'],
            'teil' => ['required', 'integer', 'min:1'],
        ]);
        $class = $decisions->classes($round, $data['nach'])[$data['auswahl']] ?? null;
        abort_if($class === null, 404);
        abort_unless(hash_equals(SignedDecisions::version($class['entries']), $data['stand']), 409, 'Der Stand hat sich geändert. Bitte die Liste nochmals prüfen und dann herunterladen.');
        $parts = SignedDecisions::parts($class['entries']);
        $entries = $parts[$data['teil'] - 1] ?? null;
        abort_if($entries === null, 404);
        $ids = array_map(fn (array $e): string => $e['student']->id, $entries);

        $user = $request->user();
        abort_unless($user instanceof User, 401);
        // Das Formular zeigt Nationalität und Erstsprache (Auflage 1357); die Rechte gelten für alle Kinder der Datei
        $forms = array_values(array_map(fn (array $e): string => $e['student']->id, array_filter($entries, fn (array $e): bool => $e['document'] === DocumentCodes::FORM)));
        if ($forms !== [] && ! AccountRights::grantedOrFail($user, 'transition_students.read_protected', $forms)) {
            RoleModel::allowsRecords($user, 'transition_students.read_protected', $forms);   // Ablehnung ins Protokoll
            abort(403);
        }

        $zip = $decisions->zip($entries, SignedDecisions::names($class['entries']));
        abort_if($zip === null, 409, 'Ein Dokument lässt sich nicht lesen oder wurde soeben gelöscht. Es wurde nichts heruntergeladen. Bitte die Seite neu laden und die Dokumente sonst einzeln auf der Seite des Kindes öffnen.');

        ReadLog::placementDecisions('export', $ids, $round->id);
        if ($data['nach'] === SignedDecisions::BY_SECONDARY_CLASS) {
            ReadLog::classAssignments('export', $ids, $round->id);
        }
        SecurityLog::record('signed_decisions.exported', Organization::id(), [
            'round_id' => $round->id,
            'grouping' => $data['nach'],
            'class_id' => $class['id'],
            'part' => $data['teil'],
            'count' => count($ids),
            'sources' => array_count_values(array_column($entries, 'state')),
            'not_included' => count(array_filter($class['entries'], fn (array $e): bool => ! self::ready($e))),
        ]);

        return new HttpResponse($zip, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.SignedDecisions::fileName($round, trim($class['place'].' '.$class['name']), $data['teil'], count($parts)).'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    /** @param  array{student: TransitionStudent, document: string, state: string, source: string|null, bytes: int}  $entry */
    private static function ready(array $entry): bool
    {
        return in_array($entry['state'], SignedDecisions::READY, true);
    }
}
