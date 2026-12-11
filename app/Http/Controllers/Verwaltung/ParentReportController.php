<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\ParentReportItem;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Transition\Parents\Reports\ParentReports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Meldungen der Eltern zu den Personalien einer Einschulung (#225, Paket E2, Entscheid F3): das Sekretariat übernimmt
 * oder verwirft je Feld bzw. alle eines Kindes. Recht `parent_reports.write` (Sekretariat, Administration, Auflage 742),
 * nur mit eingeschaltetem Elternzugang (Route, sonst 404). Gezeigt werden nur offene Meldungen mit dem bisherigen und
 * dem gemeldeten Wert; entschiedene nur als Zahl (Wert geleert).
 */
class ParentReportController extends Controller
{
    public function index(TransitionRound $round): Response
    {
        $items = ParentReportItem::query()->where('transition_round_id', $round->id)
            ->where('status', ParentReportItem::OPEN)
            ->with(['student.transitionClass', 'guardian'])->orderBy('created_at')->get();
        $students = $items->groupBy('transition_student_id')->map(function ($group): array {
            /** @var ParentReportItem $first */
            $first = $group->first();
            $student = $first->student;

            return [
                'id' => $student->id,
                'class_name' => $student->transitionClass->name ?? '–',
                'name' => trim($student->family_name.' '.$student->given_name),
                // Kind zuerst, dann die Person, dann eine neue zweite Person (Name zuerst); je Ziel in der Reihenfolge der Felder
                'items' => $group->sortBy(fn (ParentReportItem $item): string => array_search($item->target, array_keys(ParentReports::TARGET_LABELS), true)
                    .'|'.str_pad((string) array_search($item->field, array_keys(ParentReports::fields($item->target)), true), 2, '0', STR_PAD_LEFT))
                    ->map(fn (ParentReportItem $item): array => [
                        'id' => $item->id,
                        'target' => $item->target,
                        'target_label' => $item->target === ParentReports::GUARDIAN && $item->guardian !== null
                            ? trim(($item->guardian->first_name ?? '').' '.$item->guardian->last_name)
                            : ParentReports::TARGET_LABELS[$item->target],
                        'field_label' => ParentReports::fields($item->target)[$item->field] ?? $item->field,
                        'current' => ParentReports::currentValue($item),
                        'reported' => ParentReports::display($item->field, $item->new_value),
                        'reported_on' => $item->created_at?->copy()->setTimezone('Europe/Zurich')->toDateString(),
                    ])->values()->all(),
            ];
        })->sortBy(fn (array $s): string => $s['class_name'].'|'.$s['name'])->values()->all();

        return Inertia::render('verwaltung/runden/elternmeldungen', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value],
            'students' => $students,
            'decided' => ParentReportItem::query()->where('transition_round_id', $round->id)->where('status', '<>', ParentReportItem::OPEN)->count(),
            'retention_days' => ParentReports::RETENTION_DAYS,
        ]);
    }

    public function accept(Request $request, ParentReportItem $item, ParentReports $reports): RedirectResponse
    {
        $reports->accept($item, self::user($request));

        return back()->with('status', 'Übernommen. Die Personalien sind geändert.');
    }

    public function reject(Request $request, ParentReportItem $item, ParentReports $reports): RedirectResponse
    {
        $reports->reject($item, self::user($request));

        return back()->with('status', 'Verworfen. Die Personalien bleiben unverändert.');
    }

    public function acceptAll(Request $request, TransitionStudent $student, ParentReports $reports): RedirectResponse
    {
        $count = $reports->acceptAll($student, self::user($request));

        return back()->with('status', $count === 1 ? '1 Meldung übernommen.' : "{$count} Meldungen übernommen.");
    }

    private static function user(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
    }
}
