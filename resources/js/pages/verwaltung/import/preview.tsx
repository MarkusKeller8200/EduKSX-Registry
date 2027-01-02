import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    Button,
    Checkbox,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    ToggleGroup,
    buttonClasses,
} from '@eduksx/ui';
import { ButtonRow, TextButton, useStil } from '@eduksx/ui/experimental';
import {
    ArrowLeft,
    ArrowRight,
    CircleCheck,
    Copy,
    Download,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import { useEffect, useRef, useState } from 'react';
import { plural } from '@/lib/class-review';
import { classLabel } from '@/lib/primary-students';
import { ClassicActions } from '@/components/classic-actions';
import { ImportBack } from '@/components/import-back';
import { ImportChanges, willImport } from '@/components/import-changes';
import type { ImportLayout } from '@/components/import-frame';
import { CompareRow, CorrectRow } from '@/components/import-row-sheet';
import {
    DeniedGroups,
    ImportNumbers,
    ImportWizard,
    WizardCard,
    type ImportUrls,
} from '@/components/import-wizard';
import { formatDate } from '@/types/shared';

type Row = {
    id: string;
    line: number;
    family_name: string | null;
    given_name: string | null;
    born_on: string | null;
    guardians: number;
    class: string | null;
    school: string | null;
    teacher: string;
    errors: { code: string; message: string }[];
    duplicate: 'in_file' | 'existing' | null;
    /** Fehler, doppelt in der Liste oder Abweichung zum erfassten Kind */
    needs_decision: boolean;
    resolution: 'skip' | 'include' | null;
    corrected: boolean;
    differences: string[];
    warnings: string[];
    bista_missing: string[];
    /** Kennung des Vorschlags zum Schulhaus, in dem es die Klasse schon gibt (#951) */
    class_known_with: string | null;
    /** Abgleich mit dem Bestand (#159 Teil B, Paket I2): nur die Art je Feld */
    matches: {
        school: string | null;
        class: string | null;
        teacher: string | null;
    };
};

type Suggestion = {
    token: string;
    type: 'school' | 'class' | 'teacher';
    value: string;
    suggestion: string;
    rows: number;
};

type Props = {
    urls: ImportUrls;
    layout: ImportLayout;
    run: {
        id: string;
        round: { id: string; name: string };
        municipality: string;
        row_count: number;
        file_encoding: string;
        denied_groups: string[];
        number_off: boolean;
    };
    summary: {
        rows: number;
        valid: number;
        open: number;
        importing: number;
        errors: number;
        duplicates_in_file: number;
        existing: number;
        differences: number;
        missing: number;
        warnings: number;
        bista_incomplete: number;
        unassigned: number;
    };
    /** öffnet eine abgeschlossene Lieferung wieder: Vorschau der Änderungen und zweite Bestätigung (#903) */
    reopens: boolean;
    suggestions: Suggestion[];
    ignoredColumns: string[];
    /** Hinweise zu besonderen Angaben, die diese Person nicht ansehen darf (1432) */
    hiddenWarnings: boolean;
    errorRows: Row[];
    duplicateRows: Row[];
    validRows: Row[];
};

type View = 'alle' | 'bereit' | 'klaeren';
type Kind = 'alle' | 'fehler' | 'dublette' | 'abweichung';

const PAGE_ROWS = 50;

/** Art des Abgleichs als kurzer Zusatz. */
const MATCH: Record<string, string> = {
    new: 'neu',
    similar: 'ähnlich, bitte prüfen',
    none: 'ohne Klasse',
    no_school: 'ohne Klasse',
    ambiguous: 'mehrdeutig',
    not_found: 'nicht gefunden',
    incomplete: 'ohne Name',
};

const SUGGESTION_TYPE: Record<Suggestion['type'], string> = {
    school: 'Schulhaus',
    class: 'Klasse',
    teacher: 'Klassenlehrperson',
};

function kindOf(row: Row): Exclude<Kind, 'alle'> {
    return row.errors.length > 0
        ? 'fehler'
        : row.duplicate === 'in_file'
          ? 'dublette'
          : 'abweichung';
}

function childName(row: Row): string {
    const name = [row.family_name, row.given_name].filter(Boolean).join(' ');

    return name === '' ? '–' : name;
}

function WithMatch({
    value,
    kind,
}: {
    value: string | null;
    kind: string | null;
}) {
    const label = kind === null ? undefined : MATCH[kind];

    return (
        <>
            {value !== null && value !== '' ? value : '–'}
            {label ? (
                <span className="block text-sm text-muted-foreground">
                    {label}
                </span>
            ) : null}
        </>
    );
}

/** Was an der Zeile zu klären ist, mit Symbol und Text. */
function Notice({ row }: { row: Row }) {
    const error = row.errors.length > 0;
    const texts = error
        ? row.errors.map((e) => e.message)
        : row.duplicate === 'in_file'
          ? ['Mögliche Dublette: steht mehrmals in der Liste.']
          : ['Mögliche Dublette: schon erfasst.', ...row.differences];
    const Icon = error ? TriangleAlert : Copy;

    return (
        <span className="flex items-start gap-3">
            <Icon
                className={
                    error
                        ? 'mt-0.5 size-5 shrink-0 text-destructive-foreground'
                        : 'mt-0.5 size-5 shrink-0 text-value-amber-foreground'
                }
                aria-hidden
            />
            <span>
                {texts.map((text) => (
                    <span key={text} className="block">
                        {text}
                    </span>
                ))}
            </span>
        </span>
    );
}

/**
 * Importassistent, Schritte 3 «Daten prüfen» und 4 «Importieren» (A1–A3, #626, #627). Weiter geht es erst, wenn jede Zeile mit
 * Klärungsbedarf korrigiert oder entschieden ist; importiert wird erst nach der verbindlichen Bestätigung.
 */
export default function ImportPreview({
    urls,
    layout,
    run,
    summary,
    errorRows,
    duplicateRows,
    validRows,
    ignoredColumns,
    hiddenWarnings,
    suggestions,
    reopens,
}: Props) {
    const [confirming, setConfirming] = useState(false);
    const [view, setView] = useState<View>(
        summary.open > 0 ? 'klaeren' : 'alle',
    );
    const [kind, setKind] = useState<Kind>('alle');
    const [limit, setLimit] = useState(PAGE_ROWS);
    const [sheet, setSheet] = useState<{
        mode: 'correct' | 'compare';
        row: Row;
    } | null>(null);
    const [skipping, setSkipping] = useState(false);
    const [failed, setFailed] = useState<string | null>(null);
    const listRef = useRef<HTMLHeadingElement>(null);
    const form = useForm<{
        accept_suggestions: string[];
        confirm_reopen: boolean;
    }>({
        accept_suggestions: [],
        confirm_reopen: false,
    });
    const [agreed, setAgreed] = useState(false);
    const topRef = useRef<HTMLDivElement>(null);
    const firstRender = useRef(true);

    // nach dem Wechsel zwischen Schritt 3 und 4 oben beginnen, auch für Bildschirmleser
    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }
        topRef.current?.focus({ preventScroll: true });
        topRef.current?.scrollIntoView({ block: 'start' });
    }, [confirming]);

    // Knopf mit der Zeile verschwunden: bei der Überschrift der Liste weiterfahren statt am Seitenanfang
    const keepFocus = () =>
        window.setTimeout(() => {
            if (
                document.activeElement === null ||
                document.activeElement === document.body
            ) {
                listRef.current?.focus({ preventScroll: true });
            }
        }, 400);
    const byLine = (a: Row, b: Row) => a.line - b.line;
    const all = [...errorRows, ...duplicateRows, ...validRows].sort(byLine);
    const clarify = all.filter((row) => row.needs_decision);
    // Bereit und Klärungsbedarf ergeben zusammen alle Zeilen
    const ready = all.filter(
        (row) => !row.needs_decision || row.resolution !== null,
    );
    const listed = view === 'bereit' ? ready : all;
    const shownClarify = clarify.filter(
        (row) => kind === 'alle' || kindOf(row) === kind,
    );
    const unchanged = duplicateRows.filter(
        (row) => row.duplicate === 'existing',
    ).length;
    const skipped = summary.rows - summary.importing - unchanged;

    const decide = (row: string | null, resolution: 'skip' | null) =>
        router.post(
            urls.decide,
            { row, resolution },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setSkipping(true);
                    setFailed(null);
                },
                onError: (errors) => setFailed(Object.values(errors)[0]),
                onFinish: () => {
                    setSkipping(false);
                    keepFocus();
                },
            },
        );
    const closeSheet = () => {
        setSheet(null);
        keepFocus();
    };
    const toggleSuggestion = (token: string, checked: boolean) => {
        const current = form.data.accept_suggestions.filter((x) => x !== token);
        form.setData(
            'accept_suggestions',
            checked ? [...current, token] : current,
        );
    };
    const { run: runError, recheck: recheckError } = form.errors as Record<
        string,
        string | undefined
    >;
    // Bestand seit der Prüfung geändert (#630): zurück zu «Daten prüfen», offene Zeilen zuerst
    useEffect(() => {
        if (recheckError !== undefined) {
            setAgreed(false);
            form.setData('confirm_reopen', false);
            setConfirming(false);
            setView(summary.open > 0 ? 'klaeren' : 'alle');
            setKind('alle');
            setLimit(PAGE_ROWS);
        }
        // nur beim Eintreffen der Meldung, nicht bei jedem Entscheid danach
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [recheckError]);

    const classic = useStil() === 'klassisch';
    const action = (row: Row, narrow = false) => {
        if (classic) {
            const busy = skipping ? '' : null;

            return (
                <div className="flex flex-col gap-1.5">
                    {row.resolution !== null ? (
                        <span>
                            {row.resolution === 'include'
                                ? 'Eigenes Kind'
                                : row.duplicate === 'existing'
                                  ? 'Nur Fehlendes ergänzen'
                                  : 'Ausgelassen'}
                        </span>
                    ) : null}
                    <ClassicActions
                        id={narrow ? `${row.id}-schmal` : row.id}
                        columns={narrow ? 1 : 2}
                        name={`Zeile ${row.line}`}
                        items={
                            row.resolution !== null
                                ? [
                                      {
                                          label: 'Zurücknehmen',
                                          blocked: busy,
                                          run: () => decide(row.id, null),
                                      },
                                  ]
                                : row.errors.length > 0
                                  ? [
                                        {
                                            label: 'Korrigieren …',
                                            blocked: null,
                                            run: () =>
                                                setSheet({
                                                    mode: 'correct',
                                                    row,
                                                }),
                                        },
                                        {
                                            label: 'Auslassen',
                                            blocked: busy,
                                            run: () => decide(row.id, 'skip'),
                                        },
                                    ]
                                  : [
                                        {
                                            label: 'Vergleichen …',
                                            blocked: null,
                                            run: () =>
                                                setSheet({
                                                    mode: 'compare',
                                                    row,
                                                }),
                                        },
                                    ]
                        }
                    />
                </div>
            );
        }
        if (row.resolution !== null) {
            return (
                <span className="flex flex-wrap items-center gap-x-3">
                    <span className="text-sm">
                        {row.resolution === 'include'
                            ? 'Eigenes Kind'
                            : row.duplicate === 'existing'
                              ? 'Nur Fehlendes ergänzen'
                              : 'Ausgelassen'}
                    </span>
                    <TextButton
                        disabled={skipping}
                        aria-label={`Entscheid zu Zeile ${row.line} zurücknehmen`}
                        onClick={() => decide(row.id, null)}
                    >
                        Zurücknehmen
                    </TextButton>
                </span>
            );
        }
        if (row.errors.length > 0) {
            return (
                <span className="flex flex-wrap items-center gap-x-4">
                    <TextButton
                        aria-label={`Zeile ${row.line} korrigieren`}
                        onClick={() => setSheet({ mode: 'correct', row })}
                    >
                        Korrigieren
                    </TextButton>
                    <TextButton
                        disabled={skipping}
                        aria-label={`Zeile ${row.line} auslassen`}
                        onClick={() => decide(row.id, 'skip')}
                    >
                        Auslassen
                    </TextButton>
                </span>
            );
        }

        return (
            <TextButton
                aria-label={`Zeile ${row.line} vergleichen`}
                onClick={() => setSheet({ mode: 'compare', row })}
            >
                Vergleichen
            </TextButton>
        );
    };

    const clarifyButtons = (
        <>
            {summary.errors > 0 ? (
                <a
                    href={urls.errors}
                    className={buttonClasses({
                        variant: classic ? 'outline' : 'ghost',
                    })}
                >
                    <Download aria-hidden />
                    Fehlerliste ohne Namen
                </a>
            ) : null}
            {summary.open > 1 ? (
                <Button
                    variant="outline"
                    disabled={skipping}
                    onClick={() => decide(null, 'skip')}
                >
                    Alle offenen auslassen
                </Button>
            ) : null}
        </>
    );

    const check = (
        <>
            {recheckError ? (
                <Alert variant="warning" announce>
                    {recheckError}
                </Alert>
            ) : null}
            <DeniedGroups
                groups={run.denied_groups}
                numberOff={run.number_off}
            />
            <WizardCard
                number={1}
                title="Daten prüfen"
                subtitle={`${run.municipality} · ${plural(summary.rows, 'Zeile', 'Zeilen')}`}
                back={<ImportBack discardUrl={urls.discard} />}
                note={
                    <p role="status" className="text-sm text-muted-foreground">
                        {summary.open === 0
                            ? 'Alle Zeilen sind geklärt'
                            : summary.open === 1
                              ? 'Noch 1 Zeile klären'
                              : `Noch ${plural(summary.open, 'Zeile', 'Zeilen')} klären`}
                    </p>
                }
                next={
                    <Button
                        disabled={summary.open > 0}
                        onClick={() => {
                            form.clearErrors();
                            setConfirming(true);
                        }}
                    >
                        Weiter zum Import
                        <ArrowRight aria-hidden />
                    </Button>
                }
            >
                <ToggleGroup<View>
                    label="Zeilen filtern"
                    value={view}
                    onChange={(next) => {
                        setView(next);
                        setLimit(PAGE_ROWS);
                    }}
                    className="self-start"
                    options={[
                        { value: 'alle', label: `Alle ${all.length}` },
                        { value: 'bereit', label: `Bereit ${ready.length}` },
                        {
                            value: 'klaeren',
                            label: `Klärungsbedarf ${summary.open}`,
                        },
                    ]}
                />
                {failed !== null ? (
                    <Alert variant="destructive">{failed}</Alert>
                ) : null}
                {view === 'klaeren' ? (
                    <>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h3
                                ref={listRef}
                                tabIndex={-1}
                                className="text-lg font-semibold outline-none"
                            >
                                Klärungsbedarf
                            </h3>
                            <div className="flex flex-wrap items-center gap-3">
                                {classic ? (
                                    <ButtonRow className="sm:w-fit">
                                        {clarifyButtons}
                                    </ButtonRow>
                                ) : (
                                    clarifyButtons
                                )}
                                <NativeSelect
                                    aria-label="Hinweise filtern"
                                    className="w-52"
                                    value={kind}
                                    onChange={(e) =>
                                        setKind(e.target.value as Kind)
                                    }
                                >
                                    <option value="alle">Alle Hinweise</option>
                                    <option value="fehler">Fehler</option>
                                    <option value="dublette">
                                        Doppelt in der Liste
                                    </option>
                                    <option value="abweichung">
                                        Schon erfasst
                                    </option>
                                </NativeSelect>
                            </div>
                        </div>
                        <Table scrollLabel="Zeilen mit Klärungsbedarf">
                            <TableCaption className="sr-only">
                                Zeilen mit Klärungsbedarf
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead numeric>Zeile</TableHead>
                                    <TableHead>Kind</TableHead>
                                    <TableHead className="max-md:hidden">
                                        Klasse
                                    </TableHead>
                                    <TableHead>Hinweis</TableHead>
                                    <TableHead className="max-md:hidden">
                                        Aktion
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {shownClarify.length === 0 ? (
                                    <TableEmpty colSpan={5}>
                                        {clarify.length === 0
                                            ? 'Kein Klärungsbedarf. Alle Zeilen sind bereit.'
                                            : 'Keine Zeilen mit diesem Hinweis.'}
                                    </TableEmpty>
                                ) : (
                                    shownClarify.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell numeric>
                                                {row.line}
                                            </TableCell>
                                            <TableCell>
                                                {childName(row)}
                                                {row.class ? (
                                                    <span className="block text-sm text-muted-foreground md:hidden">
                                                        {row.class}
                                                    </span>
                                                ) : null}
                                            </TableCell>
                                            <TableCell className="max-md:hidden">
                                                {row.class ?? '–'}
                                            </TableCell>
                                            <TableCell>
                                                <Notice row={row} />
                                                {/* schmal: Aktion ohne seitliches Rollen erreichbar */}
                                                <div className="mt-2 pl-8 md:hidden">
                                                    {action(row, true)}
                                                </div>
                                            </TableCell>
                                            <TableCell className="max-md:hidden">
                                                {action(row)}
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                    </>
                ) : (
                    <>
                        <Table scrollLabel="Zeilen der Liste">
                            <TableCaption className="sr-only">
                                Zeilen der Liste
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead numeric>Zeile</TableHead>
                                    <TableHead>Kind</TableHead>
                                    <TableHead>Geburtsdatum</TableHead>
                                    <TableHead>Schulhaus</TableHead>
                                    <TableHead>Klasse</TableHead>
                                    <TableHead>Klassenlehrperson</TableHead>
                                    <TableHead>Stand</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {listed.length === 0 ? (
                                    <TableEmpty colSpan={7}>
                                        Keine Zeilen.
                                    </TableEmpty>
                                ) : (
                                    listed.slice(0, limit).map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell numeric>
                                                {row.line}
                                            </TableCell>
                                            <TableCell>
                                                {childName(row)}
                                            </TableCell>
                                            <TableCell>
                                                {formatDate(row.born_on)}
                                            </TableCell>
                                            <TableCell>
                                                <WithMatch
                                                    value={row.school}
                                                    kind={row.matches.school}
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <WithMatch
                                                    value={row.class}
                                                    kind={row.matches.class}
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <WithMatch
                                                    value={row.teacher}
                                                    kind={row.matches.teacher}
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <RowState
                                                    row={row}
                                                    onEdit={() =>
                                                        setSheet({
                                                            mode: 'correct',
                                                            row,
                                                        })
                                                    }
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))
                                )}
                            </TableBody>
                        </Table>
                        {listed.length > limit ? (
                            <Button
                                variant="outline"
                                className="self-center"
                                onClick={() => setLimit(limit + PAGE_ROWS)}
                            >
                                Weitere Zeilen zeigen ({listed.length - limit})
                            </Button>
                        ) : null}
                    </>
                )}
            </WizardCard>
            {suggestions.length > 0 ? (
                <WizardCard
                    number={2}
                    title="Ähnliche Namen"
                    subtitle="Diese Namen gleichen bestehenden. Ohne Häkchen entsteht ein neuer Eintrag; eine Klassenlehrperson wird dann nicht zugeordnet."
                >
                    <ul className="flex flex-col gap-2">
                        {suggestions.map((s) => (
                            <li key={s.token}>
                                <Checkbox
                                    label={`${SUGGESTION_TYPE[s.type]} «${s.value}» (${s.rows} ${s.rows === 1 ? 'Zeile' : 'Zeilen'}): bestehend «${s.suggestion}» verwenden`}
                                    checked={form.data.accept_suggestions.includes(
                                        s.token,
                                    )}
                                    onChange={(e) =>
                                        toggleSuggestion(
                                            s.token,
                                            e.target.checked,
                                        )
                                    }
                                />
                            </li>
                        ))}
                    </ul>
                </WizardCard>
            ) : null}
            {hiddenWarnings ? (
                <Alert variant="info">
                    Bei den besonderen Angaben gibt es Hinweise. Ansehen und
                    prüfen kann sie nur das Sekretariat, auf der Seite des
                    Kindes, sobald die Eltern zugestimmt haben.
                </Alert>
            ) : null}
            {ignoredColumns.length > 0 ? (
                <p className="text-sm text-muted-foreground">
                    Nicht übernommene Spalten: {ignoredColumns.join(', ')}.
                </p>
            ) : null}
        </>
    );

    const numbers = [
        ['Neu importiert', summary.importing],
        ['Schon erfasst, nur Fehlendes ergänzen', unchanged],
        ['Ausgelassen', skipped],
    ] as const;
    const notes = [
        summary.unassigned > 0
            ? `${summary.unassigned === 1 ? '1 Kind hat' : `${summary.unassigned} Kinder haben`} keine Klasse und werden danach von Hand zugeteilt.`
            : null,
        summary.bista_incomplete > 0
            ? `Bei ${summary.bista_incomplete === 1 ? '1 Kind' : `${summary.bista_incomplete} Kindern`} fehlen Angaben für BISTA. Sie werden importiert und müssen vor dem Abschluss der Liste ergänzt werden.`
            : null,
        summary.warnings > 0
            ? `${summary.warnings === 1 ? '1 Zeile hat' : `${summary.warnings} Zeilen haben`} Hinweise, z. B. zur Prüfziffer der AHV-Nummer.`
            : null,
        summary.missing > 0
            ? `${summary.missing === 1 ? '1 früher importiertes Kind fehlt' : `${summary.missing} früher importierte Kinder fehlen`} in dieser Liste. Sie bleiben gespeichert; bitte bei der Schulgemeinde nachfragen.`
            : null,
    ].filter((note): note is string => note !== null);

    // Namen, die mit der Übernahme neu entstehen: unbekannte und ähnliche ohne bestätigten Vorschlag
    const created = (type: Suggestion['type']): string[] => [
        ...new Set([
            ...all
                .filter(
                    (row) =>
                        willImport(row) &&
                        row.matches[type] === 'new' &&
                        // Schulhaus bestätigt: Die Klasse gibt es dort schon
                        !(
                            type === 'class' &&
                            row.class_known_with !== null &&
                            form.data.accept_suggestions.includes(
                                row.class_known_with,
                            )
                        ),
                )
                // «6a» kann in mehreren Schulhäusern neu sein
                .map((row) =>
                    type === 'class'
                        ? classLabel(row.school ?? '', row.class ?? '')
                        : (row[type] ?? ''),
                ),
            // eine ähnliche Lehrperson ohne Häkchen wird nicht angelegt
            ...(type === 'teacher'
                ? []
                : suggestions
                      .filter(
                          (s) =>
                              s.type === type &&
                              !form.data.accept_suggestions.includes(s.token),
                      )
                      .map((s) => s.value)),
        ]),
    ];

    const confirm = (
        <WizardCard
            number={1}
            title="Importieren"
            subtitle={`${run.municipality} · ${plural(summary.rows, 'Zeile', 'Zeilen')}`}
            back={
                <Button
                    variant="outline"
                    disabled={form.processing}
                    onClick={() => {
                        setAgreed(false);
                        form.setData('confirm_reopen', false);
                        setConfirming(false);
                    }}
                >
                    <ArrowLeft aria-hidden />
                    Zurück
                </Button>
            }
            next={
                <Button
                    loading={form.processing}
                    disabled={!agreed || (reopens && !form.data.confirm_reopen)}
                    onClick={() =>
                        form.post(urls.apply, {
                            // dieselbe Meldung ein zweites Mal soll wieder zurückführen
                            onStart: () => form.clearErrors(),
                        })
                    }
                >
                    {summary.importing === 0 && summary.existing > 0
                        ? 'Fehlende Angaben ergänzen'
                        : summary.importing === 1
                          ? '1 Kind importieren'
                          : `${summary.importing} Kinder importieren`}
                </Button>
            }
        >
            {runError ? <Alert variant="destructive">{runError}</Alert> : null}
            {form.errors.confirm_reopen ? (
                <Alert variant="warning" announce>
                    {form.errors.confirm_reopen}
                </Alert>
            ) : null}
            <ImportNumbers numbers={numbers} />
            {reopens ? (
                <ImportChanges
                    rows={all}
                    created={{
                        Schulhäuser: created('school'),
                        Klassen: created('class'),
                        Klassenlehrpersonen: created('teacher'),
                    }}
                />
            ) : null}
            {notes.length > 0 ? (
                <div className="flex flex-col gap-2">
                    <h3 className="font-semibold">Zu beachten</h3>
                    <ul className="list-disc space-y-1 pl-5">
                        {notes.map((note) => (
                            <li key={note}>{note}</li>
                        ))}
                    </ul>
                </div>
            ) : null}
            <div className="flex flex-col gap-3 rounded-lg bg-muted p-4">
                {reopens ? (
                    <Checkbox
                        label="Ich weiss, dass die abgeschlossene Lieferung damit wieder offen ist und ich sie erneut abschliessen muss."
                        checked={form.data.confirm_reopen}
                        onChange={(e) =>
                            form.setData('confirm_reopen', e.target.checked)
                        }
                    />
                ) : null}
                <Checkbox
                    label={`Ich habe die Angaben geprüft und importiere sie verbindlich für ${run.municipality}.`}
                    checked={agreed}
                    onChange={(e) => setAgreed(e.target.checked)}
                />
            </div>
        </WizardCard>
    );

    return (
        <ImportWizard
            layout={layout}
            round={run.round.name}
            step={confirming ? 3 : 2}
        >
            <div
                ref={topRef}
                tabIndex={-1}
                className="flex scroll-mt-20 flex-col gap-6 outline-none"
            >
                {confirming ? confirm : check}
            </div>
            {sheet?.mode === 'correct' ? (
                <CorrectRow
                    key={sheet.row.id}
                    url={`${urls.rows}/${sheet.row.id}`}
                    line={sheet.row.line}
                    onClose={closeSheet}
                />
            ) : null}
            {sheet?.mode === 'compare' ? (
                <CompareRow
                    key={sheet.row.id}
                    url={`${urls.rows}/${sheet.row.id}`}
                    decideUrl={urls.decide}
                    row={sheet.row.id}
                    line={sheet.row.line}
                    onClose={closeSheet}
                />
            ) : null}
        </ImportWizard>
    );
}

/** Stand einer Zeile in «Alle» und «Bereit»; Hinweise lassen sich dort ebenfalls korrigieren. */
function RowState({ row, onEdit }: { row: Row; onEdit: () => void }) {
    if (row.needs_decision) {
        return row.resolution === null
            ? 'Klärungsbedarf'
            : row.resolution === 'include'
              ? 'Bereit, eigenes Kind'
              : row.duplicate === 'existing'
                ? 'Schon erfasst, nur Fehlendes ergänzen'
                : 'Ausgelassen';
    }
    if (row.duplicate === 'existing') {
        return 'Schon erfasst, nur Fehlendes ergänzen';
    }

    return (
        <span className="flex flex-col items-start gap-1">
            <span className="flex items-center gap-2">
                <CircleCheck
                    className="size-4 shrink-0 text-link"
                    aria-hidden
                />
                {row.corrected ? 'Bereit, korrigiert' : 'Bereit'}
            </span>
            {row.warnings.map((text) => (
                <span key={text} className="text-sm text-muted-foreground">
                    {text}
                </span>
            ))}
            {row.bista_missing.length > 0 ? (
                <span className="text-sm text-muted-foreground">
                    Für BISTA fehlt: {row.bista_missing.join(', ')}
                </span>
            ) : null}
            {row.warnings.length > 0 ? (
                <TextButton
                    aria-label={`Zeile ${row.line} korrigieren`}
                    onClick={onEdit}
                >
                    Korrigieren
                </TextButton>
            ) : null}
        </span>
    );
}
