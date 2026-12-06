# Abhängigkeiten und Lizenzen – Einschätzung

Stand: 6. Dezember 2026. Vollständige, maschinenlesbare Liste mit Lizenz, Zweck und Quelle:
[`docs/third-party.json`](third-party.json); sie wird monatlich vom Workflow «Fremdkomponenten prüfen» verglichen.

> **Einschätzung, keine Rechtsberatung.** Die Angaben beruhen auf den Lizenzangaben der Pakete (composer.lock,
> package-lock.json) und öffentlichen Informationen der Anbieter. Vor einem Verkauf oder einer Weitergabe an andere
> Schulen braucht es eine Prüfung durch eine Fachperson; Punkte mit **ZU PRÜFEN** zuerst.

## Kurz gesagt

- **Heute (Betrieb für die Sek Bülach, öffentliche Beta):** Alle genutzten Frameworks und Bibliotheken sind kostenlos
  nutzbar. Kosten entstehen nur bei Diensten (Server, geplant Deepsign).
- **Beim Vermarkten** liegen die Hürden nicht bei Laravel, React & Co. (alle MIT), sondern bei:
  1. der **eigenen Lizenz AGPL-3.0** und den **Rechten am Code** (Anstellung),
  2. **Diensten**, die heute über Verträge bzw. Lizenzen der Schule laufen (Microsoft 365, Escola, Deepsign),
  3. **Vorlagen**, die dem Kanton bzw. der Sek Bülach gehören,
  4. einem möglichen **kostenpflichtigen Zusatz** für die geplante exakte PDF-Ausgabe (FPDI PDF-Parser).

## 1. Eigene Repos (EduKSX)

| Repo / Paket                                           | Wofür in der Registry                                            | Lizenz                                    | Vermarkten                                                                  |
| ------------------------------------------------------ | ---------------------------------------------------------------- | ----------------------------------------- | --------------------------------------------------------------------------- |
| **EduKSX-Registry** (dieses Repo)                      | –                                                                | AGPL-3.0-or-later                         | **ZU PRÜFEN** (Abschnitt 4)                                                 |
| [EduKSX-Core](https://github.com/MarkusKeller8200/EduKSX-Core) (`eduksx/core` ^0.4)         | Rollen, Rechte, Protokoll, Sicherheit, Datenänderungen          | MIT                                       | frei                                                                        |
| [EduKSX-UI](https://github.com/MarkusKeller8200/EduKSX-UI) (`@eduksx/ui` 0.5.1)             | Layout, Komponenten, Farben, Ansichten                           | MIT                                       | frei                                                                        |
| [EduKSX-Glossary](https://github.com/MarkusKeller8200/EduKSX-Glossary) – Script             | Abkürzungen erklären (U37), eine Zeile, Version 1.2.0 mit SRI    | MIT (Kern `packages/highlighter`)          | frei                                                                        |
| EduKSX-Glossary – Inhalte                              | Index und Kurztexte für die Erklärbox                            | CC BY 4.0                                 | mit Quellenangabe (zeigt die Erklärbox an); Verfügbarkeit des Dienstes       |
| [EduKSX-Connectors](https://github.com/MarkusKeller8200/EduKSX-Connectors) – `apis/deepsign` | geplant: Signatur und Escola-Dossier                             | **keine Lizenzdatei**                     | Lizenz festlegen; Kosten beim Dienst Deepsign                               |
| [EduKSX-Architektur](https://github.com/MarkusKeller8200/EduKSX-Architektur) | Plattform-Standards (DB, API, Plugins) als Grundlage der Konzepte | GPL-3.0                                   | Dokumentation, wird nicht ausgeliefert                                      |
| [my-github-blueprint](https://github.com/MarkusKeller8200/my-github-blueprint)               | GitHub-Ablauf, Workflows, Prüfskripte                            | MIT                                       | nur Entwicklung                                                             |

Die Glossary-Anwendung selbst steht unter AGPL-3.0; die Registry nutzt davon nur das Script (MIT) und die öffentliche
API, nicht deren Code.

## 2. Frameworks und Bibliotheken

| Komponente                                                    | Lizenz                         | Heute     | Vermarkten                                                                                                                   |
| ------------------------------------------------------------- | ------------------------------ | --------- | ---------------------------------------------------------------------------------------------------------------------------- |
| Laravel 13, Inertia, Wayfinder, Tinker                        | MIT                            | kostenlos | frei (kostenpflichtige Laravel-Dienste wie Cloud, Forge, Nova werden nicht genutzt)                                          |
| React 19, React DOM, React Compiler                           | MIT                            | kostenlos | frei                                                                                                                         |
| Tailwind CSS 4, tailwind-merge, clsx, tw-animate-css          | MIT                            | kostenlos | frei (die kostenpflichtigen Vorlagen «Tailwind Plus» werden nicht genutzt)                                                   |
| Vite+ (`vite-plus`, Vite-Kern), Rolldown, Oxlint, Oxfmt        | MIT                            | kostenlos | frei – Vite+ war 2025 für Firmen als kostenpflichtig angekündigt und ist seit 2026 MIT; Lizenz bei Updates beobachten        |
| TypeScript 7                                                  | Apache-2.0                     | kostenlos | frei (nur beim Bau)                                                                                                          |
| barryvdh/laravel-dompdf                                       | MIT                            | kostenlos | frei                                                                                                                         |
| dompdf, php-font-lib, php-svg-lib (über laravel-dompdf)       | LGPL-2.1 / LGPL-2.1+ / LGPL-3.0+ | kostenlos | **mit Bedingungen:** bei Weitergabe Quellcode der Bibliotheken mitliefern und Austausch erlauben (bei PHP erfüllt); eigene Änderungen an diesen Bibliotheken offenlegen |
| openspout/openspout (Excel-Import .xlsx, #24)                 | MIT                            | kostenlos | frei                                                                                                                         |
| nette/utils, nette/schema (indirekt)                          | BSD-3-Clause oder GPL (wahlweise) | kostenlos | frei (BSD gilt)                                                                                                              |
| Symfony, league/\*, vlucas/phpdotenv u. a. (indirekt)          | MIT / BSD-3-Clause / Apache-2.0 | kostenlos | frei                                                                                                                         |
| lightningcss (nur Bau)                                        | MPL-2.0                        | kostenlos | frei (wird nicht ausgeliefert)                                                                                               |
| caniuse-lite (nur Bau)                                        | CC BY 4.0                      | kostenlos | frei (wird nicht ausgeliefert)                                                                                               |
| Schrift DejaVu Sans (PDF)                                     | Bitstream Vera / gemeinfrei    | kostenlos | frei                                                                                                                         |
| PHPUnit, PHPStan/Larastan, Pint, Mockery, Faker (nur Entwicklung) | MIT / BSD-3-Clause          | kostenlos | frei (wird nicht ausgeliefert)                                                                                               |
| **geplant:** FPDI (U26)                                       | MIT                            | kostenlos | **ZU PRÜFEN:** PDF ab Version 1.5 (komprimierte Struktur) liest nur der kostenpflichtige Zusatz «FPDI PDF-Parser» – vor der Umsetzung mit ZE1/ZE2 und dem Sek-Scan testen; sonst Vorlage einmalig umwandeln |
| **geplant:** TCPDF (U26)                                      | LGPL-3.0+                      | kostenlos | mit Bedingungen wie dompdf                                                                                                   |

Gesamt: 127 PHP-Pakete (88 MIT, 32 BSD-3-Clause, 4 Apache-2.0, 3 LGPL; nette wahlweise BSD oder GPL) und 331
npm-Pakete (260 MIT, 34 Apache-2.0, 12 MPL-2.0 nur Bau, übrige ISC, BSD, 0BSD, BlueOak, CC BY 4.0). Keine Komponente steht unter GPL ohne
Wahlmöglichkeit, keine unter einer Lizenz, die den Verkauf verbietet.

## 3. Dienste und Vorlagen

| Dienst / Vorlage                                     | Heute                                               | Vermarkten                                                                                                     |
| ---------------------------------------------------- | --------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- |
| Hostinger VPS (dev)                                  | kostenpflichtig je Server                           | Betrieb für Kundinnen: Hosting (Schweiz) und Vertrag nach § 25 IDV je Kundin                                    |
| GitHub (Repos, Actions, Container Registry)          | kostenlos für öffentliche Repos                     | private Repos bzw. mehr Actions-Minuten kosten                                                                 |
| EduKSX-Glossary (glossary.eduksx.ch)                 | kostenlos                                           | Datenschutz-Auflagen 103–106 (#45); Verfügbarkeit                                                              |
| Deepsign (geplant)                                   | kostenpflichtig (Abo bzw. je Signatur)              | **ZU PRÜFEN:** Konto je Kundin oder Weiterverrechnung; Vertrag nach § 25 IDV                                    |
| Microsoft 365 / Graph (Mail, später Entra ID)        | über Tenant und Bildungslizenz der Schule           | **ZU PRÜFEN:** Bildungslizenzen gelten für die Schule selbst – ein verkauftes Produkt braucht eigenen Mailversand bzw. den Tenant der Kundin |
| Escola (geplant, über Connectors)                    | Zugang der Schule                                   | **ZU PRÜFEN:** Schnittstelle je Schule; Vereinbarung mit dem Anbieter                                           |
| Zuteilungsentscheid 1 und 2 (Volksschulamt ZH)        | Download für die eigene Schule                      | **ZU PRÜFEN:** Weitergabe in einem Produkt bzw. öffentlich im Repo beim Volksschulamt klären                    |
| Übertrittsformular Sek Bülach                        | Eigentum der Sek Bülach                             | nicht für andere Schulen; je Kundin eigenes Formular                                                           |

## 4. Die eigene Lizenz und die Rechte am Code

- **AGPL-3.0-or-later** erlaubt den Verkauf und den Betrieb gegen Entgelt. Wer die Registry nutzt – auch nur über den
  Browser –, hat aber Anspruch auf den vollständigen Quellcode inklusive eigener Änderungen, und alle dürfen sie
  ebenfalls betreiben und anbieten. Ein Geschäftsmodell geht deshalb eher über **Betrieb, Support, Anpassungen und
  Schulung** als über Lizenzverkauf.
- Eine **geschlossene, kommerzielle Lizenz** (oder eine Doppellizenz) ist nur möglich, wenn alle Rechte am Code bei
  einer Stelle liegen. Beiträge Dritter bräuchten dann eine Vereinbarung (CLA); Pakete von anderen (Abschnitt 2) bleiben
  unter ihrer eigenen Lizenz, was für MIT, BSD, Apache und LGPL unproblematisch ist.
- **ZU PRÜFEN – Rechte bei Anstellung:** Nach schweizerischem Urheberrecht (Art. 17 URG) stehen die Rechte an
  Computerprogrammen, die bei der Ausübung dienstlicher Tätigkeit und in Erfüllung vertraglicher Pflichten entstehen,
  der Arbeitgeberin zu. Ob das für die Registry gilt (Entwicklung neben bzw. ausserhalb des Auftrags, Nutzung für die
  eigene Schule), sollte vor einem Verkauf schriftlich mit der Anstellungsinstanz geklärt werden. Dasselbe gilt für
  EduKSX-Core, EduKSX-UI und die übrigen EduKSX-Repos.
- **Name und Marke** «EduKSX»: vor einem Verkauf auf Verwechslung mit bestehenden Marken prüfen.

## 5. Pflege

- Neue Abhängigkeiten kommen mit Lizenz, Zweck und Einschätzung («vermarkten») in `docs/third-party.json`
  (`python3 .github/blueprint/third_party.py --erfassen` übernimmt neue Pakete; Angaben danach ergänzen).
- Bei Updates auf Lizenzwechsel achten, besonders bei Werkzeugen, die früher kommerziell angekündigt waren (Vite+).
- Diese Seite bei jedem Release und vor einem Verkauf nachführen.
