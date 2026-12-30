<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Access\HouseSight;
use App\Http\Controllers\Controller;
use App\Models\AccessLink;
use App\Models\EmailDispatch;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Models\User;
use App\Standards\Standards;
use App\Statistics\SmallCounts;
use App\Transition\CurrentRound;
use App\Transition\Form\Templates\FormCatalog;
use App\Transition\Form\Templates\StandardForms;
use App\Transition\ImportStatus;
use App\Transition\Legal\LegalBases;
use App\Transition\MunicipalityCounts;
use EduKSX\Core\Module;
use EduKSX\Core\Platform\Health;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Übersicht der Administration (#39, Story A2, KONZEPT-ADMIN AD10): nur lesend und **nur Zahlen** – aktuelle Einschulung mit
 * Status und Fristen, Klassen und Kinder je Gemeinde sowie offene Importe, gesperrte Zugänge und fehlgeschlagene Mails
 * **der aktuellen Einschulung**; Systemzustand nur mit Recht `system.read` (Schulleitung sieht ihn nicht). Keine Namen von Kindern oder Lehrpersonen, keine Angaben der Kategorien K2–K4 und keine daraus
 * abgeleiteten Zählungen (Auflage 89, U15). Kinderzahlen nach der Kleinzahlregel (#55, «< 5», Total «–»). Kein Leseprotokoll nötig, weil keine Personendaten gezeigt werden.
 */
class OverviewController extends Controller
{
    public function __invoke(): Response
    {
        // Zahlen zu Klassen und Kindern nur mit Fachrecht: Technik und Benutzerverwaltung sehen sie nicht (#322, Auflage 1330)
        $visible = AccountRights::granted(request()->user(), 'transition_rounds.read');
        $round = $visible ? CurrentRound::find() : null;
        /** @var User $user */
        $user = request()->user();
        // Schulleitung: nur Kinder, die sie auch einzeln sieht, und keine Zahlen zu Importen (#439 H4)
        $sight = HouseScope::sight($user, 'administration.access', 'transition_rounds.read');

        return Inertia::render('admin/uebersicht', [
            'rounds_visible' => $visible,
            'round' => $round !== null ? $this->roundProps($round) : null,
            ...$this->countsByMunicipality($round, $sight),
            'counts' => $round !== null && ! $sight->limited() ? $this->counts($round) : null,
            'standard_news' => AccountRights::granted($user, 'settings.write') ? app(Standards::class)->countNews() : 0,
            // neue Fassung der Rechtsgrundlagen für die laufende Einschulung (#832)
            'legal_news' => AccountRights::granted($user, 'transition_rounds.open_close') && ($legalRound = CurrentRound::find()) !== null && LegalBases::news($legalRound) !== null,
            'form_news' => AccountRights::granted($user, 'settings.write') && AccountRights::granted($user, 'transition_rounds.write') ? StandardForms::countNews(array_values(FormCatalog::inUse())) : 0,
            'system' => AccountRights::granted(request()->user(), 'system.read') ? $this->system() : null,
        ]);
    }

    /** @return array{open_imports: int, locked_access_links: int, failed_mails: int} nur aktuelle Einschulung */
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

    /** @return array<string, mixed> */
    private function roundProps(TransitionRound $round): array
    {
        $date = fn (?Carbon $value): ?string => $value?->toDateString();

        return [
            'name' => $round->name,
            'school_year' => $round->schoolYearLabel(),
            'school_year_long' => $round->schoolYearLabel('lang'),
            'status' => $round->status->value,
            'status_label' => $round->statusLabel(),
            'deadlines' => [
                ['label' => 'Einteilungsgesuche bis', 'date' => $date($round->placement_requests_due_on)],
                ['label' => 'Zuteilungsentscheid 1 bis', 'date' => $date($round->submission_due_on)],
                ['label' => 'Zuteilungsentscheid 2 bis', 'date' => $date($round->second_submission_due_on)],
                ['label' => 'Zugänge gültig bis', 'date' => $date($round->links_valid_until_on)],
            ],
        ];
    }

    /**
     * Anzahl Klassen und Kinder je Gemeinde (K1, nur Zahlen) mit Totalen. Alle Gemeinden erscheinen, auch ohne Klassen.
     * Kinder sind Personen: Kleinzahlregel (#55) mit sekundär unterdrücktem Total; Klassen sind keine Personen.
     *
     * @return array{municipalities: list<array{name: string, classes_count: int, students_count: int|array{suppressed: string}}>, totals: array{classes: int, students: int|array{suppressed: string}}|null}
     */
    private function countsByMunicipality(?TransitionRound $round, HouseSight $sight): array
    {
        if ($round === null) {
            return ['municipalities' => [], 'totals' => null];
        }
        ['classes' => $classes, 'students' => $students] = MunicipalityCounts::forRound($round, $sight);

        $municipalities = SendingMunicipality::query()->orderBy('sort_order')->orderBy('name')->get();
        $classCounts = [];
        $studentCounts = [];
        foreach ($municipalities as $index => $municipality) {
            $classCounts[$index] = $classes[$municipality->id] ?? 0;
            $studentCounts[$index] = $students[$municipality->id] ?? 0;
        }
        $studentColumn = SmallCounts::column($studentCounts);

        $rows = [];
        foreach ($municipalities as $index => $municipality) {
            $rows[] = [
                'name' => $municipality->name,
                'classes_count' => $classCounts[$index],
                'students_count' => $studentColumn['cells'][$index],
            ];
        }

        return [
            'municipalities' => $rows,
            'totals' => $rows === [] ? null : ['classes' => array_sum($classCounts), 'students' => $studentColumn['total']],
        ];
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
