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
 * (nur Name, Austritt, fällig seit), und Löschen einer Person mit Bestätigung. Recht learners.delete (admin und
 * Sekretariat, Auflage 970, bestätigt Markus 14.12.2026) und career_events.read; Löschen zusätzlich mit frischem zweitem
 * Faktor (Routen). Gelöscht wird nie automatisch. Ohne placement_decisions.read_sensitive (Sekretariat) kein «held»
 * und kein Grund «Rekurs» (Auflagen 921, 973).
 */
class CareerDeletionController extends Controller
{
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
            'days' => RetentionDates::int('career_days_after_school_year', 30),
        ]);
    }

    public function destroy(Request $request, Learner $learner, LearnerDeletion $deletion): RedirectResponse
    {
        $request->validate(['confirm' => ['accepted']], [
            'confirm.accepted' => 'Bitte bestätigen, dass die Person mit ihrer ganzen Schullaufbahn gelöscht wird.',
        ]);
        /** @var User $user */
        $user = $request->user();
        $result = $deletion->delete($learner, self::now());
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

    private static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(RetentionDates::TIMEZONE);
    }
}
