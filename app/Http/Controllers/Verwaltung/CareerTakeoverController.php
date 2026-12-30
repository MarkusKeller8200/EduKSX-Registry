<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\HouseScope;
use App\Career\TransitionTakeover;
use App\Http\Controllers\Controller;
use App\Models\Learner;
use App\Models\TransitionRound;
use App\Models\User;
use App\Transition\ReadLog;
use App\Transition\RoundStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übernahme abgeschlossener Einschulungen in die Schullaufbahn (#81) und Löschvorschlag der Übertrittsdaten danach
 * (R9). Recht: transition_rounds.admin und career_events.write (Routen). Meldungen nur mit Anzahlen, nie mit Namen.
 */
class CareerTakeoverController extends Controller
{
    public function index(): Response
    {
        $rounds = TransitionRound::query()->where('status', RoundStatus::Closed->value)
            ->orderByDesc('school_year_start')->orderBy('name')->get()
            ->map(function (TransitionRound $round): array {
                $proposed = TransitionTakeover::deletionProposedOn($round);

                return [
                    'id' => $round->id,
                    'name' => $round->name,
                    'school_year' => $round->schoolYearLabel(),
                    'entry_on' => TransitionTakeover::schoolYearBegin($round)->toDateString(),
                    'transferred_at' => $round->career_transferred_at?->toIso8601String(),
                    'deletion_proposed_on' => $proposed?->toDateString(),
                    'deletion_due' => TransitionTakeover::deletionDue($round),
                ] + TransitionTakeover::summary($round);
            })->values()->all();

        return Inertia::render('verwaltung/schullaufbahn/uebernahme', ['rounds' => $rounds]);
    }

    /**
     * Vorschau vor der Übernahme (#1005): Name, Vorname und Geburtsdatum der betroffenen Kinder und was mit ihnen geschieht, ohne
     * Abteilung und Entscheide (Auflage 2563). Ändert nichts, schreibt nur das Leseprotokoll.
     */
    public function preview(Request $request, TransitionRound $round, TransitionTakeover $takeover): Response|RedirectResponse
    {
        if (! $round->isClosed()) {
            return redirect()->route('verwaltung.schullaufbahn.uebernahme')->withErrors(['round' => 'Nur abgeschlossene Einschulungen lassen sich übernehmen.']);
        }
        /** @var User $user */
        $user = $request->user();
        $rows = $takeover->preview($round);
        if ($rows !== []) {
            // schon die Aufnahme in die Liste folgt aus den verschlüsselten Zuteilungen (Auflagen 14, 279, 2563)
            ReadLog::placementDecisions('list', array_map(fn (array $row): string => $row['student']->id, $rows), $round->id);
        }
        $ids = array_values(array_filter(array_map(fn (array $row): ?string => $row['match']?->id, $rows)));
        // bestehende Personen nur, soweit das Konto ihre Schullaufbahn sieht (#439)
        $visible = $ids === [] ? [] : HouseScope::sight($user, 'career_events.read')->learners(Learner::query()->whereKey($ids))->pluck('id')->flip()->all();

        return Inertia::render('verwaltung/schullaufbahn/uebernahme-vorschau', [
            'round' => [
                'id' => $round->id,
                'name' => $round->name,
                'entry_on' => TransitionTakeover::schoolYearBegin($round)->toDateString(),
                'without_division' => TransitionTakeover::summary($round)['without_division'],
            ],
            'students' => array_map(fn (array $row): array => [
                'id' => $row['student']->id,
                'name' => $row['student']->family_name.', '.$row['student']->given_name,
                'born_on' => $row['student']->born_on->toDateString(),
                'action' => $row['action'],
                'by_name' => $row['by_name'],
                'reason' => $row['reason'],
                'twin' => $row['twin'],
                'match' => $row['match'] !== null && isset($visible[$row['match']->id])
                    ? ['id' => $row['match']->id, 'name' => $row['match']->family_name.', '.$row['match']->given_name]
                    : null,
            ], $rows),
        ]);
    }

    public function store(Request $request, TransitionRound $round, TransitionTakeover $takeover): RedirectResponse
    {
        if (! $round->isClosed()) {
            return back()->withErrors(['round' => 'Nur abgeschlossene Einschulungen lassen sich übernehmen.']);
        }
        $c = $takeover->run($round, $request->user()?->getAuthIdentifier());
        $parts = ["neu erfasst {$c['created']}"];
        if ($c['linked_platform'] + $c['linked_name'] > 0) {
            $parts[] = 'mit bestehender Person verknüpft '.($c['linked_platform'] + $c['linked_name'])
                .($c['linked_name'] > 0 ? " (davon {$c['linked_name']} über Name und Geburtsdatum – bitte prüfen)" : '');
        }
        if ($c['reentered'] > 0) {
            $parts[] = "davon Wiedereintritt {$c['reentered']}";
        }
        if ($c['already'] > 0) {
            $parts[] = "schon übernommen {$c['already']}";
        }
        if ($c['without_division'] > 0) {
            $parts[] = "ohne Abteilung nicht übernommen {$c['without_division']}";
        }
        if ($c['not_entering'] > 0) {
            $parts[] = "nicht eintretend, nicht übernommen {$c['not_entering']}";
        }
        if ($c['without_class'] > 0) {
            // Klasseneinteilung (#31, K8): übernommen, aber noch keiner Klasse zugeteilt
            $parts[] = "übernommen ohne Klasse {$c['without_class']}";
        }
        if ($c['conflicts'] > 0) {
            $parts[] = "wegen der Reihenfolge der Ereignisse von Hand zu klären {$c['conflicts']}";
        }

        return redirect()->route('verwaltung.schullaufbahn.uebernahme')
            ->with('status', 'Übernahme «'.$round->name.'»: '.implode(', ', $parts).'.');
    }

    public function destroy(TransitionRound $round, TransitionTakeover $takeover): RedirectResponse
    {
        if (! TransitionTakeover::deletionDue($round)) {
            return back()->withErrors(['round' => 'Die Übertrittsdaten sind noch nicht zum Löschen vorgeschlagen.']);
        }
        $r = $takeover->deleteTransferred($round);
        $message = "Übertrittsdaten gelöscht: {$r['deleted']} Kinder.";
        if ($r['deferred'] > 0) {
            // ohne Grund je Kind: auch eine eingeschränkte Bearbeitung zählt mit (#506)
            $message .= " Zurückgestellt {$r['deferred']}: Ein Verfahren oder eine Rekursfrist läuft, ein Dokument ist beim Signaturdienst noch nicht gelöscht oder es gilt eine andere Sperre.";
        }

        return redirect()->route('verwaltung.schullaufbahn.uebernahme')->with('status', $message);
    }
}
