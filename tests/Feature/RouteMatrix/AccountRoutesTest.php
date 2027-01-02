<?php

namespace Tests\Feature\RouteMatrix;

use EduKSX\Core\Testing\RouteMatrix;

/** Testmatrix: Anmeldung, eigenes Konto und alles Öffentliche. Öffentliche Routen stehen einzeln mit ihrem Grund. */
final class AccountRoutesTest extends RouteMatrixCase
{
    use OfficeAccounts;

    public function matrix(): RouteMatrix
    {
        $matrix = $this->officeMatrix();

        $this->guard($matrix, [
            'GET /anmelden/ziel', 'GET /anmelden/zwei-faktor/codes', 'GET /anmelden/ident/noetig', 'GET /bestaetigen', 'POST /bestaetigen',
            'GET /bestaetigen/fertig', 'GET /bestaetigen/neuer-tab', 'GET /bestaetigen/stand', 'GET /konto/rechte', 'GET /sitemap',
        ], as: 'Lesen', because: 'für jedes angemeldete Konto; betrifft nur die eigene Sitzung und das eigene Konto');
        $this->guard($matrix, ['GET /info/verwaltung', 'GET /info/lehrpersonen/details'], as: 'Lesen', tooLow: 'Schulverwaltung Primar');
        $this->guard($matrix, ['POST /vorschau/mail/{key}/{variant?}' => ['params' => ['key' => 'eltern-zugang', 'variant' => 'standard']]], as: 'Lesen', tooLow: 'Schulverwaltung Primar',
            because: 'Name einer Mailvorlage, kein Datensatz');

        foreach ([
            // Anmeldung
            'GET /anmelden' => 'Anmeldeseite',
            'POST /anmelden' => 'Anmeldung, prüft Adresse und Passwort',
            'GET /anmelden/code' => 'Anmeldung, zweiter Schritt; nur nach richtigem Passwort in der Sitzung',
            'POST /anmelden/code' => 'Anmeldung, prüft den Code des zweiten Faktors',
            'POST /anmelden/code/abbrechen' => 'Anmeldung abbrechen, betrifft nur die eigene Sitzung',
            'GET /anmelden/zwei-faktor' => 'Anmeldung, zweiten Faktor einrichten; nur nach richtigem Passwort in der Sitzung',
            'POST /anmelden/zwei-faktor' => 'Anmeldung, zweiten Faktor einrichten; nur nach richtigem Passwort in der Sitzung',
            'GET /anmelden/bestaetigen/{user}' => 'Link aus der E-Mail, gilt nur mit Signatur',
            'POST /anmelden/bestaetigen/{user}' => 'Link aus der E-Mail, gilt nur mit Signatur',
            'GET /anmelden/passwort/{user}' => 'Link aus der E-Mail, gilt nur mit Signatur',
            'POST /anmelden/passwort/{user}' => 'Link aus der E-Mail, gilt nur mit Signatur',
            'GET /konto/zweiter-faktor/{token}' => 'Link aus der E-Mail, gilt nur mit dem Token',
            'POST /konto/zweiter-faktor/{token}' => 'Link aus der E-Mail, gilt nur mit dem Token',
            'GET /konto/zweiter-faktor/codes' => 'zeigt nur die eben erstellten Codes der eigenen Sitzung',
            'GET /anmelden/ident/abbrechen' => 'Anmeldung mit Ident abbrechen, betrifft nur die eigene Sitzung',
            'GET /anmelden/ident/abgemeldet' => 'Hinweis nach dem Abmelden, ohne Personendaten',
            // Seiten für alle
            'GET /' => 'Startseite', 'GET /info' => 'Informationen für alle', 'GET /info/eltern' => 'Informationen für Eltern',
            'GET /info/eltern/unterschrift.pdf' => 'leeres Merkblatt für Eltern', 'GET /info/lehrpersonen' => 'Informationen für Lehrpersonen, ohne Einzelheiten',
            'GET /info/primarschulverwaltung' => 'Informationen für Primarschulverwaltungen', 'GET /info/schritte' => 'Informationen zum Ablauf', 'GET /hilfe' => 'Hilfe für alle',
            'GET /datenschutz' => 'muss ohne Anmeldung lesbar sein', 'GET /impressum' => 'muss ohne Anmeldung lesbar sein', 'GET /rechtliches' => 'muss ohne Anmeldung lesbar sein',
            'GET /ki-hinweise' => 'muss ohne Anmeldung lesbar sein', 'GET /versionen' => 'Versionsgeschichte, ohne Personendaten',
            'GET /schullogo' => 'Logo der Schule für die Anmeldeseite', 'GET /titelbild/{image}' => 'Titelbild der öffentlichen Seiten',
            // für Maschinen
            'GET /entwickler' => 'Beschreibung der Schnittstelle', 'GET /api/docs' => 'Beschreibung der Schnittstelle', 'GET /openapi/registry-v1.json' => 'Beschreibung der Schnittstelle',
            'GET /.well-known/eduksx-module.json' => 'Angaben zum Modul für die Plattform, ohne Personendaten', 'GET /robots.txt' => 'für Suchmaschinen', 'GET /sitemap.xml' => 'für Suchmaschinen',
            'GET /health' => 'Zustand für die Überwachung, ohne Personendaten', 'GET /up' => 'Zustand für die Überwachung, ohne Personendaten',
            'GET /metrics' => 'Zahlen für die Überwachung; prüft das eigene Token',
            'POST /webhooks/deepsign/{token}' => 'Meldung des Unterschriftendienstes; prüft das Token in der Adresse',
            'POST /api/v1/platform-events' => 'Ereignisse der Plattform; prüft den Dienst selbst',
            'GET /kalender/{token}.ics' => 'Kalender-Abo; gilt nur mit dem Token in der Adresse',
            'GET /storage/{path}' => 'Ablage des Frameworks, gilt nur mit Signatur', 'PUT /storage/{path}' => 'Ablage des Frameworks, gilt nur mit Signatur',
            // unbekannte Adressen
            ...array_fill_keys(array_map(fn (string $method): string => $method.' /{fallbackPlaceholder}', ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'QUERY']), 'unbekannte Adresse, immer 404'),
        ] as $route => $reason) {
            $matrix->public($route, $reason);
        }

        return $matrix;
    }

    /** @return array<string, string> */
    public function exceptions(): array
    {
        return ['POST /abmelden' => 'führt auch das zulässige Konto zur Anmeldung; die Antwort sieht aus wie eine Abweisung'];
    }

    public function test_abmelden_beendet_die_eigene_sitzung(): void
    {
        $this->post('/abmelden')->assertRedirect('/anmelden')->assertSessionMissing('status');
        $this->scene();
        $this->enterAs($this->office('Lesen')->id);
        $this->post('/abmelden')->assertRedirect('/anmelden')->assertSessionHas('status', 'Sie sind abgemeldet.');
        $this->assertGuest();
    }

    protected function scene(): void
    {
        $this->createAccounts();
    }
}
