<?php

namespace App\Http\Controllers\Verwaltung;

use App\Http\Controllers\Controller;
use App\Models\ParentAccess;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Transition\Parents\Access\ParentAccessService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Elternzugänge einer Einschulung für die Verwaltung (#224 E1c, O7): Stand je Zugang, Entsperren (nur die Verwaltung)
 * und Widerrufen. Recht parent_access.write (Sekretariat, Administration; Auflage 742), Aktionen mit frischem zweitem
 * Faktor (Route). Need-to-know: Klasse, Name des Kindes und der Person, Stand – keine Adresse, keine Hashes.
 */
class ParentAccessController extends Controller
{
    public function index(TransitionRound $round): Response
    {
        $students = TransitionStudent::query()->where('transition_round_id', $round->id)->select('id');
        $accesses = ParentAccess::query()->whereIn('transition_student_id', $students)
            ->with(['guardian', 'student.transitionClass'])->get()
            ->sortBy(fn (ParentAccess $a): string => ($a->student->transitionClass->name ?? '').'|'.$a->student->family_name.'|'.$a->student->given_name.'|'.$a->guardian->position)
            ->values();

        return Inertia::render('verwaltung/runden/elternzugaenge', [
            'round' => ['id' => $round->id, 'name' => $round->name, 'status' => $round->status->value],
            'accesses' => $accesses->map(fn (ParentAccess $access): array => [
                'id' => $access->id,
                'class_name' => $access->student->transitionClass->name ?? '–',
                'student' => trim($access->student->family_name.' '.$access->student->given_name),
                'person' => trim(($access->guardian->first_name ?? '').' '.$access->guardian->last_name),
                'position' => $access->guardian->position,
                'failed_attempts' => $access->failed_attempts,
                'revoked' => $access->revoked_at !== null,
            ] + ParentAccessService::status($access, $access->guardian))->all(),
        ]);
    }

    public function unlock(ParentAccess $access, ParentAccessService $accesses): RedirectResponse
    {
        $accesses->unlock($access);

        return back()->with('status', 'Zugang entsperrt.');
    }

    public function revoke(ParentAccess $access, ParentAccessService $accesses): RedirectResponse
    {
        $accesses->revoke($access);

        return back()->with('status', 'Zugang widerrufen. Link und Code gelten nicht mehr.');
    }
}
