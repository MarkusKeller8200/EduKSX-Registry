<?php

namespace App\Escola;

/**
 * Austauschbare Anbindung an Escola (#17): heute die Escola-API in EduKSX-Connectors (`apis/escola`, Treiber
 * connectors), in Tests und CI der Treiber fake. Bindung über config('registry.escola.driver') im AppServiceProvider.
 *
 * Regeln für alle Treiber:
 * - Allowlist (EscolaAllowlist, Auflage 150) vor jedem Aufruf mit Schüler-ID; Suchtreffer werden gefiltert.
 * - Das Token der Escola-Sitzung kommt nur als Argument herein (Ablage: App\Escola\EscolaSession, Auflage 156).
 * - Keine Tokens, Passwörter, Codes, Namen, PDF-Inhalte oder Rohantworten in Protokollen oder Ausnahmen; Fehler nur
 *   als feste Codes (EscolaException, Auflagen 160, 165).
 */
interface EscolaClient
{
    /** connectors oder fake */
    public function provider(): string;

    /**
     * Schritt 1: Benutzername und Passwort an Escola weiterreichen (nichts wird gespeichert).
     *
     * @throws EscolaException login_failed, login_not_possible
     */
    public function login(string $username, string $password): EscolaLogin;

    /** @throws EscolaException */
    public function chooseMethod(string $token, string $method): void;

    /**
     * Schritt 2: Code des zweiten Faktors; true = angemeldet.
     *
     * @throws EscolaException code_invalid
     */
    public function verifyCode(string $token, string $code): bool;

    /** @throws EscolaException */
    public function resendCode(string $token): void;

    /**
     * Bei Escola abmelden und die Sitzung der Connectors-API löschen.
     *
     * @throws EscolaException das Abmelden ist nicht bestätigt, die Sitzung bei Escola kann noch offen sein (#548)
     */
    public function logout(string $token): void;

    /**
     * Schüler:innen ohne Klasse bzw. zukünftige (Eintritt in die Sek) nach Nachname; nur IDs der Allowlist.
     *
     * @return list<EscolaStudent>
     *
     * @throws EscolaException
     */
    public function searchStudents(string $token, string $familyName): array;

    /** @throws EscolaException */
    public function student(string $token, int $studentId): EscolaStudent;

    /**
     * Ordner im Dossier (null = Wurzelordner).
     *
     * @throws EscolaException
     */
    public function folder(string $token, int $studentId, ?int $folderId = null): EscolaFolder;

    /**
     * Datei hochladen; mit $dryRun prüft die Connectors-API nur Ordner und Namen (Probelauf).
     *
     * @throws EscolaException
     */
    public function upload(string $token, int $studentId, int $folderId, string $fileName, string $pdf, bool $dryRun): EscolaUpload;

    /**
     * Eigene Datei löschen (Rückgängig); eine bereits gelöschte Datei gilt als gelöscht.
     *
     * @throws EscolaException
     */
    public function delete(string $token, int $studentId, int $fileId): void;
}
