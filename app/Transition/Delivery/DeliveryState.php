<?php

namespace App\Transition\Delivery;

use App\Models\MunicipalityDelivery;

/**
 * Stand der Klassenliste einer Primarschulgemeinde für die Übersicht «Schulgemeinde» (#632), genau einer je Gemeinde.
 * Text, Symbol und Farbe dazu stehen in `components/municipality-overview.tsx`.
 */
enum DeliveryState: string
{
    case NotInvited = 'not_invited';
    case Invited = 'invited';
    case InProgress = 'in_progress';
    case Submitted = 'submitted';
    case Overdue = 'overdue';

    /**
     * `$imported`: Die Sek hat für die Gemeinde eine Liste übernommen; das zählt wie in den Schritten des Assistenten
     * (`DeliveryCounts`) als geliefert, solange die Gemeinde nicht selbst daran arbeitet.
     */
    public static function for(?MunicipalityDelivery $delivery, bool $imported): self
    {
        if ($delivery?->delivered_at === null && $imported) {
            return self::Submitted;
        }
        if ($delivery === null) {
            return self::NotInvited;
        }
        if ($delivery->ended_at !== null) {
            // mit dem Abschluss beendet (#510): ohne Liste braucht es eine neue Einladung
            return $delivery->delivered_at !== null ? self::Submitted : self::NotInvited;
        }
        if ($delivery->completed_at !== null || ($delivery->delivered_at !== null && $delivery->isExpired())) {
            return self::Submitted;
        }
        if ($delivery->due_on->copy()->endOfDay()->isPast()) {
            return self::Overdue;
        }

        return $delivery->delivered_at !== null ? self::InProgress : self::Invited;
    }
}
