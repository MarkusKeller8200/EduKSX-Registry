<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Access\GuestAccesses;
use App\Transition\Calendar\TeacherSubscriptions;
use Database\Factories\AccessLinkFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Persönlicher Zugang einer Klassenlehrperson zu ihrer Klasse (U2, Konzept §3; Versand in Teil B). Gespeichert wird
 * nur der SHA-256-Hash des Tokens; Codes, Sperre und Sitzung führt eduksx/core ({@see GuestAccesses}, #440).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_class_id
 * @property string $transition_teacher_id
 * @property string $token_hash
 * @property string|null $guest_access_id Zugang in eduksx/core; null = nur Sicht aus dem Testmodus
 * @property Carbon $expires_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $locked_at
 * @property int $failed_code_attempts
 * @property Carbon|null $last_used_at
 * @property int $lock_version
 * @property-read TransitionClass $transitionClass
 * @property-read TransitionTeacher $teacher
 */
class AccessLink extends Model
{
    /** @use HasFactory<AccessLinkFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['transition_class_id', 'transition_teacher_id', 'token_hash', 'expires_at', 'guest_access_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['failed_code_attempts' => 0, 'lock_version' => 0];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    /** Mit dem Widerruf endet auch das Kalenderabo (#677, Auflage 1812), auf jedem Weg: ersetzt, widerrufen, Abschluss. */
    protected static function booted(): void
    {
        static::updated(function (AccessLink $link): void {
            if ($link->wasChanged('revoked_at') && $link->revoked_at !== null) {
                TeacherSubscriptions::end($link);
                GuestAccesses::revoke($link->guest_access_id);
            }
        });
        static::deleting(function (AccessLink $link): void {
            // zuerst die Zeile der Registry, wie überall: sonst droht in PostgreSQL eine Verklemmung
            AccessLink::query()->whereKey($link->id)->lockForUpdate()->value('id');
            GuestAccesses::forget($link->guest_access_id);
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'sent_at' => 'datetime',
            'revoked_at' => 'datetime',
            'locked_at' => 'datetime',
            'last_used_at' => 'datetime',
            'failed_code_attempts' => 'integer',
            'lock_version' => 'integer',
        ];
    }

    /** @return BelongsTo<TransitionClass, $this> */
    public function transitionClass(): BelongsTo
    {
        return $this->belongsTo(TransitionClass::class, 'transition_class_id');
    }

    /** @return BelongsTo<TransitionTeacher, $this> */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(TransitionTeacher::class, 'transition_teacher_id');
    }
}
