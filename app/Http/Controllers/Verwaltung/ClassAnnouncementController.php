<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Http\Controllers\Controller;
use App\Mail\ParentClassMail;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Transition\ClassAssignment\ClassAnnouncement;
use App\Transition\ClassAssignment\ClassLetters;
use App\Transition\ReadLog;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lernende einteilen › Klassenzuteilung im Elternzugang (#739, U105): Termin festlegen, sehen, wer sich anmelden kann, und die Eltern von
 * Hand per Mail benachrichtigen. Rechte wie die Einteilung und zusätzlich die Elternzugänge; Änderungen mit frischem zweitem Faktor.
 */
class ClassAnnouncementController extends Controller
{
    public function index(Request $request, TransitionRound $round): Response
    {
        abort_unless(ClassAnnouncement::enabled(), 404);
        $refusal = ClassAnnouncement::refusal($round);
        $window = ClassAnnouncement::window($round);
        $classes = $refusal === null && $round->placement_completed_at !== null ? ClassAnnouncement::classes($round, self::sight($request)) : [];
        $id = $request->query('klasse');
        $selected = is_string($id) ? ClassLetters::select($classes, $id) : null;
        if ($selected !== null) {
            // Namen erst für die gewählte Klasse, dann mit Leseprotokoll; der Stand verrät offene Verfahren (Auflage 196)
            self::log('list', $selected, $round);
        }
        $mail = new ParentClassMail(null, url('/eltern').'#…', $window !== null ? $window['until']->format('d.m.Y') : '…');

        return Inertia::render('verwaltung/runden/klassenzuteilung-eltern', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'completed' => $round->placement_completed_at !== null],
            'refusal' => $refusal,
            // Der Termin gilt für alle Schulhäuser (Auflage 2171)
            'can_schedule' => ! self::sight($request)->limited(),
            'date' => $round->class_announcement_on?->toDateString(),
            'last_day' => self::lastDay($round),
            'window' => $window === null ? null : [
                'from' => $window['from']->toDateString(),
                'until' => $window['until']->toDateString(),
                'delayed_by' => $window['delayed_by'],
                'state' => match (true) {
                    $window['from']->isFuture() => 'planned',
                    $window['until']->isPast() => 'over',
                    default => 'open',
                },
            ],
            // kein Fenster möglich: Termin, der den Beginn hinter das Ende der Zugänge schiebt
            'blocked_by' => $window === null ? (ClassAnnouncement::start($round)['delayed_by'] ?? null) : null,
            'missing_dates' => ClassAnnouncement::missingDates($round),
            'classes' => array_values(array_map(fn (array $class): array => [
                'id' => $class['id'],
                'name' => $class['name'],
                'place' => $class['place'],
                'children' => count($class['entries']),
                'mails' => count(ClassAnnouncement::recipients([$class])),
                'withheld' => count(array_filter($class['entries'], fn (array $e): bool => $e['excluded'] !== null)),
                'letters' => count(array_filter($class['entries'], self::needsLetter(...))),
            ], $classes)),
            'selected' => $selected === null ? null : [
                'id' => $id,
                'version' => ClassAnnouncement::version($selected),
                'mails' => count(ClassAnnouncement::recipients($selected)),
                'children' => array_merge(...array_map(fn (array $class): array => array_map(fn (array $e): array => [
                    'id' => $e['student']->id,
                    'name' => trim($e['student']->family_name.' '.$e['student']->given_name),
                    'class' => $class['name'],
                    'place' => $class['place'],
                    'excluded' => $e['excluded'] !== null ? ClassLetters::LABELS[$e['excluded']] : null,
                    'letter' => self::needsLetter($e),
                    'persons' => array_map(fn (array $p): array => [
                        'id' => $p['guardian']->id,
                        'name' => trim(($p['guardian']->first_name ?? '').' '.$p['guardian']->last_name),
                        'state' => $p['state'],
                        'label' => $p['label'],
                    ], $e['persons']),
                ], $class['entries']), $selected)),
            ],
            'mail' => ['subject' => $mail->envelope()->subject, 'body' => $mail->content()->with['body']],
        ]);
    }

    /** Kinder, deren Eltern das Konto benachrichtigen darf: mit allen Rechten dieser Adressen (#439) */
    private static function sight(Request $request): HouseSight
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return HouseScope::sight($user, 'class_assignments.write', 'placement_decisions.read_sensitive', 'parent_access.write', 'transition_students.read_personal');
    }

    public function update(Request $request, TransitionRound $round): RedirectResponse
    {
        abort_unless(ClassAnnouncement::enabled(), 404);
        $refusal = ClassAnnouncement::refusal($round);
        abort_if($refusal !== null, 409, (string) $refusal);
        abort_if(self::sight($request)->limited(), 403, 'Der Termin gilt für alle Schulhäuser. Ihn legt nur die Administration fest.');
        $data = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.self::lastDay($round)],
        ], ['date.before_or_equal' => 'Bitte einen Tag bis zum '.$round->accessEndsAt()->subDay()->format('d.m.Y').' wählen. Danach enden die Zugänge der Eltern.']);
        $round->forceFill(['class_announcement_on' => $data['date'] ?? null])->save();

        return back()->with('status', ($data['date'] ?? null) === null ? 'Termin entfernt. Die Eltern sehen keine Klassen.' : 'Termin gespeichert.');
    }

    public function send(Request $request, TransitionRound $round, ClassAnnouncement $announcement): RedirectResponse
    {
        abort_unless(ClassAnnouncement::enabled(), 404);
        $data = $request->validate(['klasse' => ['required', 'string', 'max:36'], 'stand' => ['required', 'string', 'size:64']]);
        $selected = ClassLetters::select(ClassAnnouncement::classes($round, self::sight($request)), $data['klasse']);
        abort_if($selected === null, 404);
        if (! hash_equals(ClassAnnouncement::version($selected), $data['stand'])) {
            throw ValidationException::withMessages(['klasse' => 'Der Stand hat sich geändert. Bitte die Liste nochmals prüfen und dann senden.']);
        }
        $user = $request->user();
        ['mails' => $mails, 'skipped' => $skipped] = $announcement->send($round, $selected, $user instanceof User ? new Actor('user', $user->id) : null);
        SecurityLog::record('class_announcement.sent', Organization::id(), ['round_id' => $round->id, 'class_id' => $data['klasse'], 'count' => $mails]);

        return back()->with('status', ($mails === 1 ? '1 E-Mail ist unterwegs.' : "{$mails} E-Mails sind unterwegs.")
            .($skipped > 0 ? " Nicht gesendet: {$skipped}, zum Beispiel weil diese Personen eben erst eine E-Mail erhalten haben. Bitte in einer Minute nochmals prüfen und senden." : ''));
    }

    /**
     * Mindestens eine Person kann sich nicht anmelden und braucht einen Brief, auch wenn die andere benachrichtigt ist.
     *
     * @param  array{excluded: string|null, persons: list<array{state: string, ...}>, ...}  $entry
     */
    private static function needsLetter(array $entry): bool
    {
        return $entry['excluded'] === null && ($entry['persons'] === [] || array_any($entry['persons'], fn (array $p): bool => $p['state'] === ClassAnnouncement::NONE));
    }

    private static function lastDay(TransitionRound $round): string
    {
        return $round->accessEndsAt()->subDay()->toDateString();
    }

    /** @param  list<array{entries: list<array{student: TransitionStudent, ...}>, ...}>  $classes */
    private static function log(string $context, array $classes, TransitionRound $round): void
    {
        $ids = array_merge(...array_map(fn (array $class): array => array_map(fn (array $e): string => $e['student']->id, $class['entries']), $classes));
        if ($ids !== []) {
            ReadLog::placementDecisions($context, $ids, $round->id);
            ReadLog::classAssignments($context, $ids, $round->id);
        }
    }
}
