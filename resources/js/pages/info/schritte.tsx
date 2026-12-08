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
import InfoLayout, { InfoSection } from '@/layouts/info-layout';

/*
 * Info-Seite «Schritte in EduKSX-Registry» (#153): die elf Hauptschritte nach der Vorlage von Markus in der
 * Schrittanzeige (`Stepper` aus @eduksx/ui). Öffentlich, ohne Personendaten, ohne Orts- und Schulnamen (#120).
 * Der letzte Schritt liegt ausserhalb von EduKSX und erscheint deshalb als Ausblick.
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

type Step = {
    id: string;
    title: string;
    roles: Role[];
    tasks: string[];
    /** Nur unter einer Bedingung nötig (Vorgabe Markus): kurzer Text für die Übersicht */
    condition?: string;
    /** Ausserhalb von EduKSX: nur als Ausblick gezeigt */
    outlook?: boolean;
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
    },
    {
        id: 'beurteilung',
        title: 'Pädagogische Beurteilung',
        roles: ['primar-lp'],
        tasks: [
            'Gesamtbeurteilung erfassen',
            'Fachleistungen erfassen',
            'Überfachliche Kompetenzen beurteilen',
            'Standortgespräch dokumentieren',
            'Zuteilungsempfehlung erstellen',
        ],
    },
    {
        id: 'gespraech-1',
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
    },
    {
        id: 'sonderfaelle',
        title: 'Sonderfälle erfassen',
        roles: ['primar-lp', 'sek-sv'],
        condition:
            'Nur nötig, wenn kein Übertritt in die Sekundarschule vorgesehen ist oder das pädagogische Blatt ausgefüllt wurde',
        tasks: [
            'Gymnasialübertritt',
            'Privatschulübertritt',
            'Klassenwiederholung',
            'Integrierte Sonderschulung',
            'Externe Sonderschulung',
            'Nachteilsausgleich',
            'Zuzug',
            'Wegzug',
            'Verspäteter Übertritt',
            'Rücktritt aus dem Gymnasium',
        ],
    },
    {
        id: 'gespraech-2',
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
    },
    {
        id: 'behoerde',
        title: 'Behördliches Entscheidungsverfahren',
        roles: ['sek-sv', 'sek-sp'],
        condition:
            'Optional: nur wenn die Eltern den Zuteilungsentscheid 1 (ZE1) nicht annehmen',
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
    },
    {
        id: 'datenuebergabe',
        title: 'Administrative Datenübergabe',
        roles: ['sek-sv', 'sek-it'],
        tasks: [
            'Zuteilungsentscheide übermitteln',
            'Schülerdaten übermitteln',
            'Dokumente übermitteln',
            'Empfang bestätigen',
            'Vollständigkeit prüfen',
            'Mutationen melden',
            'Rückfragen bearbeiten',
            'Definitive Schülerzahlen ermitteln',
        ],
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
    },
    {
        id: 'import',
        title: 'Datenerfassung (Import)',
        roles: ['sek-sv'],
        tasks: [
            'Datenübertragung in die Schulverwaltungsanwendung',
            'Importlisten erstellen',
            'Daten der Schülerinnen und Schüler sowie der Eltern importieren',
            'ZE1 (bzw. ZE2) und Formular Sonderpädagogik hochladen',
        ],
    },
    {
        id: 'klassen',
        title: 'Schulorganisation: Klassen-Einteilung',
        roles: ['sek-sl'],
        outlook: true,
        tasks: [
            'Schulraumplanung',
            'Personalplanung',
            'Anforderungsstufenzuteilung',
            'Stundenplanung',
        ],
    },
];

function roleText(roles: Role[]): string {
    return roles.map((role) => ROLES[role].long).join(' · ');
}

export default function InfoSchritte() {
    const [current, setCurrent] = useState(0);
    const selectId = useId();
    const step = STEPS[current];

    return (
        <InfoLayout
            title="Schritte in EduKSX-Registry"
            lead="Vom Eröffnen des Übertrittsjahrs bis zum Import der Daten: wer welchen Schritt macht und was dazugehört."
        >
            <div className="grid gap-6 lg:grid-cols-2 lg:items-start">
                {/* Bedingte Schritte 5–7 (mit `condition`: Sonderfälle, ZE2, Schulpflege) eingerückt, mit gestrichelter Linie (Wunsch Markus) */}
                <Stepper
                    label="Schritte in EduKSX-Registry"
                    orientation="vertical"
                    className="[&>li:nth-child(n+5):nth-child(-n+7)]:ml-6 [&>li:nth-child(n+5):nth-child(-n+7)]:border-l-2 [&>li:nth-child(n+5):nth-child(-n+7)]:border-dashed [&>li:nth-child(n+5):nth-child(-n+7)]:border-border [&>li:nth-child(n+5):nth-child(-n+7)]:pl-4"
                    current={current}
                    steps={STEPS.map((s) => ({
                        id: s.id,
                        title: s.outlook ? `${s.title} (Ausblick)` : s.title,
                        description: [
                            roleText(s.roles),
                            s.condition,
                            s.outlook ? 'nicht Teil von EduKSX' : undefined,
                        ]
                            .filter(Boolean)
                            .join(' · '),
                    }))}
                />

                <Card className="lg:sticky lg:top-20">
                    <CardHeader
                        level={2}
                        title={`Schritt ${current + 1} von ${STEPS.length}: ${step.title}`}
                        description={roleText(step.roles)}
                    />
                    <CardContent className="flex flex-col gap-4">
                        {step.condition ? (
                            <p>
                                <Badge variant="warning">Bedingt</Badge>{' '}
                                {step.condition}.
                            </p>
                        ) : null}
                        {step.outlook ? (
                            <p>
                                <Badge variant="info">Ausblick</Badge> Dieser
                                Schritt ist nicht Teil von EduKSX und steht hier
                                nur zur Orientierung.
                            </p>
                        ) : null}
                        <div className="flex flex-wrap gap-2">
                            {step.roles.map((role) => (
                                <Badge
                                    key={role}
                                    variant="secondary"
                                    title={ROLES[role].long}
                                >
                                    {ROLES[role].short}
                                </Badge>
                            ))}
                        </div>
                        <ul
                            aria-label={`Unterschritte von Schritt ${current + 1}`}
                            className="ml-5 list-disc space-y-1"
                        >
                            {step.tasks.map((task) => (
                                <li key={task}>{task}</li>
                            ))}
                        </ul>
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
