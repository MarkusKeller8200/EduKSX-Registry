<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\SchoolYear;
use App\Transition\RoundStatus;
use Database\Factories\TransitionRoundFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Einschulung je Schuljahr, z. B. «Einschulung SJ 27/28» (Story B1). Alle Übertrittsdaten hängen an der Einschulung und werden mit ihr gelöscht.
 *
 * @property string $divisions geführte Abteilungen, z. B. «A,B,C» (#124)
 * @property string $level_subjects Niveaufächer, z. B. «mathematics,english»; leer = keine Niveaus
 * @property string $levels Stufen, «I,II,III» oder «I,II»
 * @property bool $school_form Formular der Sekundarschule (#124, M6); false = nur ZE1/ZE2
 * @property bool $special_needs_page Rückseite «Sonderpädagogische Massnahmen» (#124, M6, Entscheid B)
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property int $school_year_start
 * @property Carbon $submission_due_on
 * @property Carbon|null $second_submission_due_on
 * @property Carbon $links_valid_until_on
 * @property Carbon|null $placement_requests_due_on
 * @property RoundStatus $status
 * @property Carbon|null $closed_at
 * @property Carbon|null $info_event_on Terminplan (#66, U28): Infoveranstaltung Eltern
 * @property Carbon|null $preliminary_talk_due_on Terminplan: Gespräch voraussichtliche Zuteilung bis
 * @property Carbon|null $assessment_due_on Terminplan: Gesamtbeurteilung und Empfehlung bis
 * @property Carbon|null $second_talk_report_due_on Terminplan: Meldung Gespräche ohne Einigung bis (#213)
 * @property Carbon|null $second_talks_from_on Terminplan: Zweitgespräche ab (#213)
 * @property Carbon|null $board_meeting_on Terminplan: Promotionssitzung der Schulpflege
 * @property Carbon|null $effective_on Terminplan: wirksam ab
 * @property Carbon|null $template_sent_on Terminplan (#329): Excel-Vorlage an die Primarschulverwaltungen
 * @property Carbon|null $data_delivery_due_on Terminplan (#329): Datenlieferung Primar bis
 * @property Carbon|null $links_sent_on Terminplan (#329): Linkversand an die Klassenlehrpersonen
 * @property Carbon|null $signatures_due_on Frist Unterschriften der Eltern (#326, U69)
 * @property Carbon|null $attachments_due_on Terminplan (#329): Abgabe Beilagen bis
 * @property Carbon|null $decision_letters_on Terminplan (#329): Versand Zuteilungsbriefe
 * @property Carbon|null $career_transferred_at erste Übernahme in die Schullaufbahn (#81)
 * @property Carbon|null $placement_completed_at Abschlussvermerk der Klasseneinteilung (#31, F8)
 * @property string|null $placement_completed_by_id
 * @property int|null $reminder_days_before Erinnerung so viele Tage vor der Frist (#20), leer = keine automatische
 * @property int $lock_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class TransitionRound extends Model
{
    /** @use HasFactory<TransitionRoundFactory> */
    use BelongsToOrganization, HasFactory, HasUuids, OptimisticLocking, RecordsDataChanges, SoftDeletes;

    /** @var list<string> */
    protected $fillable = ['name', 'school_year_start', 'submission_due_on', 'second_submission_due_on', 'links_valid_until_on', 'placement_requests_due_on', 'reminder_days_before', 'status',
        'info_event_on', 'preliminary_talk_due_on', 'assessment_due_on', 'board_meeting_on', 'effective_on',
        'second_talk_report_due_on', 'second_talks_from_on',
        // weitere Termine (#329) und Frist Unterschriften (#326)
        'template_sent_on', 'data_delivery_due_on', 'links_sent_on', 'signatures_due_on', 'attachments_due_on', 'decision_letters_on',
        // Sek-Modell der Einschulung (#124, M4): Kopie der Vorgabe beim Anlegen
        'divisions', 'level_subjects', 'levels', 'school_form', 'special_needs_page'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'lock_version' => 0, 'divisions' => 'A,B,C', 'level_subjects' => '', 'levels' => 'I,II,III', 'school_form' => true, 'special_needs_page' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'school_year_start' => 'integer',
            'school_form' => 'boolean',
            'special_needs_page' => 'boolean',
            'submission_due_on' => 'date',
            'second_submission_due_on' => 'date',
            'links_valid_until_on' => 'date',
            'placement_requests_due_on' => 'date',
            'status' => RoundStatus::class,
            'closed_at' => 'datetime',
            'career_transferred_at' => 'datetime',
            'placement_completed_at' => 'datetime',
            'reminder_days_before' => 'integer',
            'info_event_on' => 'date',
            'preliminary_talk_due_on' => 'date',
            'assessment_due_on' => 'date',
            'second_talk_report_due_on' => 'date',
            'second_talks_from_on' => 'date',
            'board_meeting_on' => 'date',
            'effective_on' => 'date',
            'template_sent_on' => 'date',
            'data_delivery_due_on' => 'date',
            'links_sent_on' => 'date',
            'signatures_due_on' => 'date',
            'attachments_due_on' => 'date',
            'decision_letters_on' => 'date',
            'lock_version' => 'integer',
        ];
    }

    /** Bezeichnung, wenn keine eingegeben wird, z. B. «Einschulung SJ 27/28» für Beginn 2027 (Guideline §6.1, DS18). */
    public static function defaultName(int $schoolYearStart): string
    {
        return 'Einschulung '.SchoolYear::format($schoolYearStart);
    }

    /** Schuljahr nach Guideline §6.1 (DS18): kurz «SJ 27/28» (Tabellen, Namen), lang «Schuljahr 2027/28» (Titel, Text). */
    public function schoolYearLabel(string $style = 'kurz'): string
    {
        return SchoolYear::format($this->school_year_start, $style);
    }

    /** Abgeschlossen (H2): alles nur noch lesbar, Zugänge widerrufen. */
    public function isClosed(): bool
    {
        return $this->status === RoundStatus::Closed;
    }

    /** @return HasMany<TransitionClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(TransitionClass::class);
    }

    /** @return HasMany<TransitionTeacher, $this> */
    public function teachers(): HasMany
    {
        return $this->hasMany(TransitionTeacher::class);
    }

    /** @return HasMany<TransitionStudent, $this> */
    public function students(): HasMany
    {
        return $this->hasMany(TransitionStudent::class);
    }

    /** @return HasMany<SecondaryClass, $this> geplante Sek-Klassen (#31) */
    public function secondaryClasses(): HasMany
    {
        return $this->hasMany(SecondaryClass::class);
    }

    /** @return HasMany<ImportRun, $this> */
    public function importRuns(): HasMany
    {
        return $this->hasMany(ImportRun::class);
    }
}
