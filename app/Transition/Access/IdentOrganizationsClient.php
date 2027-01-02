<?php

namespace App\Transition\Access;

use App\Support\Organization;
use App\Transition\TransitionReporting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Wählbare Schulgemeinden bei EduKSX-Ident (#1045, KONZEPT-IDENT IA17, UT17): nur Kennung und Name, mit eigenem Dienst-Token (Scope
 * `ident:transitions.organizations`), das nie eines der beiden schreibenden ist. Nur auf Abruf, wenn die Schulverwaltung eine Gemeinde
 * ändert; nichts davon wird gespeichert, zwischengespeichert oder protokolliert. Ein Ausfall ist nie eine leere Liste.
 */
final class IdentOrganizationsClient
{
    private const MAX = 1000;

    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D';

    /** Wählen lässt sich nur mit Zugängen über EduKSX-Ident. */
    public static function configured(): bool
    {
        return TransitionCodes::wanted() && TransitionReporting::allowed() && self::baseUrl() !== null && self::token() !== null;
    }

    /** @return array<string, string>|string Kennung → Name, sonst Ursache (Schlüssel von {@see IdentAccessClient::ERRORS}) */
    public static function all(): array|string
    {
        $token = self::token();
        $base = self::baseUrl();
        if (! TransitionCodes::wanted() || $token === null || $base === null) {
            return 'not_configured';
        }
        if (! TransitionReporting::allowed()) {
            return 'blocked';
        }
        try {
            $response = Http::withToken($token)->acceptJson()->timeout(10)->connectTimeout(5)->withoutRedirecting()->get($base.'/api/v1/transition-organizations');
        } catch (Throwable) {
            return 'unreachable';
        }

        return match (true) {
            $response->status() === 200 => self::read(json_decode($response->body(), true)),
            in_array($response->status(), [401, 403], true) => 'unauthorized',
            $response->status() === 429, $response->status() >= 500 => 'unreachable',
            default => 'rejected',
        };
    }

    /** @return array<string, string>|string */
    private static function read(mixed $data): array|string
    {
        if (! is_array($data)) {
            return 'invalid';
        }
        ksort($data);
        if (array_keys($data) !== ['generated_at', 'organization_id', 'organizations'] || $data['organization_id'] !== Organization::id()
            || ! is_string($data['generated_at']) || preg_match('/^\d{4}-\d{2}-\d{2}T[\d:.]+Z$/D', $data['generated_at']) !== 1
            || ! is_array($data['organizations']) || ! array_is_list($data['organizations']) || count($data['organizations']) > self::MAX) {
            return 'invalid';
        }
        $list = [];
        foreach ($data['organizations'] as $row) {
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            $name = is_array($row) ? ($row['name'] ?? null) : null;
            if (! is_array($row) || count($row) !== 2 || ! is_string($id) || preg_match(self::UUID, $id) !== 1 || isset($list[$id]) || $id === Organization::id()
                || ! is_string($name) || mb_strlen($name) > 200 || preg_match('/^[^\x00-\x1f\x7f@<>]+$/Du', $name) !== 1) {
                return 'invalid';
            }
            $list[$id] = $name;
        }

        return $list;
    }

    private static function baseUrl(): ?string
    {
        $url = config('registry.ident_transitions.url');

        return is_string($url) && Str::startsWith($url, 'https://') ? rtrim($url, '/') : null;
    }

    private static function token(): ?string
    {
        $token = trim((string) config('registry.ident_transitions.organizations_token'));
        $others = [trim((string) config('registry.ident_transitions.token')), trim((string) config('registry.ident_transitions.assign_token'))];

        return $token === '' || in_array($token, $others, true) ? null : $token;
    }
}
