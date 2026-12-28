<?php

namespace App\Transition;

use App\Models\TransitionRound;
use App\Signature\SignatureWorkflow;
use App\Transition\Access\InvitationService;
use App\Transition\Calendar\CalendarFeed;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\Parents\Info\ClassParentInfos;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Parents\Reports\ParentReports;
use App\Transition\Parents\Second\PersonInvitations;
use App\Transition\Parents\Slots\ConversationSlots;
use App\Transition\Parents\Slots\ConversationWaivers;
use App\Transition\Provisional\ProvisionalPlacements;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;

/**
 * Einschulung abschliessen (H2, #21): alle Zugänge enden, Elternfunktionen werden gelöscht, danach ist alles nur noch lesbar. Von Hand oder
 * selbsttätig 30 Tage nach dem Wiederöffnen (#510, Entscheid 24.12.2026).
 */
final class RoundClosing
{
    public function __construct(
        private readonly InvitationService $invitations,
        private readonly SignatureWorkflow $signatures,
    ) {}

    /** In einer Transaktion: Abschluss und Eintrag gemeinsam oder gar nicht (Auflage 1508). */
    public function close(TransitionRound $round, bool $automatic = false): void
    {
        DB::transaction(function () use ($round, $automatic): void {
            $round->forceFill(['status' => RoundStatus::Closed->value, 'closed_at' => now()])->save();

            // Elternzugänge und Elternfunktionen (#224–#228, Auflagen 741, 743, 744): mit dem Abschluss gelöscht
            $reports = ParentReports::forgetRound($round);
            PersonInvitations::forgetRound($round);
            ConversationSlots::forgetRound($round);
            ParentPreinformation::forgetRound($round);
            // provisorische Zuteilung der KLP (#288, Auflage 1103)
            ProvisionalPlacements::forgetRound($round);
            // Freigaben der Gemeinden und Übertritt für EduKSX-Ident (#510, UT8): enden endgültig
            $deliveries = MunicipalityDeliveries::endRound($round);
            TransitionScopes::close($round);
            // Kalender-Abos der Lehrpersonen (#290, Auflage 1142)
            CalendarFeed::forgetRound($round);
            // Elterninfo der Klassen und Verzichte (#291, #294, Auflagen 1122, 1132)
            ClassParentInfos::forgetRound($round);
            ConversationWaivers::forgetRound($round);
            // laufende digitale Unterschriften (#513, Auflage 1519); fertig unterschriebene bleiben
            $this->signatures->endRound($round, 'round_closed', $automatic ? Actor::system() : null);

            SecurityLog::record('round.closed', $round->organization_id, [
                'round_id' => $round->id, 'automatic' => $automatic, 'revoked_links' => $this->invitations->revokeRound($round),
                'ended_deliveries' => $deliveries,
                'deleted_parent_accesses' => ParentAccessService::forgetRound($round), 'deleted_parent_reports' => $reports,
            ], actor: $automatic ? Actor::system() : null);
        });
    }

    /** Wiedergeöffnete Einschulungen nach Ablauf von 30 Tagen schliessen; gibt die Anzahl zurück. */
    public function closeExpired(): int
    {
        $closed = 0;
        foreach (TransitionRound::query()->where('status', RoundStatus::Open->value)->whereNotNull('reopened_at')->pluck('id') as $id) {
            $closed += DB::transaction(function () use ($id): int {
                $round = TransitionRound::query()->whereKey($id)->lockForUpdate()->first();
                if ($round === null || ! $round->isReopened() || ! $round->reopeningExpired()) {
                    return 0;
                }
                $this->close($round, automatic: true);

                return 1;
            });
        }

        return $closed;
    }
}
