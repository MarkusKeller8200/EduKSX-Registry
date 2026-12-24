<?php

namespace App\Models;

use App\Access\AccountRights;
use App\Access\RoleModel;
use App\Models\Concerns\BelongsToOrganization;
use App\Retention\RetentionDates;
use App\Transition\TransitionScopes;
use Carbon\CarbonImmutable;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Lieferauftrag an die Schulverwaltung einer Primarschulgemeinde für eine Einschulung (#111, Schritte 2 und 3 des
 * Assistenten #110): Frist, eingeladene Person, letzte Erinnerung, letzte Lieferung. Ohne Personendaten ausser
 * Konto-IDs (Auflage 256); gelöscht mit der Einschulung.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $sending_municipality_id
 * @property Carbon $due_on
 * @property Carbon $invited_at
 * @property string|null $invited_by_id
 * @property string|null $invited_user_id
 * @property Carbon|null $last_reminded_at
 * @property Carbon|null $delivered_at
 * @property string|null $delivered_by_id
 * @property string|null $import_run_id
 * @property Carbon|null $completed_at Lieferung abgeschlossen (#159 Teil B); ein neuer Import setzt zurück
 * @property string|null $completed_by_id
 * @property bool $completed_automatically nach Ablauf der Frist selbsttätig geschlossen (RS9)
 * @property Carbon|null $ended_at Freigabe mit dem Abschluss der Einschulung beendet (#510); nur eine neue Einladung hebt das auf
 * @property int $lock_version
 * @property-read TransitionRound $round
 * @property-read SendingMunicipality $municipality
 * @property-read User|null $invitedUser
 */
class MunicipalityDelivery extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** Tage nach dem Liefertermin, bis die Lieferung selbsttätig schliesst (Entscheid 23.12.2026, Plan 322 O2). */
    public const OPEN_DAYS = 30;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'sending_municipality_id', 'due_on', 'invited_at', 'invited_by_id', 'invited_user_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0, 'completed_automatically' => false];

    protected static function booted(): void
    {
        // neue abgebende Gemeinde im Übertritt für EduKSX-Ident (#510, UT2)
        static::created(fn (MunicipalityDelivery $delivery) => TransitionScopes::sync($delivery->transition_round_id));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'due_on' => 'date',
            'invited_at' => 'datetime',
            'last_reminded_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
            'completed_automatically' => 'boolean',
            'ended_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }

    /** @return BelongsTo<SendingMunicipality, $this> */
    public function municipality(): BelongsTo
    {
        return $this->belongsTo(SendingMunicipality::class, 'sending_municipality_id');
    }

    /** @return BelongsTo<User, $this> */
    public function invitedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_user_id');
    }

    /**
     * Ende der Frist (DB-Standard RS9, Auflage 1421): 30 Tage nach dem Liefertermin, spätestens am Stichtag der Einschulung.
     * Danach ist die Lieferung ohne weiteres Zutun geschlossen.
     */
    public function closesAt(): CarbonImmutable
    {
        $due = CarbonImmutable::parse($this->due_on->toDateString(), RetentionDates::TIMEZONE)->addDays(self::OPEN_DAYS + 1);
        $cutoff = RetentionDates::cutoff($this->round);

        return $cutoff->lessThan($due) ? $cutoff : $due;
    }

    public function isExpired(): bool
    {
        return now()->greaterThanOrEqualTo($this->closesAt());
    }

    /** Abgeschlossen oder nach Ablauf der Frist geschlossen: Die Primarverwaltung sieht und ändert nichts mehr. */
    public function isClosed(): bool
    {
        return $this->completed_at !== null || $this->isExpired();
    }

    /**
     * Darf diese Person die Lieferung sehen und bearbeiten (KONZEPT-IDENT UT8, #510)? Nach dem Wiederöffnen nur die neu eingeladene Person
     * selbst und nie über Rollen aus EduKSX-Ident, dort bleibt der Übertritt abgeschlossen. Solche Rollen gelten auch sonst nur für den
     * Übertritt, den sie nennen. Die Gemeinde prüft MunicipalityDeliveries.
     */
    public function grants(User $user): bool
    {
        return $this->ended_at === null && $this->round->isAccessible()
            && (! $this->round->isReopened() || ($this->invited_user_id === $user->id && ! AccountRights::managedInIdent($user)))
            && RoleModel::reachesRound($user, 'primary_deliveries.write', $this->round->id);
    }

    public function isOverdue(): bool
    {
        return $this->delivered_at === null && $this->due_on->copy()->endOfDay()->isPast();
    }
}
