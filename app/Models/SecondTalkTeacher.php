<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\HashKey;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Lehrperson der Sekundarschule, die für Zweitgespräche zur Verfügung steht (#216, Entscheid U52): gemeldet durch die
 * Schulleitung der Sek je Einschulung (Recht second_talk_teachers.write), Auswahl in der ZE2-Planung. Befristete
 * Ausnahme zum Nichtziel «Stammdaten führt connect»: nur Name und dienstliche Adresse (Auflage 681). Adresse
 * verschlüsselt, eindeutig je Einschulung über einen HMAC (Auflage 682). Gelöscht Stichtag + 3 Monate (1628); ohne Bezug zu
 * Planungen (Auflage 684). Nur über App\Transition\Process\SecondTalkTeachers.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string $name
 * @property string $email verschlüsselt
 * @property string $email_hash
 * @property string|null $phone verschlüsselt, dienstlich, optional (#222)
 * @property string|null $availability Erreichbarkeit als Freitext, optional (#222, Auflage 705)
 * @property string|null $secondary_school_house_id Schulhaus der Sek, optional (#702)
 * @property string|null $divisions unterrichtete Abteilungen, z. B. «A,B», optional (#702)
 * @property bool $takes_first_class übernimmt nach den Sommerferien eine 1. Klasse: nicht wählbar (#702)
 * @property bool $joins_location_talks für Standortgespräche freigegeben (#744): die Klassenlehrperson darf ihr das Datum mailen
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionRound $round
 * @property-read SecondarySchoolHouse|null $house
 */
class SecondTalkTeacher extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const MAX_PHONE = 40;

    public const MAX_AVAILABILITY = 200;

    /** @var list<string> */
    protected $fillable = [];

    /** @var list<string> */
    protected $hidden = ['email', 'email_hash', 'phone'];

    /** @var array<string, mixed> */
    protected $attributes = ['takes_first_class' => false, 'joins_location_talks' => false, 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email' => 'encrypted',
            'phone' => 'encrypted',
            'takes_first_class' => 'boolean',
            'joins_location_talks' => 'boolean',
            'lock_version' => 'integer',
        ];
    }

    /** HMAC der Adresse für die Eindeutigkeit (Auflage 682), kleingeschrieben und ohne Leerraum. */
    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', 'second-talk-teacher|'.mb_strtolower(trim($email)), HashKey::get());
    }

    /** @return BelongsTo<TransitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }

    /** @return BelongsTo<SecondarySchoolHouse, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(SecondarySchoolHouse::class, 'secondary_school_house_id');
    }

    /** @return list<string> */
    public function divisionValues(): array
    {
        return $this->divisions === null ? [] : explode(',', $this->divisions);
    }
}
