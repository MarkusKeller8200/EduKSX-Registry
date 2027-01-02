<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\AccountRights;
use App\Http\Controllers\Controller;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Form\TransitionFormService;
use App\Transition\ReadLog;
use App\Transition\RoundLock;
use App\Transition\SocialSecurityNumberNotes;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Data\SocialSecurityNumber;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * AHV-Nummer eines Kindes durch die Schulverwaltung für Lernende erfassen, korrigieren oder löschen (DB-Standard RS11, Auflage
 * 1438). Die Klassenlehrperson kontrolliert sie und trägt eine fehlende nach, ändert sie aber nie; Korrekturen und Dubletten liegen darum hier.
 * Meldungen und Protokoll nennen den Wert nie.
 */
class SocialSecurityNumberController extends Controller
{
    public function update(Request $request, TransitionStudent $student): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        // «nicht eintretend» (#67): die Personalien sind gelöscht und bleiben es
        abort_if($student->not_entering_at !== null, 404);
        RoundLock::assertWritable($student->round, 'form');
        $data = $request->validate([
            'social_security_number' => ['present', 'nullable', 'string', 'max:40'],
            'version' => ['required', 'integer'],
        ]);
        $value = trim((string) $data['social_security_number']);
        $version = (int) $data['version'];
        // ohne Bestätigung der Schule nur löschen (Auflage 2748)
        abort_if($value !== '' && ! SocialSecurityNumbers::enabled(), 404);
        $problem = $value === '' ? null : SocialSecurityNumber::problem($value);
        if ($problem !== null) {
            throw ValidationException::withMessages(['social_security_number' => (string) TransitionFormService::socialSecurityNumberMessage($problem)]);
        }
        $change = DB::transaction(function () use ($student, $user, $value, $version): ?string {
            $fresh = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            // z. B. hat die Klassenlehrperson die Nummer inzwischen nachgetragen: nicht unbemerkt ersetzen
            if ($fresh->lock_version !== $version) {
                throw ValidationException::withMessages(['social_security_number' => 'Die Angaben des Kindes wurden inzwischen geändert. Bitte die Seite neu laden und nochmals prüfen.']);
            }
            $before = trim((string) $fresh->social_security_number);
            $new = $value === '' ? null : SocialSecurityNumber::format($value);
            if ($before === (string) $new) {
                return null;
            }
            $change = $new === null ? 'deleted' : ($before === '' ? 'recorded' : 'corrected');
            $fresh->forceFill(['social_security_number' => $new])->save();
            SocialSecurityNumberNotes::settle($fresh);
            SecurityLog::record('social_security_numbers.changed', $fresh->organization_id, [
                'student_id' => $fresh->id, 'change' => $change,
            ], actor: new Actor('user', $user->id));

            return $change;
        });

        return back()->with('status', match ($change) {
            'deleted' => 'AHV-Nummer gelöscht.',
            null => 'Die AHV-Nummer ist unverändert.',
            default => 'AHV-Nummer gespeichert.',
        });
    }

    /** Nachtrag oder gemeldete Abweichung geprüft, die Nummer bleibt wie sie ist (#1081). */
    public function settle(Request $request, TransitionStudent $student): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_if($student->not_entering_at !== null, 404);
        RoundLock::assertWritable($student->round, 'form');
        $version = (int) $request->validate(['version' => ['required', 'integer']])['version'];
        DB::transaction(function () use ($student, $user, $version): void {
            $fresh = TransitionStudent::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            if ($fresh->lock_version !== $version) {
                throw ValidationException::withMessages(['social_security_number' => 'Die Angaben des Kindes wurden inzwischen geändert. Bitte die Seite neu laden und nochmals prüfen.']);
            }
            if ($fresh->social_security_number_note !== null) {
                SocialSecurityNumberNotes::settle($fresh);
                SecurityLog::record('social_security_numbers.note_settled', $fresh->organization_id, ['student_id' => $fresh->id], actor: new Actor('user', $user->id));
            }
        });

        return back()->with('status', 'Als geprüft vermerkt.');
    }

    /**
     * Für die Seite des Kindes: Schreibrecht, Fehler der Nummer und andere Kinder derselben Einschulung mit derselben Nummer. Die
     * Hinweise stehen nur da, wenn StudentView::forUser() die Nummer zeigt und den Zugriff festgehalten hat.
     *
     * @return array{editable: bool, deletable: bool, printable: bool, version: int, note: array{kind: string, at: string|null}|null, problem: string|null, duplicates: list<array{id: string, name: string}>}
     */
    public static function props(User $user, TransitionStudent $student, bool $visible): array
    {
        $value = trim((string) $student->social_security_number);
        $readable = $visible && $value !== '';

        return [
            'editable' => SocialSecurityNumbers::enabled() && $student->not_entering_at === null && ! $student->round->isClosed()
                && AccountRights::has($user, 'transition_students.write_ahv_sensitive'),
            // Feld ausgeschaltet (Auflage 2748): eine früher erfasste Nummer lässt sich nur noch löschen
            'deletable' => ! SocialSecurityNumbers::enabled() && $value !== '' && $student->not_entering_at === null && ! $student->round->isClosed()
                && AccountRights::has($user, 'transition_students.write_ahv_sensitive'),
            'printable' => SocialSecurityNumbers::enabled() && AccountRights::has($user, 'transition_students.read_ahv_sensitive'),
            'version' => $student->lock_version,
            // Nachtrag oder Abweichung (#1081, Auflage 2757): nur mit dem Recht des Sekretariats
            'note' => SocialSecurityNumbers::enabled() && $student->social_security_number_note !== null && AccountRights::has($user, 'transition_students.write_ahv_sensitive')
                ? ['kind' => $student->social_security_number_note, 'at' => $student->social_security_number_noted_at?->toIso8601String()] : null,
            'problem' => $readable ? TransitionFormService::socialSecurityNumberProblem($student) : null,
            'duplicates' => $readable ? self::duplicates($student, $value) : [],
        ];
    }

    /** @return list<array{id: string, name: string}> */
    private static function duplicates(TransitionStudent $student, string $value): array
    {
        // verschlüsselt gespeichert, darum im Speicher vergleichen; eine Einschulung zählt höchstens wenige hundert Kinder
        $number = SocialSecurityNumber::format($value);

        $duplicates = array_values(TransitionStudent::query()->where('transition_round_id', $student->transition_round_id)->whereKeyNot($student->id)
            ->whereNotNull('social_security_number')->orderBy('family_name')->orderBy('given_name')
            ->get(['id', 'family_name', 'given_name', 'social_security_number'])
            ->filter(fn (TransitionStudent $other): bool => SocialSecurityNumber::format((string) $other->social_security_number) === $number)
            ->map(fn (TransitionStudent $other): array => ['id' => $other->id, 'name' => $other->given_name.' '.$other->family_name])
            ->all());
        if ($duplicates !== []) {
            // der Hinweis sagt etwas über die Nummer der anderen Kinder aus, also auch dort ein Zugriff
            ReadLog::socialSecurityNumbers('detail', array_column($duplicates, 'id'), $student->transition_round_id);
        }

        return $duplicates;
    }
}
