<?php

namespace App\Escola;

use App\Models\TransitionRound;
use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Sammellauf je Einschulung (#116, Plan P4 Variante A, Datenschutz-Auflagen 270–273): Der Browser ruft je Kind einen
 * Schritt auf, der Server führt den Plan. Die Sitzung (`escola.batch`) hält nur Kennung des Laufs und Einschulung; der
 * Planstand liegt im Cache unter der Kennung des Laufs (`escola-batch-state:{batch}`, TTL wie die Sperre), damit
 * sich überlappende Anfragen bzw. eine wiederhergestellte alte Sitzung ihn nicht zurücksetzen: Phase (Probelauf bzw.
 * Übertragung), geplante und erledigte Kinder, Kinder mit gelungenem Probelauf, Sammelbestätigung, Zähler und
 * Fehlerfolge – nur IDs, keine Namen, keine Tokens. Ohne Cache-Eintrag gilt der Lauf als beendet.
 *
 * - Sperre je Einschulung (`escola-batch:{round}`, Besitzer = Kennung des Laufs): höchstens ein Lauf gleichzeitig;
 *   sie läuft spätestens kurz nach der Escola-Anmeldung ab und wird mit EscolaSession::end() freigegeben.
 * - Kindbezogene Fehlercodes (Allowlist CHILD_CODES) überspringen nur das Kind; jeder andere Code ist schwer und bricht
 *   den Lauf ab (Abmelden bei Escola). Drei Kinder in Folge mit demselben Code brechen ebenfalls ab (Auflage 272).
 */
final class EscolaBatch
{
    public const SESSION_KEY = 'escola.batch';

    public const PHASE_DRY_RUN = 'dry_run';

    public const PHASE_TRANSFER = 'transfer';

    /** Kindbezogene Codes (Auflage 272): Kind überspringen, Lauf geht weiter. Alles andere ist schwer. */
    public const CHILD_CODES = [
        'folder_missing', 'file_exists', 'document_invalid', 'not_found', 'not_allowed', 'invalid_request',
        // eigene Codes des Sammellaufs
        'dry_run_missing', 'not_linked', 'no_documents', 'not_entering', 'busy', 'form_right_missing',
    ];

    /** Abbruch nach so vielen Kindern in Folge mit demselben kindbezogenen Code (Auflage 272). */
    public const STREAK_LIMIT = 3;

    /** Meldungen der eigenen Codes (Oberfläche); Escola-Codes aus EscolaTransfers::ERROR_LABELS. */
    public const LABELS = [
        'dry_run_missing' => 'Für dieses Kind fehlt ein gültiger Probelauf – übersprungen.',
        'not_linked' => 'Keine bestätigte Zuordnung zu Escola – übersprungen.',
        'no_documents' => 'Keine signierten Dokumente, die noch zu übertragen sind – übersprungen.',
        'not_entering' => 'Das Kind tritt nicht in die Sekundarschule ein – übersprungen.',
        'repeated_error' => 'Dreimal hintereinander derselbe Fehler – der Sammellauf wurde abgebrochen.',
        'login_required' => 'Bitte zuerst bei Escola anmelden.',
        'batch_unknown' => 'Dieser Sammellauf ist beendet oder unbekannt. Bitte die Seite neu laden.',
        'batch_running' => 'Für diese Einschulung läuft bereits ein Sammellauf.',
        'batch_running_other' => 'In einer anderen Einschulung ist noch ein Sammellauf offen. Bitte diesen zuerst beenden.',
        'two_factor_short' => 'Bitte zuerst den zweiten Faktor neu bestätigen; er muss noch mindestens 2 Minuten gelten.',
        'wrong_phase' => 'Dieser Schritt passt nicht zum Stand des Sammellaufs. Bitte die Seite neu laden.',
        'not_in_plan' => 'Dieses Kind gehört nicht zu diesem Sammellauf.',
        'not_finished' => 'Der Probelauf ist noch nicht für alle Kinder abgeschlossen.',
        'nothing_planned' => 'Kein Kind ist für den Sammellauf bereit.',
        'nothing_to_transfer' => 'Der Probelauf ist für kein Kind gelungen. Es gibt nichts zu übertragen.',
        'busy' => 'Für dieses Kind läuft gerade eine Übertragung.',
        'form_right_missing' => 'Für das Formular fehlt das Recht «Übertrittsformular mit Nationalität und Erstsprache öffnen» – nicht übertragen.',
    ];

    /** Zähler je Phase (nur Zahlen, für das Sicherheitsprotokoll). */
    public const OUTCOMES = ['ok', 'partial', 'failed', 'skipped', 'already'];

    public static function isFatal(string $code): bool
    {
        return ! in_array($code, self::CHILD_CODES, true);
    }

    public static function label(?string $code): ?string
    {
        if ($code === null) {
            return null;
        }

        return self::LABELS[$code] ?? EscolaTransfers::ERROR_LABELS[$code] ?? EscolaTransfers::ERROR_LABELS['provider_error'];
    }

    public static function lockName(string $roundId): string
    {
        return 'escola-batch:'.$roundId;
    }

    /** Sperre höchstens etwas länger als die Escola-Anmeldung (Browser geschlossen: läuft von selbst ab). */
    public static function lockSeconds(): int
    {
        return EscolaSession::minutes() * 60 + 60;
    }

    /** Cache-Schlüssel des Planstands eines Laufs (Lauf-ID, nicht Sitzung: Sitzungswettlauf, Review #116). */
    public static function stateKey(string $batchId): string
    {
        return 'escola-batch-state:'.$batchId;
    }

    /**
     * Lauf beginnen: Sperre der Einschulung holen, Planstand in den Cache (unter der Lauf-ID) und nur Lauf-ID und
     * Einschulung in die Sitzung legen. null = Sperre belegt.
     *
     * @param  list<string>  $planned
     * @return array<string, mixed>|null
     */
    public static function start(Request $request, TransitionRound $round, array $planned): ?array
    {
        $id = (string) Str::uuid();
        if (! Cache::lock(self::lockName($round->id), self::lockSeconds(), $id)->get()) {
            return null;
        }
        $state = [
            'id' => $id,
            'round_id' => $round->id,
            'phase' => self::PHASE_DRY_RUN,
            'planned' => $planned,
            'done' => [],
            'passed' => [],
            'confirmed' => false,
            'started_at' => now()->getTimestamp(),
            'counts' => array_fill_keys(self::OUTCOMES, 0),
            'streak' => ['code' => null, 'count' => 0],
        ];
        $request->session()->put(self::SESSION_KEY, ['batch_id' => $id, 'round_id' => $round->id]);
        self::save($request, $state);

        return $state;
    }

    /**
     * Verweis der Sitzung auf den Lauf (nur Lauf-ID und Einschulung).
     *
     * @return array{batch_id: string, round_id: string}|null
     */
    public static function pointer(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }
        $pointer = $request->session()->get(self::SESSION_KEY);
        if (! is_array($pointer) || ! is_string($pointer['batch_id'] ?? null) || ! is_string($pointer['round_id'] ?? null)) {
            return null;
        }

        return ['batch_id' => $pointer['batch_id'], 'round_id' => $pointer['round_id']];
    }

    /**
     * Laufender Planstand dieser Sitzung (aus dem Cache). Fehlt der Eintrag (Lauf beendet, abgelaufen, alte
     * Sitzungs-ID wiederhergestellt), gilt der Lauf als beendet: Verweis löschen, Sperre freigeben.
     *
     * @return array{id: string, round_id: string, phase: string, planned: list<string>, done: list<string>, passed: list<string>, confirmed: bool, started_at: int, counts: array<string, int>, streak: array{code: string|null, count: int}}|null
     */
    public static function current(Request $request): ?array
    {
        $pointer = self::pointer($request);
        if ($pointer === null) {
            return null;
        }
        $state = Cache::get(self::stateKey($pointer['batch_id']));
        if (! is_array($state) || ($state['id'] ?? null) !== $pointer['batch_id'] || ($state['round_id'] ?? null) !== $pointer['round_id']) {
            self::forget($request);

            return null;
        }

        /** @var array{id: string, round_id: string, phase: string, planned: list<string>, done: list<string>, passed: list<string>, confirmed: bool, started_at: int, counts: array<string, int>, streak: array{code: string|null, count: int}} $state */
        return $state;
    }

    /**
     * Planstand im Cache sichern; läuft wie die Sperre spätestens kurz nach der Escola-Anmeldung ab.
     *
     * @param  array<string, mixed>  $state
     */
    public static function save(Request $request, array $state): void
    {
        $id = (string) $state['id'];
        $pointer = self::pointer($request);
        if ($pointer === null || $pointer['batch_id'] !== $id) {
            // beendet oder anderer Lauf: nichts mehr schreiben
            return;
        }
        $expires = (int) $state['started_at'] + self::lockSeconds();
        $ttl = $expires - now()->getTimestamp();
        if ($ttl <= 0) {
            Cache::forget(self::stateKey($id));

            return;
        }
        Cache::put(self::stateKey($id), $state, $ttl);
    }

    /**
     * Ereignis «Lauf beendet»: nur Einschulung, Kennung, Phase, fester Grund und Zahlen (Auflage 273).
     *
     * @param  array<string, mixed>  $state
     */
    public static function recordEnded(array $state, string $reason): void
    {
        SecurityLog::record('escola.batch_ended', Organization::id(), [
            'round_id' => $state['round_id'],
            'batch_id' => $state['id'],
            'phase' => $state['phase'],
            'reason' => $reason,
            'planned' => count((array) $state['planned']),
            'done' => count((array) $state['done']),
        ] + self::counts($state));
    }

    /**
     * Zähler des Laufs für das Sicherheitsprotokoll (nur Zahlen).
     *
     * @param  array<string, mixed>  $state
     * @return array<string, int>
     */
    public static function counts(array $state): array
    {
        $out = [];
        foreach (self::OUTCOMES as $outcome) {
            $out['count_'.$outcome] = (int) ($state['counts'][$outcome] ?? 0);
        }

        return $out;
    }

    /**
     * Planstand löschen und Sperre der Einschulung freigeben (Aufruf aus EscolaSession::end()). Mit Grund (z. B.
     * «replaced» bei neuer Escola-Anmeldung, «user» beim Abmelden) wird ein noch offener Lauf als beendet protokolliert.
     */
    public static function forget(Request $request, ?string $reason = null): void
    {
        $pointer = self::pointer($request);
        if ($reason !== null && $pointer !== null) {
            $state = Cache::get(self::stateKey($pointer['batch_id']));
            if (is_array($state) && ($state['id'] ?? null) === $pointer['batch_id']) {
                self::recordEnded($state, $reason);
            }
        }
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
        if ($pointer !== null) {
            Cache::forget(self::stateKey($pointer['batch_id']));
            Cache::restoreLock(self::lockName($pointer['round_id']), $pointer['batch_id'])->release();
        }
    }
}
