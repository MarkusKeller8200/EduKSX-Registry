import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import TransitionLayout from '@/layouts/transition-layout';
import { formatDate } from '@/types/shared';

type Student = {
    id: string;
    family_name: string;
    given_name: string;
    born_on: string;
    status: string;
    status_label: string;
    /** null bei «nicht eintretend» (#67) */
    due_on: string | null;
    locked: boolean;
    /** Checkliste (#110): nur Ja/Nein; null bei «nicht eintretend» */
    checklist: {
        conversation: boolean;
        form: boolean;
        signature: boolean;
        submitted: boolean;
        query: boolean;
    } | null;
    /** Stand der Schritte des Formulars (#193), nur Ja/Nein; null bei «nicht eintretend» */
    steps: Record<StepKey, boolean> | null;
    /** Vorinformation der Eltern (#228 E5): nur ja/nein; null bei «nicht eintretend» oder ausgeschaltetem Elternzugang */
    preinfo_given: boolean | null;
};

type StepKey = 'data' | 'allocation' | 'submitted';

/** Stand eines Schritts als Text (nicht nur Farbe). */
function stepText(key: StepKey, value: boolean): string {
    if (key === 'data' || key === 'submitted') {
        return value ? 'ja' : 'nein';
    }

    return value ? 'erledigt' : 'offen';
}

type ChecklistKey = 'conversation' | 'form' | 'signature' | 'submitted';

/** L3 Klassenliste: Kinder der eigenen Klasse mit Stand, Frist, Fortschritt (Stories D1, D4). */
export default function TransitionClass({
    class: klass,
    students,
    checklist_items: checklistItems,
    step_items: stepItems,
    parent_preinfo: parentPreinfo,
}: {
    parent_preinfo: boolean;
    class: {
        name: string;
        school: string;
        due_on: string;
        second_due_on: string | null;
        extended: boolean;
        locked: boolean;
        contact: string;
        submitted: boolean;
    };
    students: Student[];
    checklist_items: Record<ChecklistKey, string>;
    step_items: Record<StepKey, string>;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    // «nicht eintretend» (#67) zählt weder als offen noch als abgeschlossen
    const entering = students.filter((s) => s.status !== 'not_entering');
    const done = entering.filter(
        (s) => s.status !== 'open' && s.status !== 'draft',
    ).length;
    const keys = Object.keys(checklistItems) as ChecklistKey[];
    const stepKeys = Object.keys(stepItems) as StepKey[];
    const queries = entering.filter((s) => s.checklist?.query === true);

    return (
        <TransitionLayout signedIn>
            <Head title={`Klasse ${klass.name} – Übertritt`} />
            <PageBand
                title={`Klasse ${klass.name}, ${klass.school}`}
                badges={
                    <>
                        <Badge variant="outline">
                            Frist: {formatDate(klass.due_on)}
                            {klass.extended ? ' (verlängert)' : ''}
                            {klass.second_due_on && !klass.extended
                                ? `, bei Uneinigkeit (ZE2) ${formatDate(klass.second_due_on)}`
                                : ''}
                        </Badge>
                        <Badge
                            variant={
                                entering.length > 0 && done === entering.length
                                    ? 'success'
                                    : 'secondary'
                            }
                        >
                            {done} von {entering.length} abgeschlossen
                        </Badge>
                    </>
                }
            >
                <p>
                    <Link
                        href="/uebertritt/leitfaden"
                        className="underline underline-offset-4"
                    >
                        Leitfaden zum Übertritt
                    </Link>{' '}
                    mit Kriterien, Gesprächsvorbereitung, Terminen und
                    Formularen.
                </p>
                <p>
                    <Link
                        href="/uebertritt/gespraeche"
                        className="underline underline-offset-4"
                    >
                        Gespräche planen
                    </Link>
                    : Termine der Zuteilungsgespräche mit Datum, Zeit und Ort,
                    mit Terminliste zum Drucken.
                </p>
            </PageBand>
            {queries.length > 0 ? (
                <Alert variant="warning" title="Rückfrage der Verwaltung">
                    Die Verwaltung hat eine Rückfrage zu{' '}
                    {queries.length === 1
                        ? 'einem Kind'
                        : `${queries.length} Kindern`}
                    :{' '}
                    {queries.map((s, i) => (
                        <span key={s.id}>
                            {i > 0 ? ', ' : ''}
                            <Link
                                href={`/uebertritt/kinder/${s.id}`}
                                className="underline underline-offset-4"
                            >
                                {s.given_name} {s.family_name}
                            </Link>
                        </span>
                    ))}
                    .
                </Alert>
            ) : null}
            {students.some((s) => s.locked) ? (
                <Alert variant="warning" title="Frist abgelaufen">
                    Offene Formulare sind nur noch lesbar. Für Änderungen oder
                    eine Fristverlängerung wenden Sie sich bitte an:{' '}
                    {klass.contact}.
                </Alert>
            ) : null}
            {errors.class ? (
                <Alert variant="destructive" announce>
                    {errors.class}
                </Alert>
            ) : null}
            <PageSection
                id="checklist-heading"
                number={1}
                title="Checkliste"
                columns={1}
            >
                <ul className="list-disc pl-5">
                    {keys.map((key) => (
                        <li key={key}>
                            {checklistItems[key]}:{' '}
                            {
                                entering.filter(
                                    (s) => s.checklist?.[key] === true,
                                ).length
                            }{' '}
                            von {entering.length} erledigt
                        </li>
                    ))}
                </ul>
            </PageSection>
            <PageSection number={2} title="Kinder der Klasse" panel={false}>
                <TablePanel>
                    <Table scrollLabel="Kinder der Klasse">
                        <TableCaption>Kinder der Klasse</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>Vorname</TableHead>
                                <TableHead>Geburtsdatum</TableHead>
                                <TableHead>Stand</TableHead>
                                <TableHead>Schritte</TableHead>
                                <TableHead>Checkliste</TableHead>
                                {parentPreinfo ? (
                                    <TableHead className="print:hidden">
                                        Rückmeldung Eltern
                                    </TableHead>
                                ) : null}
                                <TableHead>
                                    <span className="sr-only">Aktion</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {students.length === 0 ? (
                                <TableEmpty colSpan={parentPreinfo ? 8 : 7}>
                                    Für Ihre Klasse sind keine Kinder erfasst.
                                    Bitte melden Sie sich bei der Verwaltung.
                                </TableEmpty>
                            ) : (
                                students.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell>{s.family_name}</TableCell>
                                        <TableCell>{s.given_name}</TableCell>
                                        <TableCell>
                                            {formatDate(s.born_on)}
                                        </TableCell>
                                        <TableCell>
                                            {s.status_label}
                                            {s.locked
                                                ? ' – Frist abgelaufen'
                                                : ''}
                                        </TableCell>
                                        <TableCell>
                                            {s.steps === null ? (
                                                'entfällt'
                                            ) : (
                                                <ul className="text-sm">
                                                    {stepKeys.map((key) => (
                                                        <li key={key}>
                                                            {stepItems[key]}:{' '}
                                                            {stepText(
                                                                key,
                                                                s.steps?.[
                                                                    key
                                                                ] ?? false,
                                                            )}
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {s.checklist === null ? (
                                                'entfällt'
                                            ) : (
                                                <ul className="text-sm">
                                                    {keys.map((key) => (
                                                        <li key={key}>
                                                            {
                                                                checklistItems[
                                                                    key
                                                                ]
                                                            }
                                                            :{' '}
                                                            {s.checklist?.[key]
                                                                ? 'erledigt'
                                                                : 'offen'}
                                                        </li>
                                                    ))}
                                                    {s.checklist.query ? (
                                                        <li className="font-semibold">
                                                            Rückfrage der
                                                            Verwaltung
                                                        </li>
                                                    ) : null}
                                                </ul>
                                            )}
                                        </TableCell>
                                        {parentPreinfo ? (
                                            <TableCell className="print:hidden">
                                                {s.preinfo_given === null
                                                    ? 'entfällt'
                                                    : s.preinfo_given
                                                      ? 'ja'
                                                      : 'nein'}
                                            </TableCell>
                                        ) : null}
                                        <TableCell>
                                            {s.status ===
                                            'not_entering' ? null : (
                                                <Link
                                                    href={`/uebertritt/kinder/${s.id}`}
                                                    className="underline underline-offset-4"
                                                >
                                                    Öffnen
                                                    <span className="sr-only">
                                                        {' '}
                                                        {s.given_name}{' '}
                                                        {s.family_name}
                                                    </span>
                                                </Link>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            <PageSection number={3} title="Abschluss" columns={1}>
                {!klass.submitted ? (
                    <div className="flex flex-col items-start gap-3">
                        <p className="text-sm">
                            Nach dem Abschluss der Klasse zeigen Seite und PDF
                            die Nationalität der Kinder nicht mehr. Drucken Sie
                            Formulare, die noch auf Papier unterschrieben
                            werden, vorher. Fehlende AHV-Nummern können Sie
                            danach nicht mehr nachtragen.
                        </p>
                        <Button
                            variant="outline"
                            onClick={() =>
                                router.post('/uebertritt/klasse/abschliessen')
                            }
                        >
                            Erfassung der Klasse abschliessen
                        </Button>
                    </div>
                ) : (
                    <Alert variant="success">
                        Die Erfassung der Klasse ist abgeschlossen.
                    </Alert>
                )}
            </PageSection>
        </TransitionLayout>
    );
}
