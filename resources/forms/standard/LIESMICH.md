# Neue Ausgaben der Standardformulare (#962)

Das mitgelieferte Formular V8 (`../v8-*.pdf` und `../v8-*.php`) ist die Ausgabe 1 und **ändert sich nie mehr**: Gedruckte und unterschriebene
Blätter ohne eigene Fassung hängen daran. Der Test `StandardFormTest` hält die Prüfsummen fest.

Ein neues Standardformular ist eine neue Ausgabe in diesem Ordner, ab 2, je Dokument (`personaldaten`, `ze1`, `ze2`, `rueckseite`):

- `<dokument>-<ausgabe>.pdf`: Hintergrund mit zwei Seiten A4, bereinigt mit `App\Transition\Form\Templates\FormBackground::normalize`
- `<dokument>-<ausgabe>.json`: Stellen der Felder, dieselbe Form wie `FormLayout::standard()`, ohne offene Felder und Überdeckungen (Test)

Jede Schule sieht danach unter «Übertritt › Übertrittsformulare» den Hinweis auf das neue Formular, übernimmt es als Entwurf und gibt es selbst
frei. Beim Übernehmen kommt eine Kopie in `form_templates`; eine veröffentlichte Ausgabe trotzdem nie ändern, sondern die nächste anlegen.

Nach dem Anlegen die Prüfsumme in `StandardFormTest::EDITIONS` eintragen; der Test prüft auch Bereinigung und Seiten.

Noch nicht möglich, vor der ersten Ausgabe zu ergänzen, falls das Formular es braucht (#977):

- Felder, die es im V8 nicht gibt: `FormCatalog::entries()` liest nur die Layouts von V8.
- Gedruckte Beschriftungen von Abteilungen, Fächern und Stufen abdecken, welche die Schule nicht führt: `FormsV8::offered()` tut das nur beim V8.
