<?php

namespace App\Http\Controllers\Verwaltung;

use App\Access\HouseScope;
use App\Career\LearnerHouses;
use App\Http\Controllers\Controller;
use App\Models\CareerClassAssignment;
use App\Models\Learner;
use App\Models\User;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Schulhaus einer Person der Schullaufbahn von Hand zuordnen und korrigieren (#805); nie eine Schulleitung. */
class CareerHouseController extends Controller
{
    public function store(Request $request, Learner $learner): RedirectResponse
    {
        $user = $this->authorizeAssign($request);
        $data = $this->validated($request);
        try {
            LearnerHouses::assign($learner, $data['house_id'], $data['starts_on'], $user);
        } catch (StaleModel|UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['starts_on' => 'Die Angaben wurden inzwischen geändert. Bitte die Seite neu laden.']);
        }

        return redirect()->route('verwaltung.schullaufbahn.show', $learner)->with('status', 'Schulhaus zugeordnet.');
    }

    public function update(Request $request, Learner $learner, CareerClassAssignment $assignment): RedirectResponse
    {
        $user = $this->authorizeAssign($request);
        abort_unless($assignment->learner_id === $learner->id, 404);
        $data = $this->validated($request);
        try {
            LearnerHouses::correct($learner, $assignment, $request->input('lock_version'), $data['house_id'], $data['starts_on'], $user);
        } catch (StaleModel) {
            throw ValidationException::withMessages(['lock_version' => 'Der Eintrag wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }

        return redirect()->route('verwaltung.schullaufbahn.show', $learner)->with('status', 'Schulhaus korrigiert.');
    }

    private function authorizeAssign(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_if(HouseScope::single(), 404);
        abort_unless(LearnerHouses::mayAssign($user), 403, 'Das Schulhaus ordnet nur die Schulverwaltung zu.');

        return $user;
    }

    /** @return array{house_id: string, starts_on: string} */
    private function validated(Request $request): array
    {
        /** @var array{house_id: string, starts_on: string} */
        return $request->validate([
            'house_id' => ['required', 'uuid'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-08-01', 'before:2100-01-01'],
        ], ['house_id.required' => 'Bitte ein Schulhaus wählen.', 'starts_on.required' => 'Bitte den Beginn angeben.']);
    }
}
