<?php

namespace Database\Factories;

use App\Models\TransitionForm;
use App\Models\TransitionStudent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundenes Formular der Sekundarschule (ohne Rückseite; Zustand withSpecialNeeds()).
 *
 * @extends Factory<TransitionForm>
 */
class TransitionFormFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_student_id' => TransitionStudent::factory(),
            'is_registered_gymnasium' => false,
            'is_registered_private_school' => false,
            'remarks' => 'Erfundene Bemerkung zum Formular.',
        ];
    }

    public function withSpecialNeeds(): static
    {
        return $this->state([
            // Zusatzformular erforderlich (Z7, #202)
            'special_needs_required' => true,
            'disadvantage_compensation' => true,
            'disadvantage_compensation_note' => 'Erfundener Nachteilsausgleich: mehr Zeit bei Prüfungen.',
            'special_attention' => false,
            'records_access_status' => 'signed',
        ]);
    }
}
