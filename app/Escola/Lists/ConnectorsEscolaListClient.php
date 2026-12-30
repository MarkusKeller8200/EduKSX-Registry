<?php

namespace App\Escola\Lists;

use App\Escola\ConnectorsEscolaClient;
use App\Escola\EscolaAllowlist;
use App\Escola\EscolaException;
use App\Escola\EscolaLogin;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;

/**
 * Treiber «connectors» für Klassenlisten (#896). Vertrag mit EduKSX-Connectors `apis/escola`:
 * - POST /api/v1/auth/login {benutzername, passwort, schule, zweck: "klassenliste"}, zweiter Faktor und Abmelden wie bisher.
 * - GET /api/v1/import-lists/classes?stufe=6 → {klassen: [{id, name, schulhaus, lehrperson, stufen, anzahl}]}
 * - POST /api/v1/import-lists {klassen, stufe, spalten} → {spalten, zeilen, weggelassen}, je Kind eine Zeile.
 *
 * Eigener Schlüssel nur für diese Aufrufe. Er dient der Anmeldung und dem Lesen, nie dem Dossier der Sekundarschule.
 */
final class ConnectorsEscolaListClient implements EscolaListClient
{
    private const GRADE = 6;

    private const MAX_CLASSES = 100;

    private readonly ConnectorsEscolaClient $http;

    public function __construct(string $baseUrl, string $apiKey, private readonly int $maxRows, int $timeout = 120)
    {
        // Passwörter und Klassenlisten nie unverschlüsselt: ohne https gilt die Anbindung als nicht eingerichtet
        $baseUrl = str_starts_with($baseUrl, 'https://') ? $baseUrl : '';
        // leere Allowlist: Aufrufe mit Schüler-ID sind mit diesem Schlüssel nicht möglich
        $this->http = new ConnectorsEscolaClient($baseUrl, $apiKey, new EscolaAllowlist([], true), $timeout, followRedirects: false);
    }

    public function login(string $school, string $username, #[\SensitiveParameter] string $password): EscolaLogin
    {
        return $this->http->login($username, $password, ['schule' => $school, 'zweck' => 'klassenliste']);
    }

    public function chooseMethod(string $token, string $method): void
    {
        $this->http->chooseMethod($token, $method);
    }

    public function verifyCode(string $token, #[\SensitiveParameter] string $code): bool
    {
        return $this->http->verifyCode($token, $code);
    }

    public function resendCode(string $token): void
    {
        $this->http->resendCode($token);
    }

    public function logout(string $token): void
    {
        $this->http->logout($token);
    }

    public function classes(string $token): array
    {
        $response = $this->http->call($token, fn (PendingRequest $http): Response => $http->get('/api/v1/import-lists/classes', ['stufe' => self::GRADE]));
        if ($response->status() !== 200) {
            throw EscolaException::fromStatus($response->status());
        }
        $rows = $response->json('klassen');
        if (! is_array($rows)) {
            throw new EscolaException('invalid_response');
        }
        $classes = [];
        foreach (array_slice($rows, 0, self::MAX_CLASSES) as $row) {
            $grades = array_values((array) (is_array($row) ? ($row['stufen'] ?? []) : []));
            // unklare Stufe: die Klasse könnte gemischt sein, ohne dass wir es merken
            if (array_filter($grades, fn (mixed $grade): bool => ! is_int($grade)) !== []) {
                throw new EscolaException('invalid_response');
            }
            if (is_array($row) && is_int($row['id'] ?? null) && $row['id'] > 0 && in_array(self::GRADE, $grades, true)) {
                $classes[] = new EscolaListClass($row['id'], self::text($row['name'] ?? null), self::text($row['schulhaus'] ?? null), self::text($row['lehrperson'] ?? null), $grades, max(0, is_int($row['anzahl'] ?? null) ? $row['anzahl'] : 0));
            }
        }

        return $classes;
    }

    public function table(string $token, array $classIds, array $columns): EscolaListTable
    {
        $response = $this->http->call($token, fn (PendingRequest $http): Response => $http->post('/api/v1/import-lists', [
            'klassen' => $classIds, 'stufe' => self::GRADE, 'spalten' => [...$columns, EscolaListColumns::GRADE],
        ]));
        if ($response->status() !== 200) {
            throw EscolaException::fromStatus($response->status());
        }
        $names = $response->json('spalten');
        $rows = $response->json('zeilen');
        // nur einfache Listen: Mit Namen als Schlüssel wäre die Reihenfolge nicht gesichert (#949)
        if (! is_array($names) || ! array_is_list($names) || ! is_array($rows) || $names === [] || count($rows) > $this->maxRows
            || array_filter($names, fn (mixed $name): bool => ! is_string($name)) !== [] || count(array_unique($names)) !== count($names)) {
            throw new EscolaException('invalid_response');
        }
        $cells = [];
        foreach ($rows as $row) {
            // eine verschobene Zeile würde Angaben dem falschen Feld oder Kind geben: lieber gar nichts laden
            if (! is_array($row) || ! array_is_list($row) || count($row) !== count($names)) {
                throw new EscolaException('invalid_response');
            }
            $cells[] = array_map(self::cell(...), $row);
        }

        return new EscolaListTable($names, $cells, array_values(array_filter((array) $response->json('weggelassen', []), is_string(...))));
    }

    private static function cell(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'Ja' : 'Nein',
            is_scalar($value) => Str::limit(trim((string) $value), 2000, ''),
            default => '',
        };
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? Str::limit(trim(strip_tags((string) $value)), 120, '') : '';
    }
}
