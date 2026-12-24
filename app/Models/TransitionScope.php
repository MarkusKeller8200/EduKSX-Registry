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
 * Nummer. Geschrieben nur über App\Transition\TransitionScopes. Ohne Änderungshistorie, damit Kennungen nicht länger bleiben als nötig.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $transition_round_id
 * @property string $reference Kennung für Ident, nie die interne ID (diese enthält die Erstellzeit)
 * @property int $school_year_start
 * @property string $state «open» oder «closed» (endgültig)
 * @property int $sequence
 * @property Carbon|null $closed_at erster Abschluss
 * @property Carbon|null $reporting_since wird seither an Ident gemeldet; leer = nie
 * @property int|null $confirmed_sequence zuletzt von Ident bestätigte Nummer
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
        return ['school_year_start' => 'integer', 'sequence' => 'integer', 'closed_at' => 'datetime', 'reporting_since' => 'datetime', 'confirmed_sequence' => 'integer'];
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
