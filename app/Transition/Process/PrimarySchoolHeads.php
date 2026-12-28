<?php

namespace App\Transition\Process;

use App\Access\AccountAdministration;
use App\Models\SendingMunicipality;
use App\Models\SendingSchool;
use App\Models\SendingSchoolHead;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Access\TeacherEmailDomains;
use Illuminate\Database\Eloquent\Collection;

/**
 * Schulleitungen der Primarschulhäuser (#596) als Empfänger:innen der Mitteilung zum Zweitgespräch (#703, Auflage 1918):
 * nur zum Schulhaus und zur Einschulung des Kindes, nur mit einer Adresse aus den Domains der Schulgemeinde (nie
 * Freemail), nie bei archivierter Schulgemeinde.
 */
final class PrimarySchoolHeads
{
    /** @return Collection<int, SendingSchoolHead> anschreibbare Schulleitungen des Kindes */
    public static function reachable(TransitionStudent $student): Collection
    {
        $school = $student->transitionClass?->sending_school_id;
        if ($school === null) {
            /** @var Collection<int, SendingSchoolHead> $none */
            $none = new Collection;

            return $none;
        }
        $municipality = SendingSchool::query()->inOrganization($student->organization_id)->with('municipality')->find($school)?->municipality;

        return SendingSchoolHead::query()->inOrganization($student->organization_id)
            ->where('transition_round_id', $student->transition_round_id)->where('sending_school_id', $school)
            ->orderBy('family_name')->orderBy('given_name')->get()
            ->filter(fn (SendingSchoolHead $head): bool => self::allows($head, $municipality))->values();
    }

    /**
     * Anzeige in Planung und Anfragen: nur Name und ob eine Mitteilung möglich ist, nie die Adresse (Auflage 1913).
     *
     * @return array<string, list<array{name: string, reachable: bool}>> Primarschulhaus → Schulleitungen
     */
    public static function ofRound(TransitionRound $round): array
    {
        $heads = SendingSchoolHead::query()->where('transition_round_id', $round->id)
            ->orderBy('family_name')->orderBy('given_name')->get();
        $schools = SendingSchool::query()->with('municipality')->whereIn('id', $heads->pluck('sending_school_id')->unique())->get()->keyBy('id');
        $rows = [];
        foreach ($heads as $head) {
            $rows[$head->sending_school_id][] = [
                'name' => $head->given_name.' '.$head->family_name,
                'reachable' => self::allows($head, $schools->get($head->sending_school_id)?->municipality),
            ];
        }

        return $rows;
    }

    /** @return list<string> Domains der Schulgemeinde des Kindes; leer, wenn sie archiviert ist */
    public static function domains(TransitionStudent $student): array
    {
        $municipality = SendingMunicipality::query()->inOrganization($student->organization_id)->find($student->sending_municipality_id);

        return $municipality !== null && $municipality->archived_at === null ? TeacherEmailDomains::own($municipality) : [];
    }

    /** Adresse der Schulleitung zu Zweitgespräch und Anhörung: immer jene der Primarschule des Kindes (#735, Auflage 638) */
    public static function allowsEmail(TransitionStudent $student, string $email): bool
    {
        return TeacherEmailDomains::matches($email, self::domains($student));
    }

    /**
     * Adresse der Schulleitung im ZE2, auch für die digitale Unterschrift (#735, Auflage 1984): aus den Domains der
     * Schulgemeinde. Ist dort noch keine erfasst, genügt, dass sie weder zur Sek noch zu einem Freemail-Anbieter gehört;
     * sonst könnte die Klassenlehrperson das Formular nicht abschliessen.
     */
    public static function allowsSecondTalk(TransitionStudent $student, string $email): bool
    {
        $domains = self::domains($student);

        return $domains !== []
            ? TeacherEmailDomains::matches($email, $domains)
            : ! SecondTalkPlanning::allowsSecondaryEmail($email)
                && ! in_array(TeacherEmailDomains::domain($email), AccountAdministration::FREEMAIL_DOMAINS, true);
    }

    private static function allows(SendingSchoolHead $head, ?SendingMunicipality $municipality): bool
    {
        return $municipality !== null && $municipality->archived_at === null
            && TeacherEmailDomains::matches($head->email, TeacherEmailDomains::own($municipality));
    }
}
