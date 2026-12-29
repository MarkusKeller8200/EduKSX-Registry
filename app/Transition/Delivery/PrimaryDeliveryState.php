<?php

namespace App\Transition\Delivery;

use App\Models\MunicipalityDelivery;
use App\Transition\Deadline;

/**
 * Stand der Datenlieferung, wie ihn die Schulverwaltung der Primarschulgemeinde sieht (#903), genau einer je Einschulung.
 * Anders als {@see DeliveryState} (Sicht der Sekundarschule) unterscheidet er, was als Nächstes zu tun ist. Text, Symbol
 * und Farbe dazu stehen in `components/primary-delivery.tsx`.
 */
enum PrimaryDeliveryState: string
{
    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Incomplete = 'incomplete';
    case Overdue = 'overdue';
    case Completed = 'completed';
    /** Frist samt Nachfrist vorbei, nie selbst abgeschlossen: geschlossen */
    case Expired = 'expired';

    /**
     * `$incomplete`: eintretende Lernende mit fehlenden Angaben; `$importOpen`: Die Gemeinde hat einen Import angefangen und
     * noch nicht übernommen.
     */
    public static function of(MunicipalityDelivery $delivery, int $incomplete, bool $importOpen = false): self
    {
        return match (true) {
            $delivery->completed_at !== null && ! $delivery->completed_automatically => self::Completed,
            $delivery->isClosed() => self::Expired,
            Deadline::passed($delivery->due_on) => self::Overdue,
            $delivery->delivered_at !== null => $incomplete > 0 ? self::Incomplete : self::InProgress,
            default => $importOpen ? self::InProgress : self::NotStarted,
        };
    }
}
