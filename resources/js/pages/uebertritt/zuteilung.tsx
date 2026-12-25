import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import {
    PageBand,
    PageSection,
    SectionNote,
    TablePanel,
} from '@/components/page-layout';
import TransitionLayout from '@/layouts/transition-layout';
import { FOCUS_RING } from '@/lib/focus';

type Option = { value: string; label: string };

type Student = {
    id: string;
    family_name: string;
    given_name: string;
    /** ze1 = Zuteilungsentscheid erfasst (nur lesen), proposal = provisorisch, none = noch nichts */
    source: 'ze1' | 'proposal' | 'none';
    editable: boolean;
    division: string;
    levels: Record<string, string>;
    lock_version: number;
};

type Props = {
    class: { name: string; school: string };
    school_model: { divisions: Option[]; subjects: Option[]; levels: Option[] };
    students: Student[];
};

const SOURCE: Record<
    Student['source'],
    { label: string; variant: 'success' | 'outline' | 'secondary' }
> = {
    ze1: { label: 'ZE1 erfasst', variant: 'success' },
    proposal: { label: 'Provisorisch', variant: 'secondary' },
    none: { label: 'Offen', variant: 'outline' },
};

/**
 * Zeile je Kind: Abteilung als Auswahl in je einer Spalte, Stufe je Niveaufach als Auswahlliste. Jede Änderung wird
 * sofort gespeichert (nur diese Zeile); ist der ZE1 erfasst, nur lesen.
 */
function PlacementRow({
    student,
    model,
}: {
    student: Student;
    model: Props['school_model'];
}) {
    // eigener Fehlerbeutel je Zeile: Fehler erscheinen nur bei diesem Kind
    const bagName = `placement-${student.id}`;
    const { errors } = usePage<{
        errors: Record<string, string | Record<string, string>>;
    }>().props;
    const bag = errors[bagName];
    const own: Record<string, string> =
        typeof bag === 'object' && bag !== null ? bag : {};
    const [busy, setBusy] = useState(false);
    const name = `${student.given_name} ${student.family_name}`;
    const disabled = !student.editable || busy;

    const save = (division: string, levels: Record<string, string>) => {
        setBusy(true);
        router.put(
            `/uebertritt/zuteilung/${student.id}`,
            {
                division: division === '' ? null : division,
                levels,
                lock_version: student.lock_version,
            },
            {
                preserveScroll: true,
                errorBag: bagName,
                onFinish: () => setBusy(false),
            },
        );
    };
    const error = own.division ?? own.levels ?? own.lock_version;
    const filled =
        student.division !== '' ||
        Object.values(student.levels).some((v) => v !== '');

    return (
        <TableRow>
            <TableCell>
                <Link
                    href={`/uebertritt/kinder/${student.id}#schritt=ze1`}
                    className={`underline underline-offset-4 ${FOCUS_RING}`}
                >
                    {student.family_name} {student.given_name}
                </Link>
                {error ? (
                    <p className="mt-1 text-sm text-destructive" role="alert">
                        {error}
                    </p>
                ) : null}
            </TableCell>
            {model.divisions.map((d) => (
                <TableCell key={d.value} className="text-center">
                    <input
                        type="radio"
                        className={`size-5 accent-primary-mark ${FOCUS_RING}`}
                        name={`division-${student.id}`}
                        value={d.value}
                        checked={student.division === d.value}
                        disabled={disabled}
                        aria-label={`${name}: Abteilung ${d.label}`}
                        onChange={() => save(d.value, student.levels)}
                    />
                </TableCell>
            ))}
            {model.subjects.map((s) => (
                <TableCell key={s.value}>
                    <NativeSelect
                        aria-label={`${name}: Stufe ${s.label}`}
                        value={student.levels[s.value] ?? ''}
                        disabled={disabled}
                        onChange={(e) =>
                            save(student.division, {
                                ...student.levels,
                                [s.value]: e.target.value,
                            })
                        }
                    >
                        <option value="">–</option>
                        {model.levels.map((l) => (
                            <option key={l.value} value={l.value}>
                                {l.label}
                            </option>
                        ))}
                    </NativeSelect>
                </TableCell>
            ))}
            <TableCell>
                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant={SOURCE[student.source].variant}>
                        {SOURCE[student.source].label}
                    </Badge>
                    {student.source === 'proposal' &&
                    student.editable &&
                    filled ? (
                        <Button
                            variant="ghost"
                            size="sm"
                            disabled={busy}
                            aria-label={`Provisorische Zuteilung von ${name} leeren`}
                            onClick={() => save('', {})}
                        >
                            Leeren
                        </Button>
                    ) : null}
                </div>
            </TableCell>
        </TableRow>
    );
}

/**
 * Zuteilung der Klasse (#288, Paket L2): provisorische Abteilung und Stufen je Kind vor dem Gespräch. Keine
 * Rechtswirkung; im Schritt ZE1 nur zur Übernahme angeboten (Auflage 1104). Nur die eigene Klasse.
 */
export default function ProvisionalPlacements({
    class: klass,
    school_model: model,
    students,
}: Props) {
    const filled = students.filter((s) => s.source !== 'none').length;
    const columns = 2 + model.divisions.length + model.subjects.length;

    return (
        <TransitionLayout signedIn>
            <Head title="Zuteilung – Übertritt" />
            <PageBand
                title="Zuteilung"
                badges={
                    <>
                        <Badge variant="outline">
                            Klasse {klass.name}, {klass.school}
                        </Badge>
                        <Badge
                            variant={
                                filled === students.length &&
                                students.length > 0
                                    ? 'success'
                                    : 'outline'
                            }
                        >
                            {filled} von {students.length} Kindern
                        </Badge>
                    </>
                }
            >
                Erfassen Sie vor den Gesprächen Ihre provisorische Zuteilung. Im
                Gespräch können Sie sie im Schritt «Zuteilungsentscheid 1» (ZE1)
                übernehmen. Massgebend ist der ZE1 nach dem Gespräch.
            </PageBand>
            {model.divisions.length === 0 ? (
                <Alert variant="warning">
                    Für diese Einschulung sind keine Abteilungen eingestellt.
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Provisorische Zuteilung"
                panel={false}
                description={
                    <>
                        <SectionNote>
                            Jede Änderung wird sofort gespeichert. Wählen Sie
                            die Abteilung in der Spalte und die Stufe je
                            Niveaufach.
                        </SectionNote>
                        <SectionNote>
                            Ist der ZE1 erfasst, zeigt die Zeile ihn nur zum
                            Lesen. Ändern Sie ihn dann im Gespräch des Kindes.
                        </SectionNote>
                    </>
                }
            >
                <TablePanel>
                    <Table scrollLabel="Provisorische Zuteilung">
                        <TableCaption>
                            Provisorische Zuteilung der Klasse
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col">Kind</TableHead>
                                {model.divisions.map((d) => (
                                    <TableHead
                                        key={d.value}
                                        scope="col"
                                        className="text-center"
                                    >
                                        {d.label}
                                    </TableHead>
                                ))}
                                {model.subjects.map((s) => (
                                    <TableHead key={s.value} scope="col">
                                        {s.label}
                                    </TableHead>
                                ))}
                                <TableHead scope="col">Stand</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {students.length === 0 ? (
                                <TableEmpty colSpan={columns}>
                                    Keine Kinder in der Klasse.
                                </TableEmpty>
                            ) : (
                                students.map((s) => (
                                    <PlacementRow
                                        key={s.id}
                                        student={s}
                                        model={model}
                                    />
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
        </TransitionLayout>
    );
}
