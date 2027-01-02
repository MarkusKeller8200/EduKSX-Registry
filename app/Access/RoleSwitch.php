<?php

namespace App\Access;

use App\Mail\RoleModelMail;
use App\Models\User;
use App\Support\Organization;
use App\Transition\Delivery\DeliveryReviews;
use EduKSX\Core\Access\AccessAdministration;
use EduKSX\Core\Access\Assignments;
use EduKSX\Core\Access\ManifestReleases;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Prüfung vor dem Umschalten, Umschalten und Rückweg (#322, Plan 322 M11 bis M13, Auflagen 1325, 1327, 1358, 1368). Nur für
 * den Befehl `registry:rollenmodell`. Der Bericht nennt Konten mit ihrer Kennung, nie mit Namen.
 */
final class RoleSwitch
{
    /** Auflagen, die vor dem Umschalten erfüllt sein müssen (docs/DATENSCHUTZ.md), zusätzlich zu jenen vor der Freigabe. */
    private const OPEN = [
        '1329' => 'Frist für das Zugriffsprotokoll festlegen, Mitarbeitende informieren.',
    ];

    /** Vermerk in `settings`: Die Rückstellung ohne Abschluss ist gemeldet. */
    private const REPORTED = 'access.core_return_reported';

    private const MIN_ADMINS = 2;

    private const MIN_APPROVERS = 3;

    /**
     * @return array{problems: list<string>, exceptions: list<string>, notes: list<string>} `exceptions`: lässt der schriftliche
     *                                                                                      Auftrag einzeln zu
     */
    public static function report(): array
    {
        $problems = RoleModel::blockers();
        $notes = [];
        foreach (RoleModel::openBeforeRelease() + self::openBeforeSwitch() as $number => $text) {
            $line = 'Auflage '.$number.': '.$text;
            RoleModel::withoutRealData() ? $notes[] = $line : $problems[] = $line;
        }
        if (RoleModel::stage() !== RoleModel::ON) {
            $problems[] = 'REGISTRY_ACCESS_CORE steht nicht auf «ein».';
        }
        if (RoleModel::active()) {
            $problems[] = 'Die Registry ist schon umgeschaltet.';
        }
        if (! ManifestReleases::installed(Organization::id()) || AccessFunctions::pending() !== []) {
            $problems[] = 'Die Rechte der Registry sind nicht freigegeben (Seite «Freigabe»).';
        }
        if ($problems !== []) {
            // ohne diese Grundlagen sagt die Prüfung der Konten nichts aus
            return ['problems' => $problems, 'exceptions' => [], 'notes' => $notes];
        }

        foreach (AccessFunctions::approvers() as $function) {
            if (! AccessFunctions::needsSecondPerson($function)) {
                $problems[] = '«'.AccessFunctions::label($function).'» liesse sich ohne zweite Person vergeben. Bitte unter «Zuordnung» auf die Vorlage zurücksetzen.';
            }
        }
        $admins = [];
        $approvers = [];
        $exceptions = [];
        foreach (User::query()->personal()->where('organization_id', Organization::id())->where('is_test_persona', false)->orderBy('id')->lazy() as $user) {
            foreach (self::single($user) as $function) {
                if (AccessFunctions::needsSecondPerson($function, besidesApproval: AccessFunctions::isApprover($function))) {
                    $problems[] = $user->id.': «'.AccessFunctions::label($function).'» hat keine zweite Person bestätigt. Bitte entziehen und neu vergeben.';
                } elseif (in_array($function, AccessFunctions::elevated(), true)) {
                    $exceptions[] = $user->id.': «'.AccessFunctions::label($function).'» hat eine Person allein vergeben.';
                }
            }
            if (! $user->isActive()) {
                continue;
            }
            $functions = RoleReturn::functions($user);
            if (in_array(Assignments::ORG_ADMIN, $functions, true)) {
                $admins[] = $user->id;
            }
            if (array_any($functions, fn (string $function): bool => AccessAdministration::grants($function, AccessAdministration::APPROVALS_APPROVE))) {
                $approvers[] = $user->id;
            }
            if ($functions === []) {
                $exceptions[] = $user->id.': ohne Funktion, verliert alle Rechte.';
            }
            $more = array_values(array_diff(RoleModel::assigned($user), RoleModel::today($user)));
            if ($more !== []) {
                $exceptions[] = $user->id.': erhält zusätzlich '.implode(', ', array_map(RoleModel::label(...), $more)).'.';
            }
        }
        if (count($admins) < self::MIN_ADMINS || count($approvers) < self::MIN_APPROVERS) {
            $problems[] = 'Für die Vergabe braucht es mindestens zwei Organisations-Admins und eine weitere Person, die genehmigt. Es sind '.count($admins).' und zusammen '.count($approvers).'.';
        }

        return ['problems' => $problems, 'exceptions' => $exceptions, 'notes' => $notes];
    }

    /**
     * Umschalten. Offene Rollenanträge verfallen (M13).
     *
     * @param  string  $exceptions  Prüfzahl der Ausnahmen, die der Auftrag zulässt ({@see code()})
     */
    public static function switch(string $reference, string $exceptions): void
    {
        DB::transaction(function () use ($reference, $exceptions): void {
            $report = self::report();
            if ($report['problems'] !== [] || self::code($report['exceptions']) !== $exceptions) {
                throw new LogicException('Die Prüfung ist nicht bestanden oder die Prüfzahl der Ausnahmen stimmt nicht.');
            }
            if (! RoleModel::returned()) {
                self::mark(RoleModel::SINCE, now()->toIso8601String());   // beim zweiten Mal bleibt der erste Zeitpunkt (1327)
            }
            self::mark(RoleModel::ENDED, null);
            self::mark(self::REPORTED, null);
            RoleRequests::expireAll('role_model');
            AccountLog::record('access.role_model.switched', Organization::id(), ['exceptions' => $exceptions], $reference);
        });
        RoleModel::forgetMarks();
        DeliveryReviews::sweep();   // Freigaben gelten nur in dem Modell, in dem sie entstanden sind (#1031)
    }

    /** Rückweg abschliessen: Ab jetzt vergebene Rollen gelten wieder wie früher. */
    public static function back(string $reference): void
    {
        if (RoleModel::stage() === RoleModel::ON) {
            throw new LogicException('Zuerst REGISTRY_ACCESS_CORE auf «vorbereiten» oder «aus» setzen.');
        }
        if (! RoleModel::returned() || RoleModel::ended()) {
            throw new LogicException('Es gibt nichts zurückzunehmen: Die Registry ist nicht umgeschaltet.');
        }
        DB::transaction(function () use ($reference): void {
            self::mark(RoleModel::ENDED, now()->toIso8601String());
            self::mark(self::REPORTED, null);
            AccountLog::record('access.role_model.returned', Organization::id(), [], $reference);
        });
        RoleModel::forgetMarks();
        DeliveryReviews::sweep();   // Freigaben gelten nur in dem Modell, in dem sie entstanden sind (#1031)
    }

    /**
     * Schalter zurückgestellt, ohne den Rückweg abzuschliessen (Auflage 1375)? Einmal protokollieren und melden, auch wenn der
     * Betrieb es vergisst. Steht der Schalter wieder auf «ein», zählt die nächste Rückstellung neu.
     *
     * @return bool false, wenn die Mitteilung niemanden erreicht; der nächste Lauf versucht es wieder
     */
    public static function watch(): bool
    {
        $reported = DB::table('settings')->where('key', self::REPORTED)->exists();
        if (AccessFunctions::unfinishedReturn() === null) {
            if ($reported) {
                self::mark(self::REPORTED, null);
            }

            return true;
        }
        if ($reported) {
            return true;
        }
        if (! RoleModelMail::notify('unfinished', '')) {
            return false;
        }
        DB::transaction(function (): void {
            self::mark(self::REPORTED, now()->toIso8601String());
            AccountLog::record('access.role_model.return_unfinished', Organization::id(), []);
        });

        return true;
    }

    /** @return array<int, string> */
    public static function openBeforeSwitch(): array
    {
        return self::OPEN;
    }

    /**
     * Funktionen des Kontos, die niemand als zweite Person bestätigt hat. Auch gesperrte und künftige: Beim Entsperren und
     * beim Beginn prüft der Core das nicht nach.
     *
     * @return list<string>
     */
    private static function single(User $user): array
    {
        return array_values(DB::table('access_assignments')->where('organization_id', Organization::id())->where('subject', $user->id)
            ->whereIn('state', [Assignments::ACTIVE, Assignments::SUSPENDED])->whereNull('dormant_at')->whereNull('decided_by_id')->whereNotNull('function_role')
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', now()->utc()->toDateTimeString()))
            ->distinct()->orderBy('function_role')->pluck('function_role')->all());
    }

    /**
     * Prüfzahl der Ausnahmen: Der Auftrag gilt genau für diese, das Protokoll hält sie fest.
     *
     * @param  list<string>  $exceptions
     */
    public static function code(array $exceptions): string
    {
        sort($exceptions);

        return $exceptions === [] ? '0' : count($exceptions).'-'.substr(hash('sha256', implode("\n", $exceptions)), 0, 10);
    }

    private static function mark(string $key, ?string $value): void
    {
        $value === null
            ? DB::table('settings')->where('key', $key)->delete()
            : DB::table('settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'updated_at' => now()]);
    }
}
