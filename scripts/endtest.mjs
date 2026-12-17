// Endtest der Hauptabläufe im Browser (#341).
//
// Läuft im Workflow «endtest» (.github/workflows/endtest.yml) gegen eine laufende Registry im Demo-Modus mit erfundenen
// Zufallsdaten – nicht bei jedem Push, sondern vor einer Version und von Hand. Der Test folgt dem geführten Rundgang
// der Demo (App\Demo\DemoTour): Jeder Schritt öffnet die Seite des Ablaufs in der Rolle, die ihn im Alltag ausführt.
// Geprüft wird je Schritt: Die Seite antwortet ohne Fehler, zeigt eine Hauptüberschrift, wirft keinen Fehler im
// Browser, und ihre vorbereiteten Beispiele (z. B. das Formular eines Kindes) lassen sich öffnen. Dazu kommen die
// öffentlichen Seiten. Keine echten Daten, nichts verlässt den Runner.
//
// Aufruf: node scripts/endtest.mjs [Basisadresse]  (Vorgabe http://127.0.0.1:8000)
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
await browser.close();

for (const step of steps) {
    console.log(`✓ ${step}`);
}
for (const problem of problems) {
    console.log(gh('error', problem));
}
console.log(
    `${PUBLIC.length} öffentliche Seiten und ${steps.length} Schritte des Rundgangs durchgespielt, ${problems.length} Befunde.`,
);
process.exit(problems.length > 0 || steps.length < MIN_STEPS ? 1 : 0);
