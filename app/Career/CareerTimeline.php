<?php

namespace App\Career;

/**
 * Regeln für die Reihenfolge der Ereignisse einer Person (#32): Die Laufbahn beginnt mit einem Eintritt; nach einem
 * Austritt folgt höchstens ein neuer Eintritt (Wiedereintritt); ein Eintritt ist nur möglich, solange die Person nicht
 * schon eingetreten ist. Ereignisse am selben Tag gelten in der Reihenfolge ihrer Erfassung.
 */
final class CareerTimeline
{
    /**
     * @param  list<array{type: CareerEventType, occurred_on: string, order: string}>  $events
     * @return string|null Fehlermeldung oder null
     */
    public static function problem(array $events): ?string
    {
        usort($events, fn (array $a, array $b): int => [$a['occurred_on'], $a['order']] <=> [$b['occurred_on'], $b['order']]);

        $enrolled = false;
        foreach ($events as $event) {
            $type = $event['type'];
            if ($type === CareerEventType::Entry) {
                if ($enrolled) {
                    return 'Die Person ist zu diesem Datum schon eingetreten. Ein neuer Eintritt ist erst nach einem Austritt möglich.';
                }
                $enrolled = true;

                continue;
            }
            if (! $enrolled) {
                return 'Zu diesem Datum ist die Person nicht eingetreten. Zuerst einen Eintritt erfassen (bzw. das Datum prüfen).';
            }
            if ($type === CareerEventType::Exit) {
                $enrolled = false;
            }
        }

        return null;
    }
}
