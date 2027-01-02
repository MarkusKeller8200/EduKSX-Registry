<?php

namespace App\Models;

use App\Access\HouseSight;
use App\Models\Concerns\BelongsToOrganization;
use App\Retention\RetentionDates;
use App\Support\SchoolYear;
use App\Transition\Access\GuestAccesses;
use App\Transition\RoundStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TransitionRoundFactory;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Builder;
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
 * @property int $form_version Fassung der Formulare (#825): FORMS_LEGACY oder FORMS_V8
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property int $school_year_start
 * @property Carbon $submission_due_on
 * @property Carbon|null $second_submission_due_on
 * @property Carbon $links_valid_until_on
 * @property Carbon|null $placement_requests_due_on
 * @property RoundStatus $status
 * @property Carbon|null $access_ends_on Ende des Zugangs, beim Eröffnen festgehalten (#510); massgebend ist accessEndsAt()
 * @property Carbon|null $closed_at
 * @property Carbon|null $reopened_at zuletzt für Korrekturen wieder geöffnet (#510); bleibt nach dem erneuten Abschluss
 * @property Carbon|null $restored_at Zugänge gesperrt seit dem Zurückspielen einer Sicherung, bis die Schule den Stand bestätigt (#510)
 * @property Carbon|null $restored_backup_at Stand der zurückgespielten Sicherung, soweit bekannt; nur während der Sperre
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
 * @property Carbon|null $gymnasium_exam_on Terminplan (#563): Aufnahmeprüfung Gymnasium
 * @property Carbon|null $gymnasium_results_on Terminplan (#569): Prüfungsentscheide Gymnasium bis
 * @property Carbon|null $placement_from_on Terminplan (#563): Einteilung durch die Sekundarschule von
 * @property Carbon|null $placement_to_on Terminplan (#563): Einteilung durch die Sekundarschule bis
 * @property Carbon|null $pre_information_on Terminplan (#577): Vorinformation an Primarschulen und Lehrpersonen
 * @property array<string, string>|null $schedule_notes interner Hinweis je Termin (#573), nur mit transition_rounds.write
 * @property array<string, int>|null $planned_class_sizes geplante Klassengrösse (#709): Abteilung bzw. «mixed» → Plätze
 * @property array<string, string>|null $schedule_confirmations bestätigte Überschneidungen mit Ferien (#666): Termin → Prüfwert
 * @property array<string, string>|null $schedule_reminders Erinnerung vor Fristablauf (#668): Termin → Datum der Frist, an die erinnert ist
 * @property Carbon|null $transfer_talks_from_on Terminplan (#580): Übertrittsgespräche von
 * @property Carbon|null $transfer_talks_to_on Terminplan (#580): Übertrittsgespräche bis
 * @property Carbon|null $board_decision_due_on Terminplan (#580): Entscheid der Behörde bei Uneinigkeit bis
 * @property Carbon|null $first_regrading_on Terminplan (#580): erster Umstufungstermin
 * @property Carbon|null $class_announcement_on Klassenzuteilung im Elternzugang ab (#739, U105)
 * @property string|null $info_event_place Zeit und Ort der Infoveranstaltung, öffentlich nach der Freigabe (#724)
 * @property Carbon|null $parent_dates_published_at Termine auf der öffentlichen Seite für Eltern freigegeben (#724, U106)
 * @property string|null $administration_contact_id verantwortliche Person Administration (#571)
 * @property string|null $administration_contact_function
 * @property string|null $administration_contact_phone
 * @property string|null $technology_contact_id verantwortliche Person Technik (#571)
 * @property string|null $technology_contact_function
 * @property string|null $technology_contact_phone
 * @property Carbon|null $mail_test_simulated_at simulierte Testmail, zählt nur bei local, staging, testing und in der Demo (#571)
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

    /** Formulare bis 0.6.0: Formular der Sekundarschule mit Rückseite bzw. ZE1/ZE2 nach VSA. */
    public const FORMS_LEGACY = 1;

    /** Formulare V8 (#825): Personaldaten, ZE1, ZE2 und Fördermassnahmen, je ein eigenes Dokument. */
    public const FORMS_V8 = 8;

    /** Tage, bis eine wiedergeöffnete Einschulung selbsttätig schliesst (Entscheid 24.12.2026). */
    public const REOPEN_DAYS = 30;

    /** @var list<string> */
    protected $fillable = ['name', 'school_year_start', 'submission_due_on', 'second_submission_due_on', 'links_valid_until_on', 'placement_requests_due_on', 'reminder_days_before', 'status',
        'info_event_on', 'preliminary_talk_due_on', 'assessment_due_on', 'board_meeting_on', 'effective_on',
        'second_talk_report_due_on', 'second_talks_from_on',
        // weitere Termine (#329) und Frist Unterschriften (#326)
        'template_sent_on', 'data_delivery_due_on', 'links_sent_on', 'signatures_due_on', 'attachments_due_on', 'decision_letters_on',
        'gymnasium_exam_on', 'gymnasium_results_on', 'placement_from_on', 'placement_to_on', 'pre_information_on', 'schedule_notes',
        'transfer_talks_from_on', 'transfer_talks_to_on', 'board_decision_due_on', 'first_regrading_on',
        // Sek-Modell der Einschulung (#124, M4): Kopie der Vorgabe beim Anlegen
        'divisions', 'level_subjects', 'levels', 'school_form', 'special_needs_page'];

    /** Interne Hinweise (#573) und Angaben zu Personen (#571) erscheinen nie in serialisierten Modellen; Ausgabe nur ausdrücklich mit transition_rounds.write. @var list<string> */
    protected $hidden = ['schedule_notes', 'administration_contact_id', 'administration_contact_function', 'administration_contact_phone',
        'technology_contact_id', 'technology_contact_function', 'technology_contact_phone'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft', 'lock_version' => 0, 'divisions' => 'A,B,C', 'level_subjects' => '', 'levels' => 'I,II,III', 'school_form' => true, 'special_needs_page' => true, 'form_version' => self::FORMS_V8];

    protected static function booted(): void
    {
        // vor den Kaskaden auf Klassen und Kinder (#440)
        static::deleting(function (TransitionRound $round): void {
            GuestAccesses::forgetMany(AccessLink::query()->whereIn('transition_class_id', TransitionClass::query()->where('transition_round_id', $round->id)->select('id'))->get());
            GuestAccesses::forgetMany(ParentAccess::query()->whereIn('transition_student_id', TransitionStudent::query()->where('transition_round_id', $round->id)->select('id'))->get());
        });
        // Ende des Zugangs beim Eröffnen festhalten: ein später verschobener Stichtag verlängert ihn nicht (Auflage 1506)
        static::saving(function (TransitionRound $round): void {
            if ($round->status !== RoundStatus::Open) {
                $round->restored_at = null;   // Sperre nach dem Zurückspielen nur für offene Einschulungen
                $round->restored_backup_at = null;
            }
            if ($round->status === RoundStatus::Draft) {
                $round->access_ends_on = null;
            } elseif ($round->access_ends_on === null || $round->isDirty('school_year_start')) {
                $round->access_ends_on = Carbon::parse(RetentionDates::cutoff($round)->toDateString());
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'school_year_start' => 'integer',
            'form_version' => 'integer',
            'school_form' => 'boolean',
            'special_needs_page' => 'boolean',
            'submission_due_on' => 'date',
            'second_submission_due_on' => 'date',
            'links_valid_until_on' => 'date',
            'placement_requests_due_on' => 'date',
            'status' => RoundStatus::class,
            'closed_at' => 'datetime',
            'reopened_at' => 'datetime',
            'restored_at' => 'datetime',
            'restored_backup_at' => 'datetime',
            'access_ends_on' => 'date',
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
            'gymnasium_exam_on' => 'date',
            'gymnasium_results_on' => 'date',
            'placement_from_on' => 'date',
            'placement_to_on' => 'date',
            'pre_information_on' => 'date',
            'transfer_talks_from_on' => 'date',
            'transfer_talks_to_on' => 'date',
            'board_decision_due_on' => 'date',
            'first_regrading_on' => 'date',
            'class_announcement_on' => 'date',
            'parent_dates_published_at' => 'datetime',
            'schedule_notes' => 'array',
            'schedule_confirmations' => 'array',
            'planned_class_sizes' => 'array',
            'schedule_reminders' => 'array',
            'mail_test_simulated_at' => 'datetime',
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

    /**
     * Wiedergeöffnet (KONZEPT-IDENT UT8, #510): nur für Korrekturen der aufnehmenden Schule. In EduKSX-Ident bleibt der Übertritt
     * abgeschlossen. Andere erhalten nur neu und einzeln Zugang (neuer Link, neue Einladung der Gemeinde), Eltern keinen mehr.
     */
    public function isReopened(): bool
    {
        return $this->status === RoundStatus::Open && $this->reopened_at !== null;
    }

    /** Letzter Tag nach dem Wiederöffnen; danach schliesst die Einschulung selbsttätig (RoundClosing). */
    public function reopeningEndsOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->reopened_at ?? now())->setTimezone(RetentionDates::TIMEZONE)->startOfDay()->addDays(self::REOPEN_DAYS);
    }

    public function reopeningExpired(): bool
    {
        return now()->greaterThanOrEqualTo($this->reopeningEndsOn()->addDay());
    }

    /** Nach dem Zurückspielen einer Sicherung gesperrt, bis die Schulverwaltung den Stand bestätigt (Auflage 1516, RestoreHold). */
    public function isHeld(): bool
    {
        return $this->status === RoundStatus::Open && $this->restored_at !== null;
    }

    public function statusLabel(): string
    {
        return $this->isHeld() ? 'Gesperrt, Stand bestätigen' : ($this->isReopened() ? 'Wiedergeöffnet' : $this->status->label());
    }

    /**
     * Übertritt offen (KONZEPT-IDENT UT8, #510): Nur dann haben Lehrpersonen, Primar-Verwaltungen und Eltern Zugang. Er endet mit dem
     * Abschluss, spätestens mit dem Beginn des Sek-Schuljahres, und ruht nach dem Zurückspielen einer Sicherung. Gilt für alle Wege; für Listen `accessible()`.
     */
    public function isAccessible(): bool
    {
        return $this->status === RoundStatus::Open && ! $this->isHeld() && ! $this->accessEnded() && ! ($this->isReopened() && $this->reopeningExpired());
    }

    /** Zum Eröffnen: Schuljahr höchstens zwei Jahre nach dem laufenden Kalenderjahr, und sein 31. Juli ist noch nicht vorbei (KONZEPT-IDENT UT15). */
    public function schoolYearOpenable(): bool
    {
        $today = CarbonImmutable::now(RetentionDates::TIMEZONE);

        return $this->school_year_start <= $today->year + 2 && $today->lessThan(CarbonImmutable::create($this->school_year_start, 8, 1, 0, 0, 0, RetentionDates::TIMEZONE));
    }

    /** Beginn des Sek-Schuljahres: ab dann kein Zugang mehr, auch ohne Abschluss. Es gilt das frühere von heutigem Stichtag und Stand beim Eröffnen. */
    public function accessEndsAt(): CarbonImmutable
    {
        $cutoff = RetentionDates::cutoff($this);
        if ($this->access_ends_on === null) {
            return $cutoff;
        }
        $fixed = CarbonImmutable::parse($this->access_ends_on->toDateString(), RetentionDates::TIMEZONE);

        return $fixed->lessThan($cutoff) ? $fixed : $cutoff;
    }

    /** Letzter Tag, an dem andere Zugang haben können; nach dem Wiederöffnen zugleich das Ende jeder neuen Freigabe (UT8, Auflage 1523). */
    public function lastAccessOn(): CarbonImmutable
    {
        $last = $this->accessEndsAt()->subDay();

        return $this->isReopened() && $this->reopeningEndsOn()->lessThan($last) ? $this->reopeningEndsOn() : $last;
    }

    public function accessEnded(): bool
    {
        return now()->greaterThanOrEqualTo($this->accessEndsAt());
    }

    /**
     * Wie `isAccessible()` für Abfragen: Das Sek-Schuljahr der Einschulung hat noch nicht begonnen.
     *
     * @param  Builder<TransitionRound>  $query
     */
    public function scopeAccessible(Builder $query): void
    {
        $query->where('status', RoundStatus::Open->value)->whereNull('restored_at')->where('school_year_start', '>', SchoolYear::current())
            ->where(fn (Builder $q) => $q->whereNull('reopened_at')
                ->orWhere('reopened_at', '>=', now(RetentionDates::TIMEZONE)->startOfDay()->subDays(self::REOPEN_DAYS)->setTimezone((string) config('app.timezone'))))
            ->where(fn (Builder $q) => $q->whereNull('access_ends_on')->orWhereDate('access_ends_on', '>', now(RetentionDates::TIMEZONE)->toDateString()));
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

    /** Kinder ohne abgeschlossenes Formular; «nicht eintretend» (#67) zählt nicht als offen. */
    public function openStudentsCount(HouseSight $sight): int
    {
        return $sight->students($this->students())->entering()->whereDoesntHave('form', fn ($q) => $q->whereNotNull('submitted_at'))->count();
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
