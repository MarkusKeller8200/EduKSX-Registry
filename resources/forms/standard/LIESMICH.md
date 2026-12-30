# Neue Ausgaben der Standardformulare (#962)

Das mitgelieferte Formular V8 (`../v8-*.pdf` und `../v8-*.php`) ist die Ausgabe 1 und **ändert sich nie mehr**: Gedruckte und unterschriebene
Blätter ohne eigene Fassung hängen daran. Der Test `StandardFormTest` hält die Prüfsummen fest.

Ein neues Standardformular ist eine neue Ausgabe in diesem Ordner, ab 2, je Dokument (`personaldaten`, `ze1`, `ze2`, `rueckseite`):

- `<dokument>-<ausgabe>.pdf`: Hintergrund mit zwei Seiten A4, bereinigt mit `App\Transition\Form\Templates\FormBackground::normalize`
- `<dokument>-<ausgabe>.json`: Stellen der Felder, dieselbe Form wie `FormLayout::standard()`, ohne offene Felder und Überdeckungen (Test)

Jede Schule sieht danach unter «Übertritt › Übertrittsformulare» den Hinweis auf das neue Formular, übernimmt es als Entwurf und gibt es selbst
frei. Beim Übernehmen kommt eine Kopie in `form_templates`; eine veröffentlichte Ausgabe trotzdem nie ändern, sondern die nächste anlegen.

Nach dem Anlegen die Prüfsumme in `StandardFormTest::EDITIONS` eintragen; der Test prüft auch Bereinigung und Seiten.

## Beschriftungen, die nicht jede Schule braucht (#977)

Stehen Abteilungen, Fächer oder Stufen gedruckt auf dem Hintergrund, nennt `labels` in der JSON-Datei die Fläche dazu, in Millimetern. Registry deckt sie
weiss ab, wenn die Schule sie nicht führt, auch in der Vorschau und auf dem leeren Blatt:

```json
"labels": [
    { "for": "division_c", "page": 1, "x": 10, "y": 172, "w": 50, "h": 5 },
    { "for": "french", "page": 1, "x": 74, "y": 172, "w": 60, "h": 5 },
    { "for": "iii", "page": 1, "x": 189, "y": 154, "w": 7, "h": 5 },
    { "for": "levels", "page": 1, "x": 74, "y": 154, "w": 70, "h": 5 }
]
```

- `division_a` bis `division_c`, `mathematics`, `german`, `french`, `english`, `i`, `ii`, `iii`, ein einzelnes Kästchen (`level_french_iii`) und
  `levels` (Titel, wenn die Schule gar keine Stufen führt); derselbe Name darf mehrmals vorkommen
- Pflicht für jede Abteilung, jedes Fach und jede Stufe, für die das Formular ein Kästchen hat (Test, und beim Signieren einer Eildatei)
- Die Fläche darf nichts anderes überdecken; Einträge und Kästchen zeichnet Registry darüber

## Felder, die es im V8 nicht gibt (#977)

Sie stehen in `felder.php`, Dokument → Schlüssel → Beschreibung, und in der JSON-Datei der Ausgabe unter `<seite>.<schluessel>`:

```php
'ze1' => [
    'born_on' => ['type' => 'text', 'label' => 'Kind: Geburtsdatum', 'group' => 'Kind', 'needs' => ['guardian'], 'example' => '14.05.2014'],
],
```

- `type`: `text`, `area` oder `box`; dazu `page` (Seite in der Kennung, sonst 1), `size`, `align`, `style`, `dash`
- `needs` (Pflicht): Rechte, ohne die das Feld leer bleibt (`AddedFields::NEEDS`). `location` für alles, was verrät, wo das Kind lebt oder zur Schule
  geht. `guardian` heisst: Eltern dürfen es sehen; auf Entscheiden und Fördermassnahmen ist es Pflicht, weil die Eltern dieses Blatt erhalten,
  Herkunft und Sprache sind dort nicht möglich. Auf den Personaldaten sieht neue Felder sonst nur das Sekretariat
- `value`: `fn (TransitionStudent $student) => …`, nur für Angaben, die `FormsV8::values()` noch nicht kennt. **Nie** `values()` ergänzen: Das änderte den
  Dokumentcode aller gedruckten Blätter
- Jedes neue Feld prüft zuerst der `privacy-reviewer`: Was `value` liest, kann die Anwendung nicht prüfen. Nie AHV-Nummer und besondere Angaben (K5)
- Ein veröffentlichtes Feld nie ändern oder entfernen, gedruckte Blätter hängen daran
- Eine Eildatei kann nur Felder verwenden, welche die installierte Version schon kennt
