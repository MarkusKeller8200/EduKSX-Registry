<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Übertritt, wie ihn EduKSX-Ident kennt (KONZEPT-IDENT UT2, UT3, #510): zufällige Kennung, Schuljahr der Aufnahme, Zustand und fortlaufende
 * Nummer. Geschrieben nur über App\Transition\TransitionScopes, TransitionReporting und TransitionDelivery. Ohne Änderungshistorie, damit Kennungen nicht länger bleiben als nötig.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $transition_round_id
 * @property string $reference Kennung für Ident, nie die interne ID (diese enthält die Erstellzeit)
 * @property int $school_year_start
 * @property string $state «open» oder «closed» (endgültig)
 * @property int $sequence
 * @property Carbon|null $closed_at erster Abschluss
 * @property Carbon|null $reported_at erster Versuch einer Meldung; leer: Ident kennt den Übertritt nicht
 * @property int|null $confirmed_sequence zuletzt von Ident bestätigte Nummer
 * @property Carbon|null $confirmed_at
 * @property array{sending_organizations: list<string>, classes: list<string>}|null $final_report letzter Stand beim Abschluss, nur Kennungen
 * @property int $attempts erfolglose Versuche seit der letzten Bestätigung
 * @property Carbon|null $next_attempt_at
 * @property string|null $last_error Ursache aus IdentTransitionClient::ERRORS
 * @property Carbon|null $access_checked_at letzter Abgleich der Zugänge mit Ident (App\Transition\Access\TransitionCodes)
 * @property string|null $access_error Ursache aus IdentAccessClient::ERRORS
 * @property int $access_unknown Zuweisungen, die nur Ident kennt
 * @property-read TransitionRound|null $round
 */
class TransitionScope extends Model
{
    use BelongsToOrganization, HasUuids;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['school_year_start' => 'integer', 'sequence' => 'integer', 'closed_at' => 'datetime',
            'reported_at' => 'datetime', 'confirmed_sequence' => 'integer', 'confirmed_at' => 'datetime', 'final_report' => 'array',
            'attempts' => 'integer', 'next_attempt_at' => 'datetime', 'access_checked_at' => 'datetime', 'access_unknown' => 'integer'];
    }

    /** Hat Ident genau diesen Stand bestätigt? */
    public function isConfirmed(): bool
    {
        return $this->confirmed_sequence === $this->sequence;
    }

    /** @return BelongsTo<TransitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }

    /** @return HasMany<TransitionScopeMunicipality, $this> */
    public function municipalities(): HasMany
    {
        return $this->hasMany(TransitionScopeMunicipality::class);
    }

    /** @return HasMany<TransitionScopeClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(TransitionScopeClass::class);
    }
}
