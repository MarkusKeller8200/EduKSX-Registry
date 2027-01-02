<?php

namespace App\Transition\Access;

use App\Models\MunicipalityDelivery;
use App\Models\TransitionRound;
use App\Models\TransitionScope;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Delivery\MunicipalityDeliveries;
use App\Transition\Manual\ManualEntry;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;

/**
 * Austritt einer Lehrperson, gemeldet von der Leitung der abgebenden Schulgemeinde (#1045, KONZEPT-IDENT UT12, IA17): Jeder Zugang dieser
 * Einschulung endet hier sofort, bei EduKSX-Ident mit dem nächsten Lauf, wiederholt bis zur Bestätigung. In der Anfrage geht nichts an Ident,
 * und die Antwort ist immer dieselbe: Die Leitung erfährt nie, ob ein Zugang bestand (Auflage 2655). Aufheben kann nur die Schulverwaltung;
 * Beendetes lebt dabei nicht auf.
 */
final class TransitionDepartures
{
    public const REPORTED = 'Austritt gemeldet. Allfällige Zugänge sind gesperrt.';

    public const BLOCKED = 'Für diese Person ist ein Austritt gemeldet. Die Schulverwaltung kann ihn unter «Vorgeschlagene Zugänge» aufheben.';

    public static function report(User $user, MunicipalityDelivery $delivery, string $teacherId): void
    {
        DB::transaction(function () use ($user, $delivery, $teacherId): void {
            // exklusiv wie beim Übernehmen eines Zugangs und beim Link: Gleichzeitiges entsteht davor und endet hier, oder danach und wird abgewiesen
            $round = TransitionRound::query()->whereKey($delivery->transition_round_id)->lockForUpdate()->first();
            $locked = MunicipalityDelivery::query()->whereKey($delivery->id)->lockForUpdate()->first();
            if ($round === null || $locked === null || ! $locked->grants($user) || MunicipalityDeliveries::municipalityOf($user)?->id !== $locked->sending_municipality_id
                || TransitionAccesses::lead($user, $round->id, $locked->sending_municipality_id) === null) {
                abort(404);
            }
            $teacher = ManualEntry::teachers($locked)->whereKey($teacherId)->lockForUpdate()->firstOrFail();
            $scope = TransitionScope::query()->where('transition_round_id', $round->id)->where('state', TransitionScope::OPEN)->lockForUpdate()->firstOrFail();
            if ($teacher->departed_at === null) {
                $teacher->forceFill(['departed_at' => now()])->save();
            }
            TransitionAccesses::departed($scope, $teacher->id);
            SecurityLog::record('transition_access.departure_reported', Organization::id(), ['teacher_id' => $teacher->id, 'round_id' => $round->id]);
        });
    }

    /** Irrtum: Danach sind wieder Vorschläge und Links möglich. */
    public static function lift(TransitionTeacher $teacher): void
    {
        DB::transaction(function () use ($teacher): void {
            TransitionRound::query()->whereKey($teacher->transition_round_id)->lockForUpdate()->first();
            $locked = TransitionTeacher::query()->whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            if ($locked->departed_at !== null) {
                $locked->forceFill(['departed_at' => null])->save();
                SecurityLog::record('transition_access.departure_lifted', Organization::id(), ['teacher_id' => $locked->id, 'round_id' => $locked->transition_round_id]);
            }
        });
    }

    public static function isReported(string $teacherId): bool
    {
        return TransitionTeacher::query()->whereKey($teacherId)->whereNotNull('departed_at')->exists();
    }
}
