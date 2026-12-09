<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Angaben zu einer Person der Schulverwaltung einer Primarschulgemeinde (#159 Teil A), 1:1 zum Konto. Vorname und
 * Name ergeben users.name («Vorname Name»). confirmed_at leer = «wartet auf Bestätigung» durch die Schulverwaltung Sek
 * (Konto gesperrt). Die Notiz bleibt in der eigenen Gemeinde: nie in Protokollen, Mails oder Sicherheitsereignissen
 * (Auflage 431).
 *
 * @property string $user_id
 * @property string $organization_id
 * @property string|null $given_name
 * @property string|null $family_name
 * @property string|null $function_title
 * @property string|null $contact_for
 * @property string|null $phone_direct
 * @property string|null $note
 * @property string|null $requested_by_id
 * @property Carbon|null $confirmed_at
 * @property string|null $confirmed_by_id
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property-read User $user
 */
class PrimaryOfficeProfile extends Model
{
    use BelongsToOrganization, OptimisticLocking, RecordsDataChanges;

    /** Felder, die die Primar-Verwaltung bearbeitet (nie E-Mail, Rolle oder Gemeinde; Auflage 432). */
    public const EDITABLE = ['given_name', 'family_name', 'function_title', 'contact_for', 'phone_direct', 'note'];

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $fillable = self::EDITABLE;

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
