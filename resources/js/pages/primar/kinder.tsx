import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    buttonClasses,
    Checkbox,
    Dialog,
    Field,
    Input,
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
import { PageSection, TablePanel } from '@/components/page-layout';
import { PrimaryBand } from '@/components/primary-band';
import PrimaryLayout from '@/layouts/primary-layout';
import type { SharedProps } from '@/types/shared';
import { formatDate } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

type BistaField =
    | 'social_security_number'
    | 'family_name'
    | 'given_name'
    | 'gender'
    | 'born_on'
    | 'nationality_code'
    | 'first_language_code'
    | 'isr';

type Student = {
    id: string;
    family_name: string;
    given_name: string;
    class_id: string | null;
    class: string;
    school: string;
    missing: BistaField[];
};

type Props = {
    round: { id: string; name: string };
    municipality: string;
    delivery: {
        delivered_on: string | null;
        completed_on: string | null;
        expired: boolean;
        bista_incomplete: number;
        can_complete: boolean;
        editable: boolean;
        schools_without_head: string[];
    };
    students: Student[];
    classes: { id: string; name: string; school: string }[];
    schools: { id: string; name: string }[];
    labels: Record<BistaField, string>;
};

const NEW = 'neu';

const EMPTY_BISTA: Record<BistaField, string> = {
    social_security_number: '',
    family_name: '',
    given_name: '',
    gender: '',
    born_on: '',
    nationality_code: '',
    first_language_code: '',
    isr: '',
};

type DetailsFilter = '' | 'offen' | 'vollstaendig';

/** Vorgewählter Filter aus der Adresse, z. B. von der Statistik her: `?angaben=offen` */
function detailsFilter(url: string): DetailsFilter {
    const value = new URLSearchParams(url.split('#')[0].split('?')[1]).get(
        'angaben',
    );

    return value === 'offen' || value === 'vollstaendig' ? value : '';
}

/** BISTA-Ampel als Text (WCAG 1.4.1): vollständig, fehlt …, zählt nicht. */
function bistaText(student: Student, labels: Props['labels']): string {
    if (student.missing.length === 0) {
        return 'nichts nachzutragen';
    }
    const fields = student.missing.map((f) => labels[f]).join(', ');

    return `fehlt: ${fields}`;
}

/** Klasse mit Schulhaus, weil «6a» in mehreren Schulhäusern vorkommt. */
function classText(student: Student): string {
    return student.school !== ''
        ? `${student.school}, ${student.class}`
        : student.class;
}

/**
 * Kinder der eigenen Gemeinde nach dem Hochladen (#159 Teil B): Kinder «ohne Klasse» einer Klasse zuteilen
 * (Mehrfachauswahl), fehlende BISTA-Angaben nachtragen (nur leere Felder, vorhandene Werte werden nie angezeigt) und
 * die Lieferung abschliessen. Abschliessen geht erst, wenn kein eintretendes Kind BISTA-Lücken hat. Vor dem Abschluss
 * Kinder auch von Hand erfassen und bearbeiten (#180, eigene Seite je Kind).
 */
export default function PrimaryStudents({
    round,
    municipality,
    delivery,
    students,
    classes,
    schools,
    labels,
}: Props) {
    const { props, url } = usePage<SharedProps>();
    const { errors } = props as unknown as {
        errors: Record<string, string | undefined>;
    };
    const base = `/primar/einschulungen/${round.id}`;
    const unassigned = students.filter((s) => s.class_id === null);
    const [selected, setSelected] = useState<string[]>([]);
    const [assigning, setAssigning] = useState(false);
    const [editing, setEditing] = useState<Student | null>(null);
    const [completing, setCompleting] = useState(false);
    const [query, setQuery] = useState('');
    const [classFilter, setClassFilter] = useState('');
    const [details, setDetails] = useState(() => detailsFilter(url));
    const classNames = [...new Set(students.map(classText))]
        .filter((name) => name !== '')
        .sort((a, b) => a.localeCompare(b, 'de-CH', { numeric: true }));
    const needle = query.trim().toLocaleLowerCase('de-CH');
    const shown = students.filter(
        (s) =>
            `${s.family_name} ${s.given_name} ${s.family_name}`
                .toLocaleLowerCase('de-CH')
                .includes(needle) &&
            (classFilter === '' || classText(s) === classFilter) &&
            (details === '' || (details === 'offen') === s.missing.length > 0),
    );
    const open =
        !delivery.expired &&
        delivery.completed_on === null &&
        delivery.delivered_on !== null;
    const assign = useForm({
        class_id: '',
        class_name: '',
        school_id: '',
        school_name: '',
    });
    const bista = useForm({ ...EMPTY_BISTA });

    const toggle = (id: string, on: boolean) =>
        setSelected((current) =>
            on ? [...current, id] : current.filter((x) => x !== id),
        );

    const saveAssign = () => {
        assign.transform((data) => ({
            student_ids: selected,
            class_id: data.class_id !== NEW ? data.class_id : '',
            class_name: data.class_id === NEW ? data.class_name : '',
            school_id:
                data.class_id === NEW && data.school_id !== NEW
                    ? data.school_id
                    : '',
            school_name:
                data.class_id === NEW && data.school_id === NEW
                    ? data.school_name
                    : '',
        }));
        assign.post(`${base}/kinder/klasse`, {
            preserveScroll: true,
            onSuccess: () => {
                setAssigning(false);
                setSelected([]);
                assign.reset();
            },
        });
    };

    const openBista = (student: Student) => {
        // nicht reset(): Nach dem Speichern sind die Angaben des letzten Kindes die Vorgabe
        bista.setData({ ...EMPTY_BISTA });
        bista.clearErrors();
        setEditing(student);
    };

    const saveBista = () => {
        if (editing === null) {
            return;
        }
        bista.transform(
            (data) =>
                Object.fromEntries(
                    editing.missing.map((f) => [f, data[f]]),
                ) as Record<BistaField, string>,
        );
        bista.put(`${base}/kinder/${editing.id}/bista`, {
            preserveScroll: true,
            onSuccess: () => {
                setEditing(null);
                bista.reset();
            },
        });
    };

    const bistaErrors = bista.errors as Record<string, string | undefined>;

    return (
        <PrimaryLayout>
            <Head title="Lernende prüfen" />
            <PrimaryBand
                title="Lernende prüfen"
                back={{ href: '/primar', label: 'Zurück zur Übersicht' }}
                round={round.name}
                municipality={municipality}
                actions={
                    <>
                        {delivery.editable ? (
                            <Link
                                href={`${base}/kinder/neu`}
                                className={buttonClasses({
                                    variant: 'default',
                                })}
                            >
                                Kind erfassen
                            </Link>
                        ) : null}
                        <Link
                            href={`${base}/klassen`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Schulhäuser und Klassen
                        </Link>
                        {delivery.delivered_on === null && !delivery.expired ? (
                            <Link
                                href={`${base}/liste`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Klassenliste importieren
                            </Link>
                        ) : null}
                        {open && delivery.can_complete ? (
                            <Button onClick={() => setCompleting(true)}>
                                Lieferung abschliessen
                            </Button>
                        ) : null}
                    </>
                }
            />

            {delivery.expired ? (
                <Alert variant="info">
                    Die Frist ist abgelaufen, die Lieferung ist geschlossen. Für
                    Änderungen braucht es eine neue Frist der Sekundarschule.
                </Alert>
            ) : delivery.completed_on !== null ? (
                <Alert variant="success">
                    Lieferung abgeschlossen am{' '}
                    {formatDate(delivery.completed_on)}. Wenn Sie die Liste
                    erneut hochladen, ist die Lieferung wieder offen und muss
                    neu abgeschlossen werden. Früher erfasste Angaben sehen Sie
                    dann nicht mehr.
                    <br />
                    Zieht ein Kind neu zu, gibt es zwei Wege: Melden Sie das
                    Kind der Sekundarschule telefonisch, nicht per E-Mail, oder
                    laden Sie die ergänzte Liste hoch:{' '}
                    <Link href={`${base}/liste`} className="underline">
                        Klassenliste erneut importieren
                    </Link>
                </Alert>
            ) : delivery.bista_incomplete > 0 ? (
                <Alert variant="warning">
                    Bei {delivery.bista_incomplete}{' '}
                    {delivery.bista_incomplete === 1 ? 'Kind' : 'Lernenden'}{' '}
                    fehlen noch Angaben für die Bildungsstatistik (BISTA). Bitte
                    nachtragen; erst dann können Sie die Lieferung abschliessen.
                </Alert>
            ) : open ? (
                <Alert variant="info">
                    Die Lieferung ist noch offen. Prüfen Sie die Lernenden und
                    wählen Sie danach «Lieferung abschliessen».
                </Alert>
            ) : null}
            {open && delivery.schools_without_head.length > 0 ? (
                <Alert variant="warning">
                    Noch keine Schulleitung erfasst:{' '}
                    {delivery.schools_without_head.join(', ')}. Die
                    Sekundarschule braucht sie für die Einladung zum zweiten
                    Gespräch. Bitte{' '}
                    <Link
                        href={`${base}/klassen#schulleitungen`}
                        className="underline"
                    >
                        Schulleitungen erfassen
                    </Link>
                    , bevor Sie die Lieferung abschliessen.
                </Alert>
            ) : null}
            {errors.delivery !== undefined ? (
                <Alert variant="destructive">{errors.delivery}</Alert>
            ) : null}

            <PageSection
                id="ohne"
                number={1}
                title={`Lernende ohne Klasse (${unassigned.length})`}
                description={
                    unassigned.length > 0 && delivery.editable ? (
                        <p>
                            Wählen Sie Lernende und teilen Sie sie einer Klasse
                            zu. Die Sekundarschule kann die Klassen erst prüfen,
                            wenn kein Kind mehr ohne Klasse ist.
                        </p>
                    ) : undefined
                }
                columns={1}
            >
                {unassigned.length > 0 && !delivery.editable ? (
                    <p>
                        Die Lieferung ist geschlossen. Diese Lernenden teilt die
                        Sekundarschule zu.
                    </p>
                ) : unassigned.length > 0 ? (
                    <>
                        <div className="flex flex-wrap items-center gap-3">
                            <Checkbox
                                label="Alle wählen"
                                checked={selected.length === unassigned.length}
                                indeterminate={
                                    selected.length > 0 &&
                                    selected.length < unassigned.length
                                }
                                onChange={(e) =>
                                    setSelected(
                                        e.target.checked
                                            ? unassigned.map((s) => s.id)
                                            : [],
                                    )
                                }
                            />
                            <Button
                                disabled={selected.length === 0}
                                onClick={() => setAssigning(true)}
                            >
                                Klasse zuteilen ({selected.length})
                            </Button>
                        </div>
                        <ul className="flex flex-col gap-1">
                            {unassigned.map((s) => (
                                <li key={s.id}>
                                    <Checkbox
                                        label={`${s.family_name} ${s.given_name}`}
                                        checked={selected.includes(s.id)}
                                        onChange={(e) =>
                                            toggle(s.id, e.target.checked)
                                        }
                                    />
                                </li>
                            ))}
                        </ul>
                    </>
                ) : (
                    <p>Alle Lernenden sind einer Klasse zugeteilt.</p>
                )}
            </PageSection>

            <PageSection
                number={2}
                title="Lernende der Schulgemeinde"
                panel={false}
            >
                {students.length > 0 ? (
                    <div className="flex flex-wrap items-end gap-4">
                        <Field label="Name suchen">
                            <Input
                                type="search"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                            />
                        </Field>
                        <Field label="Klasse">
                            <NativeSelect
                                value={classFilter}
                                onChange={(e) => setClassFilter(e.target.value)}
                            >
                                <option value="">Alle Klassen</option>
                                {classNames.map((name) => (
                                    <option key={name} value={name}>
                                        {name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label="Angaben">
                            <NativeSelect
                                value={details}
                                onChange={(e) =>
                                    setDetails(e.target.value as DetailsFilter)
                                }
                            >
                                <option value="">Alle</option>
                                <option value="offen">Nachzutragen</option>
                                <option value="vollstaendig">
                                    Nichts nachzutragen
                                </option>
                            </NativeSelect>
                        </Field>
                        <p className="text-sm" role="status">
                            {shown.length} von {students.length}{' '}
                            {students.length === 1 ? 'Kind' : 'Lernenden'}
                        </p>
                    </div>
                ) : null}
                <TablePanel>
                    <Table scrollLabel="Lernende der Schulgemeinde">
                        <TableCaption>
                            Lernende der Schulgemeinde mit Klasse und
                            BISTA-Stand
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>Vorname</TableHead>
                                <TableHead>Klasse</TableHead>
                                <TableHead>BISTA</TableHead>
                                <TableHead>Aktion</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {students.length === 0 ? (
                                <TableEmpty colSpan={5}>
                                    Noch keine Lernenden. Laden Sie die Liste
                                    hoch oder erfassen Sie die Lernenden
                                    einzeln.
                                </TableEmpty>
                            ) : shown.length === 0 ? (
                                <TableEmpty colSpan={5}>
                                    Kein Kind passt zu dieser Auswahl.
                                </TableEmpty>
                            ) : (
                                shown.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell>{s.family_name}</TableCell>
                                        <TableCell>{s.given_name}</TableCell>
                                        <TableCell>{classText(s)}</TableCell>
                                        <TableCell>
                                            <span
                                                className={
                                                    s.missing.length === 0
                                                        ? 'text-success'
                                                        : 'text-destructive'
                                                }
                                            >
                                                {bistaText(s, labels)}
                                            </span>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-2">
                                                {delivery.editable ? (
                                                    <Link
                                                        href={`${base}/kinder/${s.id}`}
                                                        className={buttonClasses(
                                                            {
                                                                variant:
                                                                    'outline',
                                                            },
                                                        )}
                                                        aria-label={`Bearbeiten: ${s.family_name} ${s.given_name}`}
                                                    >
                                                        Bearbeiten
                                                    </Link>
                                                ) : null}
                                                {delivery.editable &&
                                                s.missing.length > 0 ? (
                                                    <Button
                                                        variant="outline"
                                                        onClick={() =>
                                                            openBista(s)
                                                        }
                                                        aria-label={`BISTA-Angaben nachtragen: ${s.family_name} ${s.given_name}`}
                                                    >
                                                        Nachtragen …
                                                    </Button>
                                                ) : null}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>

            {delivery.expired ? null : open ? (
                <PageSection
                    number={3}
                    title="Lieferung abschliessen"
                    description={
                        <p>
                            Mit dem Abschluss bestätigen Sie, dass die Liste
                            vollständig ist. Die Sekundarschule sieht den Stand.
                            Die erfassten Angaben sehen Sie danach nicht mehr.
                        </p>
                    }
                    columns={1}
                >
                    <div>
                        <Button
                            disabled={!delivery.can_complete}
                            onClick={() => setCompleting(true)}
                        >
                            Lieferung abschliessen
                        </Button>
                    </div>
                    {!delivery.can_complete ? (
                        <p className="text-sm">
                            Noch nicht möglich: zuerst die fehlenden
                            BISTA-Angaben nachtragen.
                        </p>
                    ) : null}
                </PageSection>
            ) : delivery.completed_on !== null ? (
                <p>
                    <Link
                        href={`${base}/liste`}
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        Liste erneut hochladen
                    </Link>
                </p>
            ) : null}

            <Dialog
                open={assigning}
                onOpenChange={(o) => setAssigning(o)}
                title="Klasse zuteilen"
                description={`${selected.length} ${selected.length === 1 ? 'Kind' : 'Lernende'} gewählt.`}
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setAssigning(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={assign.processing}
                            onClick={saveAssign}
                        >
                            Zuteilen
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <Field
                        label="Klasse"
                        error={assign.errors.class_id}
                        required
                    >
                        <NativeSelect
                            placeholder="Bitte wählen"
                            value={assign.data.class_id}
                            onChange={(e) =>
                                assign.setData('class_id', e.target.value)
                            }
                        >
                            {classes.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.school}, {c.name}
                                </option>
                            ))}
                            <option value={NEW}>Neue Klasse …</option>
                        </NativeSelect>
                    </Field>
                    {assign.data.class_id === NEW ? (
                        <>
                            <Field
                                label="Schulhaus"
                                error={assign.errors.school_id}
                                required
                            >
                                <NativeSelect
                                    placeholder="Bitte wählen"
                                    value={assign.data.school_id}
                                    onChange={(e) =>
                                        assign.setData(
                                            'school_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {schools.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                    <option value={NEW}>
                                        Neues Schulhaus …
                                    </option>
                                </NativeSelect>
                            </Field>
                            {assign.data.school_id === NEW ? (
                                <Field
                                    label="Name des Schulhauses"
                                    error={assign.errors.school_name}
                                    required
                                >
                                    <Input
                                        maxLength={120}
                                        value={assign.data.school_name}
                                        onChange={(e) =>
                                            assign.setData(
                                                'school_name',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            ) : null}
                            <Field
                                label="Name der Klasse"
                                hint="Gibt es die Klasse im Schulhaus schon, kommen die Lernenden in diese Klasse."
                                error={assign.errors.class_name}
                                required
                            >
                                <Input
                                    maxLength={40}
                                    value={assign.data.class_name}
                                    onChange={(e) =>
                                        assign.setData(
                                            'class_name',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </>
                    ) : null}
                    {(assign.errors as Record<string, string | undefined>)
                        .student_ids !== undefined ? (
                        <Alert variant="destructive">
                            {
                                (
                                    assign.errors as Record<
                                        string,
                                        string | undefined
                                    >
                                ).student_ids
                            }
                        </Alert>
                    ) : null}
                </div>
            </Dialog>

            <Dialog
                open={editing !== null}
                onOpenChange={(o) => (o ? null : setEditing(null))}
                title={`BISTA-Angaben nachtragen: ${editing?.family_name ?? ''} ${editing?.given_name ?? ''}`}
                description="Es werden nur die fehlenden Angaben abgefragt. Vorhandene Angaben bleiben unverändert."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(bista.data, {})}
                            loading={bista.processing}
                            onClick={saveBista}
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {editing?.missing.map((field) => (
                        <Field
                            key={field}
                            label={labels[field]}
                            error={bistaErrors[field]}
                            hint={
                                field === 'social_security_number'
                                    ? '13 Ziffern, beginnt mit 756.'
                                    : field === 'nationality_code'
                                      ? 'Name des Landes oder Code, z. B. CH.'
                                      : field === 'first_language_code'
                                        ? 'Name der Sprache oder Code, z. B. de.'
                                        : undefined
                            }
                        >
                            {field === 'gender' ? (
                                <NativeSelect
                                    placeholder="Bitte wählen"
                                    value={bista.data.gender}
                                    onChange={(e) =>
                                        bista.setData('gender', e.target.value)
                                    }
                                >
                                    <option value="female">weiblich</option>
                                    <option value="male">männlich</option>
                                    <option value="diverse">divers</option>
                                </NativeSelect>
                            ) : field === 'isr' ? (
                                <NativeSelect
                                    placeholder="Bitte wählen"
                                    value={bista.data.isr}
                                    onChange={(e) =>
                                        bista.setData('isr', e.target.value)
                                    }
                                >
                                    <option value="no">nein</option>
                                    <option value="yes">ja</option>
                                </NativeSelect>
                            ) : (
                                <Input
                                    type={field === 'born_on' ? 'date' : 'text'}
                                    autoComplete="off"
                                    maxLength={60}
                                    value={bista.data[field]}
                                    onChange={(e) =>
                                        bista.setData(field, e.target.value)
                                    }
                                />
                            )}
                        </Field>
                    ))}
                    {bistaErrors.bista !== undefined ? (
                        <Alert variant="destructive">{bistaErrors.bista}</Alert>
                    ) : null}
                </div>
            </Dialog>

            <AlertDialog
                open={completing}
                onOpenChange={(o) => setCompleting(o)}
                title="Lieferung abschliessen?"
                description="Die Sekundarschule sieht, dass die Liste vollständig ist. Wenn Sie die Liste später erneut hochladen, ist die Lieferung wieder offen."
                confirmLabel="Abschliessen"
                onConfirm={() =>
                    router.post(
                        `${base}/abschliessen`,
                        {},
                        { onFinish: () => setCompleting(false) },
                    )
                }
            />
        </PrimaryLayout>
    );
}
