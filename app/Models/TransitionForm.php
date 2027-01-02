<?php

namespace App\Models;

use App\Casts\SpecialNeedsEncrypted;
use App\Models\Concerns\BelongsToOrganization;
use App\Transition\Form\ReviewCause;
use Database\Factories\TransitionFormFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Formular der Sekundarschule je Kind (1:1): Anmeldung Gymnasium/Privatschule (U16), Bemerkungen, Rückseite (K4, eigener
 * Schlüssel) und Bestätigungen. Bemerkungen höchstens 500 Zeichen (Auflage 46).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property bool $is_registered_gymnasium
 * @property bool $is_registered_private_school
 * @property bool $is_registered_sport_school Anmeldung Sportschule (#324, U67)
 * @property bool $has_attachments «Weitere Beilagen vorhanden» auf dem ZE1 V8 (#825, Auflage 2190), für jede Art Beilage
 * @property string|null $remarks
 * @property string|null $remarks_signed_place
 * @property Carbon|null $remarks_signed_on
 * @property bool|null $disadvantage_compensation
 * @property string|null $disadvantage_compensation_note
 * @property bool|null $special_attention
 * @property string|null $special_attention_note
 * @property bool $special_needs_required Zusatzformular (Rückseite) erforderlich (Z7, #202, U47); schon das ist K4 (Auflage 632)
 * @property Carbon|null $special_needs_completed_at
 * @property Carbon|null $special_needs_teacher_signed_on
 * @property Carbon|null $parents_confirmed_completeness_on
 * @property string|null $records_access_status Wert von RecordsAccessStatus (verschlüsselt)
 * @property string|null $records_access_acknowledged_on Datum JJJJ-MM-TT (verschlüsselt)
 * @property Carbon|null $paper_signature_confirmed_at Rückseite auf Papier unterschrieben (#16)
 * @property Carbon|null $form_paper_confirmed_at Formular auf Papier unterschrieben (Z5, Papier zuordnen)
 * @property Carbon|null $submitted_at
 * @property Carbon|null $reopened_at zuletzt durch die Verwaltung wieder geöffnet (#19)
 * @property string|null $reopen_reason früherer Freitext (verschlüsselt, seit #86 nicht mehr geschrieben, leer)
 * @property string|null $reopen_reason_category Grund des Wiederöffnens, Wert von ReopenReason (#86)
 * @property Carbon|null $preliminary_talk_on Gespräch voraussichtliche Zuteilung (#66, U34), nur Detailansicht
 * @property Carbon|null $preliminary_talk_planned_on geplantes Datum des Standortgesprächs (#744, U103), nur Klassenlehrperson
 * @property Carbon|null $preliminary_talk_shared_at Freigabe des geplanten Datums für den Elternzugang (#744)
 * @property string|null $preliminary_talk_guardian_id Person, mit der das geplante Datum vereinbart ist (#1080)
 * @property bool $preliminary_talk_restricted bei geschützten Kontaktangaben nur für diese Person sichtbar, auch nach dem Ende des Schutzes (#1080)
 * @property Carbon|null $talk_notice_at Mail mit dem Datum an die Sek ausgelöst (#744), ohne die gewählte Lehrperson
 * @property Carbon|null $talk_notice_for Datum, das diese Mail nannte
 * @property Carbon|null $reviewed_at von der Sek-Verwaltung geprüft (#113); beim Wiederöffnen geleert
 * @property string|null $reviewed_by_id prüfende Person (#113)
 * @property ReviewCause|null $review_cause Anlass der erneuten Prüfung (#691); leer beim ersten Prüfen und nach der Prüfung
 * @property Carbon|null $data_checked_at Vermerk «Mit den Eltern geprüft» (#193, Auflage 602): nur der Zeitpunkt
 * @property int $lock_version
 */
class TransitionForm extends Model
{
    /** @use HasFactory<TransitionFormFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    public const REMARKS_MAX = 500;

    /** Spalten der Rückseite (K4, read_special_needs). */
    public const SPECIAL_NEEDS_COLUMNS = [
        'disadvantage_compensation', 'disadvantage_compensation_note', 'special_attention', 'special_attention_note',
        'special_needs_completed_at', 'special_needs_teacher_signed_on', 'parents_confirmed_completeness_on',
        'records_access_status', 'records_access_acknowledged_on',
    ];

    /** @var list<string> */
    protected $fillable = [
        'transition_student_id', 'is_registered_gymnasium', 'is_registered_private_school', 'is_registered_sport_school', 'has_attachments', 'remarks',
        'remarks_signed_place', 'remarks_signed_on', 'disadvantage_compensation', 'disadvantage_compensation_note',
        'special_attention', 'special_attention_note', 'special_needs_teacher_signed_on',
        'parents_confirmed_completeness_on', 'records_access_status', 'records_access_acknowledged_on',
        'preliminary_talk_on',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['is_registered_gymnasium' => false, 'is_registered_private_school' => false, 'is_registered_sport_school' => false, 'has_attachments' => false, 'special_needs_required' => false, 'preliminary_talk_restricted' => false, 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_registered_gymnasium' => 'boolean',
            'is_registered_private_school' => 'boolean',
            'is_registered_sport_school' => 'boolean',
            'has_attachments' => 'boolean',
            'remarks' => 'encrypted',
            'remarks_signed_on' => 'date',
            'disadvantage_compensation' => SpecialNeedsEncrypted::class.':bool',
            'disadvantage_compensation_note' => SpecialNeedsEncrypted::class,
            'special_attention' => SpecialNeedsEncrypted::class.':bool',
            'special_attention_note' => SpecialNeedsEncrypted::class,
            'special_needs_required' => 'boolean',
            'special_needs_completed_at' => 'datetime',
            'special_needs_teacher_signed_on' => 'date',
            'parents_confirmed_completeness_on' => 'date',
            'records_access_status' => SpecialNeedsEncrypted::class,
            'records_access_acknowledged_on' => SpecialNeedsEncrypted::class,
            'paper_signature_confirmed_at' => 'datetime',
            'form_paper_confirmed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'reopened_at' => 'datetime',
            'reopen_reason' => 'encrypted',
            'preliminary_talk_on' => 'date',
            'preliminary_talk_planned_on' => 'date',
            'preliminary_talk_shared_at' => 'datetime',
            'preliminary_talk_restricted' => 'boolean',
            'talk_notice_at' => 'datetime',
            'talk_notice_for' => 'date',
            'reviewed_at' => 'datetime',
            'review_cause' => ReviewCause::class,
            'data_checked_at' => 'datetime',
            'lock_version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // ohne geplantes Datum auch keine Person dazu (#1080), gleich wer es leert
        static::saving(function (TransitionForm $form): void {
            if ($form->preliminary_talk_planned_on === null) {
                $form->forceFill(['preliminary_talk_guardian_id' => null, 'preliminary_talk_restricted' => false]);
            }
        });
    }

    /** @return BelongsTo<TransitionGuardian, $this> */
    public function talkGuardian(): BelongsTo
    {
        return $this->belongsTo(TransitionGuardian::class, 'preliminary_talk_guardian_id');
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
