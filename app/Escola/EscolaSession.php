<?php

namespace App\Escola;

use App\Escola\Lists\EscolaListSession;
use App\Support\Organization;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * Escola-Anmeldung der Verwaltung (Auflage 156): Das Token der Connectors-Sitzung liegt nur serverseitig, nie in einer
 * eigenen Tabelle, einem Cookie, im Browser oder im Protokoll.
 *
 * - Laravel-Sitzung (serverseitig, SESSION_ENCRYPT): Kennung, Token mit dem App-Schlüssel verschlüsselt, Stand
 *   (zweiter Faktor offen bzw. angemeldet), Ablauf höchstens registry.escola.session_minutes (15) nach der Anmeldung.
 * - Cache: nur für die Scheduler-Absicherung eine verschlüsselte Kopie je Kennung mit TTL (Ablauf + 5 Minuten) und ein
 *   Verzeichnis Kennung → Ablauf (ohne Token). `registry:escola-abmelden` (jede Minute) meldet abgelaufene Sitzungen
 *   bei Escola ab, auch wenn die Person den Browser geschlossen hat.
 *
 * Abmelden bei Escola: nach der Übertragung, beim Abmelden (Escola oder Registry), bei Fehlern und bei Ablauf.
 * Sammellauf (#116, Auflage 270): eine Anmeldung je Lauf, die Frist bleibt hart (15 Minuten ab Anmeldung, nie
 * verlängert); end() löscht auch den Planstand des Laufs (EscolaBatch) und gibt seine Sperre frei.
 */
final class EscolaSession
{
    public const SESSION_KEY = 'escola.session';

    /** Feste Gründe beim Abmelden (Sicherheitsprotokoll), dazu die des Sammellaufs (#116). */
    public const REASONS = [
        'user', 'replaced', 'expired', 'invalid', 'error', 'transferred', 'undone',
        'batch_finished', 'batch_aborted', 'batch_error', 'registry_logout', 'ident_logout',
    ];

    private const CACHE_PREFIX = 'escola-session:';

    /** Vom Scheduler bestätigt abgemeldet (ein Tag, ohne Token) */
    private const DONE_PREFIX = 'escola-session:done:';

    private const INDEX_KEY = 'escola-session:index';

    public function __construct(private readonly EscolaClient $client) {}

    public static function minutes(): int
    {
        return max(1, min(15, (int) config('registry.escola.session_minutes', 15)));
    }

    public function start(Request $request, EscolaLogin $login): void
    {
        $this->end($request, 'replaced');
        $handle = Str::random(40);
        $expires = now()->addMinutes(self::minutes())->getTimestamp();
        $request->session()->put(self::SESSION_KEY, [
            'handle' => $handle,
            'token' => Crypt::encryptString($login->token),
            'authenticated' => $login->authenticated,
            'methods' => $login->methods,
            'expires_at' => $expires,
        ]);
        Cache::put(self::CACHE_PREFIX.$handle, Crypt::encryptString($login->token), now()->addMinutes(self::minutes() + 5));
        Cache::lock(self::INDEX_KEY.':lock', 10)->block(5, function () use ($handle, $expires): void {
            $index = self::index();
            $index[$handle] = $expires;
            Cache::put(self::INDEX_KEY, $index, now()->addDay());
        });
        SecurityLog::record('escola.login_started', Organization::id(), ['second_factor' => ! $login->authenticated]);
        if ($login->authenticated) {
            SecurityLog::record('escola.login', Organization::id());
        }
    }

    public function markAuthenticated(Request $request): void
    {
        $state = $this->state($request);
        if ($state !== null) {
            $state['authenticated'] = true;
            $state['methods'] = [];
            $request->session()->put(self::SESSION_KEY, $state);
            SecurityLog::record('escola.login', Organization::id());
        }
    }

    /**
     * Token der laufenden Sitzung; abgelaufene Sitzungen werden dabei bei Escola abgemeldet.
     *
     * @param  bool  $authenticated  nur, wenn der zweite Faktor bestätigt ist
     */
    public function token(Request $request, bool $authenticated = true): ?string
    {
        $state = $this->state($request);
        if ($state === null || ($authenticated && ! $state['authenticated'])) {
            return null;
        }
        try {
            return Crypt::decryptString($state['token']);
        } catch (DecryptException) {
            $this->end($request, 'invalid');

            return null;
        }
    }

    /**
     * Stand für die Oberfläche (ohne Token).
     *
     * @return array{active: bool, authenticated: bool, expires_at: string|null, methods: list<array{id: string, label: string}>}
     */
    public function summary(Request $request): array
    {
        $state = $this->state($request);

        return [
            'active' => $state !== null,
            'authenticated' => $state !== null && $state['authenticated'],
            'expires_at' => $state !== null ? date(DATE_ATOM, $state['expires_at']) : null,
            'methods' => $state['methods'] ?? [],
        ];
    }

    /** Ablauf der laufenden Anmeldung (Unix) oder null (Sammellauf #116, Auflage 278). */
    public function expiresAt(Request $request): ?int
    {
        return $this->state($request)['expires_at'] ?? null;
    }

    /** Bei Escola abmelden und alles vergessen (Grund nur als fester Code ins Sicherheitsprotokoll). */
    public function end(Request $request, string $reason): void
    {
        // Sammellauf (#116, Auflage 270): Planstand löschen und Sperre der Einschulung freigeben, auch ohne Anmeldung
        EscolaBatch::forget($request, $reason);
        // Abmelden von der Registry beendet auch die Anmeldung für Klassenlisten (#896)
        if (in_array($reason, ['registry_logout', 'ident_logout'], true)) {
            app(EscolaListSession::class)->end($request, $reason);
        }
        $state = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        if (! is_array($state)) {
            return;
        }
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->forget(EscolaTransfers::SESSION_DRY_RUNS);
        $handle = (string) ($state['handle'] ?? '');
        if ($handle !== '' && Cache::pull(self::DONE_PREFIX.$handle) === true) {
            return;   // der Scheduler hat sie schon abgemeldet und protokolliert; ein zweiter Versuch stünde als Fehlschlag da
        }
        $error = $this->logout((string) ($state['token'] ?? ''));
        self::forget($handle);
        if ($error !== null) {
            SecurityLog::step('escola.logout', null, 'failed', Organization::id(), ['reason' => $reason, 'error' => $error]);

            return;
        }
        SecurityLog::record('escola.logout', Organization::id(), ['reason' => $reason]);
    }

    /** Scheduler-Absicherung: abgelaufene Sitzungen bei Escola abmelden. Gibt die Anzahl zurück. */
    public function logoutExpired(): int
    {
        $now = now()->getTimestamp();
        $count = 0;
        $failed = [];
        foreach (self::index() as $handle => $expires) {
            if ($expires > $now) {
                continue;
            }
            $encrypted = Cache::get(self::CACHE_PREFIX.$handle);
            if (is_string($encrypted)) {
                $error = $this->logout($encrypted);
                if ($error === null) {
                    Cache::put(self::DONE_PREFIX.$handle, true, now()->addDay());
                    $count++;
                } else {
                    $failed[$error] = ($failed[$error] ?? 0) + 1;
                }
            }
            self::forget($handle);
        }
        if ($count > 0) {
            SecurityLog::record('escola.logout', Organization::id(), ['reason' => 'expired', 'count' => $count], null);
        }
        foreach ($failed as $error => $number) {
            SecurityLog::step('escola.logout', null, 'failed', Organization::id(), ['reason' => 'expired', 'error' => $error, 'count' => $number]);
        }

        return $count;
    }

    /**
     * Bei Escola abmelden. Ein Fehlschlag ändert nichts am Ablauf, das Token wird trotzdem vergessen (#548).
     *
     * @return string|null fester Code des Fehlers ({@see EscolaException::CODES} oder token_unreadable), null = bestätigt abgemeldet
     */
    private function logout(string $encryptedToken): ?string
    {
        try {
            $this->client->logout(Crypt::decryptString($encryptedToken));
        } catch (DecryptException) {
            return 'token_unreadable';
        } catch (EscolaException $e) {
            return $e->code();
        } catch (Throwable) {
            return 'provider_error';
        }

        return null;
    }

    /**
     * Laufende Sitzung; abgelaufen → abmelden und null.
     *
     * @return array{handle: string, token: string, authenticated: bool, methods: list<array{id: string, label: string}>, expires_at: int}|null
     */
    private function state(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }
        $state = $request->session()->get(self::SESSION_KEY);
        if (! is_array($state) || ! is_string($state['token'] ?? null) || ! is_int($state['expires_at'] ?? null)) {
            return null;
        }
        if ($state['expires_at'] <= now()->getTimestamp()) {
            $this->end($request, 'expired');

            return null;
        }

        /** @var array{handle: string, token: string, authenticated: bool, methods: list<array{id: string, label: string}>, expires_at: int} $state */
        return $state;
    }

    private static function forget(string $handle): void
    {
        if ($handle === '') {
            return;
        }
        Cache::forget(self::CACHE_PREFIX.$handle);
        Cache::lock(self::INDEX_KEY.':lock', 10)->block(5, function () use ($handle): void {
            $index = self::index();
            unset($index[$handle]);
            Cache::put(self::INDEX_KEY, $index, now()->addDay());
        });
    }

    /** @return array<string, int> */
    private static function index(): array
    {
        $index = Cache::get(self::INDEX_KEY, []);
        $out = [];
        foreach (is_array($index) ? $index : [] as $handle => $expires) {
            if (is_string($handle) && is_int($expires)) {
                $out[$handle] = $expires;
            }
        }

        return $out;
    }
}
