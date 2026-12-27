import {
    IDG_URL,
    LEGAL_PARAGRAPHS,
    VSG_URL,
    VSV_URL,
} from '@/components/legal-basis';

/**
 * Inhalt des Leitfadens für Lehrpersonen der Primarschule (#152, #685). Text von Markus (08.12.2026) ohne Orts- und
 * Schulnamen; Zeile «Gesundheit» weggelassen (Nichtziel). Der Text steht nur hier: Seite, Suche, Druck, Hilfefenster im
 * Formular und Infoseite der Verwaltung lesen alle dieselben Bausteine (`components/guide-blocks.tsx`).
 */

export type GuideTone =
    | 'teal'
    | 'violet'
    | 'amber'
    | 'sky'
    | 'rose'
    | 'emerald';

export type GuideBlock =
    | { type: 'text'; text: string; small?: boolean }
    | { type: 'list'; title?: string; items: string[] }
    | {
          type: 'table';
          title?: string;
          label: string;
          head: [string, string];
          rows: [string, string][];
      }
    /** Vergleich mit hervorgehobener erster Spalte */
    | {
          type: 'comparison';
          label: string;
          head: [string, string];
          rows: [string, string][];
      }
    | { type: 'criteria'; groups: GuideCriteria[] }
    | { type: 'checklist'; phases: GuidePhase[] }
    | { type: 'decisions'; title: string; steps: GuideDecision[] }
    | {
          type: 'steps';
          label: string;
          head: [string, string];
          rows: [string, string][];
      }
    /** Termine der eigenen Einschulung; ohne Termine nichts */
    | { type: 'schedule'; title: string }
    | { type: 'documents'; title: string; items: GuideDocument[] }
    | { type: 'link'; href: string; text: string }
    | { type: 'laws'; items: { text: string; href?: string; note?: string }[] }
    /** Paragrafen aus `components/legal-basis.tsx` */
    | { type: 'paragraphs'; title: string }
    | { type: 'alert'; title: string; text: string }
    /** Leitfaden der Schule (#218), nur mit hinterlegter Adresse */
    | { type: 'schoolGuide' }
    | { type: 'contact' };

export type GuideCriteria = {
    id: string;
    title: string;
    tone: GuideTone;
    items: string[];
    /** zwei Beispiele auf der geschlossenen Karte */
    preview: [string, string];
};

export type GuidePhase = { id: string; title: string; items: string[] };

/** Schritt des Entscheidungsbaums; `agreed` = was bei Einigung folgt, sonst geht es zum nächsten Schritt */
export type GuideDecision = { title: string; text: string; agreed?: string };

export type GuideDocument = {
    title: string;
    kind: 'Formular' | 'Broschüre' | 'Information';
};

export type GuideChapterId =
    | 'gesamtbeurteilung'
    | 'abteilungen'
    | 'gespraeche'
    | 'uneinigkeit'
    | 'beduerfnisse'
    | 'uebergabe'
    | 'gymnasium'
    | 'termine'
    | 'formulare'
    | 'datenschutz'
    | 'recht'
    | 'kontakt';

export type GuideChapter = {
    id: GuideChapterId;
    /** kurzer Name in der Navigation */
    nav: string;
    title: string;
    blocks: GuideBlock[];
    /** Wege in der Anwendung, nur für die Klassenlehrperson; `parents` nur mit eingeschaltetem Elternzugang */
    links?: { label: string; href: string; parents?: boolean }[];
};

export const GUIDE_CHAPTERS: GuideChapter[] = [
    {
        id: 'gesamtbeurteilung',
        nav: 'Gesamtbeurteilung',
        title: 'Grundlagen der Gesamtbeurteilung',
        blocks: [
            {
                type: 'text',
                text: 'Die Zuteilung in eine Abteilung der Sekundarschule erfolgt aufgrund einer Gesamtbeurteilung. Diese berücksichtigt neben den schulischen Leistungen auch die individuellen Voraussetzungen, Fähigkeiten und die bisherige Entwicklung der Schülerin oder des Schülers.',
            },
            {
                type: 'criteria',
                groups: [
                    {
                        id: 'fachlich',
                        title: 'Fachliche Kompetenzen',
                        tone: 'teal',
                        preview: [
                            'Erreichen der Lernziele',
                            'Individuelle Lernfortschritte',
                        ],
                        items: [
                            'Leistungen in den einzelnen Fachbereichen',
                            'Erreichen der Lernziele',
                            'Anwendung erworbener Kenntnisse',
                            'Verständnis von Zusammenhängen',
                            'Problemlösungsfähigkeit',
                            'Individuelle Lernfortschritte',
                        ],
                    },
                    {
                        id: 'kognitiv',
                        title: 'Kognitive Fähigkeiten',
                        tone: 'violet',
                        preview: ['Vernetztes Denken', 'Transfer von Wissen'],
                        items: [
                            'Auffassungsvermögen',
                            'Abstraktionsfähigkeit',
                            'Vernetztes Denken',
                            'Transfer von Wissen',
                            'Umgang mit komplexeren Aufgaben',
                        ],
                    },
                    {
                        id: 'arbeit',
                        title: 'Arbeitsverhalten',
                        tone: 'amber',
                        preview: ['Selbstständigkeit', 'Sorgfalt'],
                        items: [
                            'Selbstständigkeit',
                            'Zuverlässigkeit',
                            'Sorgfalt',
                            'Konzentrationsfähigkeit',
                            'Ausdauer',
                            'Organisation der eigenen Arbeit',
                        ],
                    },
                    {
                        id: 'lernen',
                        title: 'Lernverhalten',
                        tone: 'sky',
                        preview: ['Lernstrategien', 'Umgang mit Rückmeldungen'],
                        items: [
                            'Lernbereitschaft',
                            'Lernstrategien',
                            'Umgang mit Herausforderungen',
                            'Umgang mit Rückmeldungen',
                            'Reflexion des eigenen Lernens',
                            'Entwicklung der Lernkompetenzen',
                        ],
                    },
                    {
                        id: 'sozial',
                        title: 'Sozialverhalten',
                        tone: 'rose',
                        preview: [
                            'Zusammenarbeit mit anderen',
                            'Umgang mit Konflikten',
                        ],
                        items: [
                            'Zusammenarbeit mit anderen',
                            'Kommunikationsfähigkeit',
                            'Umgang mit Konflikten',
                            'Verantwortungsbewusstsein',
                            'Verhalten innerhalb der Lerngruppe',
                        ],
                    },
                    {
                        id: 'entwicklung',
                        title: 'Persönliche Entwicklung',
                        tone: 'emerald',
                        preview: [
                            'Individuelle Begabungen',
                            'Interessen und Neigungen',
                        ],
                        items: [
                            'Entwicklungsstand',
                            'Individuelle Begabungen',
                            'Interessen und Neigungen',
                            'Entwicklungspotenzial',
                            'Besondere Lernvoraussetzungen',
                            'Mehrsprachigkeit',
                            'Besondere pädagogische Bedürfnisse',
                            'Bisherige Förderung',
                        ],
                    },
                ],
            },
            {
                type: 'text',
                text: 'Die Zuteilung darf nicht ausschliesslich aufgrund eines berechneten Notendurchschnitts erfolgen. Entscheidend ist eine begründete pädagogische Gesamtbeurteilung.',
            },
            {
                type: 'text',
                text: 'Spezielle Aufnahme- oder Übertrittsprüfungen für die reguläre Zuteilung in die Sekundarschule sind nicht zulässig.',
            },
        ],
        links: [{ label: 'Zuteilung', href: '/uebertritt/zuteilung' }],
    },
    {
        id: 'abteilungen',
        nav: 'Abteilungen und Stufen',
        title: 'Zuteilung zu Abteilungen und Anforderungsstufen',
        blocks: [
            {
                type: 'text',
                text: 'Im Kanton Zürich können Sekundarschulen zwei oder drei Abteilungen führen.',
            },
            {
                type: 'comparison',
                label: 'Abteilungen',
                head: ['Abteilung', 'Anforderungen'],
                rows: [
                    ['A', 'Höhere schulische Anforderungen'],
                    ['B', 'Gegenüber der Abteilung A geringere Anforderungen'],
                    [
                        'C',
                        'Gegenüber der Abteilung B geringere Anforderungen, sofern diese Abteilung geführt wird',
                    ],
                ],
            },
            {
                type: 'text',
                text: 'Je nach Schulmodell können einzelne Unterrichtsfächer zusätzlich in unterschiedlichen Anforderungsstufen unterrichtet werden.',
            },
            {
                type: 'comparison',
                label: 'Anforderungsstufen',
                head: ['Anforderungsstufe', 'Anforderungen'],
                rows: [
                    ['I', 'Höchste Anforderungen'],
                    ['II', 'Mittlere Anforderungen'],
                    ['III', 'Grundlegende Anforderungen'],
                ],
            },
            {
                type: 'text',
                text: 'Die Zuteilung zu einer Abteilung basiert auf der Gesamtbeurteilung. Die Zuteilung zu einer Anforderungsstufe richtet sich nach den Gesamtleistungen im entsprechenden Fach. Massgebend ist das Schulmodell der aufnehmenden Sekundarschule.',
            },
            {
                type: 'text',
                text: 'Die erstmalige Zuteilung ist nicht endgültig für die gesamte Sekundarschulzeit. Bei entsprechender Entwicklung sind spätere Wechsel möglich.',
            },
        ],
        links: [{ label: 'Zuteilung', href: '/uebertritt/zuteilung' }],
    },
    {
        id: 'gespraeche',
        nav: 'Gesprächsvorbereitung',
        title: 'Vorbereitung der Übertrittsgespräche',
        blocks: [
            {
                type: 'text',
                text: 'Für ein konstruktives Übertrittsgespräch empfiehlt sich eine strukturierte Vorbereitung.',
            },
            {
                type: 'checklist',
                phases: [
                    {
                        id: 'vor',
                        title: 'Vor dem Gespräch',
                        items: [
                            'Relevante Beobachtungen und Beurteilungen zusammenstellen',
                            'Leistungsentwicklung nachvollziehbar dokumentieren',
                            'Rückmeldungen weiterer Lehrpersonen einholen, sofern erforderlich',
                            'Individuelle Stärken und Herausforderungen erfassen',
                            'Übertrittsempfehlung vorbereiten und begründen',
                            'Besonderen Unterstützungsbedarf berücksichtigen',
                            'Erforderliche Formulare vorbereiten',
                            'Bei Bedarf eine Übersetzung organisieren',
                        ],
                    },
                    {
                        id: 'waehrend',
                        title: 'Während des Gesprächs',
                        items: [
                            'Ziel und Ablauf des Gesprächs erläutern',
                            'Stärken der Schülerin oder des Schülers aufzeigen',
                            'Schulische Leistungen und Entwicklung besprechen',
                            'Übertrittsempfehlung nachvollziehbar erläutern',
                            'Sichtweise der Schülerin oder des Schülers berücksichtigen',
                            'Anliegen der Eltern aufnehmen',
                            'Offene Fragen klären',
                            'Eine gemeinsame Entscheidung anstreben',
                        ],
                    },
                    {
                        id: 'nach',
                        title: 'Nach dem Gespräch',
                        items: [
                            'Ergebnis dokumentieren',
                            'Vorgesehenes Zuteilungsformular ausfüllen',
                            'Erforderliche Mitteilungen und Bestätigungen veranlassen',
                            'Bei Uneinigkeit das weitere Verfahren einleiten',
                            'Vereinbarte Massnahmen und offene Aufgaben nachführen',
                        ],
                    },
                ],
            },
        ],
        links: [
            { label: 'Gespräche planen', href: '/uebertritt/gespraeche' },
            {
                label: 'Terminfenster',
                href: '/uebertritt/terminfenster',
                parents: true,
            },
        ],
    },
    {
        id: 'uneinigkeit',
        nav: 'Bei Uneinigkeit',
        title: 'Vorgehen bei Uneinigkeit',
        blocks: [
            {
                type: 'text',
                text: 'Unterschiedliche Einschätzungen zwischen Eltern und Lehrpersonen können Bestandteil des Übertrittsverfahrens sein. Ziel bleibt eine sachliche und lösungsorientierte Entscheidungsfindung im Interesse der Schülerin oder des Schülers.',
            },
            {
                // Zusammenzug aus diesem Kapitel, «Termine und Fristen» und der Zeitleiste des Übertritts (#150)
                type: 'decisions',
                title: 'Weg zum Entscheid',
                steps: [
                    {
                        title: 'Erstes Übertrittsgespräch',
                        text: 'Übertrittsempfehlung der Klassenlehrperson und Sicht der Eltern',
                        agreed: 'Zuteilungsentscheid 1 ausfüllen',
                    },
                    {
                        title: 'Zweites Übertrittsgespräch',
                        text: 'Mit der Schulleitung und einer Lehrperson der Sekundarschule. Zuerst die eigene Schulleitung informieren und «nicht einverstanden» im Formular erfassen.',
                        agreed: 'Zuteilungsentscheid 2 ausfüllen',
                    },
                    {
                        title: 'Überweisung an die Schulpflege',
                        text: 'Durch die Schulleitung der Primarschule bis 30. April',
                    },
                    {
                        title: 'Entscheid durch die Schulpflege',
                        text: 'Mai / Juni: Rechtliches Gehör, Entscheid und Möglichkeit eines Rekurses',
                    },
                ],
            },
            {
                type: 'text',
                text: 'Für das zweite Übertrittsgespräch sollten insbesondere folgende Grundlagen vorbereitet werden:',
            },
            {
                type: 'list',
                items: [
                    'Pädagogische Gesamtbeurteilung',
                    'Begründung der Übertrittsempfehlung',
                    'Dokumentation des ersten Übertrittsgesprächs',
                    'Anliegen und Argumente der Eltern',
                    'Relevante Leistungsnachweise',
                    'Informationen zu bisherigen Fördermassnahmen',
                    'Entscheidungsrelevante Einschätzungen weiterer Fachpersonen',
                ],
            },
            {
                type: 'text',
                text: 'Bei weiterhin bestehender Uneinigkeit erfolgt die Überweisung durch die Schulleitung der Primarschule.',
            },
            {
                type: 'list',
                title: 'Grundsätze für alle Gespräche',
                items: [
                    'Den Eltern werden weder Klassen- noch Prüfungsschnitte bekannt gegeben, weder mündlich noch schriftlich; Zeugnisnoten dürfen genannt werden.',
                    'Im Mittelpunkt steht die Gesamtbeurteilung des Kindes, nicht ein Schnitt.',
                    'Überfachliche Kompetenzen allein sind kein Massstab für die Zuteilung.',
                    'Ist die Beziehung zu den Eltern schwierig, nimmt die Schulleitung schon am ersten Gespräch teil.',
                ],
            },
            {
                type: 'table',
                title: 'Rollen im zweiten Gespräch',
                label: 'Rollen im zweiten Gespräch',
                head: ['Person', 'Aufgabe'],
                rows: [
                    [
                        'Klassenlehrperson',
                        'Führt den Fall und moderiert: begrüsst, stellt die Sicht der Primarschule und die Übertrittsempfehlung dar, fasst am Schluss zusammen.',
                    ],
                    [
                        'Schulleitung der Primarschule',
                        'Begrüsst und verabschiedet, vermittelt, klärt rechtliche Fragen und stärkt der Klassenlehrperson den Rücken; bricht das Gespräch bei anhaltender Uneinigkeit ab und erläutert den weiteren Weg.',
                    ],
                    [
                        'Lehrperson der Sekundarschule',
                        'Ergänzt mit Beispielen aus dem Alltag der Sekundarschule, zeigt Chancen und Anschlusslösungen aller Abteilungen auf und betont die Durchlässigkeit des Bildungssystems.',
                    ],
                ],
            },
            {
                type: 'text',
                text: 'Die Lehrperson der Sekundarschule unterrichtet das Kind nach den Sommerferien nicht.',
            },
            {
                type: 'checklist',
                phases: [
                    {
                        id: 'zweites',
                        title: 'Checkliste zweites Gespräch',
                        items: [
                            'Nach einem Gespräch ohne Einigung sofort die eigene Schulleitung informieren und die Erklärung «nicht einverstanden» im Formular erfassen, auf Wunsch mit der Abteilung, welche die Eltern wünschen; die Sekundarschule erhält damit automatisch eine Anfrage',
                            'Haltung und Ziel mit der Schulleitung abstimmen',
                            'Die Sekundarschule teilt eine Lehrperson zu; Sie erhalten deren dienstliche Adresse per Mail',
                            'Vorgespräch mit der Lehrperson der Sekundarschule: Gesamtbeurteilung und Zeugnis persönlich oder über die dienstliche Adresse übergeben, nie über private Mail; mögliche Termine suchen',
                            'Termine mit der Schulleitung klären, die Eltern einladen und den festgelegten Termin auf der Seite des Kindes eintragen; die Lehrperson der Sekundarschule und, sofern erfasst, Ihre Schulleitung erhalten dann eine Mitteilung, die Eltern informieren Sie selbst',
                            'Geeignete Unterlagen für das Gespräch vorbereiten',
                            'Im Gespräch: Begrüssung und Ablauf, Sicht der Primarschule, Sicht der Eltern, Ergänzung durch die Lehrperson der Sekundarschule, erneut die Eltern, Schulleitung, Abschluss',
                            'Alle Beteiligten unterschreiben den Zuteilungsentscheid 2, auch vor Ort am Gerät. Können die Eltern nicht sofort unterschreiben, geht es später auf Papier.',
                        ],
                    },
                ],
            },
            { type: 'schoolGuide' },
            {
                type: 'alert',
                title: 'Gesetzliche Frist: 30. April',
                text: 'Gemäss § 34 Abs. 2 der Volksschulverordnung müssen ordentliche Schullaufbahnentscheide bis Ende April getroffen oder bei Uneinigkeit durch die Schulleitung der zuständigen Schulpflege zur Entscheidung überwiesen werden.',
            },
        ],
        links: [
            { label: 'Checkliste der Klasse', href: '/uebertritt/uebersicht' },
            { label: 'Unterschriften', href: '/uebertritt/unterschriften' },
        ],
    },
    {
        id: 'beduerfnisse',
        nav: 'Besondere Bedürfnisse',
        title: 'Schülerinnen und Schüler mit besonderen pädagogischen Bedürfnissen',
        blocks: [
            {
                type: 'text',
                text: 'Bei Schülerinnen und Schülern mit besonderem Förder- oder Unterstützungsbedarf ist eine frühzeitige Zusammenarbeit zwischen Primarschule und Sekundarschule besonders wichtig. Dies betrifft unter anderem:',
            },
            {
                type: 'list',
                items: [
                    'Integrative Förderung (IF)',
                    'Deutsch als Zweitsprache (DaZ)',
                    'Begabungs- und Begabtenförderung',
                    'Angepasste Lernziele',
                    'Nachteilsausgleich',
                    'Integrierte Sonderschulung (ISR / ISS)',
                    'Externe Sonderschulung',
                    'Körperliche oder sensorische Beeinträchtigungen',
                    'Besondere sozial-emotionale Bedürfnisse',
                ],
            },
            {
                type: 'text',
                text: 'Bestehende Massnahmen und der zukünftige Unterstützungsbedarf sollen frühzeitig mit den zuständigen Fachpersonen der Sekundarschule besprochen werden. Die Weiterführung bestehender Massnahmen ist nach den dafür geltenden Verfahren zu klären.',
            },
        ],
    },
    {
        id: 'uebergabe',
        nav: 'Pädagogische Übergabe',
        title: 'Pädagogische Übergabe',
        blocks: [
            {
                type: 'text',
                text: 'Die pädagogische Übergabe unterstützt die aufnehmenden Lehrpersonen bei der Vorbereitung des Unterrichts und der individuellen Förderung. Je nach Situation können folgende Informationen relevant sein:',
            },
            {
                type: 'steps',
                label: 'Pädagogische Übergabe',
                head: ['Bereich', 'Mögliche Informationen'],
                rows: [
                    [
                        'Lernentwicklung',
                        'Individuelle Stärken und Lernfortschritte',
                    ],
                    [
                        'Fachliche Kompetenzen',
                        'Besondere Fähigkeiten und Herausforderungen',
                    ],
                    [
                        'Überfachliche Kompetenzen',
                        'Arbeits-, Lern- und Sozialverhalten',
                    ],
                    [
                        'Förderung',
                        'Bisherige Fördermassnahmen und deren Wirkung',
                    ],
                    ['Lernziele', 'Bestehende individuelle Lernziele'],
                    ['Nachteilsausgleich', 'Relevante vereinbarte Massnahmen'],
                    [
                        'Hilfsmittel',
                        'Benötigte schulische oder technische Hilfsmittel',
                    ],
                    [
                        'Empfehlungen',
                        'Hinweise für die weitere pädagogische Begleitung',
                    ],
                ],
            },
            {
                type: 'text',
                text: 'Die Übergabe soll ressourcenorientiert erfolgen. Neben bestehenden Herausforderungen sind insbesondere die Fähigkeiten, Stärken und Entwicklungsmöglichkeiten der Schülerinnen und Schüler aufzuzeigen. Es werden ausschliesslich diejenigen Informationen weitergegeben, die für die zukünftige Beschulung erforderlich sind.',
            },
        ],
    },
    {
        id: 'gymnasium',
        nav: 'Langgymnasium',
        title: 'Übertritt ins Langgymnasium',
        blocks: [
            {
                type: 'text',
                text: 'Schülerinnen und Schüler können nach der 6. Primarklasse auch in ein Langgymnasium übertreten, sofern sie die Aufnahmebedingungen erfüllen. Informieren Sie interessierte Schülerinnen und Schüler sowie deren Eltern frühzeitig über:',
            },
            {
                type: 'list',
                items: [
                    'Aufnahmebedingungen',
                    'Anmeldefristen',
                    'Zentrale Aufnahmeprüfung (ZAP)',
                    'Vorbereitungsmöglichkeiten',
                    'Anforderungen der Mittelschulen',
                    'Alternative Bildungswege',
                ],
            },
            {
                type: 'text',
                text: 'Auch bei einer geplanten Gymnasialaufnahme soll das reguläre Sekundarschulübertrittsverfahren vorbereitet werden, damit bei einer nicht bestandenen Aufnahmeprüfung ein geregelter Übertritt möglich ist.',
            },
            {
                type: 'link',
                href: 'https://www.zh.ch/de/bildung/schulen/maturitaetsschule/zentrale-aufnahmepruefung.html',
                text: 'Informationen zur Zentralen Aufnahmeprüfung',
            },
        ],
    },
    {
        id: 'termine',
        nav: 'Termine und Fristen',
        title: 'Termine und Fristen',
        blocks: [
            { type: 'schedule', title: 'Termine Ihrer Einschulung' },
            {
                type: 'table',
                title: 'Allgemeiner Ablauf',
                label: 'Termine und Fristen',
                head: ['Aufgabe', 'Zeitraum'],
                rows: [
                    ['Information der Eltern und Lernenden', 'Erstes Quartal'],
                    [
                        'Vorbereitung der Gesamtbeurteilung',
                        'Während der 6. Primarklasse',
                    ],
                    ['Standortgespräche', 'Bis Mitte Februar'],
                    ['Übertrittsempfehlung', 'Bis Mitte März'],
                    ['Erste Übertrittsgespräche', 'Bis Ende März'],
                    ['Zweite Übertrittsgespräche', 'April'],
                    ['Ordentliche Zuteilungsentscheide', 'Bis 30. April'],
                    ['Überweisung strittiger Fälle', 'Bis 30. April'],
                    ['Entscheide der Schulpflege', 'Mai / Juni'],
                    ['Pädagogische Übergabe', 'Vor den Sommerferien'],
                    ['Eintritt in die Sekundarschule', 'August'],
                ],
            },
            {
                type: 'text',
                small: true,
                text: 'Mit Ausnahme der gesetzlichen Frist Ende April handelt es sich bei den Gesprächsterminen um den zeitlichen Ablauf gemäss den Empfehlungen des Volksschulamts beziehungsweise um organisatorische Richtwerte. Die konkreten Termine für die Zusammenarbeit mit der Sekundarschule werden für jedes Übertrittsjahr kommuniziert.',
            },
        ],
        links: [
            { label: 'Terminplan', href: '/uebertritt/terminplan' },
            { label: 'Ablauf', href: '/uebertritt/ablauf' },
        ],
    },
    {
        id: 'formulare',
        nav: 'Formulare und Hilfen',
        title: 'Formulare und Arbeitshilfen',
        blocks: [
            {
                type: 'documents',
                title: 'Das Volksschulamt des Kantons Zürich stellt folgende Dokumente zur Verfügung:',
                items: [
                    {
                        title: 'Zuteilungsentscheid 1 – Übertritt Primarstufe–Sekundarstufe',
                        kind: 'Formular',
                    },
                    {
                        title: 'Zuteilungsentscheid 2 – Übertritt Primarstufe–Sekundarstufe',
                        kind: 'Formular',
                    },
                    {
                        title: 'Schülerüberweisung / Adressänderung',
                        kind: 'Formular',
                    },
                    {
                        title: 'Broschüre «Beurteilung und Schullaufbahnentscheide»',
                        kind: 'Broschüre',
                    },
                    {
                        title: 'Broschüre «Von der Primarschule in die Sekundarschule»',
                        kind: 'Broschüre',
                    },
                    {
                        title: 'Übersicht über schulische Elterngespräche',
                        kind: 'Information',
                    },
                    {
                        title: 'Informationen zur kompetenzorientierten Beurteilung',
                        kind: 'Information',
                    },
                    {
                        title: 'Elterninformationen in verschiedenen Sprachen',
                        kind: 'Information',
                    },
                ],
            },
            {
                type: 'text',
                text: 'In Registry füllen Sie ZE1, ZE2 und das Übertrittsformular online aus; die PDFs entstehen daraus.',
            },
            {
                type: 'link',
                href: 'https://www.zh.ch/de/bildung/informationen-fuer-schulen/informationen-volksschule/volksschule-schulinfo-unterricht/schulinfo-beurteilung-zeugnis.html',
                text: 'Offizielle Formulare und Arbeitshilfen des Volksschulamts',
            },
        ],
        links: [
            {
                label: 'Formulare der Klasse',
                href: '/uebertritt/uebersicht',
            },
            {
                label: 'Elterninfo',
                href: '/uebertritt/eltern',
                parents: true,
            },
            { label: 'Hilfe', href: '/hilfe' },
        ],
    },
    {
        id: 'datenschutz',
        nav: 'Datenschutz',
        title: 'Datenschutz und Vertraulichkeit',
        blocks: [
            {
                type: 'text',
                text: 'Bei der Bearbeitung und Übermittlung von Schülerdaten sind die geltenden datenschutzrechtlichen Vorgaben einzuhalten. Bitte beachten Sie insbesondere:',
            },
            {
                type: 'list',
                items: [
                    'Übermitteln Sie nur erforderliche Informationen.',
                    'Verwenden Sie ausschliesslich die vorgesehenen sicheren Übermittlungswege.',
                    'Stellen Sie sicher, dass vertrauliche Informationen nur berechtigten Personen zugänglich sind.',
                    'Unterscheiden Sie zwischen dokumentierten Beobachtungen und persönlichen Einschätzungen.',
                    'Vermeiden Sie nicht erforderliche oder pauschalisierende Aussagen.',
                    'Behandeln Sie sonderpädagogische Informationen besonders vertraulich.',
                ],
            },
            {
                type: 'text',
                text: 'Personenbezogene Daten dürfen nicht über ungeschützte öffentliche Bereiche übermittelt werden.',
            },
        ],
    },
    {
        id: 'recht',
        nav: 'Rechtliche Grundlagen',
        title: 'Rechtliche Grundlagen',
        blocks: [
            {
                type: 'laws',
                items: [
                    {
                        text: 'Volksschulgesetz (VSG)',
                        href: VSG_URL,
                        note: 'insbesondere §§ 31 und 32',
                    },
                    {
                        text: 'Volksschulverordnung (VSV)',
                        href: VSV_URL,
                        note: 'insbesondere §§ 33, 34 und 39',
                    },
                    {
                        text: 'Gesetz über die Information und den Datenschutz (IDG)',
                        href: IDG_URL,
                    },
                    { text: 'Zürcher Lehrplan 21' },
                    {
                        text: 'Vorgaben und Empfehlungen des Volksschulamts des Kantons Zürich',
                    },
                ],
            },
            { type: 'paragraphs', title: 'Paragrafen zum Übertritt' },
        ],
    },
    {
        id: 'kontakt',
        nav: 'Kontakt',
        title: 'Kontakt und Zusammenarbeit',
        blocks: [
            {
                type: 'text',
                text: 'Bei Fragen zum Übertrittsverfahren, zur Organisation eines zweiten Übertrittsgesprächs oder zur pädagogischen Übergabe wenden Sie sich bitte an die zuständige Stelle der Sekundarschule. Bei administrativen Fragen steht Ihnen die Schulverwaltung zur Verfügung. Pädagogische Anliegen werden mit der zuständigen Schulleitung beziehungsweise den entsprechenden Fachpersonen koordiniert.',
            },
            { type: 'contact' },
            {
                type: 'text',
                text: 'Wir danken Ihnen für die Zusammenarbeit und Ihr Engagement bei der Vorbereitung der Schülerinnen und Schüler auf ihren nächsten Lebensabschnitt.',
            },
        ],
    },
];

export const guideChapter = (id: GuideChapterId): GuideChapter =>
    GUIDE_CHAPTERS.find((chapter) => chapter.id === id) ?? GUIDE_CHAPTERS[0];

export const isGuideChapter = (id: string): id is GuideChapterId =>
    GUIDE_CHAPTERS.some((chapter) => chapter.id === id);

/** Texte eines Bausteins, je Fundstelle einer; Grundlage der Suche. `schedule` = Termine der Einschulung. */
function blockTexts(block: GuideBlock, schedule: string[]): string[] {
    switch (block.type) {
        case 'text':
        case 'link':
            return [block.text];
        case 'list':
            return [...(block.title ? [block.title] : []), ...block.items];
        case 'table':
        case 'comparison':
        case 'steps':
            return [
                ...('title' in block && block.title ? [block.title] : []),
                ...block.rows.flat(),
            ];
        case 'criteria':
            return block.groups.flatMap((g) => [g.title, ...g.items]);
        case 'checklist':
            return block.phases.flatMap((p) => [p.title, ...p.items]);
        case 'decisions':
            return [
                block.title,
                ...block.steps.flatMap((s) => [
                    s.title,
                    s.text,
                    ...(s.agreed ? [s.agreed] : []),
                ]),
            ];
        case 'schedule':
            return schedule;
        case 'documents':
            return [block.title, ...block.items.map((d) => d.title)];
        case 'laws':
            return block.items.flatMap((i) => [
                i.text,
                ...(i.note ? [i.note] : []),
            ]);
        case 'paragraphs':
            return [
                block.title,
                ...LEGAL_PARAGRAPHS.flatMap((p) => [
                    `${p.paragraph} ${p.law}`,
                    p.content,
                ]),
            ];
        case 'alert':
            return [block.title, block.text];
        default:
            return [];
    }
}

const fold = (text: string): string => text.toLocaleLowerCase('de-CH');

/** Suchwörter ab zwei Zeichen, damit ein einzelner Buchstabe nicht alles trifft */
export const searchWords = (query: string): string[] => [
    ...new Set(
        fold(query)
            .split(/\s+/)
            .filter((word) => word.length > 1),
    ),
];

/** Alle Wörter kommen im Text vor. */
export const matches = (text: string, words: string[]): boolean =>
    words.length > 0 && words.every((word) => fold(text).includes(word));

/** Text in Stücke mit und ohne Treffer zerlegt. */
export function markParts(
    text: string,
    words: string[],
): { text: string; hit: boolean }[] {
    const folded = fold(text);
    const parts: { text: string; hit: boolean }[] = [];
    let from = 0;
    while (from < text.length) {
        const next = words
            .map((word) => ({ at: folded.indexOf(word, from), word }))
            .filter(({ at }) => at >= 0)
            .sort((a, b) => a.at - b.at || b.word.length - a.word.length)[0];
        if (!next) {
            break;
        }
        if (next.at > from) {
            parts.push({ text: text.slice(from, next.at), hit: false });
        }
        from = next.at + next.word.length;
        parts.push({ text: text.slice(next.at, from), hit: true });
    }
    if (from < text.length) {
        parts.push({ text: text.slice(from), hit: false });
    }

    return parts;
}

export type GuideHits = { chapter: GuideChapter; texts: string[] };

/** Fundstellen je Kapitel, in der Reihenfolge des Leitfadens. */
export function searchGuide(words: string[], schedule: string[]): GuideHits[] {
    return GUIDE_CHAPTERS.map((chapter) => ({
        chapter,
        texts: [
            ...new Set([
                chapter.title,
                ...chapter.blocks.flatMap((b) => blockTexts(b, schedule)),
            ]),
        ].filter((text) => matches(text, words)),
    })).filter(({ texts }) => texts.length > 0);
}
