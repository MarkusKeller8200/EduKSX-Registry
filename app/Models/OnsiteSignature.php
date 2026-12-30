<?php

namespace App\Models;

use App\Casts\SpecialNeedsEncrypted;
use App\Models\Concerns\BelongsToOrganization;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Carbon;

/**
 * Unterschrift vor Ort (#201, Paket Z4 aus #189, Entscheid U44, Auflagen 606–613): je Kind, Dokument und Person eine
 * Zeile mit dem Unterschriftsbild (PNG, neu kodiert, App\Signature\SignatureImage) oder dem eingetippten Namen
 * (Tastatur-Alternative). Beides verschlüsselt: Rückseite mit dem K4-Schlüssel (wie SpecialNeedsEncrypted), sonst mit
 * dem App-Schlüssel (Auflage 607). Inhalt nie in Ausgaben des Modells ($hidden); gesetzt und gelesen nur über
 * setImage()/setTypedName() bzw. imageBytes()/typedName(). Die Historie hält nur «changed» fest (Datenklasse S).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $document formular, ze1, ze2, rueckseite
 * @property string $signer_role guardian_1, guardian_2, teacher
 * @property string|null $image verschlüsselt (base64 des PNG)
 * @property string|null $typed_name verschlüsselt
 * @property Carbon $signed_at
 * @property bool $keep_sheet das fertig unterschriebene Blatt im Original aufbewahren (#833); false bei Unterschriften von vor diesem Update
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 */
class OnsiteSignature extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const SPECIAL_NEEDS_DOCUMENT = 'rueckseite';

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'document', 'signer_role'];

    /** @var list<string> */
    protected $hidden = ['image', 'typed_name'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'keep_sheet' => 'boolean',
            'lock_version' => 'integer',
        ];
    }

    /** Unterschriftsbild (bereits geprüft und neu kodiert) verschlüsselt setzen; der eingetippte Name entfällt. */
    public function setImage(string $png): void
    {
        $this->image = $this->encrypter()->encryptString(base64_encode($png));
        $this->typed_name = null;
    }

    /** Eingetippten Namen verschlüsselt setzen; ein Bild entfällt. */
    public function setTypedName(string $name): void
    {
        $this->typed_name = $this->encrypter()->encryptString($name);
        $this->image = null;
    }

    /** PNG-Bytes oder null (eingetippter Name). */
    public function imageBytes(): ?string
    {
        if ($this->image === null || $this->image === '') {
            return null;
        }
        $bytes = base64_decode($this->encrypter()->decryptString($this->image), true);

        return is_string($bytes) ? $bytes : null;
    }

    public function typedName(): ?string
    {
        return $this->typed_name === null || $this->typed_name === '' ? null : $this->encrypter()->decryptString($this->typed_name);
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }

    /** Rückseite (K4) mit eigenem Schlüssel, sonst App-Schlüssel (Auflage 607). */
    private function encrypter(): StringEncrypter
    {
        if ($this->document === self::SPECIAL_NEEDS_DOCUMENT) {
            return SpecialNeedsEncrypted::encrypter();
        }

        return app(Encrypter::class);
    }
}
