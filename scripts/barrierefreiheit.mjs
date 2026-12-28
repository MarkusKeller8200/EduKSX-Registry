// Barrierefreiheit der Hauptseiten mit axe-core prüfen (#252, EduKSX-Architektur KONZEPT-DESIGN §7, DS7).
//
// Läuft in der CI (Job «barrierefreiheit» in .github/workflows/ci.yml) gegen eine laufende Registry im Demo-Modus mit
// erfundenen Zufallsdaten: zuerst die öffentlichen Seiten, dann «Geführter Rundgang» (Demo mit Karte des Rundgangs) und alle Seiten aus dem Menü der
// Seitenleiste, jeweils hell und dunkel. Befunde «serious» und «critical» lassen den Lauf scheitern, «moderate» und
// «minor» erscheinen als Warnung. Keine echten Daten, nichts verlässt den Runner.
//
// Aufruf: node scripts/barrierefreiheit.mjs [Basisadresse] [Stil]  (Vorgabe http://127.0.0.1:8000, «campus»). Die Stile
// «klassisch» und «buehne» (#545) prüft .github/workflows/barrierefreiheit-stile.yml wöchentlich und beim Update von @eduksx/ui (#557).
// «clay» (@eduksx/ui 0.18.0) läuft von Hand. Vorgabe der Anwendung ist seit #785 «campus» mit Theme «EduKSX - Blau»; das Theme gilt hier in allen drei Läufen.
// Braucht `playwright` und `@axe-core/playwright` (in der CI mit `npm install --no-save` geholt, keine Abhängigkeit).
import AxeBuilder from '@axe-core/playwright';
import { chromium } from 'playwright';

const BASE = (process.argv[2] ?? 'http://127.0.0.1:8000').replace(/\/$/, '');
const STIL = process.argv[3] ?? 'campus';
if (!['klassisch', 'campus', 'buehne', 'clay'].includes(STIL)) {
    console.log(`Unbekannter Stil: ${STIL}`);
    process.exit(1);
}
const FAIL = new Set(['serious', 'critical']);
/** WCAG 2.1 AA wie in EduKSX-UI (axe-Tags) */
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
const PUBLIC = [
    '/',
    '/info',
    '/info/eltern',
    '/info/lehrpersonen',
    '/info/schritte',
    '/info/primarschulverwaltung',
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
/** Höchstens so viele Seiten aus dem Menü (Laufzeit) */
const MAX_MENU_PAGES = 60;

const gh = (level, text) =>
    process.env.GITHUB_ACTIONS ? `::${level}::${text}` : `${level}: ${text}`;

async function check(page, path, scheme, findings) {
    await page.emulateMedia({ colorScheme: scheme });
    const response = await page.goto(BASE + path, { waitUntil: 'networkidle' });
    if (!response || response.status() >= 400) {
        findings.push({
            path,
            scheme,
            impact: 'critical',
            id: 'http',
            help: `Seite antwortet mit ${response ? response.status() : 'keiner Antwort'}`,
            nodes: 0,
        });
        return;
    }
    // Wortmarken und Signatur (Farbsegmente mit data-tone) sind Logos: ohne Kontrastvorgabe (WCAG 1.4.3, Ausnahme
    // «Logotypes»); ihr Name steht als aria-label am Element mit role="img"
    const result = await new AxeBuilder({ page })
        .withTags(TAGS)
        .exclude('[data-tone]')
        .analyze();
    for (const v of result.violations) {
        findings.push({
            path,
            scheme,
            impact: v.impact ?? 'minor',
            id: v.id,
            help: v.help,
            nodes: v.nodes.length,
            target: v.nodes
                .slice(0, 3)
                .map((n) => n.target.join(' '))
                .join(' | '),
        });
    }
}

const browser = await chromium.launch();
const context = await browser.newContext({
    viewport: { width: 1280, height: 900 },
});
// Wahl des Stils wie im Fenster «Erscheinungsbild», vor dem ersten Zeichnen
await context.addInitScript(
    (stil) => localStorage.setItem('eduksx:stil', stil),
    STIL,
);
const page = await context.newPage();
const findings = [];
const checked = [];

for (const path of PUBLIC) {
    for (const scheme of ['light', 'dark']) {
        await check(page, path, scheme, findings);
    }
    checked.push(path);
}

// Demo starten: angemeldet als Besuch der Demo (Spielwiese mit Zufallsdaten)
await page.emulateMedia({ colorScheme: 'light' });
await page.goto(`${BASE}/demo`, { waitUntil: 'networkidle' });
// mit geführtem Rundgang (#271): die Karte des Rundgangs wird auf allen Seiten mitgeprüft
await page.getByRole('button', { name: 'Geführter Rundgang' }).click();
await page.waitForURL((url) => !url.pathname.startsWith('/demo'), {
    timeout: 30_000,
});
await page.waitForLoadState('networkidle');

// zugeklappte Menüs öffnen, damit alle Einträge im DOM stehen (bis drei Ebenen)
for (let round = 0; round < 3; round++) {
    for (const toggle of await page.$$(
        '[data-slot="sidebar-nav"] button[aria-expanded="false"]',
    )) {
        await toggle.click().catch(() => {});
    }
}
const menu = await page.$$eval('[data-slot="sidebar-nav"] a[href]', (links) =>
    [
        ...new Set(
            links
                .map((a) => new URL(a.href))
                .filter((u) => u.origin === location.origin)
                .map((u) => u.pathname),
        ),
    ].sort((a, b) => a.localeCompare(b)),
);
if (menu.length === 0) {
    console.log(gh('error', 'Keine Seiten im Menü gefunden (Demo-Einstieg?)'));
    process.exit(1);
}
for (const path of menu.slice(0, MAX_MENU_PAGES)) {
    for (const scheme of ['light', 'dark']) {
        await check(page, path, scheme, findings);
    }
    checked.push(path);
}
await browser.close();

const failing = findings.filter((f) => FAIL.has(f.impact));
for (const f of findings) {
    const level = FAIL.has(f.impact) ? 'error' : 'warning';
    console.log(
        gh(
            level,
            `${f.path} (${f.scheme === 'dark' ? 'dunkel' : 'hell'}) ${f.impact} ${f.id}: ${f.help} – ${f.nodes} Stelle(n) ${f.target ?? ''}`,
        ),
    );
}
console.log(
    `${checked.length} Seiten hell und dunkel im Stil «${STIL}» geprüft, ${failing.length} Befunde «serious»/«critical», ${findings.length - failing.length} Warnungen.`,
);
process.exit(failing.length > 0 ? 1 : 0);
