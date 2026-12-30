import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { CATALOGS } from '@/locales/parents';
import { PARENT_LANGUAGES, parentTexts } from '@/lib/parent-language';
import texts from '@/locales/parents/texts.json';
import {
    compare,
    germanTexts,
    protectedTexts,
    LANGUAGES,
} from '../../../scripts/eltern-sprachen.mjs';

const catalog = {
    pages: { 'Guten Tag, {0}': 'Hello {0}', Angaben: 'Details' },
    server: {
        '«{0}» ist geprüft.': '“{0}” has been checked.',
        'Schule und Unterricht': 'School',
        'Schuljahr {0}': 'School year {0}',
    },
};

describe('Texte des Elternzugangs', () => {
    it('zeigt ohne Übersetzung den deutschen Text', () => {
        const { t, ts } = parentTexts('de', null);

        expect(t('Guten Tag, {0}', 'Petra')).toBe('Guten Tag, Petra');
        expect(ts('Sie sind abgemeldet.')).toBe('Sie sind abgemeldet.');
        expect(parentTexts('en', catalog).t('Neu')).toBe('Neu');
    });

    it('setzt Werte ein und behält den Leerschlag am Anfang', () => {
        const { t } = parentTexts('en', catalog);

        expect(t('Guten Tag, {0}', 'Petra')).toBe('Hello Petra');
        expect(t(' Angaben')).toBe(' Details');
    });

    it('erkennt Meldungen des Servers mit Werten und lässt Unbekanntes stehen', () => {
        const { ts } = parentTexts('en', catalog);

        expect(ts('«Schule und Unterricht» ist geprüft.')).toBe(
            '“School” has been checked.',
        );
        expect(ts('Schuljahr\u00a02027/28')).toBe('School year 2027/28');
        expect(ts('Schulzimmer 12')).toBe('Schulzimmer 12');
        expect(ts(null)).toBeNull();
    });

    it('setzt Werte nicht als Muster ein', () => {
        const { t } = parentTexts('en', catalog);

        expect(t('Guten Tag, {0}', '$& {0}')).toBe('Hello $& {0}');
    });

    it('zeigt eigene Fassungen der Schule vor dem Standard', () => {
        const own = {
            Angaben: 'Your details',
            '«{0}» ist geprüft.': 'Checked: {0}',
        };
        const { t, ts, ui } = parentTexts('en', catalog, own);

        expect(t(' Angaben')).toBe(' Your details');
        expect(t('Guten Tag, {0}', 'Petra')).toBe('Hello Petra');
        expect(ts('«Schule und Unterricht» ist geprüft.')).toBe(
            'Checked: School',
        );
        expect(ui?.texts.Angaben).toBe('Your details');
        expect(parentTexts('de', null, own).t('Angaben')).toBe('Angaben');
    });

    // sonst: node scripts/eltern-sprachen.mjs --geschuetzt
    it('nennt dem Server die Texte zum Datenschutz', () => {
        expect(texts.protected).toEqual(protectedTexts());
        // nicht nur, was die Wortregel findet: diese Texte müssen dabei sein
        for (const text of [
            'Möchten Sie Ihren Namen und Ihre E-Mail-Adresse freigeben?',
            'Name und E-Mail-Adresse freigeben',
            'Freigabe aufheben',
            'Ihre Freigabe ist aufgehoben.',
            'Die andere erziehungsberechtigte Person darf Ihren Namen und Ihre E-Mail-Adresse sehen.',
            'Bitte keine Angaben zur Gesundheit.',
            'Die andere erziehungsberechtigte Person sieht Ihre Antwort nicht.',
            'Datenschutz in Kürze',
        ]) {
            expect(texts.protected).toContain(text);
        }
        for (const start of [
            'Die andere Person sieht dann beides',
            'Die Schule braucht Ihre Angaben, um zu prüfen',
            'Die Schule prüft Ihr Gesuch bei der Einteilung.',
            'Haben Sie einen Wunsch, wie Ihr Kind',
            'Angaben zu Gesundheit, Ernährung, Konfession',
            'Sie können die zweite erziehungsberechtigte Person einladen.',
        ]) {
            expect(
                texts.protected.some((text) => text.startsWith(start)),
                start,
            ).toBe(true);
        }
    });

    it('kennt überall dieselben Sprachen', () => {
        const codes = PARENT_LANGUAGES.map(({ code }) => code)
            .filter((code) => code !== 'de')
            .sort();

        expect(codes).toEqual(LANGUAGES);
        expect(Object.keys(CATALOGS).sort()).toEqual(LANGUAGES);
    });

    const german = germanTexts();

    it.each(Object.entries(CATALOGS))(
        'hat jeden Text mit den gleichen Platzhaltern: %s',
        (_, translated) => {
            expect(compare(german, translated)).toEqual([]);
        },
    );
});

describe('Wahl der Sprache', () => {
    const fresh = async (
        stored: string | null,
        released = true,
        failing = false,
    ) => {
        const values = new Map<string, string>(
            stored === null ? [] : [['registry:elternsprache', stored]],
        );
        vi.resetModules();
        vi.stubGlobal('window', {
            location: { pathname: '/eltern' },
            localStorage: {
                getItem: (key: string) => values.get(key) ?? null,
                setItem: (key: string, value: string) => values.set(key, value),
                removeItem: (key: string) => values.delete(key),
            },
        });
        vi.stubGlobal('document', {
            querySelector: () => ({
                textContent: JSON.stringify({
                    props: { parentLanguages: released ? ['uk'] : [] },
                }),
            }),
        });
        if (failing) {
            vi.doMock('@/locales/parents', () => {
                throw new Error('Netz weg');
            });
        } else {
            vi.doUnmock('@/locales/parents');
        }
        let props: { parentLanguages?: string[] } = {
            parentLanguages: ['sq', 'uk'],
        };
        vi.doMock('@inertiajs/react', () => ({ usePage: () => ({ props }) }));
        vi.doMock('react', async (original) => ({
            ...(await original<typeof import('react')>()),
            useSyncExternalStore: (_: unknown, read: () => unknown) => read(),
        }));

        return {
            values,
            release: (codes?: string[]) =>
                (props = codes ? { parentLanguages: codes } : {}),
            module: await import('@/lib/parent-language'),
        };
    };

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.doUnmock('@inertiajs/react');
        vi.doUnmock('react');
    });

    it('merkt sich nur das Kürzel im Browser und sendet nichts', async () => {
        const send = vi.fn();
        vi.stubGlobal('fetch', send);
        const { module, values } = await fresh(null);

        await module.chooseParentLanguage('sq');
        expect([...values]).toEqual([['registry:elternsprache', 'sq']]);
        expect(module.useParentText().language).toBe('sq');
        await module.chooseParentLanguage('de');
        expect([...values]).toEqual([]);
        expect(send).not.toHaveBeenCalled();
    });

    it('übernimmt die gemerkte Sprache und verwirft Unbekanntes', async () => {
        const known = await fresh('uk');
        await known.module.parentLanguageReady();
        expect(known.module.useParentText().language).toBe('uk');

        const unknown = await fresh('xx<script>');
        await unknown.module.parentLanguageReady();
        expect(unknown.module.useParentText().language).toBe('de');
    });

    it('zeigt eine nicht freigegebene Sprache nicht, auch wenn sie gemerkt ist', async () => {
        const { module, release } = await fresh('en');
        await module.parentLanguageReady();

        expect(module.useParentText().language).toBe('de');
        release(['en']);
        expect(module.useParentText().language).toBe('en');
        release();
        expect(module.useParentText().language).toBe('de');
        expect(module.useParentLanguages()).toEqual([]);
    });

    it('lädt beim Start nichts, solange keine Sprache freigegeben ist', async () => {
        const { module } = await fresh('uk', false);
        await module.parentLanguageReady();

        expect(module.useParentText().language).toBe('de');
    });

    it('bleibt bei einem Ladefehler deutsch und versucht es später wieder', async () => {
        const { module } = await fresh('uk', true, true);
        await module.parentLanguageReady();
        expect(module.useParentText().language).toBe('de');

        vi.doUnmock('@/locales/parents');
        await module.restoreParentLanguage();
        expect(module.useParentText().language).toBe('uk');
    });

    it('meldet einen Ladefehler nur zur letzten Wahl', async () => {
        const { module } = await fresh(null, true, true);
        expect(await module.chooseParentLanguage('sq')).toBe(false);

        const earlier = module.chooseParentLanguage('sq');
        await module.chooseParentLanguage('de');
        expect(await earlier).toBe(true);
    });

    it('lässt bei schneller Wahl die letzte gelten', async () => {
        const { module } = await fresh(null);
        await Promise.all([
            module.chooseParentLanguage('sq'),
            module.chooseParentLanguage('de'),
        ]);

        expect(module.useParentText().language).toBe('de');
    });
});

it('hat auf den Elternseiten keine Bezeichnung ohne Übersetzung', () => {
    const sources = import.meta.glob<string>(
        [
            '../pages/eltern/*.tsx',
            '../components/parent-{detail,person,portal}*.tsx',
        ],
        { query: '?raw', import: 'default', eager: true },
    );
    const untranslated = Object.entries(sources).flatMap(([file, source]) =>
        [
            ...source.matchAll(
                /(?:\b(?:label|title|hint|placeholder|description|aria-label|alt)="|\b(?:label|title|action|short): ')[^"'\n]*[a-zäöü]{3}[^"'\n]*/g,
            ),
        ].map(([text]) => `${file}: ${text}`),
    );

    expect(Object.keys(sources).length).toBeGreaterThan(12);
    expect(untranslated).toEqual([]);
});
