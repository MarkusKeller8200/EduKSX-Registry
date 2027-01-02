import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    TableCell,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { Download } from '@eduksx/ui/lucide';
import { useEffect, useId, useRef, useState } from 'react';
import { ClassChoice } from '@/components/class-choice';
import { ClassicTable } from '@/components/classic-table';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { RoundPicker } from '@/components/round-picker';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';
import { kindern } from '@/lib/kinder';
import { postFile } from '@/lib/post-pdf';
import { ensureStepUp } from '@/lib/step-up';

type Grouping = 'klasse' | 'sek-klasse';

type DecisionClass = {
    id: string;
    name: string;
    /** Schule bzw. Schulhaus */
    place: string;
    total: number;
    ready: number;
};

type Child = {
    id: string;
    name: string;
    document: string;
    ready: boolean;
    state: string;
};

type Selected = {
    id: string;
    name: string;
    place: string;
    /** Prüfwert der Anzeige: Der Download verlangt denselben Stand */
    version: string;
    /** Anzahl PDF je Datei */
    parts: number[];
    paper_needed: boolean;
    children: Child[];
};

const TITLE = 'Unterschriebene Entscheide';

const GROUPINGS: Record<Grouping, string> = {
    klasse: '6. Klassen',
    'sek-klasse': 'Sek-Klassen',
};

function stateText({ ready, total }: DecisionClass): string {
    return ready === total
        ? 'vollständig'
        : `bei ${kindern(total - ready)} fehlt das PDF`;
}

/**
 * Abschluss und Datenübernahme › Unterschriebene Entscheide (#732): Klasse wählen, sehen, was fehlt, und ein ZIP mit einem
 * PDF je Kind für das Schülerdossier laden.
 */
export default function SignedDecisions({
    round,
    rounds,
    grouping,
    groupings,
    classes,
    selected,
    import_files: importFiles,
    can_close: canClose,
}: {
    round: { id: string; name: string; held: boolean };
    rounds: { id: string; school_year: string }[];
    grouping: Grouping;
    groupings: Grouping[];
    classes: DecisionClass[];
    selected: Selected | null;
    /** CMI und Escola mit AHV-Nummer, nur Sekretariat (#1081); null: kein Recht, gesperrt oder Nummer nicht freigeschaltet */
    import_files: { available: boolean } | null;
    /** darf «Abschluss und Datenübernahme» öffnen */
    can_close: boolean;
}) {
    const classic = useStil() === 'klassisch';
    const base = `/verwaltung/einschulungen/${round.id}/unterschriebene-entscheide`;
    const url = (group: Grouping, id?: string) =>
        `${base}?nach=${group}${id ? `&auswahl=${id}` : ''}`;
    const placeLabel = grouping === 'klasse' ? 'Schule' : 'Schulhaus';

    return (
        <AdminLayout>
            <Head title={`${TITLE} – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title={TITLE}
                page="signed_decisions"
                back={
                    canClose
                        ? {
                              href: `/verwaltung/abschluss?einschulung=${round.id}`,
                              label: 'Abschluss und Datenübernahme',
                          }
                        : undefined
                }
                tools={
                    <RoundPicker
                        rounds={rounds}
                        current={round.id}
                        href={(id) =>
                            `/verwaltung/einschulungen/${id}/unterschriebene-entscheide`
                        }
                    />
                }
            />
            {round.held ? (
                <Alert variant="warning">
                    Gesperrt nach dem Zurückspielen einer Sicherung, bis der
                    Stand bestätigt ist.{' '}
                    <TextLink href={`/verwaltung/einschulungen/${round.id}`}>
                        Stand prüfen
                    </TextLink>
                </Alert>
            ) : null}
            <PageSection
                number={classic ? 1 : undefined}
                title="Klasse wählen"
                panel={false}
                description={
                    <p>
                        Je Kind kommt der letzte Entscheid mit Unterschrift in
                        die Datei. Der Entscheid der Schulpflege und die Beilage
                        «Fördermassnahmen» sind nicht dabei. Kinder, die nicht
                        in die Sekundarschule eintreten, stehen nicht in der
                        Liste.
                    </p>
                }
            >
                {groupings.length > 1 ? (
                    <nav aria-label="Einteilung">
                        <ButtonRow className="sm:w-fit">
                            {groupings.map((group) => (
                                <Link
                                    key={group}
                                    href={url(group)}
                                    preserveScroll
                                    aria-current={
                                        group === grouping ? 'true' : undefined
                                    }
                                    className={buttonClasses({
                                        variant:
                                            group === grouping
                                                ? 'default'
                                                : 'outline',
                                    })}
                                >
                                    {GROUPINGS[group]}
                                </Link>
                            ))}
                        </ButtonRow>
                    </nav>
                ) : null}
                <ClassChoice
                    classic={classic}
                    title={GROUPINGS[grouping]}
                    placeLabel={placeLabel}
                    empty="Noch keine Kinder in dieser Einschulung."
                    rows={classes.map((row) => ({
                        ...row,
                        children: row.total,
                        state: stateText(row),
                    }))}
                    selected={selected?.id ?? null}
                    href={(id) => url(grouping, id)}
                />
            </PageSection>
            {selected !== null ? (
                <ClassDecisions
                    key={`${grouping}-${selected.id}-${selected.version}`}
                    selected={selected}
                    grouping={grouping}
                    action={base}
                    held={round.held}
                    number={classic ? 2 : undefined}
                />
            ) : null}
            {importFiles !== null ? (
                <ImportFiles
                    round={round.id}
                    available={importFiles.available}
                    number={classic ? (selected !== null ? 3 : 2) : undefined}
                />
            ) : null}
        </AdminLayout>
    );
}

/** Importdateien für CMI und Escola mit der AHV-Nummer: nur das Sekretariat (#1081) */
function ImportFiles({
    round,
    available,
    number,
}: {
    round: string;
    available: boolean;
    number?: number;
}) {
    const id = useId();
    const load = async (format: 'cmi' | 'escola') => {
        // Code vorher abfragen: Sonst speicherte der Browser die Bestätigungsseite als Datei
        if ((await ensureStepUp()) === 'cancelled') {
            return;
        }
        const link = document.createElement('a');
        link.href = `/verwaltung/einschulungen/${round}/export/${format}-import-ahv.csv`;
        link.download = '';
        link.click();
    };

    return (
        <PageSection
            number={number}
            title="Importdateien mit AHV-Nummer"
            description={
                <p id={id}>
                    {available
                        ? 'Die Dateien für CMI und Escola enthalten die AHV-Nummer und weitere besonders schützenswerte Angaben aller eintretenden Kinder. Nur auf schuleigenen Geräten speichern, nicht per E-Mail versenden und nach dem Einlesen löschen. Jeder Download wird protokolliert.'
                        : 'Verfügbar nach Abschluss der Klasseneinteilung.'}
                </p>
            }
        >
            <ButtonRow className="sm:w-fit">
                {(['cmi', 'escola'] as const).map((format) => (
                    <Button
                        key={format}
                        type="button"
                        variant="outline"
                        disabled={!available}
                        aria-describedby={id}
                        onClick={() => void load(format)}
                    >
                        <Download className="size-4" aria-hidden />
                        {format === 'cmi' ? 'CMI-Datei' : 'Escola-Datei'}
                    </Button>
                ))}
            </ButtonRow>
        </PageSection>
    );
}

/** Kinder der gewählten Klasse, zuerst jene ohne PDF, und der Download. */
function ClassDecisions({
    selected,
    grouping,
    action,
    held,
    number,
}: {
    selected: Selected;
    grouping: Grouping;
    action: string;
    held: boolean;
    number?: number;
}) {
    const id = useId();
    const [busy, setBusy] = useState<number | null>(null);
    const [failed, setFailed] = useState<string | null>(null);
    const [loaded, setLoaded] = useState<number[]>([]);
    const heading = useRef<HTMLSpanElement>(null);
    // Nach der Wahl einer Klasse steht dieser Abschnitt unter der Liste: dorthin springen, auch für Bildschirmleser
    useEffect(() => {
        heading.current?.focus();
    }, []);
    const missing = selected.children.filter((child) => !child.ready);
    const rows = [...missing, ...selected.children.filter((c) => c.ready)];

    const load = async (part: number) => {
        setFailed(null);
        if ((await ensureStepUp()) === 'cancelled') {
            return;
        }
        setBusy(part);
        const result = await postFile(
            action,
            {
                nach: grouping,
                auswahl: selected.id,
                stand: selected.version,
                teil: part,
            },
            'application/zip',
        );
        setBusy(null);
        if (result.ok) {
            setLoaded((before) => [...before, part]);
        } else {
            setFailed(
                result.message ??
                    'Das Herunterladen hat nicht geklappt. Bitte die Seite neu laden und nochmals versuchen.',
            );
        }
    };

    return (
        <PageSection
            number={number}
            title={
                <span
                    ref={heading}
                    tabIndex={-1}
                    className="scroll-mt-20 outline-none"
                >
                    {[selected.name, selected.place].filter(Boolean).join(', ')}
                    : prüfen und herunterladen
                </span>
            }
            panel={false}
            description={
                <p id={`${id}-schutz`}>
                    Die Datei enthält besonders schützenswerte Personendaten.
                    Nur auf schuleigenen Geräten speichern, nicht per E-Mail
                    versenden und nach der Ablage im Schülerdossier löschen.
                    Jeder Download wird protokolliert.
                </p>
            }
        >
            {missing.length > 0 ? (
                <Alert
                    variant="warning"
                    title={`Bei ${kindern(missing.length)} ist kein PDF dabei`}
                >
                    Diese Kinder stehen in der Liste zuoberst, mit dem Grund.
                </Alert>
            ) : null}
            {selected.paper_needed ? (
                <Alert variant="info">
                    Die digitale Unterschrift ersetzt das Papier in dieser
                    Schule noch nicht überall. Legt darum auch die
                    unterschriebenen Blätter ins Dossier.
                </Alert>
            ) : null}
            {failed !== null ? (
                <Alert variant="destructive" announce>
                    {failed}
                </Alert>
            ) : null}
            {loaded.length > 0 && failed === null ? (
                <Alert variant="success" announce>
                    {selected.parts.length > 1
                        ? `Teil ${loaded.at(-1)} ist heruntergeladen.`
                        : 'Die Datei ist heruntergeladen.'}{' '}
                    Bitte nach der Ablage im Schülerdossier löschen.
                </Alert>
            ) : null}
            {selected.parts.length > 0 ? (
                <ButtonRow className="sm:w-fit">
                    {selected.parts.map((count, index) => (
                        <Button
                            key={index}
                            disabled={held}
                            aria-disabled={busy !== null || undefined}
                            aria-describedby={`${id}-schutz`}
                            onClick={() => {
                                if (busy === null) {
                                    void load(index + 1);
                                }
                            }}
                        >
                            <Download className="size-4" aria-hidden />
                            {busy === index + 1
                                ? 'Wird erstellt …'
                                : selected.parts.length > 1
                                  ? `Teil ${index + 1} laden (${count} PDF)`
                                  : `ZIP herunterladen (${count} PDF)`}
                        </Button>
                    ))}
                </ButtonRow>
            ) : null}
            <ClassicTable
                title="Kinder"
                note={`${selected.children.length - missing.length} von ${selected.children.length} mit PDF`}
                empty="In dieser Klasse ist kein Kind."
                minWidth="min-w-[48rem]"
                columns={[
                    { label: 'Kind', width: 'w-64' },
                    { label: 'Entscheid', width: 'w-52' },
                    { label: 'Stand' },
                ]}
            >
                {rows.map((child) => (
                    <TableRow key={child.id}>
                        <TableCell className="font-medium">
                            <TextLink href={`/verwaltung/kinder/${child.id}`}>
                                {child.name}
                            </TextLink>
                        </TableCell>
                        <TableCell>{child.document}</TableCell>
                        <TableCell>
                            <span className="flex flex-wrap items-center gap-2">
                                <Badge
                                    variant={
                                        child.ready ? 'success' : 'warning'
                                    }
                                >
                                    {child.ready ? 'Dabei' : 'Nicht dabei'}
                                </Badge>
                                {child.state}
                            </span>
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
        </PageSection>
    );
}
