<?php

namespace App\Transition\SubjectAccess;

use App\Support\Organization;
use Carbon\CarbonImmutable;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Erstellte Auskünfte und ihre Übergabe (#1023), nur aus dem Sicherheitsprotokoll (Entscheid Projektverantwortliche:r 31.12.2026):
 * keine eigene Tabelle, jeder Eintrag läuft nach dessen Frist ab (365 Tage). Angezeigt werden Zeitpunkt, betroffene Person als
 * Art, Geschäftsnummer, Format und Übergabe; nie, wer die Auskunft erstellt oder verlangt hat.
 */
final class SubjectAccessHandovers
{
    public const EXPORTED = 'subject_access.exported';

    public const HANDED_OVER = 'subject_access.handed_over';

    /** @var array<string, string> */
    public const METHODS = ['in_person' => 'persönlich übergeben', 'registered_mail' => 'eingeschrieben gesendet'];

    private const TIMEZONE = 'Europe/Zurich';

    /**
     * Erstellte Auskünfte zu einem Kind bzw. einer Person der Schullaufbahn, die neueste zuerst.
     *
     * @param  'student_id'|'learner_id'  $key
     * @return list<array{id: string, created_on: string, created_at: string, subject: string, reference: string, format: string, handed_over_on: string|null, method: string|null}>
     */
    public static function for(string $key, string $id): array
    {
        $exports = [];
        $handed = [];
        $events = DB::table('security_events')->where('organization_id', Organization::id())
            ->whereIn('action', [self::EXPORTED, self::HANDED_OVER])->where('details->'.$key, $id)
            ->orderByDesc('id')->get(['event_id', 'action', 'details', 'occurred_at']);
        foreach ($events as $event) {
            $details = (array) json_decode((string) $event->details, true);
            if ($event->action === self::HANDED_OVER) {
                $handed[(string) ($details['export'] ?? '')] = $details;

                continue;
            }
            $at = CarbonImmutable::parse((string) $event->occurred_at, 'UTC')->setTimezone(self::TIMEZONE);
            $exports[] = [
                'id' => (string) $event->event_id,
                'created_on' => $at->toDateString(),
                'created_at' => $at->format('d.m.Y H:i'),
                'subject' => match ($details['subject'] ?? '') {
                    'guardian' => 'Erziehungsberechtigte Person '.(int) ($details['guardian_position'] ?? 0),
                    'learner' => 'Lernende Person',
                    default => 'Kind',
                },
                'reference' => (string) ($details['reference'] ?? ''),
                'format' => strtoupper((string) ($details['format'] ?? '')).(($details['copies_requested'] ?? false) === true ? ' mit Kopien (ZIP)' : ''),
            ];
        }

        return array_map(function (array $export) use ($handed): array {
            $handover = $handed[$export['id']] ?? null;

            return $export + [
                'handed_over_on' => $handover === null ? null : CarbonImmutable::parse((string) $handover['handed_over_on'])->format('d.m.Y'),
                'method' => $handover === null ? null : self::METHODS[$handover['method']] ?? null,
            ];
        }, $exports);
    }

    public static function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    /**
     * Übergabe festhalten: nur zu einer erstellten Auskunft dieser Person, einmal, zwischen Erstellung und heute.
     *
     * @param  'student_id'|'learner_id'  $key
     */
    public static function confirm(string $key, string $id, string $export, string $on, string $method): void
    {
        // Sperre: zwei gleichzeitige Bestätigungen ergeben sonst zwei Einträge, die niemand korrigieren kann
        Cache::lock('subject-access-handover:'.hash('sha256', $export), 15)->block(10, fn () => self::record($key, $id, $export, $on, $method));
    }

    /** @param  'student_id'|'learner_id'  $key */
    private static function record(string $key, string $id, string $export, string $on, string $method): void
    {
        $entry = collect(self::for($key, $id))->firstWhere('id', $export);
        if ($entry === null) {
            throw ValidationException::withMessages(['export' => 'Diese Auskunft ist nicht mehr im Protokoll.']);
        }
        if ($entry['handed_over_on'] !== null) {
            throw ValidationException::withMessages(['export' => 'Die Übergabe ist schon bestätigt.']);
        }
        if ($on < $entry['created_on'] || $on > self::today()) {
            throw ValidationException::withMessages(['handed_over_on' => 'Das Datum liegt zwischen der Erstellung und heute.']);
        }
        SecurityLog::record(self::HANDED_OVER, Organization::id(), [
            $key => $id, 'export' => $export, 'reference' => $entry['reference'], 'handed_over_on' => $on, 'method' => $method,
        ]);
    }
}
