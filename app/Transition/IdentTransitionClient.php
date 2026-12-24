<?php

namespace App\Transition;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * `PUT` und `GET /api/v1/transitions/{transition_id}` bei EduKSX-Ident (#510 Paket 4, KONZEPT-IDENT IA11, UT3): festes Ziel aus der Umgebung,
 * nur TLS, ohne Weiterleitungen, mit eigenem Dienst-Token (Scope `ident:transitions.report`). Eine Antwort gilt nur, wenn sie genau
 * `spec/v2/transition-state` entspricht und denselben Übertritt nennt. Zurück kommen der Stand oder eine Ursache aus fester Liste, nie der
 * Text der Antwort, eine Adresse oder das Token.
 */
final class IdentTransitionClient
{
    /** Ursachen, wie sie unter Administration › System stehen. */
    public const ERRORS = [
        'not_configured' => 'Adresse (https) oder Dienst-Token fehlt',
        'unreachable' => 'EduKSX-Ident ist nicht erreichbar',
        'unauthorized' => 'EduKSX-Ident lehnt das Dienst-Token ab',
        'unknown' => 'EduKSX-Ident kennt die Schule oder den Übertritt nicht',
        'rejected' => 'EduKSX-Ident lehnt die Meldung ab',
        'invalid' => 'Die Antwort von EduKSX-Ident ist ungültig',
        'outdated' => 'EduKSX-Ident hat einen anderen Stand',
    ];

    /** Weit über jeder echten Nummer und weit unter der Grenze der Spalte: Eine Antwort darf den Abschluss hier nie verhindern (Auflage 1526). */
    private const MAX_SEQUENCE = 1_000_000_000;

    private const FIELDS = ['generated_at', 'organization_id', 'sequence', 'state', 'transition_id'];

    public static function configured(): bool
    {
        return self::baseUrl() !== null && self::token() !== null;
    }

    /**
     * Stand melden. `conflict`: Ident hat ihn nicht übernommen und nennt den eigenen (409).
     *
     * @param  array{transition_id: string, organization_id: string, school_year: int, state: string, sequence: int, sending_organizations: list<string>, classes: list<string>, single_cases: list<string>}  $report
     * @return array{state: string, sequence: int, conflict: bool}|string
     */
    public static function put(array $report): array|string
    {
        return self::call('PUT', $report['transition_id'], $report['organization_id'], $report);
    }

    /** @return array{state: string, sequence: int, conflict: bool}|string */
    public static function get(string $transitionId, string $organizationId): array|string
    {
        return self::call('GET', $transitionId, $organizationId);
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array{state: string, sequence: int, conflict: bool}|string
     */
    private static function call(string $method, string $transitionId, string $organizationId, ?array $body = null): array|string
    {
        $base = self::baseUrl();
        $token = self::token();
        if ($base === null || $token === null) {
            return 'not_configured';
        }
        try {
            $request = self::request($token);
            $url = $base.'/api/v1/transitions/'.$transitionId;
            $response = $body === null ? $request->get($url) : $request->put($url, $body);
        } catch (Throwable) {
            return 'unreachable';
        }
        $status = $response->status();
        if ($status === 200 || ($status === 409 && $body !== null)) {
            $state = self::state($response, $transitionId, $organizationId);

            return $state === null ? 'invalid' : $state + ['conflict' => $status === 409];
        }

        return match (true) {
            $status === 401, $status === 403 => 'unauthorized',
            $status === 404 => 'unknown',
            $status === 429, $status >= 500 => 'unreachable',
            default => 'rejected',
        };
    }

    private static function request(string $token): PendingRequest
    {
        return Http::withToken($token)->acceptJson()->asJson()->timeout(20)->connectTimeout(5)->withoutRedirecting();
    }

    /** @return array{state: string, sequence: int}|null */
    private static function state(Response $response, string $transitionId, string $organizationId): ?array
    {
        $data = json_decode($response->body(), true);
        if (! is_array($data)) {
            return null;
        }
        ksort($data);
        if (array_keys($data) !== self::FIELDS || $data['transition_id'] !== $transitionId || $data['organization_id'] !== $organizationId
            || ! in_array($data['state'], ['open', 'closed'], true) || ! is_int($data['sequence']) || $data['sequence'] < 1 || $data['sequence'] > self::MAX_SEQUENCE
            || ! is_string($data['generated_at']) || ! str_ends_with($data['generated_at'], 'Z') || ! self::isTime($data['generated_at'])) {
            return null;
        }

        return ['state' => $data['state'], 'sequence' => $data['sequence']];
    }

    private static function isTime(string $value): bool
    {
        try {
            return preg_match('/^\d{4}-\d{2}-\d{2}T/', $value) === 1 && CarbonImmutable::parse($value)->year > 2000;
        } catch (Throwable) {
            return false;
        }
    }

    private static function baseUrl(): ?string
    {
        $url = config('registry.ident_transitions.url');

        return is_string($url) && str_starts_with($url, 'https://') ? rtrim($url, '/') : null;
    }

    private static function token(): ?string
    {
        $token = config('registry.ident_transitions.token');

        return is_string($token) && trim($token) !== '' ? trim($token) : null;
    }
}
