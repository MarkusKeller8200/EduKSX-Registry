<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Career\LearnerDeletion;
use App\Http\Controllers\Controller;
use App\Models\Learner;
use App\Models\User;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Löschvorschlag der Schullaufbahn (#256, Story 22-8, R9): Liste der ausgetretenen Personen, deren Frist abgelaufen ist
 * (nur Name, Austritt, fällig seit), und Löschen einer oder mehrerer Personen (#1006) mit Bestätigung. Recht learners.delete (admin und
 * Sekretariat, Auflage 970, bestätigt Markus 14.12.2026) und career_events.read; Löschen zusätzlich mit frischem zweitem
 * Faktor (Routen). Gelöscht wird nie automatisch. Ohne placement_decisions.read_sensitive (Sekretariat) kein «held»
 * und kein Grund «Rekurs» (Auflagen 921, 973).
 */
class CareerDeletionController extends Controller
{
    /** So viele Personen löscht eine Anfrage höchstens */
    private const MAX_SELECTION = 100;

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $result = LearnerDeletion::proposals(self::now(), HouseScope::sight($user, 'learners.delete', 'career_events.read'));

        return Inertia::render('verwaltung/schullaufbahn/loeschvorschlag', [
            'learners' => array_map(fn (array $item): array => [
                'id' => $item['learner']->id,
                'name' => $item['learner']->family_name.', '.$item['learner']->given_name,
                'exit_on' => $item['exit_on']->toDateString(),
                'due_on' => $item['due_on']->toDateString(),
            ], $result['items']),
            // «zurückgestellt: Rekurs» nur als Zahl und nur mit Einblick in die Zuteilung der ganzen Schule (wie Auflage 921, 1551)
            'held' => AccountRights::granted($user, 'placement_decisions.read_sensitive')
                && ! HouseScope::sight($user, 'placement_decisions.read_sensitive')->limited() ? $result['held'] : null,
            'max_selection' => self::MAX_SELECTION,
            'days' => RetentionDates::int('career_days_after_school_year', 30),
        ]);
    }

    public function destroy(Request $request, Learner $learner, LearnerDeletion $deletion): RedirectResponse
    {
        $this->confirmed($request);
        /** @var User $user */
        $user = $request->user();
        $result = $deletion->delete($learner, self::now(), $request->boolean('archived'));
        $message = match ($result['result']) {
            'not_due' => 'Die Person ist noch nicht zum Löschen vorgeschlagen.',
            // Grund «Rekurs» nur mit Einblick in die Zuteilung (Auflage 973)
            'held' => HouseScope::grantedLearner($user, $learner, 'placement_decisions.read_sensitive')
                ? 'Löschen zurückgestellt: Zum Übertritt ist ein Rekurs hängig oder die Rekursfrist läuft noch.'
                : 'Die Person kann zurzeit nicht gelöscht werden.',
            'restricted' => 'Die Person kann zurzeit nicht gelöscht werden.',
            'gone' => 'Die Person ist bereits gelöscht.',
            default => null,
        };
        if ($message !== null) {
            throw ValidationException::withMessages(['learner' => $message]);
        }

        return redirect()->route('verwaltung.schullaufbahn.loeschvorschlag')
            ->with('status', 'Die Person ist mit ihrer Schullaufbahn gelöscht.');
    }

    /**
     * Mehrere Personen löschen (#1006): jede für sich mit denselben Prüfungen wie einzeln. Die Meldung nennt nur Anzahlen und keinen
     * Grund (Auflagen 973, 2566); nicht sichtbare und unbekannte Personen zählen gleich.
     */
    public function destroyMany(Request $request, LearnerDeletion $deletion): RedirectResponse
    {
        $this->confirmed($request);
        /** @var list<string> $ids */
        $ids = array_values(array_unique($request->validate([
            'learners' => ['required', 'array', 'min:1', 'max:'.self::MAX_SELECTION],
            'learners.*' => ['required', 'uuid'],
        ], [
            'learners.required' => 'Bitte mindestens eine Person auswählen.',
            'learners.max' => 'Bitte höchstens '.self::MAX_SELECTION.' Personen auf einmal auswählen.',
        ])['learners']));
        /** @var User $user */
        $user = $request->user();
        $now = self::now();
        $deleted = 0;
        foreach (HouseScope::sight($user, 'learners.delete', 'career_events.read')->learners(Learner::query()->whereKey($ids))->orderBy('id')->get() as $learner) {
            if ($deletion->delete($learner, $now, $request->boolean('archived'))['result'] === 'deleted') {
                $deleted++;
            }
        }
        $kept = count($ids) - $deleted;
        if ($deleted === 0) {
            throw ValidationException::withMessages(['learner' => $kept === 1 ? 'Die Person kann zurzeit nicht gelöscht werden.' : 'Die gewählten Personen können zurzeit nicht gelöscht werden.']);
        }
        $message = $deleted === 1 ? '1 Person ist mit ihrer Schullaufbahn gelöscht.' : "{$deleted} Personen sind mit ihrer Schullaufbahn gelöscht.";
        if ($kept > 0) {
            $message .= $kept === 1 ? ' 1 Person konnte zurzeit nicht gelöscht werden.' : " {$kept} Personen konnten zurzeit nicht gelöscht werden.";
        }

        return redirect()->route('verwaltung.schullaufbahn.loeschvorschlag')->with('status', $message);
    }

    /** Beide Bestätigungen, einzeln: Archivierung und endgültige Löschung (Auflage 2565) */
    private function confirmed(Request $request): void
    {
        $request->validate(['archived' => ['accepted'], 'confirm' => ['accepted']], [
            'archived.accepted' => 'Bitte bestätigen, dass die Daten in der Schulverwaltungsanwendung archiviert sind.',
            'confirm.accepted' => 'Bitte bestätigen, dass die ganze Schullaufbahn endgültig gelöscht wird.',
        ]);
    }

    private static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(RetentionDates::TIMEZONE);
    }
}
