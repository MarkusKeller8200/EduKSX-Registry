<?php

namespace App\Escola;

use App\Models\TransitionRound;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Sammellauf je Einschulung (#116, Plan P4 Variante A, Datenschutz-Auflagen 270–273): Der Browser ruft je Kind einen
 * Schritt auf, der Server führt den Plan. Planstand nur mit IDs in der serverseitigen Sitzung (`escola.batch`):
 * Kennung des Laufs, Einschulung, Phase (Probelauf bzw. Übertragung), geplante und erledigte Kinder, Kinder mit
 * gelungenem Probelauf, Sammelbestätigung, Zähler und Fehlerfolge. Keine Namen, keine Tokens.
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
        'dry_run_missing', 'not_linked', 'no_documents', 'not_entering',
    ];

    /** Abbruch nach so vielen Kindern in Folge mit demselben kindbezogenen Code (Auflage 272). */
    public const STREAK_LIMIT = 3;

    /** Meldungen der eigenen Codes (Oberfläche); Escola-Codes aus EscolaTransfers::ERROR_LABELS. */
    public const LABELS = [
        'dry_run_missing' => 'Für dieses Kind fehlt ein gültiger Probelauf – übersprungen.',
        'not_linked' => 'Keine bestätigte Zuordnung zu Escola – übersprungen.',
        'no_documents' => 'Keine signierten Dokumente, die noch zu übertragen sind – übersprungen.',
        'not_entering' => 'Das Kind tritt nicht in die Sek Bülach ein – übersprungen.',
        'repeated_error' => 'Dreimal hintereinander derselbe Fehler – der Sammellauf wurde abgebrochen.',
        'login_required' => 'Bitte zuerst bei Escola anmelden.',
        'batch_unknown' => 'Dieser Sammellauf ist beendet oder unbekannt. Bitte die Seite neu laden.',
        'batch_running' => 'Für diese Einschulung läuft bereits ein Sammellauf.',
        'wrong_phase' => 'Dieser Schritt passt nicht zum Stand des Sammellaufs. Bitte die Seite neu laden.',
        'not_in_plan' => 'Dieses Kind gehört nicht zu diesem Sammellauf.',
        'not_finished' => 'Der Probelauf ist noch nicht für alle Kinder abgeschlossen.',
        'nothing_planned' => 'Kein Kind ist für den Sammellauf bereit.',
        'nothing_to_transfer' => 'Der Probelauf ist für kein Kind gelungen. Es gibt nichts zu übertragen.',
        'busy' => 'Die Übertragung für dieses Kind läuft bereits. Bitte das Ergebnis abwarten.',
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

    /**
     * Lauf beginnen: Sperre der Einschulung holen und Planstand in die Sitzung legen. null = Sperre belegt.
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
            'planned' => array_values($planned),
            'done' => [],
            'passed' => [],
            'confirmed' => false,
            'started_at' => now()->getTimestamp(),
            'counts' => array_fill_keys(self::OUTCOMES, 0),
            'streak' => ['code' => null, 'count' => 0],
        ];
        self::save($request, $state);

        return $state;
    }

    /**
     * Laufender Planstand dieser Sitzung.
     *
     * @return array{id: string, round_id: string, phase: string, planned: list<string>, done: list<string>, passed: list<string>, confirmed: bool, started_at: int, counts: array<string, int>, streak: array{code: string|null, count: int}}|null
     */
    public static function current(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }
        $state = $request->session()->get(self::SESSION_KEY);
        if (! is_array($state) || ! is_string($state['id'] ?? null) || ! is_string($state['round_id'] ?? null)) {
            return null;
        }

        /** @var array{id: string, round_id: string, phase: string, planned: list<string>, done: list<string>, passed: list<string>, confirmed: bool, started_at: int, counts: array<string, int>, streak: array{code: string|null, count: int}} $state */
        return $state;
    }

    /** @param  array<string, mixed>  $state */
    public static function save(Request $request, array $state): void
    {
        $request->session()->put(self::SESSION_KEY, $state);
    }

    /** Planstand löschen und Sperre der Einschulung freigeben (Aufruf aus EscolaSession::end()). */
    public static function forget(Request $request): void
    {
        $state = self::current($request);
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
        if ($state !== null) {
            Cache::restoreLock(self::lockName($state['round_id']), $state['id'])->release();
        }
    }
}
