<?php

namespace App\Escola\Lists;

use App\Escola\EscolaException;
use App\Escola\EscolaLogin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Treiber «fake» für Tests und Entwicklung ohne Escola (#896): nichts verlässt die Anwendung, alle Personen sind erfunden.
 * Anmeldung: jedes Passwort ausser «falsch», danach Code 123456.
 */
final class FakeEscolaListClient implements EscolaListClient
{
    public const CODE = '123456';

    private const PREFIX = 'escola-liste-fake:';

    /** @var list<string> Aufrufe ohne Inhalte (nur Tests) */
    public array $calls = [];

    public ?string $lastToken = null;

    /** @var array<string, string> */
    private array $failNext = [];

    public function login(string $school, string $username, #[\SensitiveParameter] string $password): EscolaLogin
    {
        $this->call('login:'.$school);
        if ($username === '' || $password === 'falsch') {
            throw new EscolaException('login_failed');
        }
        $this->lastToken = 'liste'.Str::lower(Str::random(32));
        Cache::put(self::PREFIX.$this->lastToken, 'second_factor', now()->addMinutes(15));

        return new EscolaLogin($this->lastToken, false, [['id' => 'totp', 'label' => 'Authentifizierungs-App'], ['id' => 'sms', 'label' => 'SMS']]);
    }

    public function chooseMethod(string $token, string $method): void
    {
        $this->call('chooseMethod:'.$method);
        $this->session($token, false);
    }

    public function verifyCode(string $token, #[\SensitiveParameter] string $code): bool
    {
        $this->call('verifyCode');
        $this->session($token, false);
        if ($code !== self::CODE) {
            throw new EscolaException('code_invalid');
        }
        Cache::put(self::PREFIX.$token, 'authenticated', now()->addMinutes(15));

        return true;
    }

    public function resendCode(string $token): void
    {
        $this->call('resendCode');
        $this->session($token, false);
    }

    public function logout(string $token): void
    {
        $this->call('logout');
        Cache::forget(self::PREFIX.$token);
    }

    public function classes(string $token): array
    {
        $this->call('classes');
        $this->session($token);

        return [
            new EscolaListClass(601, '6a', 'Schulhaus Dorf', 'Lea Muster', [6], 3),
            new EscolaListClass(602, '6b', 'Schulhaus Bach', 'Jonas Muster', [6], 2),
            new EscolaListClass(603, '5/6 M', 'Schulhaus Bach', 'Nina Muster', [5, 6], 3),
        ];
    }

    public function table(string $token, array $classIds, array $columns): EscolaListTable
    {
        $this->call('table:'.implode(',', $classIds));
        $this->session($token);
        $names = [...$columns, EscolaListColumns::GRADE];
        $rows = [];
        foreach (self::children() as $child) {
            if (in_array($child['class_id'], $classIds, true)) {
                $rows[] = array_map(fn (string $name): string => (string) ($child['values'][$name] ?? ''), $names);
            }
        }

        return new EscolaListTable($names, $rows, ['Weitere Bemerkungen (Gesundheit)']);
    }

    /** Test: der nächste Aufruf der Methode scheitert mit dem Code. */
    public function failNext(string $method, string $code): void
    {
        $this->failNext[$method] = $code;
    }

    public function isActive(string $token): bool
    {
        return Cache::has(self::PREFIX.$token);
    }

    /** @return list<array{class_id: int, values: array<string, string>}> */
    private static function children(): array
    {
        $children = [];
        foreach ([
            [601, 'Bergmann', 'Mila', '14.03.2015', '6'], [601, 'Sommer', 'Nino', '02.09.2015', '6'], [601, 'Winter', 'Lia', '21.06.2015', '6'],
            [602, 'Kieselbach', 'Tim', '08.01.2015', '6'], [602, 'Lindner', 'Eva', '30.11.2014', '6'],
            [603, 'Morgental', 'Jan', '17.04.2015', '6'], [603, 'Abendrot', 'Ida', '05.05.2016', '5'], [603, 'Nebel', 'Ole', '11.02.2016', ''],
        ] as $i => [$class, $family, $given, $born, $grade]) {
            [$name, $school, $teacher] = [601 => ['6a', 'Schulhaus Dorf', 'Lea'], 602 => ['6b', 'Schulhaus Bach', 'Jonas'], 603 => ['5/6 M', 'Schulhaus Bach', 'Nina']][$class];
            $children[] = ['class_id' => $class, 'values' => [
                EscolaListColumns::GRADE => $grade, 'S_Name' => $family, 'S_Vorname' => $given, 'S_Geburtsdatum' => $born, 'Escola-ID' => 'P-'.(7000 + $i),
                'S_AHV-Nummer' => sprintf('756.0000.00%02d.00', $i), 'S_Geschlecht' => $i % 2 === 0 ? 'weiblich' : 'männlich', 'S_Nationalität' => 'CH', 'S_Erstsprache' => 'Deutsch',
                'S_Strasse' => 'Musterweg '.($i + 1), 'S_PLZ' => '8888', 'S_Ort' => 'Musterhausen', 'Schulhaus' => $school, 'Klasse' => $name,
                'KLP Name' => 'Muster', 'KLP Vorname' => $teacher, 'KLP E-Mail' => Str::lower($teacher).'.muster@primar-musterhausen.example',
                'Notfallnummer 1' => '000 000 00 00', 'Notfallperson 1' => 'Nachbarin', 'ISR' => 'Nein', 'Konfession' => 'keine', 'Allergien' => $i === 0 ? 'Erfundene Allergie' : '', 'Bemerkungen' => $i === 3 ? 'Nr. 756.0000.0003.00' : '',
                'A_Beziehung' => 'Mutter', 'A_Name' => $family, 'A_Vorname' => 'Anna', 'A_E-Mail' => 'anna.'.Str::lower($family).'@familie.example', 'A_Mobile' => '000 111 22 33', 'A_Sorgeberechtigt' => $i === 1 ? 'Nein' : 'Ja',
                'B_Beziehung' => 'Vater', 'B_Name' => $family, 'B_Vorname' => 'Beat', 'B_E-Mail' => 'beat.'.Str::lower($family).'@familie.example', 'B_Sorgeberechtigt' => $i === 2 ? '' : 'Ja',
            ]];
        }

        return $children;
    }

    private function session(string $token, bool $authenticated = true): void
    {
        $state = Cache::get(self::PREFIX.$token);
        if ($state === null || ($authenticated && $state !== 'authenticated')) {
            throw new EscolaException('session_expired');
        }
    }

    private function call(string $call): void
    {
        $this->calls[] = $call;
        $method = explode(':', $call)[0];
        if (isset($this->failNext[$method])) {
            $code = $this->failNext[$method];
            unset($this->failNext[$method]);

            throw new EscolaException($code);
        }
    }
}
