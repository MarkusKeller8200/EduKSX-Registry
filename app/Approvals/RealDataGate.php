<?php

namespace App\Approvals;

use App\Access\AccountRights;
use App\Access\RoleModel;
use App\Demo\DemoMode;
use App\Models\ImportRun;
use App\Models\Learner;
use App\Models\OperatingContract;
use App\Models\PaperScan;
use App\Models\PriorCheck;
use App\Models\SchoolApproval;
use App\Models\SecondTalkTeacher;
use App\Models\SendingSchoolHead;
use App\Models\TransitionGuardian;
use App\Models\TransitionLeadInvitation;
use App\Models\TransitionStudent;
use App\Models\TransitionStudentDetail;
use App\Models\TransitionTeacher;
use App\Models\User;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Sperre vor echten Daten (#1070, AD123, Auflagen 2666–2675). Angaben zu Lernenden und Eltern kommen erst hinein, wenn drei Bestätigungen gelten:
 * Betriebsvertrag unterschrieben, Ergebnis der Vorabkontrolle da, Auflagen zu den genutzten Funktionen erledigt.
 *
 * Bis dahin bereitet die Schule vor: Einstellungen, Gemeinden, Schulhäuser, Konten und Mitarbeitende. Ohne unterschriebenen Vertrag
 * geht das 14 Tage ab dem ersten Aufruf; danach lassen sich keine weiteren Konten und Mitarbeitenden erfassen.
 *
 * Zwei Ebenen: die Modelle (neue Datensätze, auch aus Import und Hintergrundaufträgen) und `RealDataLock` (Änderungen an bestehenden,
 * Escola, Elternzugang). Löschen, Auskunft, Berichtigung und Schutz einer Person bleiben möglich.
 *
 * Gilt nicht für Demo und Umgebungen ohne echte Daten (`APP_ENV` local, testing, staging); ein unbekannter Name sperrt. Einen Schalter gibt es nicht.
 */
final class RealDataGate
{
    public const KEY = 'real_data';

    public const PREPARATION_DAYS = 14;

    /** Ohne diese Bestätigungen keine Angaben zu Lernenden und Eltern */
    public const REQUIRED = [SchoolApprovals::CONTRACT_SIGNED, SchoolApprovals::PRIOR_CHECK, SchoolApprovals::CONDITIONS_MET];

    public const CHILDREN = 'Angaben zu Lernenden und Eltern sind noch gesperrt. Zuerst müssen die Vorgaben vor echten Daten erfüllt sein.';

    public const STAFF = 'Die Vorbereitungszeit ist abgelaufen. Weitere Konten und Mitarbeitende lassen sich erst erfassen, wenn der Betriebsvertrag unterschrieben ist.';

    private const MEMO = 'registry.real-data.fulfilled';

    private static bool $exempt = false;

    public static function register(): void
    {
        foreach ([TransitionStudent::class, TransitionGuardian::class, TransitionStudentDetail::class, Learner::class, ImportRun::class, PaperScan::class] as $model) {
            $model::creating(fn () => self::assertChildren());
        }
        foreach ([TransitionTeacher::class, SendingSchoolHead::class, SecondTalkTeacher::class, TransitionLeadInvitation::class] as $model) {
            $model::creating(fn () => self::assertStaff());
        }
        User::creating(function (User $user): void {
            self::start();
            // Notfallkonten gehören keiner Person (#432 R21)
            if ($user->getAttribute('emergency_no') === null) {
                self::assertStaff();
            }
        });
        foreach ([SchoolApproval::class, PriorCheck::class, OperatingContract::class] as $model) {
            $model::saved(fn () => app()->forgetInstance(self::MEMO));
        }
    }

    /** Gilt die Sperre auf dieser Installation überhaupt? */
    public static function applies(): bool
    {
        return ! RoleModel::withoutRealData() && ! DemoMode::enabled();
    }

    public static function childrenBlocked(): bool
    {
        return self::applies() && ! self::fulfilled();
    }

    public static function staffBlocked(): bool
    {
        return self::applies() && SchoolApprovals::valid(SchoolApprovals::CONTRACT_SIGNED) === null
            && now('Europe/Zurich')->toDateString() > self::preparationEndsOn()->toDateString();
    }

    public static function fulfilled(): bool
    {
        // ein Import legt viele Datensätze an: «erfüllt» gilt höchstens fünf Sekunden und nie über eine Änderung hinaus; «gesperrt» wird immer neu geprüft
        $app = app();
        if ($app->bound(self::MEMO) && $app->make(self::MEMO) > now()->getTimestamp()) {
            return true;
        }
        $fulfilled = array_all(self::REQUIRED, fn (string $subject): bool => SchoolApprovals::valid($subject) !== null);
        if ($fulfilled) {
            $app->instance(self::MEMO, now()->getTimestamp() + 5);
        }

        return $fulfilled;
    }

    /** Letzter Tag der Vorbereitung; der erste Aufruf startet sie. */
    public static function preparationEndsOn(): Carbon
    {
        return PriorCheck::current()->preparation_started_on->copy()->addDays(self::PREPARATION_DAYS);
    }

    /** @throws ValidationException */
    public static function assertChildren(): void
    {
        if (! self::$exempt && self::childrenBlocked()) {
            throw ValidationException::withMessages([self::KEY => self::CHILDREN]);
        }
    }

    /** @throws ValidationException */
    public static function assertStaff(): void
    {
        if (! self::$exempt && self::staffBlocked()) {
            throw ValidationException::withMessages([self::KEY => self::STAFF]);
        }
    }

    /** Die Frist beginnt spätestens mit dem ersten Konto (2670). */
    private static function start(): void
    {
        if (self::applies()) {
            PriorCheck::current();
        }
    }

    /**
     * Berichtigung: Ein geänderter Name ersetzt den Eintrag einer schon erfassten Person bei demselben Kind (2667).
     *
     * @template T
     *
     * @param  Closure(): T  $replace
     * @return T
     */
    public static function forCorrection(Closure $replace): mixed
    {
        return self::exempt($replace);
    }

    /**
     * Ausnahme nur für den Befehl auf dem Server, der ein Konto der Administration anlegt: Sonst käme nach 14 Tagen niemand mehr hinein.
     *
     * @template T
     *
     * @param  Closure(): T  $create
     * @return T
     */
    public static function forServerCommand(Closure $create): mixed
    {
        return self::exempt($create);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $step
     * @return T
     */
    private static function exempt(Closure $step): mixed
    {
        self::$exempt = true;
        try {
            return $step();
        } finally {
            self::$exempt = false;
        }
    }

    /**
     * Hinweis auf jeder Seite der Verwaltung, null ohne Sperre.
     *
     * @return array{ends_on: string, contract_signed: bool, staff_blocked: bool, link: bool}|null
     */
    public static function notice(User $user): ?array
    {
        return ! self::childrenBlocked() ? null : [
            'ends_on' => self::preparationEndsOn()->toDateString(),
            'contract_signed' => SchoolApprovals::valid(SchoolApprovals::CONTRACT_SIGNED) !== null,
            'staff_blocked' => self::staffBlocked(),
            'link' => AccountRights::has($user, 'settings.write') && AccountRights::has($user, 'users.manage'),
        ];
    }
}
