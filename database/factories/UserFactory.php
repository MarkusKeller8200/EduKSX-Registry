<?php

namespace Database\Factories;

use App\Models\User;
use EduKSX\Core\Auth\RecoveryCodes;
use EduKSX\Core\Auth\Totp;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Erfundene Konten der Verwaltung (nur Tests und Entwicklung).
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    public const PASSWORD = 'Ein-langes-Testpasswort-2026';

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => self::PASSWORD,
            'role' => 'admin',
        ];
    }

    public function role(string $role): static
    {
        return $this->state(['role' => $role]);
    }

    /** Zusatzrolle «Auskunft» (#23, Auflage 949) zugewiesen. */
    public function subjectAccess(): static
    {
        return $this->state(fn (): array => ['subject_access_at' => now()]);
    }

    /** Zweiter Faktor eingerichtet und bestätigt. */
    public function withTwoFactor(): static
    {
        return $this->state(fn (): array => [
            'two_factor_secret' => Totp::secret(),
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => RecoveryCodes::generate()['hashes'],
        ]);
    }
}
