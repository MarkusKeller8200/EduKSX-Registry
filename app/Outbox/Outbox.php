<?php

namespace App\Outbox;

use App\Models\CareerEvent;
use App\Models\Learner;
use App\Models\OutboxEvent;
use Illuminate\Support\Facades\DB;

/**
 * Ereignisse registry.<objekt>.<verb> in die Outbox schreiben (#82). Immer innerhalb der Transaktion der Änderung
 * aufrufen, damit Änderung und Ereignis gemeinsam gelingen oder scheitern. `data` trägt nur IDs (Auflage 216): keine
 * Art des Ereignisses, keine Stufe, Abteilung oder Massnahme; Abnehmer holen Einzelheiten mit Recht über die API.
 * Sonderpädagogische Massnahmen (#83) werden nie gemeldet.
 */
final class Outbox
{
    public const TYPES = [
        'registry.learner.enrolled',
        'registry.learner.updated',
        'registry.career_event.created',
        'registry.career_event.updated',
        'registry.career_event.deleted',
    ];

    /** Erlaubte Schlüssel in `data` (Auflage 216). */
    public const DATA_KEYS = ['organization_id', 'learner_id', 'learner_platform_id', 'career_event_id'];

    public static function learner(string $type, Learner $learner): OutboxEvent
    {
        return self::record($type, $learner, null);
    }

    public static function careerEvent(string $type, Learner $learner, CareerEvent $event): OutboxEvent
    {
        return self::record($type, $learner, $event->id);
    }

    private static function record(string $type, Learner $learner, ?string $eventId): OutboxEvent
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Unbekannter Ereignistyp «{$type}».");
        }
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Outbox nur innerhalb der Transaktion der Änderung schreiben.');
        }
        $data = array_filter([
            'organization_id' => $learner->organization_id,
            'learner_id' => $learner->id,
            'learner_platform_id' => $learner->platform_id,
            'career_event_id' => $eventId,
        ], fn (?string $value): bool => $value !== null);

        $now = now();

        return OutboxEvent::query()->create([
            'organization_id' => $learner->organization_id,
            'type' => $type,
            'subject_id' => $learner->id,
            'payload' => json_encode($data, JSON_THROW_ON_ERROR),
            'occurred_at' => $now,
            'next_attempt_at' => $now,
        ]);
    }
}
