/**
 * Übersetzungen des Elternzugangs (#842, U123): deutsche Texte sammeln, Sprachdateien vergleichen und Prüflisten schreiben.
 *
 *   node scripts/eltern-sprachen.mjs                       fehlende und überzählige Texte je Sprache (Fehlercode 1, wenn etwas offen ist)
 *   node scripts/eltern-sprachen.mjs --liste sq > sq.csv   Prüfliste für die sprachkundige Person
 *   node scripts/eltern-sprachen.mjs --liste sq --seit v0.8.0   nur Texte, die seither neu oder geändert sind
 *   node scripts/eltern-sprachen.mjs --geschuetzt          Texte zum Datenschutz in texts.json nachführen (#968)
 *
 * Deutsche Texte stehen in den Seiten (`t`, `tx`, `msg` aus lib/parent-language.ts). Was der Server und die Bausteine aus @eduksx/ui
 * schreiben, steht in locales/parents/texts.json.
 */
import { execFileSync } from 'node:child_process';
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = fileURLToPath(new URL('..', import.meta.url));
const SOURCE = join(ROOT, 'resources/js');
const FOLDER = 'resources/js/locales/parents';
export const LANGUAGES = ['en', 'it', 'pt', 'sq', 'sr', 'ta', 'tr', 'uk'];

const read = (path) => readFileSync(join(ROOT, path), 'utf8');
const files = (folder) =>
    readdirSync(folder, { withFileTypes: true, recursive: true })
        .filter((f) => f.isFile() && /\.tsx?$/.test(f.name))
        .map((f) => join(f.parentPath, f.name));

const CALL =
    /(?<![\w.])(?:t|tx|msg)\(\s*(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)")/g;
const CHOICE = /(?<![\w.])t\(\s*[\w.?]+\s*\?\?\s*'((?:[^'\\]|\\.)*)'/g;

/** Texte der Seiten mit der Datei, in der sie zuerst stehen */
export function pageTexts(only = /./) {
    const texts = new Map();
    for (const file of files(SOURCE).sort()) {
        const source = readFileSync(file, 'utf8');
        if (
            !source.includes("'@/lib/parent-language'") ||
            /\.test\.tsx?$/.test(file) ||
            !only.test(file)
        ) {
            continue;
        }
        for (const expression of [CALL, CHOICE]) {
            for (const [, single, double] of source.matchAll(expression)) {
                const text = (single ?? double)
                    .replace(/\\(.)/g, '$1')
                    .trimStart();
                if (text !== '' && !texts.has(text)) {
                    texts.set(text, relative(SOURCE, file));
                }
            }
        }
    }

    return texts;
}

/** Alle deutschen Texte: `pages` (mit Bausteinen) und `server` ohne die, die schon in den Seiten stehen */
export function germanTexts() {
    const { server, components } = JSON.parse(read(`${FOLDER}/texts.json`));
    const pages = pageTexts();
    for (const text of components) {
        if (!pages.has(text)) {
            pages.set(text, 'Bausteine');
        }
    }

    return {
        pages,
        server: new Map(
            server
                .filter((text) => !pages.has(text))
                .map((text) => [text, 'Meldungen und Bezeichnungen']),
        ),
    };
}

const PROTECTED_FILES =
    /(^|\/)(eltern\/datenschutz|parent-image-consent)\.tsx$/;
const PROTECTED_WORDS =
    /verbindlich|datenschutz|lösch|widerruf|einwillig|brauchen es nur|freig[ae]b|gesundheit|freiwillig|sieht|sehen\.|sehen sie hier nicht|sehen danach nur/i;

/**
 * Texte zum Datenschutz (auch Freigabe, Sichtbarkeit, Freiwilligkeit, Gesundheit) und zur verbindlichen Fassung: Die Schule kann ihre Übersetzung nicht selbst ändern (#968, Auflage 2371).
 * Steht als `protected` in texts.json, damit der Server sie kennt; der Test vergleicht beides.
 */
export function protectedTexts() {
    const { pages, server } = germanTexts();
    const texts = new Set(
        [...pageTexts(PROTECTED_FILES).keys()].filter((t) => pages.has(t)),
    );
    for (const text of [...pages.keys(), ...server.keys()]) {
        if (PROTECTED_WORDS.test(text)) {
            texts.add(text);
        }
    }

    return [...texts].toSorted((a, b) => (a < b ? -1 : 1));
}

export const catalogOf = (language) =>
    JSON.parse(read(`${FOLDER}/${language}.json`));

const holders = (text) => (text.match(/\{\d\}/g) ?? []).sort().join();

/** Unterschiede zwischen den deutschen Texten und einer Sprachdatei */
export function compare(texts, catalog) {
    const problems = [];
    for (const part of ['pages', 'server']) {
        const translated = catalog[part] ?? {};
        for (const text of texts[part].keys()) {
            if (!translated[text]?.trim()) {
                problems.push(`fehlt (${part}): ${text}`);
            } else if (holders(text) !== holders(translated[text])) {
                problems.push(`Platzhalter: ${text}`);
            }
        }
        for (const text of Object.keys(translated)) {
            if (!texts[part].has(text)) {
                problems.push(`überzählig (${part}): ${text}`);
            }
        }
    }

    return problems;
}

const csv = (cells) =>
    cells.map((cell) => `"${String(cell).replaceAll('"', '""')}"`).join(';');

function list(language, since) {
    const texts = germanTexts();
    const catalog = catalogOf(language);
    let before = {};
    if (since) {
        try {
            const old = JSON.parse(
                execFileSync(
                    'git',
                    ['show', `${since}:${FOLDER}/${language}.json`],
                    { cwd: ROOT, encoding: 'utf8' },
                ),
            );
            before = { ...old.pages, ...old.server };
        } catch {
            throw new Error(
                `Stand ${since} kennt die Sprache ${language} nicht.`,
            );
        }
    }
    // BOM, damit Excel die Umlaute und Schriften erkennt
    const rows = [
        csv([
            'Nr.',
            'Deutsch',
            'Übersetzung',
            'Stimmt',
            'Korrektur',
            'Fundort',
        ]),
    ];
    for (const part of ['pages', 'server']) {
        for (const [text, place] of texts[part]) {
            const translation = catalog[part]?.[text] ?? '';
            if (!since || before[text] !== translation) {
                rows.push(csv([rows.length, text, translation, '', '', place]));
            }
        }
    }
    process.stdout.write(`\uFEFF${rows.join('\r\n')}\r\n`);
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const option = (name) => {
        const index = process.argv.indexOf(name);

        return index < 0 ? undefined : process.argv[index + 1];
    };
    const language = option('--liste');
    if (process.argv.includes('--geschuetzt')) {
        const path = `${FOLDER}/texts.json`;
        const texts = {
            ...JSON.parse(read(path)),
            protected: protectedTexts(),
        };
        writeFileSync(join(ROOT, path), `${JSON.stringify(texts, null, 4)}\n`);
        console.log(`${texts.protected.length} geschützte Texte`);
    } else if (language !== undefined) {
        if (!LANGUAGES.includes(language)) {
            throw new Error(`Sprachen: ${LANGUAGES.join(', ')}`);
        }
        list(language, option('--seit'));
    } else {
        const texts = germanTexts();
        let open = 0;
        for (const code of LANGUAGES) {
            const problems = compare(texts, catalogOf(code));
            open += problems.length;
            console.log(
                `${code}: ${problems.length === 0 ? 'vollständig' : `${problems.length} offen`}`,
            );
            problems.forEach((problem) => console.log(`  ${problem}`));
        }
        console.log(
            `${texts.pages.size} Texte der Seiten, ${texts.server.size} vom Server`,
        );
        process.exitCode = open === 0 ? 0 : 1;
    }
}
