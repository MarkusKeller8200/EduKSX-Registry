<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Schulleitung eines Primarschulhauses in einer Einschulung (#596, Auflage 1595): Kontakt für Einladungen zu Gesprächen,
 * freiwillig. Kein Konto, kein Zugang; die Adresse erweitert keine Berechtigung und keine Domain. Einziger Versand: die
 * knappe Mitteilung zum Zweitgespräch (#703, Auflagen 1917 und 1918, App\Transition\Process\PrimarySchoolHeads).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $sending_school_id
 * @property string $given_name
 * @property string $family_name
 * @property string $email
 * @property string $email_normalized
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SendingSchoolHead extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'sending_school_id', 'given_name', 'family_name', 'email'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    protected static function booted(): void
    {
        static::saving(function (SendingSchoolHead $head): void {
            $head->email_normalized = TransitionTeacher::normalizeEmail($head->email);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lock_version' => 'integer'];
    }
}
