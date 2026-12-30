import { usePage } from '@inertiajs/react';
import { createElement, Fragment, useSyncExternalStore } from 'react';
import type { ReactNode } from 'react';

/**
 * Sprachen des Elternzugangs (#842, U123). Der deutsche Text ist zugleich der Schlüssel; je Sprache liegt eine Datei unter
 * `locales/parents` (Prüflisten: `scripts/eltern-sprachen.mjs`). Fehlt ein Text, erscheint er deutsch. Die Wahl steht nur im Browser und geht nie an den Server (Auflage 2223),
 * darum übersetzt die Seite auch Meldungen des Servers erst hier (`ts`).
 */
export const PARENT_LANGUAGES = [
    // Name in der eigenen Sprache; `locale` für Datum und `lang`
    { code: 'de', label: 'Deutsch', locale: 'de-CH' },
    { code: 'sq', label: 'Shqip', locale: 'sq' },
    { code: 'en', label: 'English', locale: 'en-GB' },
    { code: 'it', label: 'Italiano', locale: 'it-CH' },
    { code: 'pt', label: 'Português', locale: 'pt-PT' },
    { code: 'sr', label: 'Srpski', locale: 'sr-Latn' },
    { code: 'tr', label: 'Türkçe', locale: 'tr' },
    { code: 'ta', label: 'தமிழ்', locale: 'ta' },
    { code: 'uk', label: 'Українська', locale: 'uk' },
] as const;

export type ParentLanguage = (typeof PARENT_LANGUAGES)[number]['code'];

/** `pages`: Texte der Seiten; `server`: Meldungen und Bezeichnungen, die der Server schickt */
export type ParentCatalog = {
    pages: Record<string, string>;
    server: Record<string, string>;
};

const STORAGE_KEY = 'registry:elternsprache';

const isLanguage = (code: string | null): code is ParentLanguage =>
    PARENT_LANGUAGES.some((language) => language.code === code);

/** Deutschen Text kennzeichnen, den erst die Anzeige übersetzt (Konstanten ausserhalb der Komponenten) */
export const msg = (text: string): string => text;

type Value = string | number | null | undefined;

const fill = (text: string, values: Value[]): string =>
    text.replace(/\{(\d)\}/g, (_, index: string) =>
        String(values[Number(index)] ?? ''),
    );

/** Meldung mit Werten, z. B. «{0}» ist geprüft: Muster aus dem deutschen Text */
const pattern = (text: string): RegExp =>
    new RegExp(
        `^${text
            .split(/\{\d\}/)
            .map((part) => part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'))
            .join('(.+?)')}$`,
    );

export type ParentTexts = {
    language: ParentLanguage;
    locale: string;
    /** dieselben Texte für die Bausteine aus `@eduksx/ui` */
    ui: { code: string; texts: Record<string, string> } | null;
    /** Text der Seite, `{0}` … durch die Werte ersetzt */
    t: (text: string, ...values: Value[]) => string;
    /** wie `t`, die Werte dürfen Elemente sein */
    tx: (text: string, ...values: ReactNode[]) => ReactNode;
    /** Text vom Server: bekannte übersetzen, alles andere (Namen, Orte) unverändert lassen */
    ts: <T extends string | null | undefined>(text: T) => T;
};

export function parentTexts(
    language: ParentLanguage,
    catalog: ParentCatalog | null,
    own: Record<string, string> = {},
): ParentTexts {
    // eigene Fassung der Schule (#968) vor dem Standard
    const find = (text: string): string | undefined =>
        catalog === null
            ? undefined
            : Object.hasOwn(own, text)
              ? own[text]
              : Object.hasOwn(catalog.pages, text)
                ? catalog.pages[text]
                : Object.hasOwn(catalog.server, text)
                  ? catalog.server[text]
                  : undefined;
    // ein Leerschlag am Anfang gehört zum Satzbau der Seite, nicht zum Schlüssel
    const page = (text: string): string => {
        const key = text.trimStart();

        return text.slice(0, text.length - key.length) + (find(key) ?? key);
    };
    const patterns = Object.keys(catalog?.server ?? {})
        .filter((key) => /\{\d\}/.test(key))
        .map((key) => ({ key, test: pattern(key) }));
    const server = (raw: string): string => {
        // geschützte Leerschläge (Schuljahr) wie gewöhnliche behandeln
        const text = raw.replaceAll('\u00a0', ' ');
        const exact = find(text);
        if (exact !== undefined) {
            return exact;
        }
        for (const { key, test } of patterns) {
            const match = test.exec(text);
            if (match) {
                return fill(
                    find(key) ?? key,
                    match.slice(1).map((value) => find(value) ?? value),
                );
            }
        }

        return raw;
    };

    return {
        language,
        locale:
            PARENT_LANGUAGES.find(({ code }) => code === language)?.locale ??
            'de-CH',
        ui:
            catalog === null
                ? null
                : { code: language, texts: { ...catalog.pages, ...own } },
        t: (text, ...values) => fill(page(text), values),
        tx: (text, ...values) =>
            createElement(
                Fragment,
                null,
                ...page(text)
                    .split(/\{(\d)\}/)
                    .map((part, index) =>
                        index % 2 === 1 ? values[Number(part)] : part,
                    ),
            ),
        ts: (text) => (text ? server(text) : text) as typeof text,
    };
}

const GERMAN = parentTexts('de', null);
const loaded = new Map<ParentLanguage, ParentTexts>([['de', GERMAN]]);
const catalogs = new Map<ParentLanguage, ParentCatalog>();
/** Texte mit eigenen Fassungen; ein Eintrag je Antwort des Servers und Sprache */
const customized = new WeakMap<Record<string, string>, ParentTexts>();

function textsOf(
    language: ParentLanguage,
    own: Record<string, string> | undefined,
): ParentTexts | undefined {
    const catalog = catalogs.get(language);
    if (own === undefined || catalog === undefined) {
        return loaded.get(language);
    }
    let texts = customized.get(own);
    if (texts === undefined) {
        texts = parentTexts(language, catalog, own);
        customized.set(own, texts);
    }

    return texts;
}

const listeners = new Set<() => void>();
let current: ParentLanguage = 'de';

const subscribe = (listener: () => void): (() => void) => {
    listeners.add(listener);

    return () => void listeners.delete(listener);
};

/**
 * Alle Sprachen kommen in einer Datei: Welche davon jemand liest, sieht so auch kein Zugriffsprotokoll (Auflage 2223).
 */
async function load(language: ParentLanguage): Promise<boolean> {
    if (loaded.has(language)) {
        return true;
    }
    try {
        const { CATALOGS } = await import('@/locales/parents');
        for (const [code, catalog] of Object.entries(CATALOGS)) {
            catalogs.set(code as ParentLanguage, catalog);
            loaded.set(
                code as ParentLanguage,
                parentTexts(code as ParentLanguage, catalog),
            );
        }

        return loaded.has(language);
    } catch {
        return false;
    }
}

const notify = (): void => listeners.forEach((listener) => listener());

let choice = 0;

/** Sprache wählen und im Browser merken; lässt sie sich nicht laden, bleibt die bisherige. */
export async function chooseParentLanguage(
    language: ParentLanguage,
): Promise<boolean> {
    const mine = ++choice;
    const loaded = await load(language);
    // inzwischen anders gewählt: Die letzte Wahl gilt, auch bei einem Fehler
    if (mine !== choice) {
        return true;
    }
    if (!loaded) {
        return false;
    }
    current = language;
    try {
        if (language === 'de') {
            window.localStorage.removeItem(STORAGE_KEY);
        } else {
            window.localStorage.setItem(STORAGE_KEY, language);
        }
    } catch {
        // gesperrter Speicher: gilt bis zum Neuladen
    }
    notify();

    return true;
}

let restored = false;

/** Gemerkte Sprache übernehmen; nur einmal, danach gilt die Wahl auf der Seite. */
export async function restoreParentLanguage(): Promise<void> {
    if (restored) {
        return;
    }
    restored = true;
    const before = choice;
    let stored: string | null = null;
    try {
        stored = window.localStorage.getItem(STORAGE_KEY);
    } catch {
        // gesperrter Speicher: Deutsch
    }
    if (!isLanguage(stored) || stored === 'de') {
        return;
    }
    if (!(await load(stored))) {
        // beim nächsten Seitenaufruf nochmals versuchen
        restored = false;
    } else if (choice === before) {
        current = stored;
        notify();
    }
}

/** Hat die Schule eine Sprache freigegeben? Vor dem Start von Inertia steht das nur in den Angaben der ersten Seite. */
const releasedOnFirstPage = (): boolean => {
    try {
        const page = JSON.parse(
            document.querySelector('script[data-page="app"]')?.textContent ??
                '{}',
        ) as { props?: { parentLanguages?: unknown[] } };

        return (page.props?.parentLanguages?.length ?? 0) > 0;
    } catch {
        return false;
    }
};

/**
 * Vor dem ersten Zeichnen einer Elternseite, sonst blitzt der deutsche Text auf. Ohne freigegebene Sprache lädt nichts. Hängt das Netz, erscheint die Seite nach drei Sekunden
 * trotzdem und wechselt die Sprache, sobald die Datei da ist.
 */
export const parentLanguageReady = (): Promise<unknown> =>
    /^(\/verwaltung\/elternansicht|\/eltern)(\/|$)/.test(
        window.location.pathname,
    ) && releasedOnFirstPage()
        ? Promise.race([
              restoreParentLanguage(),
              new Promise((resolve) => setTimeout(resolve, 3000)),
          ])
        : Promise.resolve();

/**
 * Die Datei für alle holen, sobald die Schule eine Sprache freigibt, auch wenn jemand Deutsch liest: So verrät ihr Abruf im
 * Zugriffsprotokoll nichts (Auflage 2223).
 */
export const loadParentLanguages = (): void => void load('en');

/** Von der Schule freigegebene Sprachen, mit Deutsch zuerst; leer ausserhalb des Elternzugangs und ohne Freigabe. */
export function useParentLanguages(): (typeof PARENT_LANGUAGES)[number][] {
    const released = usePage<{ parentLanguages?: string[] }>().props
        .parentLanguages;

    return released && released.length > 0
        ? PARENT_LANGUAGES.filter(
              ({ code }) => code === 'de' || released.includes(code),
          )
        : [];
}

/** Texte in der gewählten Sprache. Nicht freigegebene Sprachen gelten nicht, auch wenn der Browser sie noch gemerkt hat. */
export function useParentText(): ParentTexts {
    const chosen = useSyncExternalStore(
        subscribe,
        () => current,
        () => 'de' as const,
    );
    const released = useParentLanguages().some(({ code }) => code === chosen);

    // eigene Fassungen kommen für alle Sprachen mit der Seite, nie auf eine Anfrage je Sprache (Auflage 2223)
    const own = usePage<{
        parentTranslations?: Record<string, Record<string, string>>;
    }>().props.parentTranslations;

    return (released ? textsOf(chosen, own?.[chosen]) : undefined) ?? GERMAN;
}
