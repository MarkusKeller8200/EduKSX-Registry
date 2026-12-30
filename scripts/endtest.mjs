// Endtest der Hauptabläufe im Browser (#341).
//
// Läuft im Workflow «endtest» (.github/workflows/endtest.yml) gegen eine laufende Registry im Demo-Modus mit erfundenen
// Zufallsdaten – nicht bei jedem Push, sondern vor einer Version und von Hand. Der Test folgt dem geführten Rundgang
// der Demo (App\Demo\DemoTour): Jeder Schritt öffnet die Seite des Ablaufs in der Rolle, die ihn im Alltag ausführt.
// Geprüft wird je Schritt: Die Seite antwortet ohne Fehler, zeigt eine Hauptüberschrift, wirft keinen Fehler im
// Browser, und ihre vorbereiteten Beispiele (z. B. das Formular eines Kindes) lassen sich öffnen. Dazu kommen die
// öffentlichen Seiten. Eingaben (#367): Im Schritt der Klassenlehrperson füllt der Test das Formular eines Kindes mit
// Entwurf aus und schliesst es ab; nach dem Rundgang erzeugt er als Administration die Importdateien für CMI und
// Escola und prüft ihre Spalten. Elternzugang (#343): Ein fremder Link mit erfundenem Code zeigt keine Daten.
// Oberfläche (#285, #303, #304): Seitenbreite je Seitenart und Ausrichtung bei 1920 px Fenster, Sitemap unter
// Administration und im Personenmenü. Keine echten Daten, nichts verlässt den Runner.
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
    '/versionen',
    '/datenschutz',
    '/rechtliches',
    '/impressum',
    '/api/docs',
    '/entwickler',
    '/ki-hinweise',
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
/** laufende Einschulung (aus dem Abruf der CSV-Dateien), für die Prüfung der Oberfläche */
let currentRound = null;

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
    const bar = page.locator('[data-action-bar]');
    const button = (name) => bar.getByRole('button', { name, exact: true });
    // der Knopf nennt das Ziel, z. B. «Weiter zum Gespräch» (#919)
    const forward = bar.getByRole('button', { name: /^Weiter( |$)/ });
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
        if ((await forward.count()) === 0) {
            problems.push(`${label}: weder «Weiter» noch «Abschliessen»`);
            return;
        }
        const before = await page.evaluate(() => window.location.hash);
        await forward.click();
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
 * Zwei Fenster mit demselben Formular (#604): Das erste speichert, das zweite wird abgewiesen, auch beim zweiten Versuch,
 * und zeigt die Meldung. Danach speichert das erste ohne Konflikt mit sich selbst weiter.
 */
async function checkSaveConflict(label, href) {
    const url = `${BASE}${href}#schritt=a`;
    await page.goto(url, { waitUntil: 'networkidle' });
    const other = await context.newPage();
    await other.goto(url, { waitUntil: 'networkidle' });
    const division = (win) =>
        win.getByRole('group', { name: 'Abteilung', exact: true }).first();
    const save = async (win, choice) => {
        if (choice !== null) {
            await division(win).getByRole('radio').nth(choice).check();
        }
        const answer = win.waitForResponse(
            (r) => r.headers()['x-inertia'] !== undefined && r.status() === 200,
        );
        await win
            .locator('[data-action-bar]')
            .getByRole('button', { name: 'Entwurf speichern' })
            .click();
        const { props } = await (await answer).json();
        await win.waitForLoadState('networkidle');
        return props.errors?.lock_version !== undefined;
    };
    const current = await division(page)
        .getByRole('radio')
        .evaluateAll((radios) => radios.findIndex((r) => r.checked));
    const [first, second] = [0, 1, 2].filter((i) => i !== current);
    const conflicts = [
        await save(page, first),
        await save(other, second),
        await save(other, null),
        await save(page, second),
        await save(page, first),
    ];
    if (conflicts.join() !== 'false,true,true,false,false') {
        problems.push(
            `${label}: Konflikte beim Speichern falsch gemeldet (${conflicts.join()})`,
        );
    }
    const box = await other
        .getByText('Inzwischen anderswo gespeichert')
        .boundingBox();
    if (box === null || box.y < 0 || box.y > other.viewportSize().height) {
        problems.push(`${label}: Meldung zum Konflikt nicht im Blick`);
    }
    await other.close();
}

/** Testperson wechseln (Leiste des Testmodus), z. B. «Administrator»; false, wenn die Rolle fehlt */
async function switchRole(name) {
    const select = page.getByLabel('Rolle', { exact: true });
    const value = await select
        .locator('option')
        .evaluateAll(
            (options, wanted) =>
                options.find((o) => o.textContent?.trim() === wanted)?.value ??
                '',
            name,
        )
        .catch(() => '');
    if (value === '') {
        problems.push(`${where}: Rolle «${name}» nicht wählbar`);
        return false;
    }
    await select.selectOption(value);
    // Der Wechsel erneuert die Sitzung: erst weiter, wenn die Antwort mit dem neuen Cookie da ist
    await Promise.all([
        page.waitForResponse((r) => r.url().includes('/testmodus/person/')),
        page.getByRole('button', { name: 'Wechseln', exact: true }).click(),
    ]);
    await page.waitForLoadState('networkidle');
    return true;
}

/**
 * Importdateien für CMI und Escola (#367, #346): als Administration mit frischem zweitem Faktor (Code aus dem Banner der
 * Demo) beide CSV-Dateien abrufen und prüfen: Kopfzeile mit der Zahl Spalten aus der Beschriftung, letzte Spalte
 * «Registry-ID», mindestens eine Zeile, jede Zeile gleich breit.
 */
async function checkCsvFiles() {
    where = 'CSV-Dateien, Rolle Administration';
    if (!(await switchRole('Administrator'))) {
        return;
    }

    where = 'CSV-Dateien, Abschluss und Datenübernahme';
    await page.goto(`${BASE}/verwaltung/einschulung/ablauf`, {
        waitUntil: 'networkidle',
    });
    const round = /\/einschulungen\/([0-9a-f-]{36})/.exec(page.url())?.[1];
    currentRound = round ?? null;
    if (!round) {
        problems.push(
            `${where}: keine laufende Einschulung gefunden (${new URL(page.url()).pathname})`,
        );
        return;
    }
    // In der Demo ist die Klasseneinteilung an (Entscheid 6 im Inventar): die Dateien gibt es erst nach ihrem Abschluss
    // im Stil «Klassisch»: Der Test bedient dessen Tabelle; «Campus» (Vorgabe seit #785) ist anders aufgebaut
    await page.evaluate(() => localStorage.setItem('eduksx:stil', 'klassisch'));
    await completeClassAssignment(round);
    await page.evaluate(() => localStorage.removeItem('eduksx:stil'));
    where = 'CSV-Dateien, Abschluss und Datenübernahme';
    await page.goto(`${BASE}/verwaltung/abschluss?einschulung=${round}`, {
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
    for (const name of ['CMI-Datei', 'Escola-Datei']) {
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
        const expected = file.label.startsWith('CMI') ? 103 : 65;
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
 * Klasseneinteilung abschliessen (Eingabe als Administration): alle Lernenden ohne Klasse gesammelt der ersten Klasse der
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
            name: 'Alle angezeigten Lernenden auswählen',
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
    // gleich aufgebaut wie ein echtes: Anderes hinter `#t=` nimmt die Seite nicht als Link (lib/link-token.ts)
    const token = `registry_par_${Array.from({ length: 43 }, () =>
        Math.floor(Math.random() * 16).toString(16),
    ).join('')}`;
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
    await page.getByRole('button', { name: 'Weiter' }).click();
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

// ---------------------------------------------------------------------------------------------------------------------
// Oberfläche (#285 Ausrichtung, #303 Seitenbreite je Seitenart, #304 Sitemap unter Administration): misst Breite und
// Lage des Hauptinhalts bei 1920 px Fenster für jede Ansicht. Die Wahl liegt nur im Browser (localStorage).
// ---------------------------------------------------------------------------------------------------------------------
const WIDE_VIEWPORT = { width: 1920, height: 1000 };
const NORMAL_VIEWPORT = { width: 1280, height: 900 };
/** Toleranz beim Vergleich von Lagen in Pixeln */
const PX = 2;
let layoutChecks = 0;
const VIEW_KEYS = [
    'eduksx:ansicht',
    'eduksx:ausrichtung',
    'eduksx:ausrichtung-kopfzeile',
    // der Elternzugang merkt sich seine Breite getrennt (#872)
    'registry:ansicht-eltern',
];
const near = (a, b) => Math.abs(a - b) <= PX;
const px = (n) => `${Math.round(n)} px`;

function expectLayout(ok, text) {
    layoutChecks++;
    if (!ok) {
        problems.push(`${where}: ${text}`);
    }
}

/** Ansicht, Ausrichtung (null = Vorgabe) und Knöpfe in der Kopfzeile setzen */
async function setView(view, align = null, header = false) {
    await page.evaluate(
        ([keys, values]) =>
            keys.forEach((key, i) =>
                values[i] === null
                    ? localStorage.removeItem(key)
                    : localStorage.setItem(key, values[i]),
            ),
        [VIEW_KEYS, [view, align, header ? 'an' : 'aus', view]],
    );
}

/** Lage des Hauptinhalts und seines Rahmens (Fläche neben der Seitenleiste bzw. Fenster) nach dem Laden von path */
async function measure(path, view, align = null) {
    await setView(view, align);
    await page.goto(BASE + path, { waitUntil: 'networkidle' });
    // Seiten mit Kopf über die ganze Breite (Elternzugang) kennzeichnen den Inhalt mit der Seitenbreite
    const content = page.locator('main [data-page-width]');
    return ((await content.count()) > 0 ? content : page.locator('main'))
        .first()
        .evaluate((main) => {
            const r = main.getBoundingClientRect();
            const f = main.parentElement.getBoundingClientRect();
            return {
                left: r.left,
                right: r.right,
                width: r.width,
                frameLeft: f.left,
                frameWidth: f.width,
                frameRight: f.right,
            };
        });
}

/** Lage des Inhalts der Fusszeile (das Element mit der Breitenklasse) */
async function footerBox() {
    return page
        .locator('footer')
        .last()
        .evaluate((footer) => {
            const inner =
                [footer, ...footer.querySelectorAll('*')].find((e) =>
                    /(^|\s)max-w-/.test(e.getAttribute('class') ?? ''),
                ) ?? footer;
            const r = inner.getBoundingClientRect();
            return { left: r.left, right: r.right };
        });
}

async function expectFooterAligned(main) {
    const footer = await footerBox();
    expectLayout(
        near(footer.left, main.left) && near(footer.right, main.right),
        `Fusszeile (${px(footer.left)}–${px(footer.right)}) nicht bündig zum Inhalt (${px(main.left)}–${px(main.right)})`,
    );
}

/** Info-Seite (#303): «Breit» breiter als «Darstellungsoptimiert», «Voll» wie «Breit»; ein älteres «Mobil» gilt als «Darstellungsoptimiert» (#550) */
async function checkInfoWidths(path) {
    where = `Seitenbreite ${path}`;
    const optimized = await measure(path, 'optimized');
    const wide = await measure(path, 'wide');
    const full = await measure(path, 'full');
    const mobile = await measure(path, 'mobile');
    expectLayout(
        wide.width > optimized.width + 100,
        `«Breit» (${px(wide.width)}) nicht breiter als «Darstellungsoptimiert» (${px(optimized.width)})`,
    );
    expectLayout(
        near(full.width, wide.width),
        `«Voll» (${px(full.width)}) nicht gleich breit wie «Breit» (${px(wide.width)})`,
    );
    expectLayout(
        near(mobile.width, optimized.width),
        `Gespeichertes «Mobil» (${px(mobile.width)}) nicht gleich breit wie «Darstellungsoptimiert» (${px(optimized.width)})`,
    );
}

/** Seite mit Eingaben oder Tabellen (#303): «Voll» nutzt die ganze Fläche und ist breiter als «Breit» */
async function checkWorkWidths(path, label) {
    where = `Seitenbreite ${label}`;
    const optimized = await measure(path, 'optimized');
    const wide = await measure(path, 'wide');
    const full = await measure(path, 'full');
    const mobile = await measure(path, 'mobile');
    expectLayout(
        full.width > wide.width + 50 && near(full.width, full.frameWidth),
        `«Voll» nutzt nicht die ganze Breite (${px(full.width)} von ${px(full.frameWidth)}, «Breit» ${px(wide.width)})`,
    );
    expectLayout(
        near(mobile.width, optimized.width),
        `Gespeichertes «Mobil» (${px(mobile.width)}) nicht gleich breit wie «Darstellungsoptimiert» (${px(optimized.width)})`,
    );
}

/** Erste Adresse auf listPath, die zum Muster passt (z. B. Detailseite einer Person) */
async function firstLink(listPath, pattern) {
    await page.goto(BASE + listPath, { waitUntil: 'networkidle' });
    const hrefs = await page
        .locator('a[href]')
        .evaluateAll((links) => links.map((a) => a.getAttribute('href') ?? ''));
    return hrefs.find((h) => pattern.test(h)) ?? null;
}

/** KLP (#303, #285): im Schritt des Rundgangs, «Voll» über die ganze Breite, Inhalt neben der Seitenleiste */
async function checkTransitionLayout(stepPath) {
    where = `Seitenbreite KLP ${stepPath.replace(/[0-9a-f]{8}-[0-9a-f-]{27}/g, '…')}`;
    await page.setViewportSize(WIDE_VIEWPORT);
    for (const view of ['optimized', 'full']) {
        const main = await measure(stepPath, view);
        // Seitenleiste statt Menüleiste (#673): der Inhalt beginnt neben ihr
        expectLayout(
            main.frameLeft > 0 && near(main.left, main.frameLeft),
            `bei «${view}» beginnt der Inhalt nicht neben der Seitenleiste`,
        );
        if (view === 'full') {
            expectLayout(
                near(main.width, main.frameWidth),
                `«Voll» nutzt nicht die ganze Breite (${px(main.width)} von ${px(main.frameWidth)})`,
            );
        }
        await expectFooterAligned(main);
    }
    await setView(null);
    await page.setViewportSize(NORMAL_VIEWPORT);
}

/** Ausrichtung (#285) neben der Seitenleiste, zentriert, bei «Voll», auf Start- und Info-Seiten, Knöpfe in der Kopfzeile */
async function checkAlignment(sidePath) {
    where = `Ausrichtung ${sidePath}`;
    let main = await measure(sidePath, 'optimized');
    expectLayout(
        near(main.left, main.frameLeft),
        `bei «Automatisch» beginnt der Inhalt ${px(main.left - main.frameLeft)} neben der Seitenleiste`,
    );
    await expectFooterAligned(main);
    main = await measure(sidePath, 'optimized', 'center');
    expectLayout(
        near(main.left - main.frameLeft, main.frameRight - main.right),
        `bei «Zentriert» nicht in der Mitte (links ${px(main.left - main.frameLeft)}, rechts ${px(main.frameRight - main.right)})`,
    );
    await expectFooterAligned(main);
    const fullAuto = await measure(sidePath, 'full');
    const fullCenter = await measure(sidePath, 'full', 'center');
    expectLayout(
        near(fullAuto.left, fullCenter.left) &&
            near(fullAuto.width, fullCenter.width),
        'bei «Voll» unterscheiden sich «Automatisch» und «Zentriert»',
    );

    for (const path of ['/', '/info']) {
        where = `Ausrichtung ${path}`;
        main = await measure(path, 'optimized');
        expectLayout(
            main.left - main.frameLeft > 50 &&
                near(main.left - main.frameLeft, main.frameRight - main.right),
            'bei «Automatisch» nicht zentriert',
        );
        main = await measure(path, 'optimized', 'start');
        expectLayout(
            near(main.left, main.frameLeft),
            `bei «Links» nicht links (${px(main.left - main.frameLeft)})`,
        );
    }

    where = 'Ausrichtung in der Kopfzeile';
    const group = page.getByRole('group', { name: 'Ausrichtung', exact: true });
    expectLayout((await group.count()) === 0, 'Knöpfe trotz Wahl «aus»');
    await setView('optimized', null, true);
    await page.goto(BASE + sidePath, { waitUntil: 'networkidle' });
    const buttons = await group
        .first()
        .locator('button')
        .count()
        .catch(() => 0);
    expectLayout(buttons === 3, `${buttons} statt 3 Knöpfe neben der Breite`);
    try {
        await page
            .getByRole('button', { name: 'Erscheinungsbild', exact: true })
            .first()
            .click();
        await page
            .getByRole('checkbox', {
                name: 'Ausrichtung in der Kopfzeile zeigen',
            })
            .uncheck();
        await page.waitForTimeout(300);
        expectLayout(
            (await group.count()) === 0,
            'Ausschalten im Erscheinungsbild blendet die Knöpfe nicht aus',
        );
        await page
            .getByRole('button', { name: 'Auf Vorgabe zurücksetzen' })
            .click();
        await page.keyboard.press('Escape');
        await page.waitForTimeout(300);
        expectLayout(
            (await group.count()) === 1,
            '«Auf Vorgabe zurücksetzen» zeigt die Knöpfe der Vorgabe nicht (#785)',
        );
    } catch (error) {
        expectLayout(
            false,
            `Erscheinungsbild nicht bedienbar (${error.message.split('\n')[0]})`,
        );
    }
    await setView(null);
}

/** Sitemap (#304): als Administration im Menü markiert mit Pfad, Eintrag nur unter Administration; Lesende: Personenmenü */
async function checkSitemapMenu() {
    where = 'Administration › Sitemap';
    await page.goto(`${BASE}/admin/benutzer`, { waitUntil: 'networkidle' });
    const link = page.locator('[data-slot="side-nav"] a[href="/sitemap"]');
    if ((await link.count()) === 0) {
        expectLayout(false, 'kein Menüpunkt «Sitemap»');
        return;
    }
    await link.first().click();
    await page.waitForURL((url) => url.pathname === '/sitemap');
    await expectPage(where);
    expectLayout(
        (await link.first().getAttribute('aria-current')) === 'page',
        'Menüpunkt nicht markiert',
    );
    const trail = (
        (await page.locator('nav[aria-label="Pfad"]').first().textContent()) ??
        ''
    ).replace(/\s+/g, ' ');
    expectLayout(
        trail.includes('Administration') && trail.includes('Sitemap'),
        `Pfad «${trail.trim()}» statt «Administration › Sitemap»`,
    );
    const section = (name) =>
        page.locator('section[aria-labelledby]').filter({
            has: page.getByRole('heading', { level: 2, name, exact: true }),
        });
    for (const name of ['Administration', 'Info, Hilfe und Rechtliches']) {
        expectLayout(
            (await section(name).count()) === 1,
            `Abschnitt «${name}» fehlt in der Sitemap`,
        );
    }
    expectLayout(
        (await section('Administration')
            .getByText('Sitemap', { exact: true })
            .count()) > 0,
        'kein Eintrag «Sitemap» im Abschnitt Administration',
    );
    expectLayout(
        (await section('Info, Hilfe und Rechtliches')
            .getByText('Sitemap', { exact: true })
            .count()) === 0,
        'Eintrag «Sitemap» zusätzlich unter «Info, Hilfe und Rechtliches»',
    );

    where = 'Sitemap im Personenmenü, Rolle Lesen';
    if (!(await switchRole('Lesen'))) {
        return;
    }
    await page.goto(`${BASE}/sitemap`, { waitUntil: 'networkidle' });
    await expectPage(where);
    // nur die Seitenleiste zählt (die Sitemap selbst und die Fusszeile verlinken sich auch)
    expectLayout(
        (await page
            .locator('[data-slot="side-nav"] a[href="/sitemap"]')
            .count()) === 0,
        'Menüpunkt «Sitemap» in der Seitenleiste ohne Recht auf die Administration',
    );
    try {
        // Auswahl löst einen Seitenwechsel auf /sitemap aus (Inertia), auch von der Sitemap aus
        await page
            .locator('[data-slot="side-nav-user"] button')
            .first()
            .click();
        await Promise.all([
            page.waitForResponse(
                (r) =>
                    r.request().method() === 'GET' &&
                    new URL(r.url()).pathname === '/sitemap',
                { timeout: 15_000 },
            ),
            page.getByRole('menuitem', { name: 'Sitemap' }).click(),
        ]);
        await page.waitForLoadState('networkidle');
        await expectPage(where);
        layoutChecks++;
    } catch (error) {
        expectLayout(
            false,
            `Personenmenü › Sitemap geht nicht (${error.message.split('\n')[0]})`,
        );
    }
}

/**
 * Prüfung der Oberfläche abgesichert ausführen: Ein Abbruch (z. B. fehlende Stelle nach 30 s) wird ein Befund statt
 * den ganzen Lauf zu beenden; Fenstergrösse und Ansicht gehen danach immer auf die Vorgabe zurück.
 */
async function guarded(fn) {
    try {
        await fn();
    } catch (error) {
        problems.push(
            `${where}: Prüfung abgebrochen (${error.message.split('\n')[0]})`,
        );
    } finally {
        await page.setViewportSize(NORMAL_VIEWPORT);
        await setView(null).catch(() => {});
    }
}

/** Alle Prüfungen der Oberfläche nach dem Rundgang, als Administration (Rolle aus dem Abruf der CSV-Dateien) */
async function checkLayout() {
    await page.setViewportSize(WIDE_VIEWPORT);
    for (const path of [
        '/',
        '/info',
        '/info/schritte',
        '/hilfe',
        '/versionen',
        '/datenschutz',
        '/rechtliches',
        '/impressum',
        '/api/docs',
        '/entwickler',
        '/ki-hinweise',
        '/demo',
    ]) {
        await checkInfoWidths(path);
    }
    where = 'Seitenbreite /eltern/code';
    const parentCode = await measure('/eltern/code', 'full');
    expectLayout(
        parentCode.width <= 1152 + PX,
        `Code der Eltern bei «Voll» ${px(parentCode.width)} statt schmal`,
    );
    const user = await firstLink(
        '/admin/benutzer',
        /^\/admin\/benutzer\/[0-9a-f-]{36}$/,
    );
    const work = [['/admin/benutzer', 'Admin › Benutzer']];
    if (user) {
        work.push([user, 'Admin › Benutzer › Person']);
    } else {
        problems.push('Seitenbreite: keine Person unter /admin/benutzer');
    }
    if (currentRound) {
        work.push([
            `/verwaltung/einschulungen/${currentRound}/import`,
            'Verwaltung › Import',
        ]);
        // Kind: über eine Klasse der Einschulung (Liste der Kinder mit Links auf die Detailseite)
        const schoolClass = await firstLink(
            `/verwaltung/einschulungen/${currentRound}/klassen`,
            /^\/verwaltung\/klassen\/[0-9a-f-]{36}$/,
        );
        const child = schoolClass
            ? await firstLink(
                  schoolClass,
                  /^\/verwaltung\/kinder\/[0-9a-f-]{36}$/,
              )
            : null;
        if (child) {
            work.push([child, 'Verwaltung › Kind']);
        } else {
            problems.push(
                'Seitenbreite: kein Kind in der laufenden Einschulung',
            );
        }
    } else {
        problems.push(
            'Seitenbreite: keine laufende Einschulung für Import und Kind',
        );
    }
    for (const [path, label] of work) {
        await checkWorkWidths(path, label);
    }
    await checkAlignment('/admin/benutzer');
    await page.setViewportSize(NORMAL_VIEWPORT);
    await checkSitemapMenu();
    await setView(null);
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
let klpLayoutChecked = false;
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
            await guarded(() =>
                checkSaveConflict(`${label}, zwei Fenster`, href),
            );
            await completeForm(`${label}, Formular ausfüllen`, href);
            continue;
        }
        await expectPage(
            label,
            await page.goto(BASE + href, { waitUntil: 'networkidle' }),
        );
    }
    // Oberfläche der KLP (#303, #285): einmal in einem Schritt mit Seitenleiste
    const klpLayout =
        !klpLayoutChecked &&
        stepPath.startsWith('/uebertritt/') &&
        !['/uebertritt/start', '/uebertritt/code'].includes(stepPath);
    if (klpLayout) {
        klpLayoutChecked = true;
        const stepWhere = where;
        await guarded(() => checkTransitionLayout(stepPath));
        where = stepWhere;
    }
    if (examples.length > 0 || klpLayout) {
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
await guarded(checkLayout);
await checkParentAccess();
if (formsCompleted === 0) {
    problems.push(
        'Kein Formular ausgefüllt und abgeschlossen (Beispiel «Entwurf» fehlt).',
    );
}
if (csvFiles < 2) {
    problems.push(`Nur ${csvFiles} von 2 CSV-Dateien geprüft.`);
}
if (!klpLayoutChecked) {
    problems.push(
        'Oberfläche der KLP nicht geprüft (kein Schritt mit Seitenleiste).',
    );
}
await browser.close();

for (const step of steps) {
    console.log(`✓ ${step}`);
}
for (const problem of problems) {
    console.log(gh('error', problem));
}
console.log(
    `${PUBLIC.length} öffentliche Seiten, ${steps.length} Schritte des Rundgangs, ${formsCompleted} Formular abgeschlossen, ${csvFiles} CSV-Dateien geprüft, ${layoutChecks} Prüfungen der Oberfläche, ${problems.length} Befunde.`,
);
process.exit(problems.length > 0 || steps.length < MIN_STEPS ? 1 : 0);
