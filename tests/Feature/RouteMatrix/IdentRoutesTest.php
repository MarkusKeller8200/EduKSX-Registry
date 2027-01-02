<?php

namespace Tests\Feature\RouteMatrix;

use App\Models\User;
use EduKSX\Core\Testing\RouteMatrix;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\EmergencyFixtures;
use Tests\Concerns\RoleModelFixtures;
use Tests\WithIdent;

/**
 * Testmatrix: Anbindung an EduKSX-Ident, mit dem Ersatz für Ident und eingeschaltetem Rollenmodell. Rechte kommen aus Funktionen; die
 * Schulleitung ohne Benutzerverwaltung ist die zu tiefe Rolle.
 */
final class IdentRoutesTest extends RouteMatrixCase
{
    use EmergencyFixtures, OfficeAccounts, RoleModelFixtures, WithIdent;

    private string $emergency = '';

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix()->actor('Notfallkonto', function (): void {
            $this->openSchool(self::OWN_SCHOOL);
            $this->enterAs($this->emergency);
        });
        $tooLow = ['Schulleitung', 'Lesen'];

        $this->guard($matrix, ['GET /admin/benutzer/ident-zuordnung', 'POST /admin/benutzer/ident-zuordnung', 'DELETE /admin/benutzer/ident-zuordnung'], as: 'Administration', tooLow: $tooLow);
        $this->guard($matrix, [
            'POST /admin/benutzer/{user}/ident-anderes-konto', 'POST /admin/benutzer/{user}/ident-anfrage', 'POST /admin/benutzer/{user}/ident-entscheid',
            'POST /admin/benutzer/{user}/ident-freigeben', 'POST /admin/benutzer/{user}/ident-loesen',
        ], as: 'Administration', tooLow: $tooLow, foreign: 'Administration, andere Schule');
        $this->guard($matrix, ['GET /konto/ident', 'DELETE /konto/ident'], as: 'Lesen', because: 'für jedes angemeldete Konto; betrifft nur die eigene Verknüpfung');
        $this->guard($matrix, ['GET /notfall', 'POST /notfall/pruefen'], as: 'Notfallkonto', tooLow: ['Administration', 'Lesen']);

        return $matrix;
    }

    /** Routen des Core, die es nur mit eingeschalteter Anbindung gibt. */
    public static function withIdent(): RouteMatrix
    {
        $matrix = RouteMatrix::make(login: '/anmelden');
        foreach ([
            'GET /anmelden/extern/{provider}' => 'Anmeldung, leitet zu Ident weiter',
            'GET /anmelden/extern/{provider}/rueck' => 'Anmeldung, Rückkehr von Ident; prüft Zustand und Token',
            'GET /anmelden/extern/{provider}/bestaetigen' => 'zweiter Faktor bei Ident; ohne Sitzung über Ident 403',
            'POST /anmelden/extern/abmelden' => 'beendet nur die eigene Sitzung',
            'GET /anmelden/extern/verknuepfen' => 'Anmeldung, Verknüpfung bestätigen; nur nach der Rückkehr von Ident in der Sitzung',
            'POST /anmelden/extern/verknuepfen' => 'Anmeldung, Verknüpfung mit Passwort und Code bestätigen',
            'POST /anmelden/extern/verknuepfen/abbrechen' => 'Anmeldung abbrechen, betrifft nur die eigene Sitzung',
            'POST /anmelden/extern/verknuepfen/anfrage' => 'Anmeldung, Code für die Administration; nur nach der Rückkehr von Ident in der Sitzung',
            'POST /anmelden/extern/verknuepfen/passkey' => 'Anmeldung, Verknüpfung mit Passkey bestätigen',
            'POST /anmelden/extern/verknuepfen/passkey/optionen' => 'Anmeldung, Aufgabe für den Passkey',
            'GET /anmelden/extern/konto' => 'Anmeldung, Hinweis vor einem neuen Konto; nur nach der Rückkehr von Ident in der Sitzung',
            'POST /anmelden/extern/konto' => 'Anmeldung, neues Konto bestätigen; nur nach der Rückkehr von Ident in der Sitzung',
            'POST /anmelden/extern/konto/abbrechen' => 'Anmeldung abbrechen, betrifft nur die eigene Sitzung',
            'POST /anmelden/extern/konto/verknuepfen' => 'Anmeldung, stattdessen ein bestehendes Konto verknüpfen; nur nach der Rückkehr von Ident in der Sitzung',
            'GET /anmelden/extern/konto/angelegt' => 'Hinweis nach dem Anlegen, betrifft nur die eigene Sitzung',
            'GET /anmelden/extern/konto/angaben' => 'geänderte Angaben aus Ident; ohne offenes Angebot in der Sitzung Umleitung zur Startseite (in der Registry aus)',
            'POST /anmelden/extern/konto/angaben' => 'geänderte Angaben übernehmen; nur mit offenem Angebot in der eigenen Sitzung (in der Registry aus)',
            'POST /anmelden/extern/konto/angaben/spaeter' => 'geänderte Angaben zurückstellen, betrifft nur die eigene Sitzung (in der Registry aus)',
            'POST /anmelden/extern/konto/angaben/neu' => 'Angaben aus Ident neu holen, betrifft nur die eigene Sitzung (in der Registry aus)',
        ] as $route => $reason) {
            $matrix->public($route, $reason);
        }

        return $matrix;
    }

    protected function scene(): void
    {
        Http::preventStrayRequests();
        $this->createAccounts();
        $this->switchOn();
        foreach ([self::OTHER_SCHOOL, self::OWN_SCHOOL] as $school) {
            $this->openSchool($school);
            foreach (['Administration' => 'org_admin', 'Schulleitung' => 'pedagogy.principal'] as $name => $function) {
                $this->assign(User::query()->findOrFail($this->accounts[$school.$name]), $function);
            }
        }
        $this->linkIdent($this->office('Administration'));
        $this->linkIdent($this->office('Lesen'), 'fake-sub-0002');
        $this->values = ['user' => $this->office('Lesen')->id];
        $this->emergencyContacts();
        $this->emergency = $this->emergency()->id;
    }
}
