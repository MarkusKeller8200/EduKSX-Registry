<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Access\GuestAccesses;
use App\Transition\Access\TransitionAccesses;
use Database\Factories\TransitionTeacherFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Klassenlehrperson der Primar je Einschulung (Übertrittsdaten, U5); ohne Konto, Zugang per Link und Einmalcode (U2).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_round_id
 * @property string|null $sending_municipality_id Gemeinde der LP (Import, Entscheid Markus 09.12. Nr. 4)
 * @property string $family_name
 * @property string $given_name
 * @property string|null $phone
 * @property string|null $note dienstliche Notiz der Primar (#180), verschlüsselt, nie in Ausgaben des Modells
 * @property string|null $calendar_feed_url Kalender-Abo der KLP (#290), geheim, verschlüsselt, nie in Ausgaben
 * @property string $email
 * @property string $email_normalized
 * @property string|null $platform_id
 * @property Carbon|null $departed_at Austritt gemeldet (#1045)
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class TransitionTeacher extends Model
{
    /** @use HasFactory<TransitionTeacherFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_round_id', 'sending_municipality_id', 'family_name', 'given_name', 'phone', 'email', 'note'];

    /** @var list<string> Notiz nie in Ausgaben des Modells, API oder Exporten (Auflage 505) */
    protected $hidden = ['note', 'calendar_feed_url'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 0];

    protected static function booted(): void
    {
        static::saving(function (TransitionTeacher $teacher): void {
            $teacher->email_normalized = self::normalizeEmail($teacher->email);
        });
        static::deleting(function (TransitionTeacher $teacher): void {
            TransitionAccesses::teacherDeleting($teacher->id);
            GuestAccesses::forgetMany(AccessLink::query()->where('transition_teacher_id', $teacher->id)->get());
        });
        // Mit der Adresse enden offene Vorschläge für einen Zugang über EduKSX-Ident, auf jedem Weg (#510, Detailplan Paket 6)
        static::updated(function (TransitionTeacher $teacher): void {
            if ($teacher->wasChanged('email')) {
                TransitionAccesses::emailChanged($teacher->id);
            }
        });
    }

    public static function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lock_version' => 'integer', 'departed_at' => 'datetime', 'note' => 'encrypted', 'calendar_feed_url' => 'encrypted'];
    }

    /** @return BelongsTo<TransitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(TransitionRound::class, 'transition_round_id');
    }
}
