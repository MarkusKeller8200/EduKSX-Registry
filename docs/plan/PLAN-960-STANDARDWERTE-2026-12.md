# Plan #960–#969: Standardwerte für neue und bestehende Instanzen

Freigabe Projektverantwortliche:r am 30.12.2026 («Alles, dazu Eildatei von EduKSX»). Entscheid AD95, Auflagen ab 2350.

## Stand

| Schritt | Status |
|---|---|
| Übersicht und auf Standard zurückstellen (#960) | Erledigt |
| Eigene Anpassungen mit dem aktuellen Standard vergleichen (#961) | Erledigt |
| Fassung des Standards fest am Übertrittsformular vermerken (#962) | Erledigt |
| Exportieren und importieren (#963) | Erledigt |
| Signierte Standarddatei zwischen zwei Updates (#969), Ablauf in `docs/EILDATEI.md` | Erledigt |
| Titelbilder (#964), Länder und Sprachen (#965), Ferien (#966) | Erledigt |
| Gemeinden (#967) | Erledigt |
| Übersetzungen (#968) | Erledigt |
| Neue Felder und abgedeckte Beschriftungen in neuen Standardformularen (#977) | Erledigt |

## Grundsatz

Der Standard kommt mit dem Image. Die Schule speichert nur, was abweicht; ein Update ändert Angepasstes nie. Eine importierte Datei
gilt als Anpassung der Schule. Nur die signierte Datei von EduKSX (#969) ersetzt den Standard selbst.

## Datenmodell

`standard_bases` (je Organisation, `kind` und `item_key` eindeutig, keine Personendaten):

| Feld | Bedeutung |
|---|---|
| `kind`, `item_key` | Art und Schlüssel, heute nur `setting` |
| `base_sha256`, `base_value` | Standard, auf dem die Anpassung beruht; leer = Grundlage unbekannt (vor #960) |
| `seen_sha256` | Standard, den die Schule zuletzt gesehen hat; weicht der heutige ab, gibt es einen neuen |

Der Vermerk entsteht mit der ersten Anpassung, bleibt bei weiteren und fällt mit dem Zurückstellen weg, immer in derselben
Transaktion wie der Wert.

Schreiben aus `StandardCatalog::HELD` haben den Vermerk immer, auch ohne Anpassung: Ändert sich ihr Standard, schreibt
`registry:standardwerte-nachtragen` nach dem Update den bisherigen Text als Wert der Schule fest (#961).

`form_templates.edition` (#962): Ausgabe von EduKSX, aus der eine Fassung stammt; leer = von der Schule oder V8. `document_codes.form_template_id`
leer heisst für immer V8. Ein `standard_bases`-Eintrag mit `kind` = `form` hält fest, welche Ausgabe die Schule abgelehnt hat.

## Rückweg

Migration zurück löscht nur die Vermerke; Einstellungen bleiben unverändert.
