<?php

namespace Database\Factories;

use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionTeacher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransitionClassTeacher>
 */
class TransitionClassTeacherFactory extends Factory
{
    public function definition(): array
    {
        return [
            'transition_class_id' => TransitionClass::factory(),
            // Lehrperson aus derselben Runde wie die Klasse
            'transition_teacher_id' => /** @param array<string, mixed> $attributes */ fn (array $attributes): string => TransitionTeacher::factory()->create([
                'transition_round_id' => TransitionClass::query()->findOrFail((string) $attributes['transition_class_id'])->transition_round_id,
            ])->id,
        ];
    }
}
