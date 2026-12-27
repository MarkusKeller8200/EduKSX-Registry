import {
    Badge,
    Button,
    Card,
    CardContent,
    CardHeader,
    NativeSelect,
    Stepper,
} from '@eduksx/ui';
import { useId, useState } from 'react';
import type { ReactNode } from 'react';
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

/*
 * Info-Seite «Schritte in EduKSX-Registry» (#153, neu gegliedert #309): elf Hauptschritte nach der Vorlage von Markus
 * in der Schrittanzeige (`Stepper` aus @eduksx/ui). Die Schritte 3 «Beurteilung» und 4 «Übertrittsentscheid» haben
 * Teilschritte (3.1, 3.2, 4.1–4.3). Der Stepper zählt nur die Hauptschritte; die Teilschritte stehen als Zeilen in der
 * Beschreibung (ein <p>, deshalb keine Liste) und ausführlich in der Karte daneben. Öffentlich, ohne Personendaten,
 * ohne Orts- und Schulnamen (#120).
 */

type Role =
    | 'sek-sv'
    | 'primar-sv'
    | 'primar-lp'
    | 'sek-lp'
    | 'sl'
    | 'sek-sl'
    | 'sek-sp'
    | 'sek-it';

/** Rollen-Kürzel aus der Vorlage, ausgeschrieben. */
const ROLES: Record<Role, { short: string; long: string }> = {
    'sek-sv': { short: 'Sek SV', long: 'Schulverwaltung Sekundarschule' },
    'primar-sv': { short: 'Primar SV', long: 'Schulverwaltung Primarschule' },
    'primar-lp': {
        short: 'Primar LP',
        long: 'Lehrperson Primarschule (Klassenlehrperson 6. Klasse)',
    },
    'sek-lp': { short: 'Sek LP', long: 'Lehrperson Sekundarschule' },
    sl: { short: 'SL', long: 'Schulleitung' },
    'sek-sl': { short: 'Sek SL', long: 'Schulleitung Sekundarschule' },
    'sek-sp': { short: 'Sek SP', long: 'Schulpflege Sekundarschule' },
    'sek-it': { short: 'Sek IT', long: 'Informatik Sekundarschule' },
};

type Part = {
    title: string;
    roles: Role[];
    tasks: string[];
    /** Nur unter einer Bedingung nötig (Vorgabe Markus): kurzer Text für die Übersicht */
    condition?: string;
    /** Wo der Schritt in Registry bearbeitet wird (Menüpunkte und Formulare, wie sie heissen) */
    registry?: string;
    /** Hinweis, was ausserhalb von EduKSX liegt */
    note?: string;
};

/** Teilschritt (3.1, 3.2, 4.1 …) */
type SubStep = Part & { number: string };

type Step = Part & {
    id: string;
    /** Teilschritte: dann gelten Rollen und Aufgaben der Teilschritte */
    parts?: SubStep[];
};

const STEPS: Step[] = [
    {
        id: 'vorbereitung',
        title: 'Vorbereitung und Planung',
        roles: ['sek-sv'],
        tasks: [
            'Übertrittsjahr eröffnen',
            'Primarschulen und Zuständigkeiten erfassen',
            'Termine und Fristen festlegen',
            'Provisorische Schülerzahlen erheben',
            'Elterninformation organisieren',
        ],
        registry:
            'Vorbereitung und Planung, Schulgemeinde, Ablauf, Elternzugänge',
    },
    {
        id: 'schuelerdaten',
        title: 'Schülerdatenerfassung',
        roles: ['primar-sv'],
        tasks: [
            'Schülerstammdaten importieren',
            'Schülerstammdaten ergänzen',
            'Erziehungsberechtigte erfassen',
            'Datenvalidierung durchführen',
            'Übertrittsdossier eröffnen',
        ],
        registry:
            'Schulverwaltung Primarschule: Klassenlisten importieren, Schulhäuser und Klassen, Kinder; Sekundarschule: Klassenlisten importieren, Klassenlisten prüfen',
    },
    {
        id: 'beurteilung',
        title: 'Beurteilung',
        roles: ['primar-lp'],
        tasks: [],
        parts: [
            {
                number: '3.1',
                title: 'Übertrittsempfehlung',
                roles: ['primar-lp'],
                tasks: [
                    'Gesamtbeurteilung erfassen',
                    'Fachleistungen erfassen',
                    'Überfachliche Kompetenzen beurteilen',
                    'Standortgespräch dokumentieren',
                    'Schriftliche Übertrittsempfehlung erstellen (kein Entscheid)',
                ],
                registry: 'Lehrpersonen: Zuteilung',
            },
            {
                number: '3.2',
                title: 'Sonderpädagogische Massnahmen erfassen',
                roles: ['primar-lp', 'sek-sv'],
                condition:
                    'Nur nötig, wenn sonderpädagogische Massnahmen bestehen oder vorgesehen sind',
                tasks: [
                    'Sonderpädagogische Massnahmen angeben (Ja oder Nein)',
                    'Zusatzformular «Sonderpädagogische Massnahmen» ausfüllen',
                    'Integrierte Sonderschulung',
                    'Externe Sonderschulung',
                    'Nachteilsausgleich',
                ],
                registry: 'Formular je Kind: Sonderpädagogik',
            },
        ],
    },
    {
        id: 'entscheid',
        title: 'Übertrittsentscheid',
        roles: ['primar-lp', 'sek-lp', 'sl', 'sek-sv', 'sek-sp'],
        tasks: [],
        parts: [
            {
                number: '4.1',
                title: 'Erstes Übertrittsgespräch (ZE1)',
                roles: ['primar-lp'],
                tasks: [
                    'Gespräch terminieren',
                    'Gespräch vorbereiten',
                    'Gespräch dokumentieren',
                    'Zuteilungsentscheid 1 (ZE1) erstellen',
                    'Zustimmung der Beteiligten erfassen',
                    'Einigkeit oder Uneinigkeit festhalten',
                ],
                registry:
                    'Lehrpersonen: Gespräche planen, Formular je Kind (Zuteilungsentscheid 1); Sekundarschule: Zuteilungsentscheid 1',
            },
            {
                number: '4.2',
                title: 'Zweites Übertrittsgespräch (ZE2)',
                roles: ['primar-lp', 'sek-lp', 'sl'],
                condition:
                    'Optional: nur wenn die Eltern den Zuteilungsentscheid 1 (ZE1) nicht annehmen',
                tasks: [
                    'Sekundarlehrperson anfordern',
                    'Beteiligte koordinieren',
                    'Gespräch terminieren',
                    'Gespräch dokumentieren',
                    'Zuteilungsentscheid 2 (ZE2) erstellen',
                    'Einigkeit oder Uneinigkeit festhalten',
                ],
                registry:
                    'Zuteilungsentscheid 2, Anfragen Zweitgespräch, Lehrpersonen für Zweitgespräche',
            },
            {
                number: '4.3',
                title: 'Behördliches Entscheidungsverfahren',
                roles: ['sek-sv', 'sek-sp'],
                condition:
                    'Optional: nur wenn die Eltern auch den Zuteilungsentscheid 2 (ZE2) nicht annehmen',
                tasks: [
                    'Strittigen Fall überweisen',
                    'Entscheidungsgrundlagen zusammenstellen',
                    'Akten auf Vollständigkeit prüfen',
                    'Rechtliches Gehör gewähren',
                    'Schulpflegeentscheid erfassen',
                    'Entscheid zustellen',
                    'Rechtsmittelfrist überwachen',
                    'Rekursverfahren dokumentieren',
                    'Rechtskraft dokumentieren',
                ],
                registry: 'Schulpflege und Rekurs',
            },
        ],
    },
    {
        id: 'datenuebergabe',
        title: 'Administrative Datenübergabe',
        roles: ['primar-sv', 'sek-sv'],
        tasks: [
            'Zuteilungsentscheide übermitteln',
            'Schülerdaten übermitteln',
            'Dokumente übermitteln',
            'Sonderfälle melden: Gymnasium, Privatschule, Klassenwiederholung, Zuzug, Wegzug, verspäteter Übertritt, Rücktritt aus dem Gymnasium',
            'Empfang bestätigen',
            'Vollständigkeit prüfen',
            'Mutationen melden',
            'Rückfragen bearbeiten',
            'Definitive Schülerzahlen ermitteln',
        ],
        registry: 'Übersicht Zuteilung, Papier zuordnen, Scan einlesen',
    },
    {
        id: 'import',
        title: 'Datenübernahme (Import)',
        roles: ['sek-sv', 'sek-it'],
        tasks: [
            'Datenübertragung in die Schulverwaltungsanwendung',
            'Importlisten erstellen',
            'Daten der Schülerinnen und Schüler sowie der Eltern importieren',
            'ZE1 (bzw. ZE2) und Formular Sonderpädagogik hochladen',
        ],
        registry: 'Escola: Übersicht, Sammellauf',
    },
    {
        id: 'schulhaus',
        title: 'Schulhaus-Einteilung',
        roles: ['sek-sv'],
        tasks: [
            'Ressourcenplanung',
            'Schulhauszuteilung',
            'Anforderungsstufenzuteilung',
            'Schulwegplanung',
            'Schülertransport',
        ],
        registry:
            'Klasseneinteilung: Klassen der Sekundarschule, Regel Schulhäuser',
    },
    {
        id: 'klassen',
        title: 'Klasseneinteilung',
        roles: ['sek-sl'],
        tasks: [
            'Kinder den Klassen zuteilen',
            'Zuteilungswünsche und Regeln berücksichtigen',
            'Anforderungsstufen übernehmen',
            'Klassenlisten prüfen und freigeben',
        ],
        registry: 'Klasseneinteilung: Kinder einteilen, Stand der Einteilung',
        note: 'Schulraum-, Personal- und Stundenplanung sind nicht Teil von EduKSX.',
    },
    {
        id: 'eltern',
        title: 'Einteilungsentscheid an Eltern',
        roles: ['sek-sv'],
        tasks: [
            'Schulhaus- und Klassenzuteilung mitteilen',
            'Informationen zum ersten Schultag versenden',
            'Kontaktangaben der zuständigen Stellen mitteilen',
        ],
    },
    {
        id: 'einsprachen',
        title: 'Einsprachen und Umteilungen',
        roles: ['sek-sv'],
        tasks: [
            'Einsprachen entgegennehmen',
            'Umteilungswünsche prüfen',
            'Umteilungen vornehmen und mitteilen',
            'Klassenlisten nachführen',
        ],
        registry: 'Zuteilungswünsche, Klasseneinteilung',
    },
    {
        id: 'abschluss',
        title: 'Abschluss',
        roles: ['sek-sv'],
        tasks: [
            'Datenübernahme bestätigen und Einschulung abschliessen',
            'Daten in die Schullaufbahn übernehmen',
            'Nicht mehr benötigte Daten nach Löschvorschlag löschen',
        ],
        registry:
            'Abschluss und Datenübernahme; Schullaufbahn: Übernahme aus der Einschulung, Löschvorschlag',
    },
];

function roleText(roles: Role[]): string {
    return roles.map((role) => ROLES[role].long).join(' · ');
}

/** Beschreibung im Stepper: ein <p>, deshalb Teilschritte als Zeilen (span), nicht als Liste. */
function stepDescription(step: Step): ReactNode {
    if (!step.parts) {
        return [roleText(step.roles), step.condition]
            .filter(Boolean)
            .join(' · ');
    }

    return step.parts.map((part) => (
        <span
            key={part.number}
            className={`mt-1 block pl-3 ${part.condition ? 'border-l-2 border-dashed border-border' : 'border-l-2 border-transparent'}`}
        >
            <span className="block text-sm text-foreground">
                {part.number} {part.title}
                <span className="sr-only">: </span>
            </span>
            <span className="block">
                {[roleText(part.roles), part.condition]
                    .filter(Boolean)
                    .join(' · ')}
            </span>
        </span>
    ));
}

/** Rollen, Bedingung, Aufgaben und Ort in Registry eines Schritts oder Teilschritts (Karte). */
function PartDetails({ part, label }: { part: Part; label: string }) {
    return (
        <div className="flex flex-col gap-3">
            {part.condition ? (
                <p>
                    <Badge variant="warning">Bedingt</Badge> {part.condition}.
                </p>
            ) : null}
            <div className="flex flex-wrap gap-2">
                {part.roles.map((role) => (
                    <Badge
                        key={role}
                        variant="secondary"
                        title={ROLES[role].long}
                    >
                        {ROLES[role].short}
                    </Badge>
                ))}
            </div>
            <ul aria-label={label} className="ml-5 list-disc space-y-1">
                {part.tasks.map((task) => (
                    <li key={task}>{task}</li>
                ))}
            </ul>
            {part.registry ? (
                <p className="text-sm text-muted-foreground">
                    <span className="font-medium text-foreground">
                        In Registry:
                    </span>{' '}
                    {part.registry}
                </p>
            ) : null}
            {part.note ? (
                <p className="text-sm text-muted-foreground">{part.note}</p>
            ) : null}
        </div>
    );
}

export default function InfoSchritte() {
    const [current, setCurrent] = useState(0);
    const selectId = useId();
    const step = STEPS[current];
    const number = current + 1;

    return (
        <InfoLayout
            title="Schritte in EduKSX-Registry"
            lead="Vom Eröffnen des Übertrittsjahrs bis zum Abschluss: wer welchen Schritt macht und was dazugehört."
        >
            <div className="grid gap-6 lg:grid-cols-2 lg:items-start">
                {/* Teilschritte von 3 und 4 eingerückt in der Beschreibung; bedingte (3.2, 4.2, 4.3) mit gestrichelter Linie */}
                <Stepper
                    label="Schritte in EduKSX-Registry"
                    orientation="vertical"
                    className="[&>li]:items-start [&>li>div:last-child]:pt-1.5"
                    current={current}
                    steps={STEPS.map((s) => ({
                        id: s.id,
                        title: s.title,
                        description: stepDescription(s),
                    }))}
                />

                <Card className="lg:sticky lg:top-20">
                    <CardHeader
                        level={2}
                        title={`Schritt ${number} von ${STEPS.length}: ${step.title}`}
                        description={roleText(step.roles)}
                    />
                    <CardContent className="flex flex-col gap-4">
                        {step.parts ? (
                            step.parts.map((part) => (
                                <section
                                    key={part.number}
                                    aria-labelledby={`teil-${part.number}`}
                                    className="flex flex-col gap-3 border-t border-border pt-4 first:border-t-0 first:pt-0"
                                >
                                    <h3
                                        id={`teil-${part.number}`}
                                        className="font-semibold"
                                    >
                                        {part.number} {part.title}
                                    </h3>
                                    <PartDetails
                                        part={part}
                                        label={`Aufgaben zu ${part.number}`}
                                    />
                                </section>
                            ))
                        ) : (
                            <PartDetails
                                part={step}
                                label={`Aufgaben in Schritt ${number}`}
                            />
                        )}
                        <div className="flex flex-col gap-3 border-t border-border pt-4 sm:flex-row sm:items-end sm:justify-between">
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    disabled={current === 0}
                                    onClick={() => setCurrent(current - 1)}
                                >
                                    Vorheriger Schritt
                                </Button>
                                <Button
                                    disabled={current === STEPS.length - 1}
                                    onClick={() => setCurrent(current + 1)}
                                >
                                    Nächster Schritt
                                </Button>
                            </div>
                            <div className="flex flex-col gap-1">
                                <label
                                    htmlFor={selectId}
                                    className="text-sm font-medium"
                                >
                                    Schritt wählen
                                </label>
                                <NativeSelect
                                    id={selectId}
                                    value={current}
                                    onChange={(event) =>
                                        setCurrent(Number(event.target.value))
                                    }
                                >
                                    {STEPS.map((s, index) => (
                                        <option key={s.id} value={index}>
                                            {index + 1}. {s.title}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <InfoSection id="rollen" title="Rollen und Abkürzungen">
                <p className="text-muted-foreground">
                    Die Kürzel in der Übersicht bedeuten:
                </p>
                <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
                    {Object.values(ROLES).map((role) => (
                        <div key={role.short} className="contents">
                            <dt className="font-semibold">{role.short}</dt>
                            <dd>{role.long}</dd>
                        </div>
                    ))}
                    <dt className="font-semibold">ZE1</dt>
                    <dd>Zuteilungsentscheid 1 (nach dem ersten Gespräch)</dd>
                    <dt className="font-semibold">ZE2</dt>
                    <dd>Zuteilungsentscheid 2 (nach dem zweiten Gespräch)</dd>
                </dl>
            </InfoSection>
        </InfoLayout>
    );
}
