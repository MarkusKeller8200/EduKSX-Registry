<?php

namespace App\Escola\Lists;

use App\Escola\EscolaException;
use App\Escola\EscolaLogin;
use App\Escola\EscolaSession;
use App\Models\SendingMunicipality;
use App\Models\User;
use App\Support\Organization;
use App\Transition\SocialSecurityNumbers;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

/**
 * Anmeldung bei der Escola einer Primarschule (#896), Regeln wie EscolaSession (Auflage 156): Token nur verschlüsselt auf
 * dem Server, höchstens 15 Minuten ab Anmeldung, nie verlängert. Eigener Eintrag in der Sitzung, damit diese Anmeldung nie
 * für das Dossier der Sekundarschule gilt und umgekehrt. Sie gehört zu Konto, Schulgemeinde und Kürzel; ändert sich eines
 * davon, endet sie. `registry:escola-abmelden` meldet abgelaufene Anmeldungen ab, auch bei geschlossenem Browser.
 */
final class EscolaListSession
{
    public const SESSION_KEY = 'escola.list-session';

    private const INDEX_KEY = 'escola-list-session:index';

    public function __construct(private readonly EscolaListClient $client) {}

    public function start(Request $request, User $user, SendingMunicipality $municipality, EscolaLogin $login): void
    {
        $this->end($request, 'replaced');
        $handle = Str::random(40);
        $token = Crypt::encryptString($login->token);
        $expires = now()->addMinutes(EscolaSession::minutes())->getTimestamp();
        $request->session()->put(self::SESSION_KEY, [
            'handle' => $handle, 'token' => $token, 'authenticated' => $login->authenticated, 'methods' => $login->methods, 'expires_at' => $expires,
            'owner' => self::owner($user, $municipality), 'classes' => null,
        ]);
        self::index(function (array $index) use ($handle, $token, $expires): array {
            $index[$handle] = ['token' => $token, 'expires_at' => $expires];

            return $index;
        });
        $this->log('escola.list_login_started', ['second_factor' => ! $login->authenticated]);
        if ($login->authenticated) {
            $this->log('escola.list_login');
        }
    }

    public function markAuthenticated(Request $request): void
    {
        $this->update($request, ['authenticated' => true, 'methods' => []]);
        $this->log('escola.list_login');
    }

    /** Token der laufenden Anmeldung dieser Person für diese Schulgemeinde, sonst null. */
    public function token(Request $request, User $user, SendingMunicipality $municipality, bool $authenticated = true): ?string
    {
        $state = $this->state($request, $user, $municipality);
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

    /** @param  list<EscolaListClass>  $classes */
    public function rememberClasses(Request $request, array $classes): void
    {
        $this->update($request, ['classes' => Crypt::encryptString((string) json_encode(array_map(fn (EscolaListClass $class): array => $class->toArray(), $classes)))]);
    }

    /**
     * Stand für die Oberfläche, ohne Token.
     *
     * @return array{active: bool, authenticated: bool, expires_at: string|null, methods: list<array{id: string, label: string}>, classes: list<array{id: int, name: string, school: string, teacher: string, mixed: bool, students: int}>|null}
     */
    public function summary(Request $request, User $user, SendingMunicipality $municipality): array
    {
        $state = $this->state($request, $user, $municipality);

        return [
            'active' => $state !== null,
            'authenticated' => $state !== null && $state['authenticated'],
            'expires_at' => $state !== null ? date(DATE_ATOM, $state['expires_at']) : null,
            'methods' => $state['methods'] ?? [],
            'classes' => self::classes($state['classes'] ?? null),
            // Führt die Schule die AHV-Nummer noch nicht (#1081, Auflage 2748), steht sie nicht zur Wahl
            'social_security_number' => SocialSecurityNumbers::enabled(),
        ];
    }

    /** Bei Escola abmelden und alles vergessen (Grund aus {@see EscolaSession::REASONS} oder «loaded»). */
    public function end(Request $request, string $reason): void
    {
        $state = $request->hasSession() ? $request->session()->pull(self::SESSION_KEY) : null;
        if (! is_array($state)) {
            return;
        }
        $handle = (string) ($state['handle'] ?? '');
        $open = false;
        self::index(function (array $index) use ($handle, &$open): array {
            $open = isset($index[$handle]);
            unset($index[$handle]);

            return $index;
        });
        // fehlt der Eintrag, hat der Scheduler schon abgemeldet
        if ($open) {
            $this->logout((string) ($state['token'] ?? ''), $reason);
        }
    }

    /** Abgelaufene Anmeldungen bei Escola abmelden. */
    public function logoutExpired(): int
    {
        $expired = [];
        self::index(function (array $index) use (&$expired): array {
            $expired = array_filter($index, fn (array $entry): bool => $entry['expires_at'] <= now()->getTimestamp());

            return array_diff_key($index, $expired);
        });

        return count(array_filter($expired, fn (array $entry): bool => $this->logout($entry['token'], 'expired')));
    }

    private function logout(string $encryptedToken, string $reason): bool
    {
        try {
            $this->client->logout(Crypt::decryptString($encryptedToken));
        } catch (Throwable $e) {
            $error = $e instanceof EscolaException ? $e->code() : ($e instanceof DecryptException ? 'token_unreadable' : 'provider_error');
            SecurityLog::step('escola.list_logout', null, 'failed', Organization::id(), ['reason' => $reason, 'error' => $error]);

            return false;
        }
        $this->log('escola.list_logout', ['reason' => $reason]);

        return true;
    }

    /** @return array{handle: string, token: string, authenticated: bool, methods: list<array{id: string, label: string}>, expires_at: int, owner: string, classes: string|null}|null */
    private function state(Request $request, User $user, SendingMunicipality $municipality): ?array
    {
        $state = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        if (! is_array($state) || ! is_string($state['token'] ?? null) || ! is_int($state['expires_at'] ?? null)) {
            return null;
        }
        if ($state['expires_at'] <= now()->getTimestamp()) {
            $this->end($request, 'expired');

            return null;
        }
        if (! hash_equals(self::owner($user, $municipality), (string) ($state['owner'] ?? ''))) {
            $this->end($request, 'invalid');

            return null;
        }

        /** @var array{handle: string, token: string, authenticated: bool, methods: list<array{id: string, label: string}>, expires_at: int, owner: string, classes: string|null} $state */
        return $state;
    }

    /** @param  array<string, mixed>  $values */
    private function update(Request $request, array $values): void
    {
        $state = $request->session()->get(self::SESSION_KEY);
        if (is_array($state)) {
            $request->session()->put(self::SESSION_KEY, [...$state, ...$values]);
        }
    }

    private static function owner(User $user, SendingMunicipality $municipality): string
    {
        return implode('|', [$user->id, $municipality->id, (string) $municipality->escola_key]);
    }

    /** @return list<array{id: int, name: string, school: string, teacher: string, mixed: bool, students: int}>|null */
    private static function classes(?string $encrypted): ?array
    {
        if ($encrypted === null) {
            return null;
        }
        try {
            /** @var list<array{id: int, name: string, school: string, teacher: string, mixed: bool, students: int}>|null $classes */
            $classes = json_decode(Crypt::decryptString($encrypted), true);
        } catch (DecryptException) {
            return null;
        }

        return $classes;
    }

    /**
     * Verzeichnis offener Anmeldungen für den Scheduler, Token verschlüsselt.
     *
     * @param  callable(array<string, array{token: string, expires_at: int}>): array<string, array{token: string, expires_at: int}>  $change
     */
    private static function index(callable $change): void
    {
        $key = self::INDEX_KEY.':'.Organization::id();
        Cache::lock($key.':lock', 10)->block(5, function () use ($key, $change): void {
            /** @var array<string, array{token: string, expires_at: int}> $index */
            $index = Cache::get($key, []);
            Cache::put($key, $change($index), now()->addHour());
        });
    }

    /** @param  array<string, mixed>  $context */
    private function log(string $event, array $context = []): void
    {
        SecurityLog::record($event, Organization::id(), $context);
    }
}
