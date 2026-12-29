<?php

namespace App\Escola;

use App\Support\ConnectorsResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Treiber «connectors»: Escola-API in EduKSX-Connectors (`apis/escola`, Vertrag 2.0, Pfade englisch unter /api/v1, Felder wie
 * bisher): Anmeldung POST /api/v1/auth/login {benutzername, passwort} → {status, session, methoden}, …/auth/2fa/method,
 * …/auth/2fa {code}, …/auth/2fa/resend, …/auth/logout (Kopf X-Escola-Session); GET /api/v1/students?ohne_klasse=true,
 * GET …/students/{id}; Dokumente GET …/students/{id}/documents[?ordner_id=],
 * POST …/students/{id}/documents/{ordner}?dateiname=…&probelauf=… (Rohdaten),
 * DELETE …/students/{id}/documents/{datei}?probelauf=false. Schlüssel im Kopf X-API-Key.
 *
 * Allowlist vor jedem Aufruf mit Schüler-ID (Auflage 150). Keine Rohantworten, Tokens oder Namen in Ausnahmen
 * (Auflage 165): Fehler werden auf feste Codes abgebildet, die HTTP-Ausnahmen von Laravel werden nicht verwendet.
 */
final class ConnectorsEscolaClient implements EscolaClient
{
    private const TOKEN_PATTERN = '/^[A-Za-z0-9_\-]{8,200}$/';

    private const METHOD_PATTERN = '/^[A-Za-z0-9_\-]{1,40}$/';

    private const MAX_CANDIDATES = 10;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly EscolaAllowlist $allowlist,
        private readonly int $timeout = 60,
        // Umleitungen folgen; Klassenlisten (#896) nie, sonst gingen Passwort und Schlüssel an eine andere Adresse
        private readonly bool $followRedirects = true,
    ) {}

    public function provider(): string
    {
        return 'connectors';
    }

    /** @param  array<string, string>  $extra  weitere Angaben zur Anmeldung, z. B. Schule und Zweck (#896) */
    public function login(string $username, #[\SensitiveParameter] string $password, array $extra = []): EscolaLogin
    {
        $response = $this->call(null, fn (PendingRequest $http): Response => $http->post('/api/v1/auth/login', [
            'benutzername' => $username,
            'passwort' => $password,
        ] + $extra));
        if ($response->status() === 401) {
            throw new EscolaException('login_failed');
        }
        if ($response->status() === 409) {
            throw new EscolaException('login_not_possible');
        }
        if ($response->status() !== 200) {
            throw EscolaException::fromStatus($response->status());
        }
        $token = $response->json('session');
        $status = $response->json('status');
        if (! is_string($token) || preg_match(self::TOKEN_PATTERN, $token) !== 1 || ! in_array($status, ['angemeldet', '2fa_erforderlich'], true)) {
            throw new EscolaException('invalid_response');
        }

        return new EscolaLogin($token, $status === 'angemeldet', self::methods((array) $response->json('methoden', [])));
    }

    public function chooseMethod(string $token, string $method): void
    {
        if (preg_match(self::METHOD_PATTERN, $method) !== 1) {
            throw new EscolaException('invalid_request');
        }
        $response = $this->call($token, fn (PendingRequest $http): Response => $http->post('/api/v1/auth/2fa/method', ['methode' => $method]));
        if ($response->status() !== 200) {
            throw $response->status() === 401 ? new EscolaException('code_invalid') : EscolaException::fromStatus($response->status());
        }
    }

    public function verifyCode(string $token, #[\SensitiveParameter] string $code): bool
    {
        $response = $this->call($token, fn (PendingRequest $http): Response => $http->post('/api/v1/auth/2fa', ['code' => $code]));
        if ($response->status() === 401) {
            throw new EscolaException('code_invalid');
        }
        if ($response->status() !== 200) {
            throw EscolaException::fromStatus($response->status());
        }

        return $response->json('status') === 'angemeldet';
    }

    public function resendCode(string $token): void
    {
        $response = $this->call($token, fn (PendingRequest $http): Response => $http->post('/api/v1/auth/2fa/resend'));
        if ($response->status() !== 200) {
            throw $response->status() === 401 ? new EscolaException('code_invalid') : EscolaException::fromStatus($response->status());
        }
    }

    public function logout(string $token): void
    {
        $response = $this->call($token, fn (PendingRequest $http): Response => $http->post('/api/v1/auth/logout'));
        if (! $response->successful()) {
            // 503 ist hier ein Ausfall, keine abgelaufene Sitzung: Sie kann bei Escola noch offen sein
            throw $response->status() === 503 ? new EscolaException('provider_error') : EscolaException::fromStatus($response->status());
        }
    }

    public function searchStudents(string $token, string $familyName): array
    {
        $needle = self::normalize($familyName);
        if (mb_strlen($needle) < 2) {
            return [];
        }
        // Die Connectors-Escola-API kennt keinen Namensfilter: ganze Liste laden, hier filtern, nichts speichern
        // (Register Auflage 158; Namensfilter als Issue in EduKSX-Connectors, #45)
        $response = $this->call($token, fn (PendingRequest $http): Response => $http->get('/api/v1/students', ['ohne_klasse' => 'true']));
        if ($response->status() !== 200) {
            throw EscolaException::fromStatus($response->status());
        }
        $found = [];
        foreach ((array) $response->json() as $row) {
            if (! is_array($row) || ! is_int($row['id'] ?? null) || ! $this->allowlist->allows($row['id'])) {
                continue;
            }
            if (! str_contains(self::normalize((string) ($row['nachname'] ?? '')), $needle)) {
                continue;
            }
            $found[] = new EscolaStudent(
                $row['id'],
                self::text($row['nachname'] ?? ''),
                self::text($row['vorname'] ?? ''),
                null,
                self::text($row['klasse'] ?? ($row['status'] ?? '')) ?: null,
            );
            if (count($found) >= self::MAX_CANDIDATES) {
                break;
            }
        }

        return $found;
    }

    public function student(string $token, int $studentId): EscolaStudent
    {
        $id = $this->allowlist->assert($studentId);
        $response = $this->call($token, fn (PendingRequest $http): Response => $http->get('/api/v1/students/'.$id, ['abschnitte' => 'name,personalien']));
        if ($response->status() !== 200) {
            throw EscolaException::fromStatus($response->status());
        }
        if ($response->json('id') !== $id) {
            throw new EscolaException('invalid_response');
        }
        $fields = (array) $response->json('felder', []);

        // Nur Name, Vorname, Geburtsdatum (Auflage 158); alle übrigen Felder werden verworfen
        return new EscolaStudent($id, self::text($fields['name'] ?? ''), self::text($fields['vorname'] ?? ''), self::date($fields['geburtstag'] ?? null));
    }

    public function folder(string $token, int $studentId, ?int $folderId = null): EscolaFolder
    {
        $id = $this->allowlist->assert($studentId);
        $query = $folderId !== null ? ['ordner_id' => $folderId] : [];
        $response = $this->call($token, fn (PendingRequest $http): Response => $http->get('/api/v1/students/'.$id.'/documents', $query));
        if ($response->status() !== 200) {
            throw EscolaException::fromStatus($response->status());
        }
        $folder = $response->json();
        if (! is_array($folder) || ! is_int($folder['id'] ?? null)) {
            throw new EscolaException('invalid_response');
        }
        $subfolders = [];
        foreach ((array) ($folder['unterordner'] ?? []) as $sub) {
            if (is_array($sub) && is_int($sub['id'] ?? null)) {
                $subfolders[] = [
                    'id' => $sub['id'],
                    'name' => self::text($sub['name'] ?? ''),
                    'visible_to_guardians' => self::flag($sub['sichtbar_eltern'] ?? null),
                    'visible_to_students' => self::flag($sub['sichtbar_schueler'] ?? null),
                ];
            }
        }
        $files = [];
        foreach ((array) ($folder['dateien'] ?? []) as $file) {
            if (is_array($file)) {
                $name = self::text($file['name'] ?? '');
                $extension = self::text($file['extension'] ?? '');
                $files[] = $extension !== '' ? $name.'.'.$extension : $name;
            }
        }

        return new EscolaFolder(
            $folder['id'],
            self::text($folder['name'] ?? ''),
            array_values(array_map(fn (mixed $p): string => self::text($p), array_filter((array) ($folder['pfad'] ?? []), 'is_string'))),
            self::flag($folder['sichtbar_eltern'] ?? null),
            self::flag($folder['sichtbar_schueler'] ?? null),
            $subfolders,
            $files,
        );
    }

    public function upload(string $token, int $studentId, int $folderId, string $fileName, string $pdf, bool $dryRun): EscolaUpload
    {
        $id = $this->allowlist->assert($studentId);
        $query = http_build_query(['dateiname' => $fileName, 'probelauf' => $dryRun ? 'true' : 'false']);
        $response = $this->call($token, fn (PendingRequest $http): Response => $http
            ->withBody($pdf, 'application/pdf')
            ->post('/api/v1/students/'.$id.'/documents/'.$folderId.'?'.$query));
        if ($response->status() !== 200) {
            throw EscolaException::fromStatus($response->status());
        }
        if ($response->json('person_id') !== $id || $response->json('ordner_id') !== $folderId || $response->json('probelauf') !== $dryRun) {
            throw new EscolaException('invalid_response');
        }
        $fileId = $response->json('datei_id');
        if (! $dryRun && (! is_int($fileId) || $fileId < 1)) {
            throw new EscolaException('invalid_response');
        }

        return new EscolaUpload($folderId, $fileName, strlen($pdf), $dryRun ? null : $fileId);
    }

    public function delete(string $token, int $studentId, int $fileId): void
    {
        $id = $this->allowlist->assert($studentId);
        $response = $this->call($token, fn (PendingRequest $http): Response => $http->delete('/api/v1/students/'.$id.'/documents/'.$fileId.'?probelauf=false'));
        if ($response->status() === 404) {
            return;
        }
        if ($response->status() !== 200) {
            throw EscolaException::fromStatus($response->status());
        }
        // gelöscht nur mit ausdrücklicher Bestätigung (Auflage 1561)
        if ($response->json('geloescht') !== true) {
            throw new EscolaException('invalid_response');
        }
    }

    /**
     * @internal auch für Klassenlisten (ConnectorsEscolaListClient, #896)
     *
     * @param  callable(PendingRequest): Response  $request
     */
    public function call(?string $token, callable $request): Response
    {
        if ($this->baseUrl === '' || $this->apiKey === '') {
            throw new EscolaException('not_configured');
        }
        $headers = ['X-API-Key' => $this->apiKey];
        if ($token !== null) {
            if (preg_match(self::TOKEN_PATTERN, $token) !== 1) {
                throw new EscolaException('session_expired');
            }
            $headers['X-Escola-Session'] = $token;
        }
        try {
            $response = $request(Http::baseUrl($this->baseUrl)
                ->withHeaders($headers)
                ->acceptJson()
                ->connectTimeout(10)
                ->withOptions($this->followRedirects ? [] : ['allow_redirects' => false])
                ->timeout($this->timeout));
        } catch (ConnectionException) {
            throw new EscolaException('unreachable');
        }
        // Pfad fehlt beim Connector: nie als «nicht gefunden» (= gelöscht) werten
        if (ConnectorsResponse::routeMissing($response)) {
            throw new EscolaException('provider_error');
        }

        return $response;
    }

    /**
     * @param  array<mixed>  $methods
     * @return list<array{id: string, label: string}>
     */
    private static function methods(array $methods): array
    {
        $out = [];
        foreach ($methods as $method) {
            if (! is_array($method)) {
                continue;
            }
            $id = $method['method'] ?? $method['type'] ?? $method['id'] ?? null;
            if (is_int($id)) {
                $id = (string) $id;
            }
            if (! is_string($id) || preg_match(self::METHOD_PATTERN, $id) !== 1) {
                continue;
            }
            // Bezeichnung ohne Telefonnummer (maskedPhoneNumber wird nicht übernommen)
            $label = self::text($method['label'] ?? $method['name'] ?? $id);
            $label = trim((string) preg_replace('/\d[\d\s*\/+-]*\d|\d/', '…', $label));
            $out[] = ['id' => $id, 'label' => Str::limit($label !== '' ? $label : $id, 60)];
        }

        return $out;
    }

    private static function normalize(string $value): string
    {
        return Str::lower(Str::ascii(trim($value)));
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? Str::limit(trim(strip_tags((string) $value)), 120, '') : '';
    }

    private static function flag(mixed $value): ?bool
    {
        return is_bool($value) ? $value : (in_array($value, [0, 1], true) ? (bool) $value : null);
    }

    private static function date(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        foreach (['d.m.Y', 'Y-m-d'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, trim($value));
            } catch (Throwable) {
                continue;
            }
            if ($date !== null && $date->format($format) === trim($value)) {
                return $date->toDateString();
            }
        }

        return null;
    }
}
