# Plan Registry #322 (Teil Eltern): Einmalcode je Anmeldung (RO21 b, Core E103)

Stand 21.12.2026, entschieden per Kachel (Markus: «Eigener zweiter Schritt jetzt»). Variante A: Registry ergänzt ihren eigenen Elternzugang; Umstieg auf Core `GuestAccess` später mit
dem Rest von #322 (access.schema 2). Grundlage: EduKSX-Architektur KONZEPT-ROLLEN RO21 a/b, Core KONZEPT-ROLLEN E103.

## Ausgangslage

| Punkt | Status |
| --- | --- |
| Heute: Link per Mail an die bestätigte Adresse (E1a) + Papiercode aus dem Brief (11 Zeichen, bis Linkablauf ≤ 30 Tage mehrfach gültig) → Sitzung | Erledigt (Befund) |
| RO21 b: Papiercode genügt nie allein; jede Sitzung braucht zusätzlich einen Einmalcode über einen zweiten Kanal, nie über den Brief | Im Test |
| Eltern ohne E-Mail erhalten heute keinen Link → E103 f (Übergabe vor Ort) hat keinen Einstieg; keine SMS in der Registry | Erledigt (Befund) |

## Ablauf neu

| Nr. | Schritt | Status |
| --- | --- | --- |
| P1 | Schritt 1 `POST /eltern/code`: Link (Hash in der Sitzung) + Papiercode wie heute prüfen, gleiche Fehlermeldung, Fehlversuche wie heute. Bei Erfolg **keine** Sitzung: Einmalcode ausstellen und Weiterleitung auf `/eltern/einmalcode` | Im Test |
| P2 | Einmalcode: 8 Zeichen Crockford (wie Core `CODE_LENGTH`), gespeichert nur HMAC (`otp_hash`, über Zugang und Code, App-Schlüssel), gültig 10 Minuten (`otp_expires_at`, RO21 a), einmal. Dazu eine Bestätigung (`challenge`, 256 Bit): Klartext nur in der Serversitzung, in der DB nur SHA-256 (`otp_challenge_hash`) | Im Test |
| P3 | Zustellung per Mail an die bestätigte Adresse der Person (dieselbe wie der Link; RO21 a erlaubt das, weil der Code erst in der laufenden Anmeldung entsteht und ≤ 10 Min. gilt). Nur wenn `confirmed()` gilt. Mail ohne Namen des Kindes, ohne Klasse, ohne Link (Signatur der Gemeinde); nur Code, Gültigkeit, Hinweis «nicht weitergeben / nicht angefordert → Klassenlehrperson». Versandprotokoll mit gekürzter Adresse (Auflage 740), Typ `parent_one_time_code` | Im Test |
| P4 | Drosselung je Zugang: 1 Einmalcode je Minute, 10 je Tag (eigene Zähler, getrennt von `mails_per_day` der Verwaltung). Ein neuer Einmalcode ersetzt den alten | Im Test |
| P5 | Schritt 2 `POST /eltern/einmalcode`: Code + Bestätigung aus der Sitzung + Link-Hash aus der Sitzung; atomar verbrauchen (`UPDATE … WHERE otp_hash = ? AND otp_challenge_hash = ? AND otp_expires_at > now`), danach `usable()` → `ParentSession::start`, Fehlversuche auf 0 | Im Test |
| P6 | Fehlversuche: falscher Einmalcode, falsche/fehlende Bestätigung, abgelaufener Code zählen auf **dieselben** `failed_attempts` wie Schritt 1 (Sperre nach 10, E103 c). Zusätzlich je Einmalcode höchstens 3 Versuche, dann ungültig (zurück zu Schritt 1). Eine Meldung für alle Fehlerfälle | Im Test |
| P7 | Ungültig machen: Widerruf, Sperre, neuer Papiercode, neuer Link, Vermerk «kein Elternzugang», Löschen leeren die drei Felder; `registry:elternzugaenge-aufraeumen` leert abgelaufene Einmalcodes | Im Test |
| P8 | Protokoll (SecurityLog): `parent_access.one_time_code_issued`, `login.succeeded` mit `second_factor = mail`, `login.failed` mit `step`; nur IDs, nie Code, Bestätigung oder Adresse (Auflage 745) | Im Test |
| P9 | Kein Rückfall: ohne Spalten (Migration fehlt) oder ohne bestätigte Adresse keine Sitzung | Im Test |

## Daten

| Nr. | Änderung | Status |
| --- | --- | --- |
| D1 | Migration `parent_accesses`: `otp_hash` string(64) null, `otp_challenge_hash` string(64) null (wie die übrigen Hashes der Tabelle), `otp_expires_at` timestamp null, `otp_attempts` smallint unsigned default 0; Hashes in `$hidden`; Länge per Check | Im Test |
| D2 | Keine neuen Kontaktdaten: der Code geht an die schon bestätigte Adresse der Person aus dem Übertritt. E103 e (eine Adresse je Zugang, Löschung mit Ende ≤ 90 Tage) ist damit über die bestehende Frist des Elternzugangs (Link ≤ 30 Tage, Löschung mit Abschluss der Einschulung, Auflage 744) abgedeckt; Zweckerweiterung der Adresse um «Zustellung des Einmalcodes» im Register DATENSCHUTZ.md festhalten | Im Test |

## Oberfläche und Texte

| Nr. | Änderung | Status |
| --- | --- | --- |
| U1 | `eltern/code`: Knopf «Weiter», Text «Danach erhalten Sie einen Code per E-Mail» | Im Test |
| U2 | Neue Seite `eltern/einmalcode`: «Code aus der E-Mail» (8 Zeichen), gekürzte Adresse, Hinweis 10 Minuten, Link «Neuen Code anfordern» = zurück zu Schritt 1; keine Personendaten; schmale Ansicht, strenge CSP wie die Code-Seite | Im Test |
| U3 | Brief (`ParentLetterPdf`), Info-Seite Eltern, Hilfe, Sitemap, Musterinformation in DATENSCHUTZ.md: drei Teile (Link, Brief, Code per Mail) | Im Test |

## Doku und Tests

| Nr. | Punkt | Status |
| --- | --- | --- |
| T1 | Feature-Tests: ohne Einmalcode keine Sitzung; richtiger Ablauf; falscher/abgelaufener/zweimal verwendeter Code; Bestätigung aus anderer Sitzung; gemeinsame Sperre; Widerruf/neuer Code leert Einmalcode; Mailinhalt ohne Personendaten; Drosselung; Protokoll ohne Code | Im Test |
| T2 | Fixture `loginParent` liest den Einmalcode aus der Mail; Endtest (fremder Link) unverändert | Im Test |
| T3 | DATENSCHUTZ.md (Register, Auflagen), KONZEPT-UEBERTRITT (Elternzugang), CHANGELOG, PROJEKTSTAND, UEBERGABE; Plan nach Abschluss unter docs/plan/ | Im Test |

## Prüfung privacy-reviewer (Plan): «mit Auflagen»

| Nr. | Auflage | Umsetzung | Status |
| --- | --- | --- | --- |
| 1 | Schritt 1 setzt Fehlversuche nicht zurück | `verify()` ohne Rücksetzen, erst Schritt 2 | Im Test |
| 2 | Unbestätigte Adresse vor dem Code prüfen, gleiche Antwort, kein Versand | `verify()` | Im Test |
| 3 | Migration beendet laufende Sitzungen | `2026_12_21_010100` | Im Test |
| 4 | Code nie im Klartext in der Warteschlange | Auftrag erzeugt den Code beim Senden | Im Test |
| 5 | Adresswechsel leert Einmalcode | `EmailConfirmations`, Prüfung in Schritt 2 und im Auftrag | Im Test |
| 6 | Schritt 2 unter IP-Grenze, Ersatzabfrage | Route mit `throttle:parent-access`, `NO_ID` | Im Test |
| 7 | Mail: Code nie im Betreff, neutral, «Schule fragt nie» | `ParentOneTimeCodeMail` | Im Test |
| 8 | Zustand Schritt 1 ≤ 10 Min., neue Sitzungs-ID belegt | `ParentSession::pendingChallenge`, Test | Im Test |
| 9 | Zusätzliche Tests | `ParentOneTimeCodeTest` | Im Test |
| – | Register 733, 740, 745, 747 ergänzt, neu 1278–1282 | `docs/DATENSCHUTZ.md` | Im Test |
| D3 | Mailart `parent_one_time_code` in der Prüfregel von `email_dispatches` (Migration `2026_12_21_010200`) | Migration | Im Test |

## Schlussprüfung (Umsetzung)

| Nr. | Befund | Umsetzung | Status |
| --- | --- | --- | --- |
| R1 | Prüfregel `email_dispatches_type_check` ohne neue Mailart (reviewer, muss) | Migration `2026_12_21_010200` | Im Test |
| R2 | Test lief in die IP-Grenze (reviewer, muss) | Zeit vorgestellt | Im Test |
| R3 | `otp_attempts` nur mit passender Bestätigung (reviewer, privacy-reviewer) | `redeemOneTimeCode` | Im Test |
| R4 | Drosselung atomar (zuerst zählen) | `issueOneTimeCode` | Im Test |
| R5 | Wiederholungslauf setzt Versuche nicht zurück | `SendParentMail` | Im Test |
| R6 | «keine Zustellung» wie unbestätigte Adresse (privacy-reviewer, neu 1283) | `verify()` | Im Test |
| R7 | `#[\SensitiveParameter]` an Code-Parametern | `ParentOneTimeCode`, `redeemOneTimeCode` | Im Test |
| R8 | Migration ohne Eintrag je Zugang in der Historie: begründet im Kommentar | Migration `2026_12_21_010100` | Erledigt |
| R9 | Wortlaut Register 1278, 1279, 1281 berichtigt; Hinweis «frühestens nach einer Minute» auf der Seite | Doku, `einmalcode.tsx` | Im Test |

## Nicht Teil dieses Schritts

| Punkt | Status |
| --- | --- |
| Umstieg auf Core `GuestAccess` (Funktionsrolle, Geltungsbereiche, 12-stelliger Zugangscode) mit dem Rest von #322 | Offen |
| Übergabe vor Ort für Eltern ohne E-Mail (E103 f): erst sinnvoll, wenn es für sie einen Einstieg gibt | Offen |
| KLP-Zugang ohne Konto: Code nur auf Anforderung, nicht vom Brief → RO21 b trifft ihn nicht | Erledigt (Befund) |
