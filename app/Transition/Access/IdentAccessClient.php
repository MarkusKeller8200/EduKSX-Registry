<?php

namespace App\Transition\Access;

use App\Models\TransitionScope;
use App\Transition\TransitionReporting;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Codes und Zuweisungen im Übertritt bei EduKSX-Ident (#510 Paket 6d, KONZEPT-IDENT IA13, UT14, UT16): festes Ziel aus der Umgebung, nur TLS,
 * ohne Weiterleitungen, mit eigenem Dienst-Token (Scope `ident:transitions.assign`), getrennt von jenem der Meldung. Eine Antwort gilt nur,
 * wenn sie genau dem Schema entspricht und denselben Übertritt nennt. Zurück kommen geprüfte Angaben oder eine Ursache aus fester Liste, nie
 * der Text der Antwort, eine fremde Adresse, der Code oder das Token.
 */
final class IdentAccessClient
{
    public const ERRORS = [
        'not_configured' => 'Adresse (https) oder eigenes Dienst-Token fehlt',
        'blocked' => 'mit echten Daten gesperrt',
        'unreachable' => 'EduKSX-Ident ist nicht erreichbar',
        'unauthorized' => 'EduKSX-Ident lehnt das Dienst-Token ab',
        'unknown' => 'EduKSX-Ident kennt die Schule oder den Übertritt nicht',
        'conflict' => 'EduKSX-Ident kennt die Kennung schon mit anderem Inhalt',
        'rejected' => 'EduKSX-Ident lehnt die Anfrage ab',
        'limit' => 'Höchstzahl der Codes in diesem Übertritt erreicht',
        'invalid' => 'Die Antwort von EduKSX-Ident ist ungültig',
    ];

    /** Höchstzahl je Übertritt (IA13) */
    public const MAX = 1000;

    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    public static function configured(): bool
    {
        return self::baseUrl() !== null && self::token() !== null;
    }

    /**
     * Code hinterlegen, nur Kennung, Hashwert und Fristende. Gibt die Adresse der Einlöseseite zurück, ohne Code.
     *
     * @return array{redeem_url: string}|string
     */
    public static function deposit(TransitionScope $scope, string $claimId, string $hash, CarbonImmutable $expiresAt): array|string
    {
        $data = self::call('POST', $scope, '/claims', [
            'organization_id' => $scope->organization_id,
            'claims' => [['claim_id' => $claimId, 'claim_hash' => $hash, 'expires_at' => $expiresAt->utc()->format('Y-m-d\TH:i:s\Z')]],
        ]);
        $claims = is_string($data) ? $data : self::readClaims($data);

        return match (true) {
            is_string($claims) => $claims,
            ! array_key_exists($claimId, $claims['claims']) => 'invalid',
            default => ['redeem_url' => $claims['redeem_url']],
        };
    }

    /**
     * Stand der Codes. Eine Kennung, die fehlt, gilt als offen: Der Grund bleibt unbekannt (UT16).
     *
     * @return array<string, bool>|string Kennung → eingelöst
     */
    public static function claims(TransitionScope $scope): array|string
    {
        $data = self::call('GET', $scope, '/claims');
        $claims = is_string($data) ? $data : self::readClaims($data);

        return is_string($claims) ? $claims : $claims['claims'];
    }

    /** Code löschen, samt offener Übergabe. Führt Ident die Kennung nicht mehr, ist er gelöscht. Gibt die Ursache zurück, null = erledigt. */
    public static function deleteClaim(TransitionScope $scope, string $claimId): ?string
    {
        return self::gone($scope, '/claims/'.$claimId, fn (): array|string => self::claims($scope), $claimId);
    }

    /** Einzelne Zuweisung beenden; führt Ident sie nicht mehr, ist sie beendet. */
    public static function endAssignment(TransitionScope $scope, string $assignmentId): ?string
    {
        return self::gone($scope, '/assignments/'.$assignmentId, fn (): array|string => self::assignments($scope), $assignmentId);
    }

    /**
     * Auswahl zum Bestätigen übergeben, je Person ein Eintrag (Fall B). Gleicher Einmalwert mit gleichem Inhalt hat keine zweite Wirkung.
     *
     * @param  array{claim_id: string, function_role: string, scope: array<string, string>, sending_organization: string, valid_until: string, anchor_organization_id?: string}  $assignment
     * @return array{transfer_id: string, expires_at: CarbonImmutable, confirmation_url: string}|string
     */
    public static function handOver(TransitionScope $scope, string $nonce, array $assignment): array|string
    {
        $data = self::call('POST', $scope, '/assignments', ['organization_id' => $scope->organization_id, 'nonce' => $nonce, 'assignments' => [$assignment]]);
        if (is_string($data)) {
            return $data;
        }
        $keys = ['confirmation_url', 'expires_at', 'nonce', 'organization_id', 'received', 'state', 'transfer_id', 'transition_id'];
        $expires = self::time($data['expires_at'] ?? null);
        $transfer = $data['transfer_id'] ?? null;
        if (array_keys($data) !== $keys || $data['nonce'] !== $nonce || $data['state'] !== 'awaiting_confirmation' || $data['received'] !== 1
            || ! self::uuid($transfer) || $expires === null || $expires->isPast() || $expires->greaterThan(now()->addMinutes(11))
            || ! self::trusted($data['confirmation_url'], 'transfer='.$transfer)) {
            return 'invalid';
        }

        return ['transfer_id' => $transfer, 'expires_at' => $expires, 'confirmation_url' => $data['confirmation_url']];
    }

    /**
     * Gültige Zuweisungen des Übertritts, je Kennung.
     *
     * @return array<string, array{claim_id: string|null, function_role: string, scope: array<string, string>, valid_until: string}>|string
     */
    public static function assignments(TransitionScope $scope): array|string
    {
        $data = self::call('GET', $scope, '/assignments');
        if (is_string($data)) {
            return $data;
        }
        if (array_keys($data) !== ['assignments', 'generated_at', 'organization_id', 'transition_id'] || self::time($data['generated_at']) === null
            || ! is_array($data['assignments']) || ! array_is_list($data['assignments']) || count($data['assignments']) > self::MAX) {
            return 'invalid';
        }
        $assignments = [];
        foreach ($data['assignments'] as $row) {
            $assignment = self::assignment($row);
            if ($assignment === null || isset($assignments[$row['assignment_id']])) {
                return 'invalid';
            }
            $assignments[$row['assignment_id']] = $assignment;
        }

        return $assignments;
    }

    /** @return array{claim_id: string|null, function_role: string, scope: array<string, string>, valid_until: string}|null */
    private static function assignment(mixed $row): ?array
    {
        if (! is_array($row)) {
            return null;
        }
        $claim = $row['claim_id'] ?? null;
        $subject = $row['sub'] ?? null;
        $scope = $row['scope'] ?? null;
        $role = $row['function_role'] ?? null;
        $until = $row['valid_until'] ?? null;
        if (array_diff(array_keys($row), ['assignment_id', 'claim_id', 'sub', 'function_role', 'scope', 'valid_until']) !== [] || ! self::uuid($row['assignment_id'] ?? null)
            || array_key_exists('claim_id', $row) === array_key_exists('sub', $row) || ($claim !== null ? ! self::uuid($claim) : ! is_string($subject))
            || ! is_string($role) || preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*){1,2}$/D', $role) !== 1
            || ! is_array($scope) || count($scope) !== 1 || ! in_array(array_key_first($scope), ['transition_class', 'transition_case', 'sending_organization'], true)
            || ! self::uuid(reset($scope)) || ! is_string($until) || ! CarbonImmutable::canBeCreatedFromFormat($until, 'Y-m-d')) {
            return null;
        }

        /** @var array<string, string> $scope */
        return ['claim_id' => $claim, 'function_role' => $role, 'scope' => $scope, 'valid_until' => $until];
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array{claims: array<string, bool>, redeem_url: string}|string
     */
    private static function readClaims(array $data): array|string
    {
        if (array_keys($data) !== ['claims', 'generated_at', 'organization_id', 'redeem_url', 'transition_id'] || self::time($data['generated_at']) === null
            || ! is_array($data['claims']) || ! array_is_list($data['claims']) || count($data['claims']) > self::MAX || ! self::trusted($data['redeem_url'])) {
            return 'invalid';
        }
        $claims = [];
        foreach ($data['claims'] as $row) {
            if (! is_array($row) || count($row) !== 2 || ! self::uuid($row['claim_id'] ?? null) || ! in_array($row['state'] ?? null, ['open', 'redeemed'], true)
                || isset($claims[$row['claim_id']])) {
                return 'invalid';
            }
            $claims[$row['claim_id']] = $row['state'] === 'redeemed';
        }

        return ['claims' => $claims, 'redeem_url' => $data['redeem_url']];
    }

    /**
     * 404 heisst auch «Schule nicht zugeordnet» oder «Übertritt abgeschlossen»: Erledigt ist es nur, wenn die Liste ohne diese Kennung kommt.
     *
     * @param  Closure(): (array<string, mixed>|string)  $list
     */
    private static function gone(TransitionScope $scope, string $path, Closure $list, string $id): ?string
    {
        $answer = self::call('DELETE', $scope, $path);
        if ($answer !== 'unknown') {
            return $answer === [] ? null : (is_string($answer) ? $answer : 'invalid');
        }
        $known = $list();

        return is_string($known) ? $known : (array_key_exists($id, $known) ? 'unknown' : null);
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<array-key, mixed>|string Inhalt mit sortierten Schlüsseln (leer beim Löschen) oder Ursache
     */
    private static function call(string $method, TransitionScope $scope, string $path, ?array $body = null): array|string
    {
        if (! TransitionReporting::allowed()) {
            return 'blocked';   // echte Daten: kein Weg am Schalter vorbei (Auflage 1510)
        }
        $base = self::baseUrl();
        $token = self::token();
        if ($base === null || $token === null) {
            return 'not_configured';
        }
        try {
            $response = Http::withToken($token)->acceptJson()->asJson()->timeout(20)->connectTimeout(5)->withoutRedirecting()
                ->send($method, $base.'/api/v1/transitions/'.$scope->reference.$path, $body === null ? [] : ['json' => $body]);
        } catch (Throwable) {
            return 'unreachable';
        }
        $status = $response->status();
        $expected = match (true) {
            $method === 'DELETE' => 204,
            $method === 'POST' && $path === '/assignments' => 202,
            default => 200,
        };

        return match (true) {
            $status === $expected => $method === 'DELETE' ? [] : self::content($response, $scope),
            $status === 401, $status === 403 => 'unauthorized',
            $status === 404 => 'unknown',
            $status === 409 => 'conflict',
            $status === 429, $status >= 500 => 'unreachable',
            default => 'rejected',
        };
    }

    /** @return array<array-key, mixed>|string */
    private static function content(Response $response, TransitionScope $scope): array|string
    {
        $data = json_decode($response->body(), true);
        if (! is_array($data) || ($data['transition_id'] ?? null) !== $scope->reference || ($data['organization_id'] ?? null) !== $scope->organization_id) {
            return 'invalid';
        }
        ksort($data);

        return $data;
    }

    /**
     * Liegt die Adresse beim eingetragenen Ident (UT16)? Schema, Host und Port nach dem Zerlegen, ohne Benutzerteil und Fragment; als Abfrage
     * genau die erwartete oder keine.
     */
    public static function trusted(mixed $url, ?string $query = null): bool
    {
        $base = parse_url((string) self::baseUrl());
        if (! is_string($url) || strlen($url) > 300 || preg_match('/[\s\\\\[:cntrl:]]/', $url) === 1 || ! is_array($base)) {
            return false;
        }
        $parts = parse_url($url);

        return is_array($parts) && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['fragment']) && ! str_contains($url, '#') && ! str_contains($url, '@')
            && ($parts['query'] ?? null) === $query && ($query !== null || ! str_contains($url, '?')) && ($parts['scheme'] ?? '') === 'https'
            && strtolower($parts['host'] ?? '') === strtolower($base['host'] ?? '-') && ($parts['port'] ?? 443) === ($base['port'] ?? 443) && str_starts_with($parts['path'] ?? '', '/');
    }

    private static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match(self::UUID, $value) === 1;
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
        try {
            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T[\d:.]+Z$/D', $value) === 1 ? CarbonImmutable::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function baseUrl(): ?string
    {
        $url = config('registry.ident_transitions.url');

        return is_string($url) && Str::startsWith($url, 'https://') ? rtrim($url, '/') : null;
    }

    /** Je Scope ein eigenes Token (UT3): Dasselbe wie für die Meldung gilt als nicht eingerichtet. */
    private static function token(): ?string
    {
        $token = trim((string) config('registry.ident_transitions.assign_token'));

        return $token === '' || $token === trim((string) config('registry.ident_transitions.token')) ? null : $token;
    }
}
