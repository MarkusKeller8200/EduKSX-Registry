// Endtest der Hauptabläufe im Browser (#341).
//
// Läuft im Workflow «endtest» (.github/workflows/endtest.yml) gegen eine laufende Registry im Demo-Modus mit erfundenen
// Zufallsdaten – nicht bei jedem Push, sondern vor einer Version und von Hand. Der Test folgt dem geführten Rundgang
// der Demo (App\Demo\DemoTour): Jeder Schritt öffnet die Seite des Ablaufs in der Rolle, die ihn im Alltag ausführt.
// Geprüft wird je Schritt: Die Seite antwortet ohne Fehler, zeigt eine Hauptüberschrift, wirft keinen Fehler im
// Browser, und ihre vorbereiteten Beispiele (z. B. das Formular eines Kindes) lassen sich öffnen. Dazu kommen die
// öffentlichen Seiten. Eingaben (#367): Im Schritt der Klassenlehrperson füllt der Test das Formular eines Kindes mit
// Entwurf aus und schliesst es ab; nach dem Rundgang erzeugt er als Administration die Importdateien für CMI und
// Escola und prüft ihre Spalten. Elternzugang (#343): Ein fremder Link mit erfundenem Code zeigt keine Daten. Keine
// echten Daten, nichts verlässt den Runner.
//
// Aufruf: node scripts/endtest.mjs [Basisadresse]  (Vorgabe http://127.0.0.1:8000). Der Lauf schliesst Formular und
// Klasseneinteilung echt ab: vor jedem weiteren Lauf `php artisan registry:demo-zuruecksetzen --force` (im Workflow so).
// Braucht `playwright` (im Workflow mit `npm install --no-save` geholt, keine Abhängigkeit).
import { chromium } from 'playwright';

const BASE = (process.argv[2] ?? 'http://127.0.0.1:8000').replace(/\/$/, '');
const ORIGIN = new URL(BASE).origin;
const PUBLIC = [
    '/',
    '/info',
    '/info/eltern',
    '/info/lehrpersonen',
    '/hilfe',
    '/rechtliches',
    '/demo',
];
/** Höchstens so viele Beispiele je Schritt öffnen (Laufzeit) */
const MAX_EXAMPLES = 2;
/** Obergrenze der Schritte, falls der Rundgang nie endet */
const MAX_STEPS = 40;
/** So viele Schritte hat der Rundgang mindestens (ohne Elternzugang 12); weniger heisst, er ist abgebrochen */
const MIN_STEPS = 12;

const gh = (level, text) =>
    process.env.GITHUB_ACTIONS ? `::${level}::${text}` : `${level}: ${text}`;

const browser = await chromium.launch();
const context = await browser.newContext({
    viewport: { width: 1280, height: 900 },
});
const page = await context.newPage();
const problems = [];
let where = 'Start';
let formsCompleted = 0;
let formTried = false;
let csvFiles = 0;

// Fehler im Browser und Antworten mit Serverfehler gelten für den Schritt, in dem sie auftreten
page.on('pageerror', (error) =>
    problems.push(`${where}: Fehler im Browser – ${error.message}`),
);
page.on('response', (response) => {
    const url = new URL(response.url());
    // Seiten und Abfragen der Anwendung (auch Inertia-Wechsel ohne ganzes Neuladen): jeder Fehlerstatus ist ein Befund.
    // 409 ist bei Inertia der Hinweis auf ein ganzes Neuladen und kein Fehler.
    const kind = response.request().resourceType();
    // /version.json schreibt erst der Container beim Start (docker/entrypoint.sh); ohne Container fehlt die Datei
    if (url.pathname === '/version.json') {
        return;
    }
    if (
        url.origin === ORIGIN &&
        ['document', 'xhr', 'fetch'].includes(kind) &&
        response.status() >= 400 &&
        response.status() !== 409
    ) {
        problems.push(
            `${where}: ${url.pathname} antwortet mit ${response.status()}`,
        );
    }
});

/** Seite steht: eine sichtbare Hauptüberschrift, keine Fehlerseite (den Status prüft die Überwachung oben) */
async function expectPage(label) {
    await page.waitForLoadState('networkidle');
    const heading = page.locator('h1').first();
    if (!(await heading.isVisible().catch(() => false))) {
        problems.push(
            `${label}: keine Hauptüberschrift auf ${new URL(page.url()).pathname}`,
        );
        return;
    }
    const text = ((await heading.textContent()) ?? '').trim();
    if (/^(4\d\d|5\d\d)\b/.test(text) || text === 'Seite nicht gefunden') {
        problems.push(
            `${label}: Fehlerseite «${text}» auf ${new URL(page.url()).pathname}`,
        );
    }
}

/** Heutiges Datum für Datumsfelder (JJJJ-MM-TT) */
const TODAY = new Date().toISOString().slice(0, 10);
/** Optionsgruppen, die der Test beim Formular ausfüllt, wenn noch nichts gewählt ist; Wert = gewählte Option */
const CHOICES = [
    [/^Anforderungsstufe /, null],
    [/^Abteilung$/, null],
    [/^Art des Elterngesprächs$/, 'Im Gespräch'],
    [/^Erklärung der Eltern$/, 'Die Eltern sind einverstanden.'],
    [/^Hat das Kind sonderpädagogische Massnahmen/, 'Nein'],
];

/** Fehlermeldungen des Formulars für den Befund (nur Meldungstexte, keine Eingaben; Daten sind erfunden) */
async function formErrors() {
    const texts = await page
        .locator('[role=alert], [id$="-error"]')
        .allTextContents()
        .catch(() => []);
    const list = [...new Set(texts.map((t) => t.replace(/\s+/g, ' ').trim()))]
        .filter(Boolean)
        .join(' / ');
    return list ? ` (${list.slice(0, 400)})` : '';
}

/**
 * Formular eines Kindes mit Entwurf ausfüllen und abschliessen (#367): Schritt für Schritt nur die Pflichtangaben, die
 * noch fehlen (Personalien bestätigt, Stufen, Gesprächsdatum, Erklärung «einverstanden»), dann speichern und
 * abschliessen. Erwartet die Meldung «Formular abgeschlossen» und danach keine Eingabe mehr.
 */
async function completeForm(label, href) {
    await page.goto(BASE + href, { waitUntil: 'networkidle' });
    await expectPage(label);
    // Knöpfe der Leiste unten am Formular (die Karte des Rundgangs hat auch «Weiter»)
    const bar = page.locator('div.sticky.bottom-0');
    const button = (name) => bar.getByRole('button', { name, exact: true });
    for (let guard = 0; guard < 10; guard++) {
        // letzter Schritt: alles Nötige ist mit «Weiter» gespeichert (abgeschlossen wird der gespeicherte Stand)
        if ((await button('Abschliessen').count()) > 0) {
            break;
        }
        // Personalien bestätigen
        for (const box of await page
            .getByRole('checkbox', { name: /geprüft/ })
            .all()) {
            if ((await box.isVisible()) && !(await box.isChecked())) {
                await box.check();
            }
        }
        // Optionsgruppen ohne Wahl
        for (const group of await page.locator('fieldset').all()) {
            if (!(await group.isVisible())) {
                continue;
            }
            const legend = (
                (await group.locator('legend').first().textContent()) ?? ''
            ).trim();
            const rule = CHOICES.find(([pattern]) => pattern.test(legend));
            const radios = group.getByRole('radio');
            if (
                !rule ||
                (await radios.count()) === 0 ||
                (await group.locator('input[type=radio]:checked').count()) > 0
            ) {
                continue;
            }
            await (
                rule[1]
                    ? group.getByRole('radio', { name: rule[1], exact: true })
                    : radios.first()
            ).check();
        }
        // leere Datumsfelder
        for (const input of await page.locator('input[type=date]').all()) {
            if (
                (await input.isVisible()) &&
                (await input.isEnabled()) &&
                (await input.inputValue()) === ''
            ) {
                await input.fill(TODAY);
            }
        }
        if ((await button('Weiter').count()) === 0) {
            problems.push(`${label}: weder «Weiter» noch «Abschliessen»`);
            return;
        }
        const before = await page.evaluate(() => window.location.hash);
        await button('Weiter').click();
        // gespeichert und weiter, wenn das Fragment den nächsten Schritt nennt
        const moved = await page
            .waitForFunction((hash) => window.location.hash !== hash, before, {
                timeout: 15_000,
            })
            .then(() => true)
            .catch(() => false);
        await page.waitForLoadState('networkidle');
        if (!moved) {
            problems.push(
                `${label}: «Weiter» bleibt auf ${before || 'dem ersten Schritt'}${await formErrors()}`,
            );
            return;
        }
    }
    await button('Abschliessen').click();
    const dialog = page.getByRole('alertdialog');
    await dialog
        .getByRole('button', { name: 'Abschliessen', exact: true })
        .click();
    await dialog.waitFor({ state: 'hidden', timeout: 30_000 }).catch(() => {});
    await page.waitForLoadState('networkidle');
    const done = await page
        .getByText('Formular abgeschlossen', { exact: false })
        .first()
        .waitFor({ timeout: 15_000 })
        .then(() => true)
        .catch(() => false);
    if (!done || (await button('Abschliessen').count()) > 0) {
        problems.push(
            `${label}: Formular nicht abgeschlossen${await formErrors()}`,
        );
        return;
    }
    formsCompleted++;
}
/**
 * Importdateien für CMI und Escola (#367, #346): als Administration mit frischem zweitem Faktor (Code aus dem Banner der
 * Demo) beide CSV-Dateien abrufen und prüfen: Kopfzeile mit der Zahl Spalten aus der Beschriftung, letzte Spalte
 * «Registry-ID», mindestens eine Zeile, jede Zeile gleich breit.
 */
async function checkCsvFiles() {
    where = 'CSV-Dateien, Rolle Administration';
    const select = page.getByLabel('Rolle', { exact: true });
    const value = await select
        .locator('option')
        .evaluateAll(
            (options) =>
                options.find((o) =>
                    (o.textContent?.trim() ?? '').startsWith(
                        'Test Administration –',
                    ),
                )?.value ?? '',
        )
        .catch(() => '');
    if (value === '') {
        problems.push(`${where}: Rolle «Test Administration» nicht wählbar`);
        return;
    }
    await select.selectOption(value);
    // Der Wechsel erneuert die Sitzung: erst weiter, wenn die Antwort mit dem neuen Cookie da ist
    await Promise.all([
        page.waitForResponse((r) => r.url().includes('/testmodus/person/')),
        page.getByRole('button', { name: 'Wechseln', exact: true }).click(),
    ]);
    await page.waitForLoadState('networkidle');

    where = 'CSV-Dateien, Einschulung';
    await page.goto(`${BASE}/verwaltung/einschulung/ablauf`, {
        waitUntil: 'networkidle',
    });
    const round = /\/einschulungen\/([0-9a-f-]{36})/.exec(page.url())?.[1];
    if (!round) {
        problems.push(
            `${where}: keine laufende Einschulung gefunden (${new URL(page.url()).pathname})`,
        );
        return;
    }
    // In der Demo ist die Klasseneinteilung an (Entscheid 6 im Inventar): die Dateien gibt es erst nach ihrem Abschluss
    await completeClassAssignment(round);
    where = 'CSV-Dateien, Einschulung';
    await page.goto(`${BASE}/verwaltung/einschulungen/${round}`, {
        waitUntil: 'networkidle',
    });
    await expectPage(where);
    const files = await page
        .locator('a[href$="-import.csv"]')
        .evaluateAll((links) =>
            links.map((a) => ({
                href: a.getAttribute('href') ?? '',
                label: a.textContent?.trim() ?? '',
            })),
        );
    for (const name of ['Für CMI', 'Für Escola']) {
        if (!files.some((f) => f.label.startsWith(name))) {
            problems.push(`${where}: Knopf «${name}» fehlt`);
        }
    }

    // frischer zweiter Faktor: Code aus dem Banner
    where = 'CSV-Dateien, Bestätigung';
    // Der Code gilt 30 Sekunden: bei einer Ablehnung mit frischem Code nochmals
    let confirmed = false;
    for (let attempt = 0; attempt < 3 && !confirmed; attempt++) {
        await page.goto(`${BASE}/admin/bestaetigen`, {
            waitUntil: 'networkidle',
        });
        const code = (
            (await page
                .locator('p', { hasText: 'Bestätigungscode:' })
                .locator('span.font-mono')
                .first()
                .textContent()
                .catch(() => '')) ?? ''
        ).replace(/\s+/g, '');
        if (code === '') {
            problems.push(`${where}: kein Bestätigungscode im Banner`);
            return;
        }
        await page.locator('input[autocomplete="one-time-code"]').fill(code);
        const [response] = await Promise.all([
            page.waitForResponse(
                (r) =>
                    r.url().endsWith('/admin/bestaetigen') &&
                    r.request().method() === 'POST',
            ),
            page.getByRole('button', { name: 'Bestätigen' }).click(),
        ]);
        await page.waitForLoadState('networkidle');
        // angenommen: Weiterleitung weg von der Bestätigung; abgelehnt: zurück auf sie
        const target = response.headers()['location'] ?? '';
        confirmed =
            response.status() < 400 &&
            target !== '' &&
            !target.endsWith('/admin/bestaetigen');
    }
    if (!confirmed) {
        problems.push(`${where}: Code nicht angenommen${await formErrors()}`);
        return;
    }

    for (const file of files) {
        where = `CSV-Datei «${file.label}»`;
        const response = await page.request.get(BASE + file.href, {
            maxRedirects: 0,
        });
        if (response.status() !== 200) {
            problems.push(`${where}: Antwort ${response.status()} statt 200`);
            continue;
        }
        if (!/text\/csv/.test(response.headers()['content-type'] ?? '')) {
            problems.push(`${where}: keine CSV-Datei`);
            continue;
        }
        const lines = (await response.text())
            .replace(/^\uFEFF/, '')
            .split(/\r?\n/)
            .filter((line) => line !== '');
        const width = (line) => parseCsvLine(line).length;
        const header = parseCsvLine(lines[0] ?? '');
        // Spaltenzahl fest (EscolaImportFile: CMI 102 + Registry-ID, Escola 64 + Registry-ID), nicht aus der Beschriftung
        const expected = file.label.startsWith('Für CMI') ? 103 : 65;
        if (header.length !== expected) {
            problems.push(
                `${where}: ${header.length} Spalten statt ${expected}`,
            );
        }
        if (header.at(-1) !== 'Registry-ID') {
            problems.push(`${where}: letzte Spalte ist nicht «Registry-ID»`);
        }
        if (lines.length < 2) {
            problems.push(`${where}: keine Zeile mit Lernenden`);
        }
        const uneven = lines.slice(1).filter((l) => width(l) !== header.length);
        if (uneven.length > 0) {
            problems.push(
                `${where}: ${uneven.length} Zeilen mit anderer Spaltenzahl`,
            );
        }
        csvFiles++;
        console.log(
            `✓ ${file.label}: ${header.length} Spalten, ${lines.length - 1} Zeilen`,
        );
    }
}

/**
 * Klasseneinteilung abschliessen (Eingabe als Administration): alle Kinder ohne Klasse gesammelt der ersten Klasse der
 * Sek zuteilen, dann «Einteilung abschliessen». Ist die Einteilung schon abgeschlossen oder ruht sie, nichts tun.
 */
async function completeClassAssignment(round) {
    where = 'Klasseneinteilung abschliessen';
    const path = `${BASE}/verwaltung/einschulungen/${round}/klasseneinteilung`;
    for (const state of ['unassigned', 'house_only']) {
        await page.goto(`${path}?state=${state}`, { waitUntil: 'networkidle' });
        if (new URL(page.url()).pathname !== new URL(path).pathname) {
            return; // Klasseneinteilung ruht
        }
        const all = page.getByRole('checkbox', {
            name: 'Alle angezeigten Kinder auswählen',
        });
        if ((await all.count()) === 0 || !(await all.isEnabled())) {
            continue;
        }
        await all.check();
        const bulk = page.getByRole('region', { name: 'Sammelauswahl' });
        const target = bulk.getByLabel('Zuteilen zu …');
        const value = await target
            .locator('option')
            .evaluateAll(
                (options) =>
                    options.find((o) => o.value.startsWith('c:'))?.value ?? '',
            );
        if (value === '') {
            problems.push(`${where}: keine Klasse der Sek zum Zuteilen`);
            return;
        }
        await target.selectOption(value);
        // fertig, wenn die Seite nach dem Speichern neu geladen ist (GET nach der Weiterleitung)
        await Promise.all([
            page.waitForResponse(
                (r) =>
                    r.request().method() === 'GET' &&
                    new URL(r.url()).pathname.endsWith('/klasseneinteilung'),
            ),
            bulk.getByRole('button', { name: 'Zuteilen', exact: true }).click(),
        ]);
        await page.waitForLoadState('networkidle');
    }
    await page.goto(path, { waitUntil: 'networkidle' });
    const start = page.getByRole('button', { name: 'Einteilung abschliessen' });
    if ((await start.count()) === 0) {
        return; // schon abgeschlossen
    }
    if (!(await start.isEnabled())) {
        problems.push(`${where}: «Einteilung abschliessen» ist gesperrt`);
        return;
    }
    await start.click();
    const dialog = page.getByRole('alertdialog');
    await dialog
        .getByRole('button', { name: 'Abschliessen', exact: true })
        .click();
    await dialog.waitFor({ state: 'hidden', timeout: 30_000 }).catch(() => {});
    await page.waitForLoadState('networkidle');
    const done = await page
        .getByText('Einteilung abgeschlossen am', { exact: false })
        .first()
        .waitFor({ timeout: 15_000 })
        .then(() => true)
        .catch(() => false);
    if (!done) {
        problems.push(`${where}: nicht abgeschlossen${await formErrors()}`);
    }
}

/** Code im Format des Briefs mit gültigem Prüfzeichen (wie App\Transition\Parents\Access\ParentCode), aber erfunden */
function fakeParentCode() {
    const alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    let body = '';
    for (let i = 0; i < 10; i++) {
        body += alphabet[Math.floor(Math.random() * 32)];
    }
    let sum = 0;
    for (let i = 0; i < body.length; i++) {
        sum += (i + 1) * alphabet.indexOf(body[i]);
    }
    const code = body + alphabet[sum % 31];
    return `${code.slice(0, 5)}-${code.slice(5, 10)}-${code.slice(10)}`;
}

/**
 * Elternzugang (#343): Ein fremder Link mit einem erfundenen Code meldet nur «hat nicht geklappt» und zeigt keine
 * Daten; ohne Anmeldung führt die Übersicht nicht zu Angaben eines Kindes. Den echten Code gibt es nur auf dem Brief.
 */
async function checkParentAccess() {
    where = 'Elternzugang mit fremdem Link';
    const token = Array.from({ length: 40 }, () =>
        Math.floor(Math.random() * 16).toString(16),
    ).join('');
    const start = await page.goto(`${BASE}/eltern#t=${token}`, {
        waitUntil: 'networkidle',
    });
    // strenge CSP der Elternseiten (Auflage 734)
    if (
        !/script-src 'self' 'nonce-/.test(
            start?.headers()['content-security-policy'] ?? '',
        )
    ) {
        problems.push(`${where}: keine strenge CSP mit script-src`);
    }
    await page.waitForURL((url) => url.pathname === '/eltern/code', {
        timeout: 15_000,
    });
    await expectPage(where);
    await page.getByLabel('Code vom Brief').fill(fakeParentCode());
    await page.getByRole('button', { name: 'Anmelden' }).click();
    await page.waitForLoadState('networkidle');
    const refused = await page
        .getByText('Das hat nicht geklappt', { exact: false })
        .first()
        .waitFor({ timeout: 15_000 })
        .then(() => true)
        .catch(() => false);
    if (
        !refused ||
        !['/eltern', '/eltern/code'].includes(new URL(page.url()).pathname)
    ) {
        problems.push(
            `${where}: keine Ablehnung (${new URL(page.url()).pathname})`,
        );
    }
    await page.goto(`${BASE}/eltern/uebersicht`, { waitUntil: 'networkidle' });
    if (new URL(page.url()).pathname === '/eltern/uebersicht') {
        problems.push(`${where}: Übersicht ohne Anmeldung erreichbar`);
    }
}

/** Eine Zeile einer CSV-Datei mit «;» und Anführungszeichen (wie CsvDownload, Zeilenumbrüche in Zellen gibt es nicht) */
function parseCsvLine(line) {
    const cells = [];
    let cell = '';
    let quoted = false;
    for (let i = 0; i < line.length; i++) {
        const c = line[i];
        if (quoted) {
            if (c === '"' && line[i + 1] === '"') {
                cell += '"';
                i++;
            } else if (c === '"') {
                quoted = false;
            } else {
                cell += c;
            }
        } else if (c === '"') {
            quoted = true;
        } else if (c === ';') {
            cells.push(cell);
            cell = '';
        } else {
            cell += c;
        }
    }
    cells.push(cell);
    return cells;
}

for (const path of PUBLIC) {
    where = `Öffentliche Seite ${path}`;
    await expectPage(
        where,
        await page.goto(BASE + path, { waitUntil: 'networkidle' }),
    );
}

// Demo mit geführtem Rundgang starten
where = 'Einstieg in die Demo';
await page.goto(`${BASE}/demo`, { waitUntil: 'networkidle' });
await page.getByRole('button', { name: 'Geführter Rundgang' }).click();
await page.waitForURL((url) => !url.pathname.startsWith('/demo'), {
    timeout: 30_000,
});

const card = page
    .locator('aside[aria-labelledby]')
    .filter({ hasText: 'Geführter Rundgang' });
const steps = [];
for (let guard = 0; guard < MAX_STEPS; guard++) {
    await page.waitForLoadState('networkidle');
    await card.waitFor({ state: 'visible', timeout: 15_000 });
    const position = ((await card.locator('p').first().textContent()) ?? '')
        .replace(/\s+/g, ' ')
        .trim();
    const title = (
        (await card.getByRole('heading', { level: 2 }).textContent()) ?? ''
    ).trim();
    where = `${position.replace('Geführter Rundgang · ', '')} «${title}»`;
    const stepPath = new URL(page.url()).pathname;
    await expectPage(where);

    // vorbereitete Beispiele des Schritts öffnen (ohne Downloads), danach zurück auf die Seite des Schritts
    const examples = await card
        .locator('ul a[href]')
        .evaluateAll((links) =>
            links
                .map((a) => a.getAttribute('href') ?? '')
                .filter(
                    (h) =>
                        h.startsWith('/') &&
                        !h.startsWith('/demo/beispieldateien/'),
                ),
        );
    for (const href of examples.slice(0, MAX_EXAMPLES)) {
        const label = `${where}, Beispiel ${href.replace(/[0-9a-f]{8}-[0-9a-f-]{27}/g, '…')}`;
        // Eingaben (#367): das erste Kind mit Entwurf in der Sicht der KLP ausfüllen und abschliessen
        if (!formTried && /^\/uebertritt\/kinder\/[0-9a-f-]{36}$/.test(href)) {
            formTried = true;
            await completeForm(`${label}, Formular ausfüllen`, href);
            continue;
        }
        await expectPage(
            label,
            await page.goto(BASE + href, { waitUntil: 'networkidle' }),
        );
    }
    if (examples.length > 0) {
        await page.goto(BASE + stepPath, { waitUntil: 'networkidle' });
        await card.waitFor({ state: 'visible', timeout: 15_000 });
    }
    steps.push(where);

    const next = card.getByRole('button', { name: 'Weiter', exact: true });
    if ((await next.count()) === 0) {
        break;
    }
    await next.click();
    // der nächste Schritt ist da, wenn die Karte eine neue Position zeigt
    await page.waitForFunction(
        (before) =>
            !(
                document.querySelector('aside[aria-labelledby] p')
                    ?.textContent ?? ''
            )
                .replace(/\s+/g, ' ')
                .includes(before),
        position,
        { timeout: 30_000 },
    );
}

where = 'Rundgang beenden';
const end = card.getByRole('button', { name: 'Rundgang beenden' });
if ((await end.count()) === 0) {
    problems.push(
        `Der Rundgang endete nicht mit «Rundgang beenden» (${steps.length} Schritte gesehen).`,
    );
} else {
    await end.click();
    await page.waitForLoadState('networkidle');
    await card
        .waitFor({ state: 'hidden', timeout: 15_000 })
        .catch(() =>
            problems.push(
                'Die Karte des Rundgangs bleibt nach dem Beenden sichtbar.',
            ),
        );
}

await checkCsvFiles();
await checkParentAccess();
if (formsCompleted === 0) {
    problems.push(
        'Kein Formular ausgefüllt und abgeschlossen (Beispiel «Entwurf» fehlt).',
    );
}
if (csvFiles < 2) {
    problems.push(`Nur ${csvFiles} von 2 CSV-Dateien geprüft.`);
}
await browser.close();

for (const step of steps) {
    console.log(`✓ ${step}`);
}
for (const problem of problems) {
    console.log(gh('error', problem));
}
console.log(
    `${PUBLIC.length} öffentliche Seiten, ${steps.length} Schritte des Rundgangs, ${formsCompleted} Formular abgeschlossen, ${csvFiles} CSV-Dateien geprüft, ${problems.length} Befunde.`,
);
process.exit(problems.length > 0 || steps.length < MIN_STEPS ? 1 : 0);
