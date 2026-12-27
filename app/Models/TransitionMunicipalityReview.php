<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Assistant\MunicipalityReviewService;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Prüfquittung «Klassen und Klassenlehrpersonen geprüft» je Einschulung und Primarschulgemeinde (#112, Plan P1 E5).
 * Ob sie noch gilt, berechnet {@see MunicipalityReviewService} (Import oder Adressänderung
 * danach oder anderer Klassenbestand als `classes_signature` = «veraltet»). Zurücknehmen löscht die Zeile.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $sending_municipality_id
 * @property Carbon $reviewed_at
 * @property string|null $reviewed_by_id
 * @property string $classes_signature Prüfsumme des Klassenbestands beim Quittieren (nur IDs und Klassennamen)
 * @property array<string, mixed>|null $classes_snapshot Prüfstand für «was hat sich geändert» (#690), siehe ReviewSnapshot
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $reviewer
 */
class TransitionMunicipalityReview extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'sending_municipality_id', 'reviewed_at', 'reviewed_by_id', 'classes_signature', 'classes_snapshot'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'classes_snapshot' => 'array',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }
}
