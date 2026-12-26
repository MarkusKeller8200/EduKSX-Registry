<?php

namespace App\Escola;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Treiber «fake» für Tests, CI und Entwicklung ohne Escola (Auflage 166): nichts verlässt die Anwendung. Erfundene
 * Schüler:innen (Testobjekte 649 und 650, dazu 651 und 9001 ausserhalb der Allowlist) mit je einem Dossier: Wurzel
 * «Schüler:innen-Dokumente», Unterordner «Übertritt» und «Schulleitung und SHP» (nicht sichtbar) und
 * «Elterninformation» (für Eltern sichtbar). Anmeldung: jedes Passwort ausser «falsch», danach Code 123456. Stand
 * (Sitzungen, Dateien) im Cache, damit auch Scheduler und mehrere Anfragen ihn sehen; keine echten Personendaten.
 */
final class FakeEscolaClient implements EscolaClient
{
    public const CODE = '123456';

    public const ROOT_FOLDER = 63;

    /** Ordner-ID → [Name, sichtbar für Eltern, sichtbar für Schüler:innen] */
    public const FOLDERS = [
        64 => ['Übertritt', false, false],
        65 => ['Schulleitung und SHP', false, false],
        66 => ['Elterninformation', true, false],
    ];

    /** Escola-ID → [Nachname, Vorname, Geburtsdatum, Stand] (erfunden) */
    public const STUDENTS = [
        649 => ['TEST', 'TEST', '2013-01-01', 'zukünftig'],
        650 => ['SuS', 'SuS', '2013-01-01', 'zukünftig'],
        651 => ['SuS', 'Ausserhalb', '2014-02-02', 'zukünftig'],
        9001 => ['Bärtschi', 'Zoë', '2015-03-12', 'ohne Klasse'],
    ];

    private const PREFIX = 'escola-fake:';

    /** @var list<string> Aufrufe als «methode:argumente» (ohne Inhalte) */
    public array $calls = [];

    /** @var list<array{student: int, folder: int, name: string, pdf: string, dry_run: bool}> nur Tests */
    public array $uploads = [];

    /** Zuletzt ausgegebenes Token (nur Tests: Prüfung, dass es nirgends auftaucht) */
    public ?string $lastToken = null;

    /** @var array<string, string> Methode → Fehlercode für den nächsten Aufruf */
    private array $failNext = [];

    public function __construct(private readonly EscolaAllowlist $allowlist) {}

    public function provider(): string
    {
        return 'fake';
    }

    public function login(string $username, string $password): EscolaLogin
    {
        $this->maybeFail('login');
        $this->calls[] = 'login';
        if ($username === '' || $password === 'falsch') {
            throw new EscolaException('login_failed');
        }
        $token = 'fake'.Str::lower(Str::random(32));
        $this->lastToken = $token;
        Cache::put(self::PREFIX.'session:'.$token, 'second_factor', now()->addHours(8));

        return new EscolaLogin($token, false, [['id' => 'totp', 'label' => 'Authentifizierungs-App'], ['id' => 'sms', 'label' => 'SMS']]);
    }

    public function chooseMethod(string $token, string $method): void
    {
        $this->maybeFail('chooseMethod');
        $this->calls[] = 'chooseMethod:'.$method;
        $this->session($token, false);
    }

    public function verifyCode(string $token, string $code): bool
    {
        $this->maybeFail('verifyCode');
        $this->calls[] = 'verifyCode';
        $this->session($token, false);
        if ($code !== self::CODE) {
            throw new EscolaException('code_invalid');
        }
        Cache::put(self::PREFIX.'session:'.$token, 'authenticated', now()->addHours(8));

        return true;
    }

    public function resendCode(string $token): void
    {
        $this->maybeFail('resendCode');
        $this->calls[] = 'resendCode';
        $this->session($token, false);
    }

    public function logout(string $token): void
    {
        $this->maybeFail('logout');
        $this->calls[] = 'logout';
        Cache::forget(self::PREFIX.'session:'.$token);
    }

    public function searchStudents(string $token, string $familyName): array
    {
        $this->maybeFail('searchStudents');
        $this->session($token);
        $this->calls[] = 'searchStudents';
        $needle = Str::lower(Str::ascii(trim($familyName)));
        $found = [];
        foreach (self::STUDENTS as $id => [$family, $given, , $state]) {
            if ($needle !== '' && $this->allowlist->allows($id) && str_contains(Str::lower(Str::ascii($family)), $needle)) {
                $found[] = new EscolaStudent($id, $family, $given, null, $state);
            }
        }

        return $found;
    }

    public function student(string $token, int $studentId): EscolaStudent
    {
        $id = $this->allowlist->assert($studentId);
        $this->maybeFail('student');
        $this->session($token);
        $this->calls[] = 'student:'.$id;
        if (! isset(self::STUDENTS[$id])) {
            throw new EscolaException('not_found');
        }
        [$family, $given, $born] = self::STUDENTS[$id];

        return new EscolaStudent($id, $family, $given, $born);
    }

    public function folder(string $token, int $studentId, ?int $folderId = null): EscolaFolder
    {
        $id = $this->allowlist->assert($studentId);
        $this->maybeFail('folder');
        $this->session($token);
        $this->calls[] = 'folder:'.$id.':'.($folderId ?? 'root');
        if (! isset(self::STUDENTS[$id])) {
            throw new EscolaException('not_found');
        }
        $folders = $this->folders();
        if ($folderId === null || $folderId === self::ROOT_FOLDER) {
            return new EscolaFolder(self::ROOT_FOLDER, 'Schüler:innen-Dokumente', ['Schüler:innen-Dokumente'], false, false, array_map(
                fn (int $fid, array $f): array => ['id' => $fid, 'name' => $f[0], 'visible_to_guardians' => $f[1], 'visible_to_students' => $f[2]],
                array_keys($folders),
                $folders,
            ), $this->fileNames($id, self::ROOT_FOLDER));
        }
        if (! isset($folders[$folderId])) {
            throw new EscolaException('not_found');
        }
        [$name, $guardians, $students] = $folders[$folderId];

        return new EscolaFolder($folderId, $name, ['Schüler:innen-Dokumente', $name], $guardians, $students, [], $this->fileNames($id, $folderId));
    }

    public function upload(string $token, int $studentId, int $folderId, string $fileName, string $pdf, bool $dryRun): EscolaUpload
    {
        $id = $this->allowlist->assert($studentId);
        $this->maybeFail('upload');
        $this->session($token);
        $this->calls[] = 'upload:'.$id.':'.$folderId.($dryRun ? ':dry_run' : '');
        $this->uploads[] = ['student' => $id, 'folder' => $folderId, 'name' => $fileName, 'pdf' => $pdf, 'dry_run' => $dryRun];
        if (in_array(Str::lower($fileName), array_map(Str::lower(...), $this->fileNames($id, $folderId)), true)) {
            throw new EscolaException('invalid_request');
        }
        if ($dryRun) {
            return new EscolaUpload($folderId, $fileName, strlen($pdf));
        }
        $fileId = (int) Cache::increment(self::PREFIX.'next-file-id') + 5000;
        $files = $this->files();
        $files[$fileId] = ['student' => $id, 'folder' => $folderId, 'name' => $fileName];
        Cache::forever(self::PREFIX.'files', $files);

        return new EscolaUpload($folderId, $fileName, strlen($pdf), $fileId);
    }

    public function delete(string $token, int $studentId, int $fileId): void
    {
        $id = $this->allowlist->assert($studentId);
        $this->maybeFail('delete');
        $this->session($token);
        $this->calls[] = 'delete:'.$id.':'.$fileId;
        $files = $this->files();
        if (isset($files[$fileId]) && $files[$fileId]['student'] === $id) {
            unset($files[$fileId]);
            Cache::forever(self::PREFIX.'files', $files);
        }
    }

    /** Test: Sichtbarkeit eines Ordners ändern (null = unbekannt) bzw. Ordner entfernen. */
    public function setFolder(int $folderId, ?bool $guardians, ?bool $students, bool $remove = false): void
    {
        $folders = $this->folders();
        if ($remove) {
            unset($folders[$folderId]);
        } else {
            $folders[$folderId] = [$folders[$folderId][0] ?? self::FOLDERS[$folderId][0] ?? 'Ordner '.$folderId, $guardians, $students];
        }
        Cache::forever(self::PREFIX.'folders', $folders);
    }

    /** Test: der nächste Aufruf der Methode scheitert mit dem Code. */
    public function failNext(string $method, string $code): void
    {
        $this->failNext[$method] = $code;
    }

    /**
     * Test/Entwicklung: Dateien eines Ordners (Namen mit Endung).
     *
     * @return list<string>
     */
    public function storedFiles(int $studentId, int $folderId): array
    {
        return $this->fileNames($studentId, $folderId);
    }

    public function isActive(string $token): bool
    {
        return Cache::has(self::PREFIX.'session:'.$token);
    }

    private function session(string $token, bool $authenticated = true): void
    {
        $state = Cache::get(self::PREFIX.'session:'.$token);
        if ($state === null || ($authenticated && $state !== 'authenticated')) {
            throw new EscolaException('session_expired');
        }
    }

    /** @return array<int, array{0: string, 1: bool|null, 2: bool|null}> */
    private function folders(): array
    {
        /** @var array<int, array{0: string, 1: bool|null, 2: bool|null}> $folders */
        $folders = Cache::get(self::PREFIX.'folders', self::FOLDERS);

        return $folders;
    }

    /** @return array<int, array{student: int, folder: int, name: string}> */
    private function files(): array
    {
        /** @var array<int, array{student: int, folder: int, name: string}> $files */
        $files = Cache::get(self::PREFIX.'files', []);

        return $files;
    }

    /** @return list<string> */
    private function fileNames(int $studentId, int $folderId): array
    {
        return array_values(array_map(
            fn (array $f): string => $f['name'],
            array_filter($this->files(), fn (array $f): bool => $f['student'] === $studentId && $f['folder'] === $folderId),
        ));
    }

    private function maybeFail(string $method): void
    {
        if (isset($this->failNext[$method])) {
            $code = $this->failNext[$method];
            unset($this->failNext[$method]);

            throw new EscolaException($code);
        }
    }
}
