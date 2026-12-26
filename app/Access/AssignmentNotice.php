<?php

namespace App\Access;

use App\Mail\AssignmentMail;
use App\Models\User;
use App\Support\Organization;
use Closure;
use EduKSX\Core\Access\Assignments;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use stdClass;
use Throwable;

/**
 * Funktion mit erweiterten Rechten beantragt, erhalten, abgelehnt oder entzogen: Mail an die Person und die Schulleitung
 * (#322 M19, Auflage 1328). Der Core löst dafür kein Ereignis aus; darum vergleicht die Registry den Stand vor und nach
 * dem Schritt auf den Seiten «Zuweisungen» und «Vorschläge».
 */
final class AssignmentNotice
{
    /**
     * @template T
     *
     * @param  Closure(): T  $step
     * @return T
     */
    public static function around(Closure $step): mixed
    {
        if (! AccessFunctions::open()) {
            return $step();
        }
        $before = self::states();
        $result = $step();
        try {
            foreach (self::states() as $id => $row) {
                $kind = self::kind($before[$id]->state ?? null, $row->state);
                if ($kind !== null) {
                    self::send($kind, $row);
                }
            }
        } catch (Throwable $e) {
            report($e);   // der Schritt ist ausgeführt und steht im Sicherheitsprotokoll
        }

        return $result;
    }

    /** @return 'requested'|'granted'|'rejected'|'revoked'|null */
    private static function kind(?string $before, string $after): ?string
    {
        return match (true) {
            $before === $after => null,
            $after === Assignments::REQUESTED => 'requested',
            $after === Assignments::ACTIVE && $before !== Assignments::SUSPENDED => 'granted',
            $after === Assignments::REJECTED => 'rejected',
            $after === Assignments::REVOKED => 'revoked',
            default => null,   // sperren und entsperren
        };
    }

    /** @return array<array-key, stdClass> */
    private static function states(): array
    {
        return DB::table('access_assignments')->where('organization_id', Organization::id())->whereIn('function_role', AccessFunctions::elevated())
            ->get(['id', 'subject', 'function_role', 'state', 'basis', 'valid_from'])->keyBy('id')->all();
    }

    /** @param  'requested'|'granted'|'rejected'|'revoked'  $kind */
    private static function send(string $kind, stdClass $row): void
    {
        $user = User::query()->find($row->subject);
        if (! $user instanceof User) {
            return;
        }
        // Beginn eines Tages in UTC, wie ihn die Seite des Core speichert
        $from = Carbon::parse($row->valid_from, 'UTC');
        $effective = match (true) {
            ! AccessFunctions::effective($row->function_role) => null,
            $from->isFuture() => $from->format('d.m.Y'),
            default => '',
        };
        foreach (array_unique(array_filter([$user->noticeEmail(), RoleRequests::schoolHeadAddress()])) as $address) {
            Mail::to($address)->queue(new AssignmentMail($kind, $user->name, AccessFunctions::label($row->function_role), (string) $row->basis, $effective));
        }
    }
}
