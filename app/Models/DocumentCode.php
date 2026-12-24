<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dokumentcode je Kind, Dokument und Stand (#199, Z5 aus #189, Auflagen 614–618): Code verschlüsselt, Suche über
 * code_hash (HMAC), Stand über state_hash (HMAC der Einträge). Wird nie geändert, nur angelegt und mit dem Kind bzw.
 * bei «nicht eintretend» gelöscht. Erzeugt von App\Transition\Form\DocumentCodes.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property string $document formular, rueckseite, ze1, ze2
 * @property string $state_hash
 * @property string $code verschlüsselt, kompakt (12 Zeichen)
 * @property string $code_hash
 * @property bool $may_show_social_security_number vor #446 vergebener Code: auf dem Blatt kann die AHV-Nummer stehen (Auflage 1350)
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TransitionStudent $student
 */
class DocumentCode extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $fillable = ['transition_student_id', 'document', 'state_hash', 'code', 'code_hash'];

    /** @var list<string> */
    protected $hidden = ['code', 'code_hash', 'state_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['code' => 'encrypted', 'may_show_social_security_number' => 'boolean'];
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
