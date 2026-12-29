<?php

namespace App\Escola\Lists;

use App\Escola\EscolaException;
use App\Escola\EscolaLogin;

/**
 * Klassenlisten aus der Escola einer Primarschule lesen (#896), getrennt vom Hochladen ins Dossier der Sekundarschule
 * (App\Escola\EscolaClient): eigener Schlüssel, eigene Sitzung (EscolaListSession), nur lesen. Welche Adresse zu einem
 * Kürzel gehört, weiss nur EduKSX-Connectors; Registry schickt nie eine Adresse.
 *
 * Fehler nur als feste Codes (EscolaException), nie Tokens, Namen oder Rohantworten.
 */
interface EscolaListClient
{
    /** @throws EscolaException login_failed, login_not_possible */
    public function login(string $school, string $username, string $password): EscolaLogin;

    /** @throws EscolaException */
    public function chooseMethod(string $token, string $method): void;

    /** @throws EscolaException code_invalid */
    public function verifyCode(string $token, string $code): bool;

    /** @throws EscolaException */
    public function resendCode(string $token): void;

    /** @throws EscolaException */
    public function logout(string $token): void;

    /**
     * Klassen mit Kindern der 6. Klasse, auch gemischte.
     *
     * @return list<EscolaListClass>
     *
     * @throws EscolaException
     */
    public function classes(string $token): array;

    /**
     * Liste der gewählten Klassen, je Kind eine Zeile.
     *
     * @param  list<int>  $classIds
     * @param  list<string>  $columns  verlangte Spalten ({@see EscolaListColumns})
     *
     * @throws EscolaException
     */
    public function table(string $token, array $classIds, array $columns): EscolaListTable;
}
