import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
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
    Textarea,
    buttonClasses,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { User, Users } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ContactLink } from '@/components/contact-link';
import { IconCard } from '@/components/icon-card';
import { StatusRow } from '@/components/primary-delivery';
import { SchoolHouseCard } from '@/components/school-house-card';
import { TextLink } from '@/components/text-link';
import { PageSection, TablePanel } from '@/components/page-layout';
import { PrimaryBand } from '@/components/primary-band';
import PrimarySchoolHeads from '@/components/primary-school-heads';
import type { SchoolHead } from '@/components/primary-school-heads';
import PrimaryLayout from '@/layouts/primary-layout';
import type { SharedProps } from '@/types/shared';
import { ensureStepUp } from '@/lib/step-up';
import { formatDate } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

type ClassTeacher = {
    id: string;
    name: string | null;
    own: boolean;
    invited_on: string | null;
    /** offener Vorschlag für einen Zugang über EduKSX-Ident */
    proposed: boolean;
    /** Austritt gemeldet, von der Gemeinde selbst (#1045) */
    departed: boolean;
    detachable: boolean;
};

type Klass = {
    id: string;
    name: string;
    students: number;
    lock_version: number;
    deletable: boolean;
    teachers: ClassTeacher[];
};

type School = {
    id: string;
    name: string;
    deletable: boolean;
    renamable: boolean;
    classes: Klass[];
};

type Teacher = {
    id: string;
    given_name: string;
    family_name: string;
    email: string;
    phone: string | null;
    note: string | null;
    lock_version: number;
    invited: boolean;
    departed_on: string | null;
    /** Adresse ändert nur noch die Sekundarschule */
    email_fixed: boolean;
    classes: string[];
    deletable: boolean;
};

type Props = {
    round: { id: string; name: string };
    municipality: string;
    editable: boolean;
    completed_on: string | null;
    expired: boolean;
    schools: School[];
    teachers: Teacher[];
    heads: SchoolHead[];
    domains: string[];
    /** nur für die Leitung: Zugang über EduKSX-Ident vorschlagen */
    proposing: 'open' | 'after_completion' | null;
};

type Confirm = {
    title: string;
    description: string;
    label: string;
    url: string;
};

const NEW = 'neu';

const NOTE_HINT =
    'Nur dienstliche Angaben, z. B. Stellenteilung oder Erreichbarkeit. Keine Angaben zu Lernenden, Gesundheit oder Beurteilungen. Höchstens 200 Zeichen; sichtbar für Ihre Schulgemeinde und die Sekundarschule.';

const EMPTY_TEACHER = {
    teacher_id: '',
    given_name: '',
    family_name: '',
    email: '',
    phone: '',
    note: '',
};

/** Lehrperson in einer Klasse als Text (WCAG 1.4.1): Name und Stand der Einladung. */
function teacherText(t: ClassTeacher): string {
    const name = t.name ?? 'Lehrperson einer anderen Schulgemeinde';

    return t.invited_on !== null
        ? `${name} (Einladung versendet am ${formatDate(t.invited_on)})`
        : name;
}

/** Formular «Lehrperson bearbeiten» aus dem gespeicherten Stand. */
const teacherValues = (t: Teacher) => ({
    given_name: t.given_name,
    family_name: t.family_name,
    email: t.email,
    phone: t.phone ?? '',
    note: t.note ?? '',
    lock_version: t.lock_version,
});

/**
 * Schulhäuser und Klassen einer Einschulung (#180, Entscheid D1): Schulhäuser der Gemeinde, Klassen mit
 * Klassenlehrperson(en) und Anzahl Lernender, Lehrpersonen der Gemeinde mit dienstlicher Notiz. Nach dem Abschluss nur
 * lesen. In «Campus» je Schulhaus eine Karte (#906), in «Klassisch» nummerierte Abschnitte. Lehrpersonen anderer Gemeinden erscheinen ohne Namen.
 */
export default function PrimaryClasses({
    round,
    municipality,
    editable,
    completed_on: completedOn,
    expired,
    schools,
    teachers,
    heads,
    domains,
    proposing,
}: Props) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const base = `/primar/einschulungen/${round.id}`;
    const actions = editable || proposing !== null;
    const [departing, setDeparting] = useState<Teacher | null>(null);
    const report = async (teacher: Teacher) => {
        if ((await ensureStepUp()) !== 'cancelled') {
            router.post(
                `${base}/lehrpersonen/${teacher.id}/austritt`,
                {},
                { preserveScroll: true },
            );
        }
    };
    const [schoolEditing, setSchoolEditing] = useState<School | 'new' | null>(
        null,
    );
    const [classEditing, setClassEditing] = useState<{
        schoolId: string;
        klass: Klass | null;
    } | null>(null);
    const [assigning, setAssigning] = useState<Klass | null>(null);
    const [teacherEditing, setTeacherEditing] = useState<Teacher | null>(null);
    const [confirm, setConfirm] = useState<Confirm | null>(null);
    const [candidate, setProposing] = useState<{
        url: string;
        name: string;
        klass: string;
    } | null>(null);
    const schoolForm = useForm({ name: '' });
    const classForm = useForm({
        name: '',
        school_id: '',
        lock_version: 0 as number,
    });
    const assignForm = useForm({ ...EMPTY_TEACHER });
    const teacherForm = useForm({
        given_name: '',
        family_name: '',
        email: '',
        phone: '',
        note: '',
        lock_version: 0 as number,
    });
    const pageError =
        errors.delivery ??
        errors.school ??
        errors.class ??
        errors.teacher ??
        errors.proposal;
    const domainHint =
        domains.length > 0
            ? `Dienstliche Adresse (${domains.join(', ')}). Mit ihr erhält die Lehrperson den Zugang zum Formular.`
            : 'Dienstliche Adresse. Mit ihr erhält die Lehrperson den Zugang zum Formular.';
    const options = (close: () => void) => ({
        preserveScroll: true,
        onSuccess: close,
    });

    const openSchool = (school: School | 'new') => {
        schoolForm.clearErrors();
        schoolForm.setData({ name: school === 'new' ? '' : school.name });
        setSchoolEditing(school);
    };
    const saveSchool = () => {
        const close = options(() => setSchoolEditing(null));
        if (schoolEditing === 'new') {
            schoolForm.post(`${base}/schulhaeuser`, close);
        } else if (schoolEditing !== null) {
            schoolForm.put(`${base}/schulhaeuser/${schoolEditing.id}`, close);
        }
    };

    const openClass = (schoolId: string, klass: Klass | null) => {
        classForm.clearErrors();
        classForm.setData({
            name: klass?.name ?? '',
            school_id: schoolId,
            lock_version: klass?.lock_version ?? 0,
        });
        setClassEditing({ klass, schoolId });
    };
    // neu: das Schulhaus steht schon fest, zu speichern ist etwas mit dem ersten eingegebenen Zeichen
    const classChanged =
        classEditing !== null &&
        hasChanges(classForm.data, {
            name: classEditing.klass?.name,
            school_id: classEditing.schoolId,
        });
    const saveClass = () => {
        const close = options(() => setClassEditing(null));
        if (classEditing?.klass === null) {
            classForm.post(`${base}/klassen`, close);
        } else if (classEditing !== null) {
            classForm.put(`${base}/klassen/${classEditing.klass.id}`, close);
        }
    };

    const openAssign = (klass: Klass) => {
        assignForm.clearErrors();
        assignForm.setData({
            ...EMPTY_TEACHER,
            teacher_id: teachers.length > 0 ? '' : NEW,
        });
        setAssigning(klass);
    };
    const saveAssign = () => {
        if (assigning === null) {
            return;
        }
        assignForm.transform((data) =>
            data.teacher_id !== NEW
                ? { teacher_id: data.teacher_id }
                : { ...data, teacher_id: '' },
        );
        assignForm.post(
            `${base}/klassen/${assigning.id}/lehrpersonen`,
            options(() => setAssigning(null)),
        );
    };

    const openTeacher = (t: Teacher) => {
        teacherForm.clearErrors();
        teacherForm.setData(teacherValues(t));
        setTeacherEditing(t);
    };
    const saveTeacher = () => {
        if (teacherEditing === null) {
            return;
        }
        teacherForm.transform((data) =>
            teacherEditing.email_fixed ? { ...data, email: '' } : data,
        );
        teacherForm.put(
            `${base}/lehrpersonen/${teacherEditing.id}`,
            options(() => setTeacherEditing(null)),
        );
    };

    const classErrors = classForm.errors as Record<string, string | undefined>;
    const assignErrors = assignForm.errors as Record<
        string,
        string | undefined
    >;
    const teacherErrors = teacherForm.errors as Record<
        string,
        string | undefined
    >;

    const classic = useStil() === 'klassisch';
    const studentsUrl = (klass: Klass) => `${base}/kinder?klasse=${klass.id}`;
    const classLink = (klass: Klass) => (
        <TextLink
            href={studentsUrl(klass)}
            aria-label={`Lernende der Klasse ${klass.name} anzeigen`}
        >
            {klass.name}
        </TextLink>
    );
    const schoolActions = (school: School) => (
        <ButtonRow className="max-sm:flex-col sm:w-fit">
            <Button
                onClick={() => openClass(school.id, null)}
                aria-label={`Neue Klasse im ${school.name}`}
            >
                Neue Klasse
            </Button>
            {school.renamable ? (
                <Button
                    variant="outline"
                    onClick={() => openSchool(school)}
                    aria-label={`${school.name} umbenennen`}
                >
                    Umbenennen …
                </Button>
            ) : null}
            {school.deletable ? (
                <Button
                    variant="outline"
                    onClick={() =>
                        setConfirm({
                            title: 'Schulhaus löschen?',
                            description: `${school.name} wird gelöscht.`,
                            label: 'Löschen',
                            url: `${base}/schulhaeuser/${school.id}`,
                        })
                    }
                    aria-label={`${school.name} löschen`}
                >
                    Löschen …
                </Button>
            ) : null}
        </ButtonRow>
    );
    const teacherList = (klass: Klass) =>
        klass.teachers.length === 0 ? (
            'keine'
        ) : (
            <ul className="flex flex-col gap-1">
                {klass.teachers.map((t) => (
                    <li
                        key={t.id}
                        className="flex flex-wrap items-center gap-2"
                    >
                        <span>{teacherText(t)}</span>
                        {t.departed ? (
                            <Badge variant="outline">Austritt gemeldet</Badge>
                        ) : t.proposed ? (
                            <Badge variant="outline">
                                Zugang vorgeschlagen
                            </Badge>
                        ) : proposing === 'open' && t.own ? (
                            <Button
                                size="sm"
                                variant="outline"
                                aria-label={`Zugang für ${t.name ?? 'die Lehrperson'} vorschlagen, Klasse ${klass.name}`}
                                onClick={() =>
                                    setProposing({
                                        url: `${base}/klassen/${klass.id}/lehrpersonen/${t.id}/vorschlag`,
                                        name: t.name ?? '',
                                        klass: klass.name,
                                    })
                                }
                            >
                                Zugang vorschlagen …
                            </Button>
                        ) : null}
                        {editable && t.detachable ? (
                            <Button
                                size="sm"
                                variant="outline"
                                aria-label={`${t.name ?? 'Lehrperson'} aus Klasse ${klass.name} lösen`}
                                onClick={() =>
                                    setConfirm({
                                        title: 'Lehrperson aus der Klasse lösen?',
                                        description: `${t.name ?? 'Die Lehrperson'} ist danach nicht mehr Klassenlehrperson der Klasse ${klass.name}.`,
                                        label: 'Lösen',
                                        url: `${base}/klassen/${klass.id}/lehrpersonen/${t.id}`,
                                    })
                                }
                            >
                                Lösen …
                            </Button>
                        ) : null}
                    </li>
                ))}
            </ul>
        );
    const classActions = (school: School, klass: Klass) => (
        <div className="flex flex-wrap items-center gap-2">
            <ButtonRow
                className={
                    classic
                        ? 'sm:w-fit'
                        : 'sm:w-fit sm:grid-flow-row sm:grid-cols-2'
                }
            >
                <Button
                    variant="outline"
                    onClick={() => openAssign(klass)}
                    aria-label={`Lehrperson zuordnen: Klasse ${klass.name}`}
                >
                    Lehrperson zuordnen …
                </Button>
                {klass.deletable ? (
                    <Button
                        variant="outline"
                        onClick={() => openClass(school.id, klass)}
                        aria-label={`Klasse ${klass.name} bearbeiten`}
                    >
                        Bearbeiten …
                    </Button>
                ) : null}
                {klass.deletable ? (
                    <Button
                        variant="outline"
                        onClick={() =>
                            setConfirm({
                                title: 'Klasse löschen?',
                                description:
                                    klass.students > 0
                                        ? `Die Klasse ${klass.name} wird gelöscht. ${klass.students} ${klass.students === 1 ? 'lernende Person kommt' : 'Lernende kommen'} auf «ohne Klasse».`
                                        : `Die Klasse ${klass.name} wird gelöscht.`,
                                label: 'Löschen',
                                url: `${base}/klassen/${klass.id}`,
                            })
                        }
                        aria-label={`Klasse ${klass.name} löschen`}
                    >
                        Löschen …
                    </Button>
                ) : null}
            </ButtonRow>
            {klass.deletable ? null : (
                <span className="text-sm text-muted-foreground">
                    Bezeichnung und Schulhaus ändert jetzt die Sekundarschule.
                </span>
            )}
        </div>
    );
    const teacherTable = (
        <Table scrollLabel="Lehrpersonen der Schulgemeinde">
            <TableCaption className={classic ? undefined : 'sr-only'}>
                Klassenlehrpersonen Ihrer Schulgemeinde in dieser Einschulung
            </TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Name</TableHead>
                    <TableHead>Kontakt</TableHead>
                    <TableHead>Notiz</TableHead>
                    <TableHead>Klassen</TableHead>
                    {actions ? <TableHead>Aktionen</TableHead> : null}
                </TableRow>
            </TableHeader>
            <TableBody>
                {teachers.length === 0 ? (
                    <TableEmpty colSpan={actions ? 5 : 4}>
                        Noch keine Lehrperson erfasst. Ordnen Sie einer Klasse
                        eine Lehrperson zu.
                    </TableEmpty>
                ) : (
                    teachers.map((t) => (
                        <TableRow key={t.id}>
                            <TableCell>
                                {t.given_name} {t.family_name}
                                {t.invited ? (
                                    <span className="block text-sm text-muted-foreground">
                                        eingeladen
                                    </span>
                                ) : null}
                                {t.departed_on !== null ? (
                                    <span className="block text-sm text-muted-foreground">
                                        Austritt gemeldet am{' '}
                                        {formatDate(t.departed_on)}
                                    </span>
                                ) : null}
                            </TableCell>
                            <TableCell>
                                <span className="flex flex-col">
                                    <ContactLink kind="mail" value={t.email} />
                                    {t.phone !== null ? (
                                        <ContactLink
                                            kind="phone"
                                            value={t.phone}
                                        />
                                    ) : null}
                                </span>
                            </TableCell>
                            <TableCell>{t.note ?? '–'}</TableCell>
                            <TableCell>
                                {t.classes.length > 0
                                    ? t.classes.join(', ')
                                    : 'keine'}
                            </TableCell>
                            {actions ? (
                                <TableCell>
                                    <div className="flex flex-wrap gap-2">
                                        {editable ? (
                                            <Button
                                                variant="outline"
                                                onClick={() => openTeacher(t)}
                                                aria-label={`${t.given_name} ${t.family_name} bearbeiten`}
                                            >
                                                Bearbeiten …
                                            </Button>
                                        ) : null}
                                        {proposing !== null &&
                                        t.departed_on === null ? (
                                            <Button
                                                variant="outline"
                                                onClick={() => setDeparting(t)}
                                                aria-label={`Austritt von ${t.given_name} ${t.family_name} melden`}
                                            >
                                                Austritt melden …
                                            </Button>
                                        ) : null}
                                        {editable && t.deletable ? (
                                            <Button
                                                variant="outline"
                                                onClick={() =>
                                                    setConfirm({
                                                        title: 'Lehrperson löschen?',
                                                        description: `${t.given_name} ${t.family_name} wird gelöscht.`,
                                                        label: 'Löschen',
                                                        url: `${base}/lehrpersonen/${t.id}`,
                                                    })
                                                }
                                                aria-label={`${t.given_name} ${t.family_name} löschen`}
                                            >
                                                Löschen …
                                            </Button>
                                        ) : null}
                                    </div>
                                </TableCell>
                            ) : null}
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );
    const buttons = (
        <>
            {editable ? (
                <Button onClick={() => openSchool('new')}>
                    Neues Schulhaus
                </Button>
            ) : null}
            <Link
                href={`${base}/kinder`}
                className={buttonClasses({ variant: 'outline' })}
            >
                <Users aria-hidden />
                Lernende prüfen
            </Link>
        </>
    );
    const status =
        expired && completedOn === null ? (
            <Alert variant="info">
                Die Frist ist abgelaufen, die Lieferung ist geschlossen. Für
                Änderungen braucht es eine neue Frist der Sekundarschule.
            </Alert>
        ) : completedOn !== null ? (
            <Alert variant="success">
                <strong>
                    Datenlieferung am {formatDate(completedOn)} abgeschlossen
                </strong>
                . Sie können die Angaben nur noch lesen.
                {expired
                    ? ' Die Frist ist abgelaufen, für Änderungen braucht es eine neue Frist der Sekundarschule.'
                    : null}
            </Alert>
        ) : null;

    return (
        <PrimaryLayout>
            <Head title="Schulhäuser und Klassen" />
            <PrimaryBand
                page="primary_classes"
                title="Schulhäuser und Klassen"
                back={{ href: '/primar', label: 'Zurück zur Übersicht' }}
                round={round.name}
                municipality={municipality}
                actions={classic ? buttons : undefined}
            >
                {editable ? (
                    <p>
                        Erfassen Sie die Schulhäuser, die 6. Klassen dieser
                        Einschulung und ihre Klassenlehrpersonen. Die
                        Sekundarschule lädt die Klassenlehrpersonen später zum
                        Formular ein.
                    </p>
                ) : null}
            </PrimaryBand>

            {classic ? (
                status
            ) : (
                <StatusRow status={status}>{buttons}</StatusRow>
            )}
            {pageError !== undefined ? (
                <Alert variant="destructive">{pageError}</Alert>
            ) : null}

            {proposing !== null ? (
                <Alert variant="info" title="Zugang mit eigenem Konto">
                    {proposing === 'open'
                        ? 'Sie können einer Klassenlehrperson einen Zugang mit ihrem eigenen Konto bei EduKSX-Ident vorschlagen. Die Sekundarschule entscheidet und meldet sich direkt bei der Lehrperson. Ein Vorschlag bleibt höchstens 14 Tage offen.'
                        : 'Sobald die Lieferung abgeschlossen ist, können Sie Klassenlehrpersonen einen Zugang mit ihrem eigenen Konto bei EduKSX-Ident vorschlagen. Bestehende Klassen, Zuordnungen und Adressen ändert danach nur noch die Sekundarschule.'}
                </Alert>
            ) : null}

            {schools.length === 0 ? (
                <p>Noch keine Schulhäuser erfasst.</p>
            ) : null}

            {classic ? (
                <>
                    {schools.map((school, index) => (
                        <PageSection
                            key={school.id}
                            id={`schulhaus-${school.id}`}
                            number={index + 1}
                            title={school.name}
                            panel={false}
                            description={
                                editable ? schoolActions(school) : undefined
                            }
                        >
                            <TablePanel>
                                <Table
                                    scrollLabel={`Klassen im ${school.name}`}
                                >
                                    <TableCaption>
                                        Klassen im {school.name}
                                    </TableCaption>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Klasse</TableHead>
                                            <TableHead>Lehrpersonen</TableHead>
                                            <TableHead numeric>
                                                Lernende
                                            </TableHead>
                                            {editable ? (
                                                <TableHead>Aktionen</TableHead>
                                            ) : null}
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {school.classes.length === 0 ? (
                                            <TableEmpty
                                                colSpan={editable ? 4 : 3}
                                            >
                                                Noch keine Klasse in dieser
                                                Einschulung.
                                            </TableEmpty>
                                        ) : (
                                            school.classes.map((klass) => (
                                                <TableRow key={klass.id}>
                                                    <TableCell>
                                                        {classLink(klass)}
                                                    </TableCell>
                                                    <TableCell>
                                                        {teacherList(klass)}
                                                    </TableCell>
                                                    <TableCell numeric>
                                                        {klass.students}
                                                    </TableCell>
                                                    {editable ? (
                                                        <TableCell>
                                                            {classActions(
                                                                school,
                                                                klass,
                                                            )}
                                                        </TableCell>
                                                    ) : null}
                                                </TableRow>
                                            ))
                                        )}
                                    </TableBody>
                                </Table>
                            </TablePanel>
                        </PageSection>
                    ))}

                    <PageSection
                        id="lehrpersonen"
                        number={schools.length + 1}
                        title="Lehrpersonen"
                        panel={false}
                    >
                        <TablePanel>{teacherTable}</TablePanel>
                    </PageSection>
                </>
            ) : (
                <>
                    {schools.length > 0 ? (
                        <ul className="grid items-start gap-4 lg:grid-cols-2">
                            {schools.map((school, index) => (
                                <li
                                    key={school.id}
                                    id={`schulhaus-${school.id}`}
                                    className="scroll-mt-20"
                                >
                                    <SchoolHouseCard
                                        name={school.name}
                                        tone={
                                            index % 2 === 0 ? 'violet' : 'teal'
                                        }
                                        actions={
                                            editable
                                                ? schoolActions(school)
                                                : null
                                        }
                                        empty={school.classes.length === 0}
                                    >
                                        {school.classes.map((klass) => (
                                            <li
                                                key={klass.id}
                                                className="flex flex-col gap-3 py-4 first:pt-0 last:pb-0"
                                            >
                                                <div className="flex flex-wrap items-center gap-x-5 gap-y-3">
                                                    <Link
                                                        href={studentsUrl(
                                                            klass,
                                                        )}
                                                        className={buttonClasses(
                                                            {
                                                                variant:
                                                                    'default',
                                                            },
                                                        )}
                                                        aria-label={`Lernende der Klasse ${klass.name} anzeigen`}
                                                    >
                                                        {klass.name}
                                                    </Link>
                                                    <span>
                                                        {klass.students === 1
                                                            ? '1 lernende Person'
                                                            : `${klass.students} Lernende`}
                                                    </span>
                                                    <div className="flex min-w-0 items-center gap-2 sm:border-l sm:border-border sm:pl-5">
                                                        <User
                                                            className="size-5 shrink-0 text-link"
                                                            aria-hidden
                                                        />
                                                        {klass.teachers
                                                            .length === 0
                                                            ? 'Keine Klassenlehrperson'
                                                            : teacherList(
                                                                  klass,
                                                              )}
                                                    </div>
                                                </div>
                                                {editable
                                                    ? classActions(
                                                          school,
                                                          klass,
                                                      )
                                                    : null}
                                            </li>
                                        ))}
                                    </SchoolHouseCard>
                                </li>
                            ))}
                        </ul>
                    ) : null}
                    <div id="lehrpersonen" className="scroll-mt-20">
                        <IconCard
                            icon={Users}
                            tone="violet"
                            title="Klassenlehrpersonen"
                        >
                            {teacherTable}
                        </IconCard>
                    </div>
                </>
            )}

            <PrimarySchoolHeads
                number={schools.length + 2}
                base={base}
                schools={schools}
                heads={heads}
                domains={domains}
                editable={editable}
            />

            <Dialog
                open={schoolEditing !== null}
                onOpenChange={(o) => (o ? null : setSchoolEditing(null))}
                title={
                    schoolEditing === 'new'
                        ? 'Neues Schulhaus'
                        : 'Schulhaus umbenennen'
                }
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setSchoolEditing(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(schoolForm.data, {
                                name:
                                    schoolEditing === 'new'
                                        ? ''
                                        : schoolEditing?.name,
                            })}
                            loading={schoolForm.processing}
                            onClick={saveSchool}
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <Field
                    label="Name des Schulhauses"
                    error={schoolForm.errors.name}
                    required
                >
                    <Input
                        maxLength={120}
                        value={schoolForm.data.name}
                        onChange={(e) =>
                            schoolForm.setData('name', e.target.value)
                        }
                    />
                </Field>
            </Dialog>

            <Dialog
                open={classEditing !== null}
                onOpenChange={(o) => (o ? null : setClassEditing(null))}
                title={
                    classEditing?.klass === null
                        ? 'Neue Klasse'
                        : 'Klasse bearbeiten'
                }
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setClassEditing(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={classChanged}
                            loading={classForm.processing}
                            onClick={saveClass}
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {(classErrors.class ?? classErrors.delivery) !==
                    undefined ? (
                        <Alert variant="destructive">
                            {classErrors.class ?? classErrors.delivery}
                        </Alert>
                    ) : null}
                    <Field
                        label="Bezeichnung der Klasse"
                        hint="Zum Beispiel 6a."
                        error={classErrors.name}
                        required
                    >
                        <Input
                            maxLength={40}
                            value={classForm.data.name}
                            onChange={(e) =>
                                classForm.setData('name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Schulhaus"
                        error={classErrors.school_id}
                        required
                    >
                        <NativeSelect
                            value={classForm.data.school_id}
                            onChange={(e) =>
                                classForm.setData('school_id', e.target.value)
                            }
                        >
                            {schools.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>
            </Dialog>

            <Dialog
                open={assigning !== null}
                onOpenChange={(o) => (o ? null : setAssigning(null))}
                title={`Lehrperson zuordnen: Klasse ${assigning?.name ?? ''}`}
                description="Bei Stellenteilung ordnen Sie jede Lehrperson einzeln zu."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setAssigning(null)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={assignForm.processing}
                            onClick={saveAssign}
                        >
                            Zuordnen
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <Field
                        label="Lehrperson"
                        error={assignErrors.teacher_id}
                        required
                    >
                        <NativeSelect
                            placeholder="Bitte wählen"
                            value={assignForm.data.teacher_id}
                            onChange={(e) =>
                                assignForm.setData('teacher_id', e.target.value)
                            }
                        >
                            {teachers.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {t.given_name} {t.family_name} ({t.email})
                                </option>
                            ))}
                            <option value={NEW}>Neue Lehrperson …</option>
                        </NativeSelect>
                    </Field>
                    {assignForm.data.teacher_id === NEW ? (
                        <>
                            <Field
                                label="Vorname"
                                error={assignErrors.given_name}
                                required
                            >
                                <Input
                                    maxLength={100}
                                    autoComplete="off"
                                    value={assignForm.data.given_name}
                                    onChange={(e) =>
                                        assignForm.setData(
                                            'given_name',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Name"
                                error={assignErrors.family_name}
                                required
                            >
                                <Input
                                    maxLength={100}
                                    autoComplete="off"
                                    value={assignForm.data.family_name}
                                    onChange={(e) =>
                                        assignForm.setData(
                                            'family_name',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="E-Mail"
                                hint={domainHint}
                                error={assignErrors.email}
                                required
                            >
                                <Input
                                    type="email"
                                    maxLength={254}
                                    autoComplete="off"
                                    value={assignForm.data.email}
                                    onChange={(e) =>
                                        assignForm.setData(
                                            'email',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field label="Telefon" error={assignErrors.phone}>
                                <Input
                                    type="tel"
                                    maxLength={40}
                                    autoComplete="off"
                                    value={assignForm.data.phone}
                                    onChange={(e) =>
                                        assignForm.setData(
                                            'phone',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Notiz"
                                hint={NOTE_HINT}
                                error={assignErrors.note}
                            >
                                <Textarea
                                    maxLength={200}
                                    rows={2}
                                    value={assignForm.data.note}
                                    onChange={(e) =>
                                        assignForm.setData(
                                            'note',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </>
                    ) : null}
                </div>
            </Dialog>

            <Dialog
                open={teacherEditing !== null}
                onOpenChange={(o) => (o ? null : setTeacherEditing(null))}
                title={`Lehrperson bearbeiten: ${teacherEditing?.given_name ?? ''} ${teacherEditing?.family_name ?? ''}`}
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setTeacherEditing(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={
                                teacherEditing !== null &&
                                hasChanges(
                                    teacherForm.data,
                                    teacherValues(teacherEditing),
                                )
                            }
                            loading={teacherForm.processing}
                            onClick={saveTeacher}
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    <Field
                        label="Vorname"
                        error={teacherErrors.given_name}
                        required
                    >
                        <Input
                            maxLength={100}
                            autoComplete="off"
                            value={teacherForm.data.given_name}
                            onChange={(e) =>
                                teacherForm.setData(
                                    'given_name',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Name"
                        error={teacherErrors.family_name}
                        required
                    >
                        <Input
                            maxLength={100}
                            autoComplete="off"
                            value={teacherForm.data.family_name}
                            onChange={(e) =>
                                teacherForm.setData(
                                    'family_name',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="E-Mail"
                        hint={
                            teacherEditing?.invited
                                ? 'Die Lehrperson ist schon eingeladen. Die Adresse ändert jetzt nur die Sekundarschule.'
                                : teacherEditing?.email_fixed
                                  ? 'Diese Adresse ändert jetzt nur die Sekundarschule.'
                                  : domainHint
                        }
                        error={teacherErrors.email}
                        required={!teacherEditing?.email_fixed}
                    >
                        <Input
                            type="email"
                            maxLength={254}
                            autoComplete="off"
                            readOnly={teacherEditing?.email_fixed ?? false}
                            value={teacherForm.data.email}
                            onChange={(e) =>
                                teacherForm.setData('email', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Telefon" error={teacherErrors.phone}>
                        <Input
                            type="tel"
                            maxLength={40}
                            autoComplete="off"
                            value={teacherForm.data.phone}
                            onChange={(e) =>
                                teacherForm.setData('phone', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Notiz"
                        hint={NOTE_HINT}
                        error={teacherErrors.note}
                    >
                        <Textarea
                            maxLength={200}
                            rows={2}
                            value={teacherForm.data.note}
                            onChange={(e) =>
                                teacherForm.setData('note', e.target.value)
                            }
                        />
                    </Field>
                    {teacherErrors.delivery !== undefined ? (
                        <Alert variant="destructive">
                            {teacherErrors.delivery}
                        </Alert>
                    ) : null}
                </div>
            </Dialog>

            <AlertDialog
                open={confirm !== null}
                onOpenChange={(o) => (o ? null : setConfirm(null))}
                title={confirm?.title ?? ''}
                description={confirm?.description ?? ''}
                confirmLabel={confirm?.label ?? 'Löschen'}
                tone="destructive"
                onConfirm={() => {
                    if (confirm !== null) {
                        router.delete(confirm.url, {
                            preserveScroll: true,
                            onFinish: () => setConfirm(null),
                        });
                    }
                }}
            />
            <AlertDialog
                open={departing !== null}
                onOpenChange={(o) => (o ? null : setDeparting(null))}
                title="Austritt melden?"
                description={`${departing?.given_name ?? ''} ${departing?.family_name ?? ''} verlässt Ihre Schulgemeinde. Allfällige Zugänge zu den Übertrittsformularen dieser Einschulung sind danach sofort gesperrt. Ein Grund wird nicht erfasst. Zurücknehmen kann die Meldung nur die Sekundarschule.`}
                confirmLabel="Austritt melden"
                tone="destructive"
                onConfirm={() => {
                    if (departing !== null) {
                        void report(departing);
                    }
                    setDeparting(null);
                }}
            />
            <AlertDialog
                open={candidate !== null}
                onOpenChange={(o) => (o ? null : setProposing(null))}
                title="Zugang vorschlagen?"
                description={`${candidate?.name ?? ''} soll die Übertrittsformulare der Klasse ${candidate?.klass ?? ''} mit dem eigenen Konto bei EduKSX-Ident bearbeiten. Bitte sprechen Sie das vorher mit der Lehrperson ab. Bestehende Klassen, Zuordnungen und Adressen dieser Einschulung ändert danach nur noch die Sekundarschule.`}
                confirmLabel="Vorschlagen"
                onConfirm={() => {
                    if (candidate !== null) {
                        router.post(
                            candidate.url,
                            {},
                            { preserveScroll: true },
                        );
                    }
                    setProposing(null);
                }}
            />
        </PrimaryLayout>
    );
}
