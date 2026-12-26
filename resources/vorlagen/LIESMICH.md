# Vorlagen Übertritt Primar → Sek (Hilfestellung zum Herunterladen)

Nicht öffentlich: Download nur nach Anmeldung (`/verwaltung/vorlagen/{schluessel}`) bzw. mit gültigem Zugang der
Klassenlehrperson (`/uebertritt/vorlagen/{schluessel}`), Allowlist in `App\Http\Controllers\TemplateController`
(Datenschutz-Auflagen 82, 83).

| Schlüssel | Datei | Herkunft |
|---|---|---|
| `zuteilungsentscheid-1` | `uebertritt_ps_sek_antrag_1.docx` | Volksschulamt Kanton Zürich, Zuteilungsentscheid 1 (Frühjahr 2017) |
| `zuteilungsentscheid-2` | `uebertritt_ps_sek_antrag_2.docx` | Volksschulamt Kanton Zürich, Zuteilungsentscheid 2 (Frühjahr 2017) |
| `sek-formular` | `uebertrittsformular_sek.pdf` | Formular einer Sekundarschule, SJ 27/28 (ohne Metadaten, ohne Anschrift, Logo und Namen der Schule, #612). Der Download erzeugt Vorder- und Rückseite mit den Angaben der Schule aus den Einstellungen (Kopf, Hinweis, Einteilungsgesuche), ohne Daten eines Kindes |
| – | `logo_muster.png` | Erfundenes Logo für die Tests; keine Vorgabe (`REGISTRY_FORM_LOGO` setzt das Logo je Instanz) |

Die Word-Dateien sind bereinigt: ohne Autor:innen, ohne OneOffixx-Teile (Namen, E-Mail, Telefon) und ohne lokalen
Vorlagenpfad; der sichtbare Inhalt ist unverändert (Textvergleich nach PDF-Export). Werkzeug: `scripts/docx_bereinigen.py`.

Offen (ZU PRÜFEN vor Echtbetrieb): Nutzungsrecht an Formular und Logo des Kantons Zürich, Zustimmung der Sekundarschule, von der das Formular stammt.
Rechtsgrundlagen: VSG § 32, VSV § 39; Handreichung «Beurteilung und Schullaufbahnentscheide» der Bildungsdirektion.
