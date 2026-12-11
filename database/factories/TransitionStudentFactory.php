<?php

namespace Database\Factories;

use App\Models\TransitionClass;
use App\Models\TransitionStudent;
use EduKSX\Core\Data\SocialSecurityNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundenes Kind mit Personalien (U13). AHV-Nummer nur mit Zustand withSocialSecurityNumber(), immer mit absichtlich
 * falscher Prüfziffer (Auflage 39; gültige nur aus erfundener Basis, Auflage 466).
 *
 * @extends Factory<TransitionStudent>
 */
class TransitionStudentFactory extends Factory
{
    public function definition(): array
    {
        return [
            // zuerst die Klasse: die Runde folgt aus ihr
            'transition_class_id' => TransitionClass::factory(),
            'transition_round_id' => /** @param array<string, mixed> $attributes */ fn (array $attributes): string => TransitionClass::query()->findOrFail((string) $attributes['transition_class_id'])->transition_round_id,
            'family_name' => fake()->lastName(),
            'given_name' => fake()->firstName(),
            'born_on' => fake()->dateTimeBetween('2014-01-01', '2015-12-31')->format('Y-m-d'),
            'nationality_code' => 'CH',
            'first_language_code' => 'de',
            'street_address' => fake()->streetAddress(),
            'postal_code' => fake()->postcode(),
            'locality' => fake()->city(),
            'phone' => fake()->phoneNumber(),
        ];
    }

    /** Erfundene AHV-Nummer mit falscher Prüfziffer (nie eine gültige Nummer in Testdaten). */
    public function withSocialSecurityNumber(): static
    {
        return $this->state(fn (): array => ['social_security_number' => self::invalidSocialSecurityNumber()]);
    }

    public static function invalidSocialSecurityNumber(): string
    {
        do {
            $digits = '756'.str_pad((string) fake()->numberBetween(0, 999999999), 9, '0', STR_PAD_LEFT);
            $digits .= (string) fake()->numberBetween(0, 9);
        } while (SocialSecurityNumber::isValid($digits));

        return (string) SocialSecurityNumber::format($digits);
    }
}
