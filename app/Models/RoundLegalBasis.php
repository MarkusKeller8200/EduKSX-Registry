<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Legal\LegalBases;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Freigabe der Rechtsgrundlagen für eine Einschulung ab einem Tag (#832, U156), mit einer Kopie des Wortlauts. Geschrieben und zurückgenommen
 * wird nur über LegalBases; eine geltende oder frühere Freigabe ändert sich nie.
 *
 * @phpstan-import-type Content from LegalBases
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $source eduksx oder own
 * @property int|null $edition Nummer der Fassung von EduKSX (resources/legal)
 * @property string $label
 * @property Content $content
 * @property Carbon $checked_on Tag der fachlichen Prüfung, nie der Tag des Drucks
 * @property Carbon $valid_from
 * @property string|null $released_by_id
 * @property Carbon $released_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User|null $releasedBy
 */
class RoundLegalBasis extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    protected $table = 'round_legal_bases';

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'source', 'edition', 'label', 'content', 'checked_on', 'valid_from', 'released_by_id', 'released_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['content' => 'array', 'edition' => 'integer', 'checked_on' => 'date', 'valid_from' => 'date', 'released_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by_id');
    }

    /** Wortlaut, der schon auf dem mitgelieferten Formular steht? */
    public function printedOnForm(): bool
    {
        return $this->source === LegalBases::EDUKSX && $this->edition === LegalBases::BUNDLED;
    }
}
