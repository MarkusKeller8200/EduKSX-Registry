<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\ImportRun;
use App\Models\SendingMunicipality;
use App\Models\TransitionRound;
use App\Support\Organization;
use App\Support\SchoolYear;
use App\Transition\RoundStatus;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Einschulungen der Verwaltung Sek (Story B1, Bildschirme V1 und V2): anlegen, bearbeiten, Übersicht je Gemeinde.
 */
class TransitionRoundController extends Controller
{
    public function index(): Response
    {
        $rounds = TransitionRound::query()
            ->withCount(['classes', 'students'])
            ->orderByDesc('school_year_start')
            ->get()
            ->map(fn (TransitionRound $round): array => $this->roundProps($round) + [
                'classes_count' => (int) $round->getAttribute('classes_count'),
                'students_count' => (int) $round->getAttribute('students_count'),
            ])
            ->values()
            ->all();

        return Inertia::render('verwaltung/runden/index', [
            'rounds' => $rounds,
            // Kommendes Schuljahr nach Stichtag (#56): im Frühling 2027 ist das 2027/28, nicht 2028/29
            'nextSchoolYear' => SchoolYear::current() + 1,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $round = TransitionRound::query()->create($data + ['status' => RoundStatus::Draft->value]);

        return redirect()->route('verwaltung.runden.show', $round)->with('status', 'Einschulung angelegt.');
    }

    public function show(TransitionRound $round): Response
    {
        $municipalities = SendingMunicipality::query()->orderBy('name')->get()->map(function (SendingMunicipality $municipality) use ($round): array {
            $schoolIds = $municipality->schools()->pluck('id')->all();
            $classIds = $round->classes()->whereIn('sending_school_id', $schoolIds)->pluck('id')->all();

            return [
                'id' => $municipality->id,
                'name' => $municipality->name,
                'classes_count' => count($classIds),
                'students_count' => $round->students()->whereIn('transition_class_id', $classIds)->count(),
            ];
        })->values()->all();

        $imports = $round->importRuns()->with('municipality')->latest()->limit(20)->get()->map(fn (ImportRun $run): array => [
            'id' => $run->id,
            'municipality' => $run->municipality->name,
            'status' => $run->status->value,
            'created_at' => $run->created_at?->toIso8601String(),
            'row_count' => $run->row_count,
            'error_count' => $run->error_count,
            'duplicate_count' => $run->duplicate_count,
            'created_count' => $run->created_count,
        ])->values()->all();

        return Inertia::render('verwaltung/runden/show', [
            'round' => $this->roundProps($round) + ['lock_version' => $round->lock_version],
            'municipalities' => $municipalities,
            'imports' => $imports,
        ]);
    }

    public function update(Request $request, TransitionRound $round): RedirectResponse
    {
        $data = $this->validated($request, $round);
        $status = RoundStatus::from((string) $request->validate([
            'status' => ['required', Rule::enum(RoundStatus::class)],
        ])['status']);
        // Abschliessen und Wiederöffnen einer abgeschlossenen Einschulung nur mit transition_rounds.admin
        if (($status === RoundStatus::Closed || $round->status === RoundStatus::Closed) && $status !== $round->status) {
            Gate::authorize('transition_rounds.admin');
        }

        try {
            $round->assertLockVersion($request->input('lock_version'));
            $round->fill($data + ['status' => $status->value]);
            $round->closed_at = $status === RoundStatus::Closed ? ($round->closed_at ?? now()) : null;
            $round->save();
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Einschulung wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }

        return redirect()->route('verwaltung.runden.show', $round)->with('status', 'Einschulung gespeichert.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?TransitionRound $round = null): array
    {
        $data = $request->validate([
            'school_year_start' => [
                'required', 'integer', 'between:2000,2100',
                Rule::unique('transition_rounds', 'school_year_start')
                    ->where('organization_id', Organization::id())
                    ->ignore($round?->id),
            ],
            'name' => ['nullable', 'string', 'max:120'],
            'submission_due_on' => ['required', 'date_format:Y-m-d'],
            'second_submission_due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:submission_due_on'],
            'links_valid_until_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:submission_due_on'],
            'placement_requests_due_on' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'school_year_start.unique' => 'Für dieses Schuljahr gibt es schon eine Einschulung.',
            'second_submission_due_on.after_or_equal' => 'Die Frist ZE2 liegt nach der Frist ZE1.',
            'links_valid_until_on.after_or_equal' => 'Die Links gelten mindestens bis zur Frist ZE1.',
        ]);
        $year = (int) $data['school_year_start'];
        $name = trim((string) ($data['name'] ?? ''));

        return [
            'school_year_start' => $year,
            'name' => $name !== '' ? $name : TransitionRound::defaultName($year),
            'submission_due_on' => $data['submission_due_on'],
            'second_submission_due_on' => $data['second_submission_due_on'] ?? null,
            'links_valid_until_on' => $data['links_valid_until_on'],
            'placement_requests_due_on' => $data['placement_requests_due_on'] ?? null,
        ];
    }

    /** @return array<string, mixed> */
    private function roundProps(TransitionRound $round): array
    {
        return [
            'id' => $round->id,
            'name' => $round->name,
            'school_year_start' => $round->school_year_start,
            'school_year' => $round->schoolYearLabel(),
            'submission_due_on' => $round->submission_due_on->toDateString(),
            'second_submission_due_on' => $round->second_submission_due_on?->toDateString(),
            'links_valid_until_on' => $round->links_valid_until_on->toDateString(),
            'placement_requests_due_on' => $round->placement_requests_due_on?->toDateString(),
            'status' => $round->status->value,
            'status_label' => $round->status->label(),
        ];
    }
}
