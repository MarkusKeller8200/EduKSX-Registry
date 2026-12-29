import { msg } from '@/lib/parent-language';

/**
 * Titelbilder der Seitenköpfe (#654). Jedes Bild besteht aus Ebenen: Motiv und Jahreszeit sind getrennt und werden in
 * `components/season-picture.tsx` überlagert. Erzeugt mit scripts/*-bilder.py.
 */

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
    title: string;
    /** Seiten, die das Bild im Kopf zeigen */
    usedOn: string[];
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
        title: 'Sekundarschule',
        usedOn: [
            'Vorbereitung und Planung (Einschulung)',
            'Terminplan',
            'Klassenlisten prüfen',
            'Klassen und Zugänge',
            'Vorgeschlagene Zugänge',
            'Klasse (Detailseite)',
            'Klassenlisten importieren (Schulverwaltung Sek)',
            'Statistik',
            'Schulhausregeln',
            'Lernende einteilen',
            'Varianten der Klasseneinteilung',
            'Stand der Einteilung',
            'Zuteilungsentscheid 1',
            'Zweitgespräche & ZE2',
            'Schulhäuser und Sek-Klassen',
            'Dokumenteneingang',
            'Leitfaden (Klassenlehrperson)',
            'Einstieg und Code (Klassenlehrperson)',
            'Elternzugang',
        ],
        layers: layers('sekundarschule'),
    },
    pupils: {
        ...LANDSCAPE,
        title: 'Zwei Kinder auf dem Schulweg',
        usedOn: ['Dashboard'],
        layers: layers('sekundarschule', (season) => `kinder-${season}`),
    },
    planning: {
        ...LANDSCAPE,
        title: 'Kalender, Buch und Stift',
        usedOn: ['Vorbereitung und Planung (Schuljahre)'],
        layers: layers('sekundarschule', winterly('kalender')),
    },
    signpost: {
        ...LANDSCAPE,
        title: 'Wegweiser',
        usedOn: [
            'Ablauf',
            'Ablauf (Klassenlehrperson)',
            'Ablauf (Primarschulgemeinde)',
        ],
        layers: layers('sekundarschule', winterly('wegweiser')),
    },
    parents: {
        ...LANDSCAPE,
        title: 'Elternteil und Kind',
        usedOn: ['Elternzugänge', 'Zuteilungswünsche'],
        layers: layers('sekundarschule', (season) => `eltern-${season}`),
    },
    talk: {
        ...LANDSCAPE,
        title: 'Lehrperson im Gespräch mit Eltern',
        usedOn: [
            'Meine Klasse',
            'Terminfenster (Klassenlehrperson)',
            'Unterschriften (Klassenlehrperson)',
            'Zuteilung (Klassenlehrperson)',
            'Statistik (Klassenlehrperson)',
            'Gespräch je Kind (Klassenlehrperson)',
            'Beilage «Fördermassnahmen» (Klassenlehrperson)',
            'Meine Angaben (Klassenlehrperson)',
            'Elterninfo',
            'Schulpflege und Rekurse',
        ],
        layers: layers('sekundarschule', (season) => `gespraech-${season}`),
    },
    feedback: {
        ...LANDSCAPE,
        title: 'Elternteil und Kind mit Papierflieger',
        usedOn: ['Rückmeldungen der Eltern'],
        layers: layers('sekundarschule', (season) => `flieger-${season}`),
    },
    letters: {
        ...LANDSCAPE,
        title: 'Briefkasten',
        usedOn: ['Korrespondenzvorlagen', 'Übertrittsformulare'],
        layers: layers('sekundarschule', winterly('briefkasten')),
    },
    privacy: {
        ...LANDSCAPE,
        title: 'Schild mit Schloss',
        usedOn: ['Datenschutz in Kürze (Elternzugang)'],
        layers: layers('sekundarschule', winterly('schild')),
    },
    bridge: {
        ...LANDSCAPE,
        title: 'Brücke zwischen den Schulhäusern',
        usedOn: ['Abschluss und Datenübernahme'],
        sun: [350, 36],
        treeAt: 97.5,
        layers: layers('bruecke', winterly('kinder')),
    },
    municipality: {
        ...LANDSCAPE,
        title: 'Schulgemeinde',
        usedOn: [
            'Schulgemeinden',
            'Schulgemeinde ohne eigenes Bild',
            'Klassenlisten importieren (Primarschulgemeinde)',
            'Statistik (Primarschulgemeinde)',
        ],
        treeAt: 98,
        layers: layers('schulgemeinde'),
    },
} satisfies Record<string, TitlePicture>;

export type TitlePictureKey = keyof typeof TITLE_PICTURES;
