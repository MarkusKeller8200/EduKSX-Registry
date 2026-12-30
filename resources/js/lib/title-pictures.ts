import { msg } from '@/lib/parent-language';
import catalog from '../../title-pages.json';

/**
 * Titelbilder der Seitenköpfe (#654). Jedes Bild besteht aus Ebenen: Motiv und Jahreszeit sind getrennt und werden in
 * `components/season-picture.tsx` überlagert. Erzeugt mit scripts/*-bilder.py.
 */

/**
 * Seiten mit Titelbild und ihre Vorgabe (#932). Dieselbe Liste liest der Server (`App\Support\TitlePictures`); eine neue Seite
 * braucht nur dort einen Eintrag und erscheint unter Administration › Titelbilder von selbst.
 */
export type TitlePictureKey = keyof typeof catalog.motifs;
export type TitlePageKey = keyof typeof catalog.pages;

export type TitlePage = { area: string; label: string; motif: TitlePictureKey };

export const TITLE_PAGES = catalog.pages as Record<TitlePageKey, TitlePage>;

/** Namen der Zeichnungen */
export const MOTIF_LABELS: Record<TitlePictureKey, string> = catalog.motifs;

/** Reihenfolge ab Dezember, passend zu `seasonOf` */
export const SEASONS = ['winter', 'fruehling', 'sommer', 'herbst'] as const;
export type Season = (typeof SEASONS)[number];

export const SEASON_LABELS: Record<Season, string> = {
    winter: msg('Winter'),
    fruehling: msg('Frühling'),
    sommer: msg('Sommer'),
    herbst: msg('Herbst'),
};

/** Frühling März bis Mai, Sommer Juni bis August, Herbst September bis November, Winter Dezember bis Februar. `today` als JJJJ-MM-TT oder JJJJ-MM. */
export const seasonOf = (today: string): Season =>
    SEASONS[Math.floor((Number(today.slice(5, 7)) % 12) / 3)];

export type TitlePicture = {
    /** Breite und Höhe der Zeichnung */
    size: [number, number];
    /** Mitte der Sonne in der Zeichnung */
    sun: [number, number];
    /** Fuss des grossen Baums in Prozent der Breite; darum wiegt er sich */
    treeAt: number;
    layers: (season: Season) => {
        clouds: string;
        still: string[];
        tree: string;
    };
};

// no-inline: kleine Ebenen nicht als data:-Adresse einbetten, sondern wie die übrigen als Datei ausliefern
const FILES = import.meta.glob<string>('../../images/titelbilder/*.svg', {
    eager: true,
    query: '?url&no-inline',
    import: 'default',
});

const file = (name: string) => FILES[`../../images/titelbilder/${name}.svg`];

/** `extra`: Ebene zwischen Vordergrund und grossem Baum, z. B. die Personen */
const layers =
    (base: string, extra?: (season: Season) => string) => (season: Season) => ({
        clouds: file(`${base}-wolken`),
        still: [
            file(`${base}-hinten-${season}`),
            file(`${base}-motiv`),
            file(`${base}-vorn-${season}`),
            ...(extra ? [file(`${base}-${extra(season)}`)] : []),
        ],
        tree: file(`${base}-baum-${season}`),
    });

const winterly = (name: string) => (season: Season) =>
    season === 'winter' ? `${name}-winter` : name;

const LANDSCAPE: Pick<TitlePicture, 'size' | 'sun' | 'treeAt'> = {
    size: [1000, 230],
    sun: [330, 38],
    treeAt: 95,
};

export const TITLE_PICTURES = {
    school: {
        ...LANDSCAPE,
        layers: layers('sekundarschule'),
    },
    pupils: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', (season) => `kinder-${season}`),
    },
    planning: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', winterly('kalender')),
    },
    signpost: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', winterly('wegweiser')),
    },
    parents: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', (season) => `eltern-${season}`),
    },
    talk: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', (season) => `gespraech-${season}`),
    },
    feedback: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', (season) => `flieger-${season}`),
    },
    letters: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', winterly('briefkasten')),
    },
    privacy: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', winterly('schild')),
    },
    transfer: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', winterly('ordner')),
    },
    columns: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', winterly('tabelle')),
    },
    bridge: {
        ...LANDSCAPE,
        sun: [350, 36],
        treeAt: 97.5,
        layers: layers('bruecke', winterly('kinder')),
    },
    municipality: {
        ...LANDSCAPE,
        treeAt: 98,
        layers: layers('schulgemeinde'),
    },
    career: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', winterly('laufbahn')),
    },
    takeover: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', winterly('uebernahme')),
    },
    archive: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', winterly('archiv')),
    },
    dossier: {
        ...LANDSCAPE,
        layers: layers('sekundarschule', winterly('dossier')),
    },
} satisfies Record<TitlePictureKey, TitlePicture>;
