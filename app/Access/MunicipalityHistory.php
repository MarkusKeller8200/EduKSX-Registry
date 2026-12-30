<?php

namespace App\Access;

use App\Models\SendingMunicipality;
use App\Models\User;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Verlauf der letzten Änderungen einer Primarschulgemeinde (#918, Auflage 2403) für ihre Seite «Schulgemeinde»: Tag, handelnde
 * Person und Art, gelesen aus dem Sicherheitsprotokoll. Nie Inhalte, geänderte Felder, Begründungen oder
 * Kennungen. Nur Aktionen dieser Liste und nur die eigene Gemeinde; Personen der Sekundarschule ohne Namen.
 */
final class MunicipalityHistory
{
    public const MONTHS = 12;

    public const LIMIT = 50;

    /** Aktion => Art der Änderung, wie sie auf der Seite steht */
    public const ACTIONS = [
        'primary_staff.created' => 'Person erfasst',
        'primary_staff.updated' => 'Angaben der Person geändert',
        'primary_staff.password_reset' => 'Passwort zurückgesetzt',
        'primary_staff.confirmed' => 'Person bestätigt',
        'primary_staff.rejected' => 'Person abgelehnt',
        'primary_staff.admin_granted' => 'Admin erteilt',
        'primary_staff.admin_revoked' => 'Admin entzogen',
        'municipality.mail_signature_changed' => 'Signatur in Mails geändert',
        'municipality.talk_waiver_changed' => 'Verzicht auf das Übertrittsgespräch geändert',
        'municipality.logo_changed' => 'Logo geändert',
        'municipality.logo_removed' => 'Logo entfernt',
    ];

    public const SECONDARY = 'Sekundarschule';

    public const GONE = 'Nicht mehr bei Ihrer Schulgemeinde';

    /** @return array{entries: list<array{on: string, actor: string, change: string, person: string|null}>} */
    public static function of(SendingMunicipality $municipality): array
    {
        /** @var array<string, string> $people */
        $people = AccountRights::primaryOffices()->where('sending_municipality_id', $municipality->id)->pluck('name', 'id')->all();
        $ids = array_map(strval(...), array_keys($people));
        $rows = DB::table(SecurityLog::table())
            ->where('organization_id', $municipality->organization_id)
            ->whereIn('action', array_keys(self::ACTIONS))
            // das Protokoll führt die Zeit in UTC
            ->where('occurred_at', '>=', now()->subMonths(self::MONTHS)->utc()->toDateTimeString())
            // «Angaben geändert» und «Passwort zurückgesetzt» von vor #918 nennen die Gemeinde nicht und fehlen darum
            ->where('details->municipality_id', $municipality->id)
            ->orderByDesc('id')->limit(self::LIMIT)
            ->get(['occurred_at', 'action', 'actor_id', 'details', 'erasable_value']);
        $secondary = User::query()->whereKey($rows->pluck('actor_id')->filter()->unique()->diff($ids)->values()->all())
            ->whereNull('sending_municipality_id')->pluck('id')->flip();

        return [
            'entries' => array_values($rows->map(fn (stdClass $row): array => [
                'on' => Carbon::parse((string) $row->occurred_at, 'UTC')->timezone('Europe/Zurich')->toDateString(),
                'actor' => $people[(string) $row->actor_id] ?? ($secondary->has((string) $row->actor_id) ? self::SECONDARY : self::GONE),
                'change' => self::ACTIONS[(string) $row->action],
                'person' => str_starts_with((string) $row->action, 'primary_staff.')
                    ? ($people[(string) AccountLog::accountOf($row)] ?? self::GONE) : null,
            ])->all()),
        ];
    }
}
