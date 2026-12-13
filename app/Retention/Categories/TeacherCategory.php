<?php

namespace App\Retention\Categories;

use App\Models\AccessLink;
use App\Models\SignatureSignee;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\TransitionTeacher;
use App\Retention\Holds;
use App\Retention\RetentionDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Klassenlehrpersonen der Primarschule (transition_teachers, Story 22-9, A7, Auflage 964): Stichtag + 3 Monate. Mit der
 * Lehrperson gehen über den Fremdschlüssel die Zuordnung zur Klasse und ihre Zugangslinks samt Einmalcodes; der
 * Verweis im Vermerk «PDF per E-Mail» (parent_mail_requests) wird leer. Die Historie mit alten Adressen entfernt
 * HistoryRetention 30 Tage nach der Löschung (Auflage 146).
 *
 * Zurückgestellt: Rekurs-Sperre eines Kindes ihrer Klassen (Auflage 915); «andere Frist» (Auflage 962), solange
 * Unterzeichnende der digitalen Unterschrift (signature_signees, SET NULL – der Nachweis verlöre die Person) auf sie
 * verweisen, einer ihrer Links noch gilt oder Versandprotokoll bzw. Unterschriftsauftrag auf einen ihrer Links verweist
 * (CASCADE bzw. SET NULL). Gezählt: Lehrpersonen.
 *
 * @extends RecordCategory<TransitionTeacher>
 */
final class TeacherCategory extends RecordCategory
{
    public function key(): string
    {
        return 'teachers';
    }

    protected function due(TransitionRound $round): CarbonImmutable
    {
        return RetentionDates::teachersDue($round);
    }

    protected function candidates(TransitionRound $round, CarbonImmutable $asOf): Builder
    {
        return TransitionTeacher::query()->where('transition_round_id', $round->id);
    }

    protected function hold(Model $record, TransitionRound $round, CarbonImmutable $asOf): ?string
    {
        $classes = TransitionClassTeacher::query()->where('transition_teacher_id', $record->id)->select('transition_class_id');
        $students = TransitionStudent::query()->whereIn('transition_class_id', $classes)->pluck('id');
        foreach ($students as $studentId) {
            if (Holds::appealPending((string) $studentId, $asOf)) {
                return 'appeal';
            }
        }
        if (SignatureSignee::query()->where('transition_teacher_id', $record->id)->exists()) {
            return 'dependency';
        }
        $links = AccessLink::query()->where('transition_teacher_id', $record->id);
        if ((clone $links)->whereNull('revoked_at')->where('expires_at', '>', $asOf)->exists()) {
            return 'dependency';
        }

        return AccessLinkCategory::referenced(array_values(array_map('strval', $links->pluck('id')->all()))) ? 'dependency' : null;
    }
}
