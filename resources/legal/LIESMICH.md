# Rechtsgrundlagen auf den Zuteilungsentscheiden (#832, U156)

`1.json` ist der Wortlaut, der auf Seite 2 von `resources/forms/v8-ze1.pdf` und `v8-ze2.pdf` gedruckt ist. Die Datei ändert sich nie.

Ein neuer Rechtsstand kommt als nächste Nummer dazu (`2.json`, `3.json` …) mit denselben Schlüsseln:

- `label`: Name der Fassung, höchstens 120 Zeichen
- `checked_on`: Tag der fachlichen Prüfung (JJJJ-MM-TT), nie der Tag des Drucks
- `laws`: ein bis vier Erlasse mit `heading` (Titel, LS-Nummer, Paragraf) und `paragraphs` (Absätze mit ihrer Nummer am Anfang, zum Beispiel «3 Kann auch so …»; ohne Nummer, wenn der
  Paragraf keine Absätze hat)
- `supplement`: ergänzende Paragrafen
- `collection`: Nachträge der Gesetzessammlung
- `vsa_templates`: Herausgeber und Jahr der Vorlagen des Volksschulamts, unabhängig vom Rechtsstand
- `form_version`: Fassung des Formulars, zu dem der Text geprüft ist

Ab Fassung 2 verwendet das Blatt `v8-ze1-ohne-recht.pdf` bzw. `v8-ze2-ohne-recht.pdf` als Hintergrund, damit der alte Text nicht darunter liegt.
Der Text muss auf das Blatt passen; `LegalBasisTest` prüft jede Datei. Eine neue Fassung gilt für eine Einschulung erst, wenn die Schule sie dort
freigibt. Links in `resources/js/components/legal-basis.tsx` gleichzeitig nachführen.
