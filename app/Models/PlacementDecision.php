<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Transition\ParentConsent;
use App\Transition\Parents\Preinfo\ParentPreinformation;
use App\Transition\Process\ConversationMode;
use App\Transition\Provisional\ProvisionalPlacements;
use Database\Factories\PlacementDecisionFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Zuteilungsentscheid nach VSA-Vorlage, ZE1 und ZE2 in einer Tabelle (`stage` 1/2, U8); Stufe 3 = Entscheid der
 * Schulpflege der Sekundarstufe mit Rekurs (#66, U29, U38; nur über App\Transition\Process\BoardDecisionService). Abteilung, Elternerklärung und
 * Gesprächsbemerkung verschlüsselt (B6, Auflage 12); Werte prüfen die Enums Division und ParentConsent. Lesen nur mit
 * Leseprotokoll (App\Transition\ReadLog). Erfassung folgt in Teil B.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $transition_student_id
 * @property int $stage
 * @property string $status
 * @property string|null $division
 * @property string|null $parent_division Abteilungswunsch der Eltern beim ZE1 «nicht einverstanden» (#214), verschlüsselt
 * @property array<string, string>|null $levels Anforderungsstufe je Niveaufach, z. B. ['mathematics' => 'II'] (#124)
 * @property string|null $decided_place
 * @property string|null $conversation_place
 * @property string|null $parents_declared_place
 * @property Carbon|null $conversation_held_on
 * @property string|null $guardians_present
 * @property string|null $conversation_remark
 * @property string|null $file_note Aktennotiz zum Zweitgespräch (#325, U68), verschlüsselt, höchstens 1000 Zeichen
 * @property string|null $parent_consent
 * @property Carbon|null $parents_declared_on
 * @property Carbon|null $decided_on
 * @property string|null $school_head_name
 * @property string|null $secondary_teacher_name
 * @property string|null $school_head_email ZE2 über Deepsign (E3), verschlüsselt
 * @property string|null $secondary_teacher_email ZE2 über Deepsign (E3), verschlüsselt
 * @property Carbon|null $submitted_at
 * @property Carbon|null $signed_form_received_on
 * @property string|null $conversation_mode ZE1: in_person, waived (#879) oder früher correspondence (U35)
 * @property Carbon|null $referred_on Stufe 3: an die Schulpflege überwiesen
 * @property string|null $referral_responsible Stufe 3: wer überwiesen hat, primary_head oder on_behalf (#829)
 * @property Carbon|null $referral_recorded_at Stufe 3: wann die Überweisung erfasst wurde (#829)
 * @property Carbon|null $hearing_held_on Stufe 3: Anhörung durchgeführt (#706), nur das Datum
 * @property string|null $hearing_absence Stufe 3: Entscheid ohne Anhörung, waived oder not_attended (#830)
 * @property Carbon|null $notified_on Stufe 3: Entscheid eröffnet
 * @property string|null $decision_reference Stufe 3: Geschäftsnummer, verschlüsselt (Auflage 195)
 * @property Carbon|null $appeal_filed_on Rekurs eingereicht
 * @property Carbon|null $appeal_decided_on Rekurs entschieden
 * @property string|null $appeal_outcome confirmed oder changed, verschlüsselt (Auflage 196)
 * @property string|null $appeal_division neue Abteilung bei «changed», verschlüsselt (Auflage 196)
 * @property array<string, string>|null $appeal_levels neue Anforderungsstufen bei «changed» (#124), verschlüsselt
 * @property string|null $appeal_reference Geschäftsnummer des Rekurses, verschlüsselt (Auflage 195)
 * @property int $lock_version
 */
class PlacementDecision extends Model
{
    /** @use HasFactory<PlacementDecisionFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = [
        'transition_student_id', 'stage', 'status', 'division', 'levels', 'decided_place', 'conversation_held_on', 'conversation_place',
        'conversation_remark', 'file_note', 'parent_consent', 'parents_declared_on', 'parents_declared_place', 'decided_on',
        'school_head_name', 'secondary_teacher_name', 'school_head_email', 'secondary_teacher_email', 'conversation_mode',
        'parent_division', 'guardians_present',
    ];

    /**
     * Abteilungswunsch der Eltern (#214, Auflage 672): nie in Arrays/JSON (Export, API, Historie nur «changed»). Ebenso die
     * Anwesenheit am Gespräch (#831, Auflage 2244).
     *
     * @var list<string>
     */
    protected $hidden = ['parent_division', 'guardians_present'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'lock_version' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'stage' => 'integer',
            'division' => 'encrypted',
            // Abteilungswunsch der Eltern beim ZE1 ohne Einigung (#214), verschlüsselt wie die Abteilung
            'parent_division' => 'encrypted',
            // Anforderungsstufen je Niveaufach (#124), verschlüsselt wie die Abteilung
            'levels' => 'encrypted:array',
            'conversation_held_on' => 'date',
            'conversation_remark' => 'encrypted',
            'file_note' => 'encrypted',
            'parent_consent' => 'encrypted',
            'parents_declared_on' => 'date',
            'decided_on' => 'date',
            'school_head_email' => 'encrypted',
            'secondary_teacher_email' => 'encrypted',
            'submitted_at' => 'datetime',
            'signed_form_received_on' => 'date',
            'referred_on' => 'date',
            'referral_recorded_at' => 'datetime',
            'hearing_held_on' => 'date',
            'notified_on' => 'date',
            'decision_reference' => 'encrypted',
            'appeal_filed_on' => 'date',
            'appeal_decided_on' => 'date',
            'appeal_outcome' => 'encrypted',
            'appeal_division' => 'encrypted',
            // neue Anforderungsstufen je Niveaufach bei «geändert» (#124)
            'appeal_levels' => 'encrypted:array',
            'appeal_reference' => 'encrypted',
            'lock_version' => 'integer',
        ];
    }

    /**
     * Abteilungswunsch der Eltern nur beim ZE1 mit «nicht einverstanden» (#214, Auflage 673): sonst beim Speichern
     * geleert, gleich wer speichert (KLP, Verwaltung, API).
     */
    protected static function booted(): void
    {
        static::saving(function (PlacementDecision $decision): void {
            if ($decision->stage !== 1 || $decision->parent_consent !== ParentConsent::Disagreed->value) {
                $decision->parent_division = null;
            }
            // Anwesenheit nur zu den Gesprächen ZE1 und ZE2, nie ohne Gespräch (#831, Auflage 2243)
            if (! in_array($decision->stage, [1, 2], true) || in_array($decision->conversation_mode, ConversationMode::WITHOUT_TALK, true)) {
                $decision->guardians_present = null;
            }
        });
        // Vorinformation der Eltern (#228, Auflage 743, O9): gelöscht, sobald der ZE1 mit der Erklärung der Eltern
        // erfasst ist – gleich auf welchem Weg (Formular, Unterschrift vor Ort, Verwaltung). Wächter: parent_consent
        // nie am Modell vorbei schreiben (Query-Builder update/insert), sonst bleibt die Vorinformation stehen
        // (ParentPreinformationTest::test_ze1_nur_ueber_eloquent_geschrieben).
        static::saved(function (PlacementDecision $decision): void {
            if ($decision->stage === 1 && $decision->parent_consent !== null) {
                ParentPreinformation::forgetStudent($decision->transition_student_id);
            }
            // Provisorische Zuteilung der KLP (#288, Auflage 1103): gelöscht, sobald der ZE1 eine Abteilung hat
            if ($decision->stage === 1 && $decision->division !== null) {
                ProvisionalPlacements::forgetStudent($decision->transition_student_id);
            }
        });
    }

    /** @return BelongsTo<TransitionStudent, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(TransitionStudent::class, 'transition_student_id');
    }
}
