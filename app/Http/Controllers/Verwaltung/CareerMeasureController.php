<?php

namespace App\Http\Controllers\Verwaltung;

use App\Career\MeasureReadLog;
use App\Http\Controllers\Controller;
use App\Models\CareerMeasure;
use App\Models\Learner;
use App\Transition\MeasureType;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Sonderpädagogische Massnahmen in der Schullaufbahn (#83): erfassen, korrigieren und löschen mit
 * career_measures.write (Schulleitung, SHP). Anzeige in CareerController::show nur mit career_measures.read.
 * Jede Änderung im Sicherheitsprotokoll (Auflage 221), Werte nie in Meldungen oder Protokollen.
 */
class CareerMeasureController extends Controller
{
    public function store(Request $request, Learner $learner): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($learner, $data, $request): void {
            $measure = new CareerMeasure($data + ['recorded_by_id' => $request->user()?->getAuthIdentifier()]);
            $measure->learner_id = $learner->id;
            $measure->save();
            MeasureReadLog::written('created', $learner->id, $measure->id);
        });

        return redirect()->route('verwaltung.schullaufbahn.show', $learner)->with('status', 'Massnahme erfasst.');
    }

    public function update(Request $request, Learner $learner, CareerMeasure $measure): RedirectResponse
    {
        $this->assertBelongs($learner, $measure);
        $data = $this->validated($request);
        try {
            DB::transaction(function () use ($learner, $measure, $data, $request): void {
                $measure->refresh()->assertLockVersion($request->input('lock_version'));
                $measure->fill($data);
                if ($measure->isDirty()) {
                    $measure->save();
                    MeasureReadLog::written('updated', $learner->id, $measure->id);
                }
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Massnahme wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }

        return redirect()->route('verwaltung.schullaufbahn.show', $learner)->with('status', 'Massnahme gespeichert.');
    }

    public function destroy(Request $request, Learner $learner, CareerMeasure $measure): RedirectResponse
    {
        $this->assertBelongs($learner, $measure);
        try {
            DB::transaction(function () use ($learner, $measure, $request): void {
                $measure->refresh()->assertLockVersion($request->input('lock_version'));
                $measure->delete();
                MeasureReadLog::written('deleted', $learner->id, $measure->id);
            });
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Die Massnahme wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }

        return redirect()->route('verwaltung.schullaufbahn.show', $learner)->with('status', 'Massnahme gelöscht.');
    }

    /** @return array<string, string|null> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'measure_type' => ['required', Rule::enum(MeasureType::class)],
            'detail' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'before:2100-01-01'],
        ], [
            'detail.max' => 'Höchstens 500 Zeichen.',
        ]);
        $ends = $data['ends_on'] ?? null;
        if ($ends !== null && (string) $ends < (string) $data['starts_on']) {
            throw ValidationException::withMessages(['ends_on' => 'Das Ende liegt vor dem Beginn.']);
        }
        $detail = trim((string) ($data['detail'] ?? ''));

        return [
            'measure_type' => (string) $data['measure_type'],
            'detail' => $detail !== '' ? $detail : null,
            'starts_on' => (string) $data['starts_on'],
            'ends_on' => $ends !== null ? (string) $ends : null,
        ];
    }

    private function assertBelongs(Learner $learner, CareerMeasure $measure): void
    {
        abort_unless($measure->learner_id === $learner->id, 404);
    }
}
