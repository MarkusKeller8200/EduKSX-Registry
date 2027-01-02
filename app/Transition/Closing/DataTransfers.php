<?php

namespace App\Transition\Closing;

use App\Models\TransitionDataTransfer;
use App\Models\TransitionRound;
use App\Transition\RoundLock;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Validation\ValidationException;

/**
 * Datenübernahme in die Schulverwaltung der Sek (#645, #644): Zeitpunkt des letzten Downloads je Datei und die Bestätigung, dass
 * die Daten übernommen sind. Die Registry prüft das nicht. Ein späterer Download einer Importdatei macht die
 * Bestätigung ungültig, weil sich die Daten seither geändert haben können.
 */
final class DataTransfers
{
    public const LIST = 'list';

    public const CMI = 'cmi';

    public const ESCOLA = 'escola';

    private const CONFIRMED = 'confirmed';

    /** Dateien zum Einlesen: Nur sie machen eine Bestätigung ungültig. */
    private const IMPORT_FILES = [self::CMI, self::ESCOLA];

    /**
     * @param  self::LIST|self::CMI|self::ESCOLA  $kind
     * @param  bool|null  $number  Importdatei mit der AHV-Nummer (#1081); null bei der Lernendenliste
     */
    public static function recordDownload(TransitionRound $round, string $kind, int $count, ?bool $number = null): void
    {
        self::put($round, $kind, $count, $number);
    }

    /**
     * @return array{downloads: array<string, array{at: string, count: int, number: bool|null}|null>, state: 'no_download'|'open'|'outdated'|'confirmed', confirmed_at: string|null}
     */
    public static function status(TransitionRound $round): array
    {
        $rows = TransitionDataTransfer::query()->where('transition_round_id', $round->id)->get()->toBase()->keyBy('kind');
        $downloads = [];
        foreach ([self::LIST, ...self::IMPORT_FILES] as $kind) {
            $row = $rows->get($kind);
            $downloads[$kind] = $row === null ? null : ['at' => $row->recorded_at->toIso8601String(), 'count' => (int) $row->student_count, 'number' => $row->with_social_security_number];
        }
        $confirmed = $rows->get(self::CONFIRMED);
        $newer = $confirmed !== null && $rows->only(self::IMPORT_FILES)
            ->contains(fn (TransitionDataTransfer $row): bool => $row->recorded_at->greaterThan($confirmed->recorded_at));

        return [
            'downloads' => $downloads,
            'state' => match (true) {
                $newer => 'outdated',
                $confirmed !== null => 'confirmed',
                array_filter($downloads) === [] => 'no_download',
                default => 'open',
            },
            'confirmed_at' => $confirmed?->recorded_at->toIso8601String(),
        ];
    }

    public static function confirm(TransitionRound $round): void
    {
        RoundLock::assertNotHeld($round, 'transfer');
        if (self::status($round)['state'] === 'no_download') {
            throw ValidationException::withMessages(['transfer' => 'Bitte zuerst eine Datei herunterladen und in die Schulverwaltung übernehmen.']);
        }
        self::put($round, self::CONFIRMED, null);
        SecurityLog::record('transition_round.transfer_confirmed', $round->organization_id, ['round_id' => $round->id]);
    }

    public static function revoke(TransitionRound $round): void
    {
        RoundLock::assertNotHeld($round, 'transfer');
        $deleted = TransitionDataTransfer::query()->where('transition_round_id', $round->id)->where('kind', self::CONFIRMED)->delete();
        if ($deleted > 0) {
            SecurityLog::record('transition_round.transfer_confirmation_revoked', $round->organization_id, ['round_id' => $round->id]);
        }
    }

    private static function put(TransitionRound $round, string $kind, ?int $count, ?bool $number = null): void
    {
        TransitionDataTransfer::query()->updateOrCreate(
            ['transition_round_id' => $round->id, 'kind' => $kind],
            ['recorded_at' => now(), 'student_count' => $count, 'with_social_security_number' => $number],
        );
    }
}
