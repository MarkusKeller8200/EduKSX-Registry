# Vorlagen Übertritt Primar → Sek (Hilfestellung zum Herunterladen)

Nicht öffentlich: Download nur nach Anmeldung (`/verwaltung/vorlagen/{schluessel}`) bzw. mit gültigem Zugang der
Klassenlehrperson (`/uebertritt/vorlagen/{schluessel}`), Allowlist in `App\Http\Controllers\TemplateController`
(Datenschutz-Auflagen 82, 83).

| Schlüssel | Datei | Herkunft |
|---|---|---|
| `zuteilungsentscheid-1` | `uebertritt_ps_sek_antrag_1.docx` | Volksschulamt Kanton Zürich, Zuteilungsentscheid 1 (Frühjahr 2017) |
| `zuteilungsentscheid-2` | `uebertritt_ps_sek_antrag_2.docx` | Volksschulamt Kanton Zürich, Zuteilungsentscheid 2 (Frühjahr 2017) |
| `formular-sek-buelach` | `uebertrittsformular_sek_buelach.pdf` | Sekundarschule Bülach, Formular SJ 27/28 (Originaldatei, ohne Metadaten). Der Download erzeugt Vorder- und Rückseite mit den Angaben der Schule aus den Einstellungen (Kopf, Hinweis, Einteilungsgesuche), ohne Daten eines Kindes |
| – | `logo_sek_buelach.png` | Logo der Sek Bülach aus der Vorlage; Vorgabe für `REGISTRY_FORM_LOGO` |

Die Word-Dateien sind bereinigt: ohne Autor:innen, ohne OneOffixx-Teile (Namen, E-Mail, Telefon) und ohne lokalen
Vorlagenpfad; der sichtbare Inhalt ist unverändert (Textvergleich nach PDF-Export). Werkzeug: `scripts/docx_bereinigen.py`.

Offen (ZU PRÜFEN vor Echtbetrieb): Nutzungsrecht an Formular und Logo des Kantons Zürich, Zustimmung der Sek Bülach.
Rechtsgrundlagen: VSG § 32, VSV § 39; Handreichung «Beurteilung und Schullaufbahnentscheide» der Bildungsdirektion.
