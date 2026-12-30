# Neue Ausgaben der Standardformulare (#962)

Das mitgelieferte Formular V8 (`../v8-*.pdf` und `../v8-*.php`) ist die Ausgabe 1 und **ändert sich nie mehr**: Gedruckte und unterschriebene
Blätter ohne eigene Fassung hängen daran. Der Test `StandardFormTest` hält die Prüfsummen fest.

Ein neues Standardformular ist eine neue Ausgabe in diesem Ordner, ab 2, je Dokument (`personaldaten`, `ze1`, `ze2`, `rueckseite`):

- `<dokument>-<ausgabe>.pdf`: Hintergrund mit zwei Seiten A4, bereinigt mit `App\Transition\Form\Templates\FormBackground::normalize`
- `<dokument>-<ausgabe>.json`: Stellen der Felder, dieselbe Form wie `FormLayout::standard()`, ohne offene Felder und Überdeckungen (Test)

Jede Schule sieht danach unter «Übertritt › Übertrittsformulare» den Hinweis auf das neue Formular, übernimmt es als Entwurf und gibt es selbst
frei. Beim Übernehmen kommt eine Kopie in `form_templates`; eine veröffentlichte Ausgabe trotzdem nie ändern, sondern die nächste anlegen.
