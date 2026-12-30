# Eildatei: Standard zwischen zwei Updates

Mit einer Eildatei liefert EduKSX eine dringende Korrektur an Vorlagen, Terminen oder Formularen, ohne auf das nächste Update zu warten
(#969). Jede Installation spielt sie unter «Administration › Standardwerte › Eildatei einspielen» selbst ein. Auflagen 2362–2365 in
[`DATENSCHUTZ.md`](DATENSCHUTZ.md).

## Grundsätze

- Der Inhalt kommt immer aus dem Code: Zuerst wird die Korrektur wie jede Änderung geprüft und nach `main` übernommen, danach entsteht die
  Eildatei aus diesem Stand. Freien Text nimmt der Befehl nicht an.
- `resources/standard.json` nennt die Fassung des Standards. Wer einen Standardwert ändert, führt `php artisan registry:standard-fassung`
  aus; ein Test verlangt es. Eine Eildatei gilt nur, solange ihre Fassung neuer ist als jene der Installation. Das nächste Update löst sie
  darum von selbst ab.
- Eine Eildatei ersetzt eine frühere ganz. Einträge, die nur in der früheren standen, gehören auch in die neue; die Seite zeigt vor dem
  Einspielen, was sonst zum mitgelieferten Standard zurückkehrt.
- Angepasstes bleibt. Schreiben mit Rechtsmitteln, Pflichten oder Datenschutzhinweis (2354) und Übertrittsformulare gelten erst, wenn die
  Schule sie übernimmt.
- Ist ein einziger Eintrag ungültig, lehnt die Registry die ganze Datei ab.

## Schlüssel

Der private Schlüssel gehört nur Projektverantwortliche:r. Er liegt mit einem Passwort verschlüsselt ausserhalb des Repositorys, nie in einer
Instanz, in GitHub oder in einem Image. KI-Agenten erzeugen, lesen und verwenden ihn nicht.

Beide Befehle sehen Passwort oder Schlüssel. Darum zuerst das Image prüfen und danach genau dieses starten, nie über `:main`: Digest
(`sha256:…`) aus der Zusammenfassung des Laufs «Image» auf GitHub nehmen und den Herkunftsnachweis prüfen. Nur weiterfahren, wenn die Prüfung
gelingt.

```
gh attestation verify oci://ghcr.io/markuskeller8200/eduksx-registry@sha256:… --repo MarkusKeller8200/EduKSX-Registry
```

Einmal einrichten, auf dem eigenen Gerät (Docker), im Ordner für den Schlüssel:

```
docker run --rm -it --network none --entrypoint php -v "${PWD}:/schluessel" ghcr.io/markuskeller8200/eduksx-registry@sha256:… artisan registry:standard-schluessel 2027-1 /schluessel/eildatei-2027-1.json
```

1. Passwort wählen (mindestens 14 Zeichen) und getrennt von der Datei aufbewahren, z. B. im Passwortmanager.
2. Von der Schlüsseldatei eine zweite Kopie an einem anderen Ort ablegen.
3. Die ausgegebene Zeile mit dem **öffentlichen** Schlüssel in `resources/standard-keys.json` eintragen (Pull Request). Ab dem nächsten
   Release nehmen Installationen Eildateien an.

## Eildatei erstellen

Mit dem geprüften Image, das die Korrektur enthält, im gleichen Ordner:

```
docker run --rm -it --network none --entrypoint php -v "${PWD}:/schluessel" ghcr.io/markuskeller8200/eduksx-registry@sha256:… artisan registry:standard-signieren /schluessel/eildatei.json --schluessel=/schluessel/eildatei-2027-1.json --eintrag=mail:eltern-zugang:standard
```

Der Befehl zeigt Fassung und ganzen Inhalt, fragt nach und verlangt das Passwort. Danach die Datei auf einer Test-Installation einspielen und
erst dann an die Schulen geben, zusammen mit der ausgegebenen Prüfsumme.

## Schlüssel wechseln oder sperren

- **Wechsel:** neuen Schlüssel erzeugen und zusätzlich eintragen. Der alte bleibt, bis alle Installationen das Update haben, und wird dann
  entfernt. Vorgesehen mindestens alle zwei Jahre.
- **Sperrung** (Schlüssel verloren oder in fremden Händen): die Zeile sofort aus `resources/standard-keys.json` entfernen und ein Release
  veröffentlichen. Nach dem Update ist eine schon eingespielte Datei dieses Schlüssels gelöscht, der mitgelieferte Standard gilt.
  Schreiben nach 2354, welche die Schule aus der Datei schon übernommen hat, bleiben dagegen ihr Text; sie erscheinen unter «Standardwerte»
  mit «Neuer Standard» und sind von Hand zu prüfen, ebenso freigegebene Übertrittsformulare.
  Bis zum Update kann eine Installation den Schlüssel nicht sperren; darum die Schulen sofort informieren, keine Eildatei einzuspielen.
