<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\ImportStatus;
use App\Transition\RoundStatus;
use EduKSX\Core\Module;
use EduKSX\Core\Platform\Health;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übersicht der Administration (#39, Story A2, KONZEPT-ADMIN AD10): nur lesend und **nur Zahlen** – aktuelle Runde mit
 * Status und Fristen, Klassen und Kinder je Gemeinde sowie offene Importe, gesperrte Zugänge und fehlgeschlagene Mails
 * **der aktuellen Runde**; Systemzustand nur mit Recht `system.read` (Schulleitung sieht ihn nicht). Keine Namen von Kindern oder Lehrpersonen, keine Angaben der Kategorien K2–K4 und keine daraus
 * abgeleiteten Zählungen (Auflage 89, U15). Kein Leseprotokoll nötig, weil keine Personendaten gezeigt werden.
 */
class OverviewController extends Controller
{
    public function __invoke(): Response
    {
        $round = $this->currentRound();

        return Inertia::render('admin/uebersicht', [
            'round' => $round !== null ? $this->roundProps($round) : null,
            'municipalities' => $round !== null ? $this->countsByMunicipality($round) : [],
            'counts' => $round !== null ? $this->counts($round) : null,
            'system' => Gate::allows('system.read') ? $this->system() : null,
        ]);
    }

    /** @return array{open_imports: int, locked_access_links: int, failed_mails: int} nur aktuelle Runde */
    private function counts(TransitionRound $round): array
    {
        return [
            'open_imports' => ImportRun::query()
                ->where('transition_round_id', $round->id)
                ->whereIn('status', [ImportStatus::Mapping->value, ImportStatus::Preview->value])
                ->count(),
            'locked_access_links' => AccessLink::query()
                ->whereHas('transitionClass', fn ($query) => $query->where('transition_round_id', $round->id))
                ->whereNotNull('locked_at')
                ->whereNull('revoked_at')
                ->count(),
            'failed_mails' => EmailDispatch::query()
                ->where('transition_round_id', $round->id)
                ->where('status', 'failed')
                ->count(),
        ];
    }

    /** Laufende Runde: offen vor vorbereitet, jeweils das jüngste Schuljahr; sonst die jüngste Runde. */
    private function currentRound(): ?TransitionRound
    {
        foreach ([RoundStatus::Open, RoundStatus::Draft] as $status) {
            $round = TransitionRound::query()->where('status', $status->value)->orderByDesc('school_year_start')->first();
            if ($round !== null) {
                return $round;
            }
        }

        return TransitionRound::query()->orderByDesc('school_year_start')->first();
    }

    /** @return array<string, mixed> */
    private function roundProps(TransitionRound $round): array
    {
        $date = fn (?Carbon $value): ?string => $value?->toDateString();

        return [
            'name' => $round->name,
            'school_year' => $round->school_year_start.'/'.substr((string) ($round->school_year_start + 1), -2),
            'status' => $round->status->value,
            'status_label' => $round->status->label(),
            'deadlines' => [
                ['label' => 'Einteilungsgesuche bis', 'date' => $date($round->placement_requests_due_on)],
                ['label' => 'Zuteilungsentscheid 1 bis', 'date' => $date($round->submission_due_on)],
                ['label' => 'Zuteilungsentscheid 2 bis', 'date' => $date($round->second_submission_due_on)],
                ['label' => 'Zugänge gültig bis', 'date' => $date($round->links_valid_until_on)],
            ],
        ];
    }

    /**
     * Anzahl Klassen und Kinder je Gemeinde (K1, nur Zahlen). Alle Gemeinden erscheinen, auch ohne Klassen.
     *
     * @return array<int, array{name: string, classes_count: int, students_count: int}>
     */
    private function countsByMunicipality(TransitionRound $round): array
    {
        /** @var Collection<string, int|string> $classes */
        $classes = TransitionClass::query()
            ->where('transition_classes.transition_round_id', $round->id)
            ->join('sending_schools', 'sending_schools.id', '=', 'transition_classes.sending_school_id')
            ->groupBy('sending_schools.sending_municipality_id')
            ->selectRaw('sending_schools.sending_municipality_id as municipality_id, count(*) as aggregate')
            ->pluck('aggregate', 'municipality_id');

        /** @var Collection<string, int|string> $students */
        $students = TransitionStudent::query()
            ->where('transition_students.transition_round_id', $round->id)
            ->join('transition_classes', 'transition_classes.id', '=', 'transition_students.transition_class_id')
            ->join('sending_schools', 'sending_schools.id', '=', 'transition_classes.sending_school_id')
            ->groupBy('sending_schools.sending_municipality_id')
            ->selectRaw('sending_schools.sending_municipality_id as municipality_id, count(*) as aggregate')
            ->pluck('aggregate', 'municipality_id');

        return SendingMunicipality::query()->orderBy('name')->get()
            ->map(fn (SendingMunicipality $municipality): array => [
                'name' => $municipality->name,
                'classes_count' => (int) ($classes[$municipality->id] ?? 0),
                'students_count' => (int) ($students[$municipality->id] ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * Systemzustand aus /health (eduksx/core): nur Status je Prüfung, feste Texte, keine Hostnamen.
     *
     * @return array{status: string, version: string, checks: list<array{name: string, status: string}>}
     */
    private function system(): array
    {
        $report = Health::report();
        $checks = [];
        foreach ($report['checks'] as $name => $check) {
            $checks[] = ['name' => (string) $name, 'status' => (string) ($check['status'] ?? 'fail')];
        }

        return [
            'status' => $report['status'],
            'version' => Module::version(),
            'checks' => $checks,
        ];
    }
}
