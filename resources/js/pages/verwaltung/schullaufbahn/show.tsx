import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Badge,
    Alert,
    AlertDialog,
    Button,
    buttonClasses,
    Dialog,
    Field,
    Input,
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
    CareerEventFields,
    type CareerEventFormData,
    type CareerOptions,
    emptyCareerEvent,
} from '@/components/career-event-fields';
import {
    CareerMeasures,
    type CareerMeasuresProps,
} from '@/components/career-measures';
import { DeleteLearnerButton } from '@/components/delete-learner-button';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import { HouseLabel } from '@/components/house-label';
import {
    type HouseChoice,
    LearnerHouseDialog,
} from '@/components/learner-house-dialog';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

type CareerEvent = {
    id: string;
    event_type: string;
    type_label: string;
    occurred_on: string;
    school_year: string;
    school_level: string | null;
    grade: number | null;
    placement: string | null;
    origin_school: string | null;
    destination_school: string | null;
    lock_version: number;
    division?: string | null;
    /** Anforderungsstufen aus der Übernahme (#124), z. B. «Mathematik II, Englisch I»; nur mit Recht */
    levels?: string;
    note?: string | null;
};

/** Klassenzuteilung mit Zeitraum (#31, K8): Abschrift von Schulhaus und Klasse, ohne Abteilung */
type ClassAssignment = {
    id: string;
    school_year: string;
    starts_on: string;
    ends_on: string | null;
    school_house_name: string;
    class_name: string | null;
    /** nur wer das Schulhaus zuordnen kann (#805) */
    house_id?: string | null;
    lock_version?: number;
};

type Props = {
    learner: {
        id: string;
        name: string;
        family_name: string;
        given_name: string;
        born_on: string;
        active: boolean;
        placement: string | null;
        linked: boolean;
        lock_version: number;
    };
    events: CareerEvent[];
    sensitive: boolean;
    options: CareerOptions;
    today: string;
    class_assignments: ClassAssignment[];
    /** Schulhäuser zum Zuordnen von Hand (#805); null = nur die Schulverwaltung */
    house_choices?: HouseChoice[] | null;
    // #83: nur mit career_measures.read geliefert
    measures?: CareerMeasuresProps | null;
    /** Schulleitung mit Recht, aber das Schulhaus der Person ist nicht bekannt oder nicht das eigene (#439) */
    measures_hidden?: boolean;
    /** Auskunft nach § 20 IDG (#267): nur mit der Zusatzrolle «Auskunft» */
    subject_access?: boolean;
    /** Löschvorschlag (#256, R9): nur mit learners.delete und nach dem Austritt */
    deletion?: {
        exit_on: string;
        due_on: string;
        due: boolean;
        /** nur mit placement_decisions.read_sensitive, sonst null */
        held: boolean | null;
        deletable: boolean;
    } | null;
};

type EventForm = CareerEventFormData & { lock_version: number | '' };

const toForm = (event: CareerEvent): EventForm => ({
    event_type: event.event_type,
    occurred_on: event.occurred_on,
    school_level: event.school_level ?? 'secondary',
    grade: event.grade !== null ? String(event.grade) : '1',
    division: event.division ?? '',
    origin_school: event.origin_school ?? '',
    destination_school: event.destination_school ?? '',
    note: event.note ?? '',
    lock_version: event.lock_version,
});

/** Schullaufbahn einer Person (#32): Ereignisse in zeitlicher Folge, erfassen, korrigieren, löschen. */
export default function CareerShow({
    learner,
    events,
    sensitive,
    options,
    today,
    class_assignments,
    house_choices = null,
    measures,
    measures_hidden = false,
    subject_access = false,
    deletion,
}: Props) {
    const { auth } = usePage<SharedProps>().props;
    const canWrite = auth?.can['career_events.write'] === true;
    const canWriteMeasures = auth?.can['career_measures.write'] === true;
    const canDelete = auth?.can['career_events.admin'] === true;
    const base = `/verwaltung/schullaufbahn/${learner.id}`;

    // null = geschlossen, '' = neues Ereignis, sonst ID des bearbeiteten Ereignisses
    const [editing, setEditing] = useState<string | null>(null);
    const [deleting, setDeleting] = useState<CareerEvent | null>(null);
    const [personOpen, setPersonOpen] = useState(false);
    // null = geschlossen, 'new' = neu zuordnen, sonst der korrigierte Eintrag
    const [house, setHouse] = useState<ClassAssignment | 'new' | null>(null);
    const showHouses = class_assignments.length > 0 || house_choices !== null;
    const [learnerDeleteOpen, setLearnerDeleteOpen] = useState(false);
    const form = useForm<EventForm>({
        ...emptyCareerEvent(today),
        lock_version: '',
    });
    const learnerValues = {
        family_name: learner.family_name,
        given_name: learner.given_name,
        born_on: learner.born_on,
        lock_version: learner.lock_version,
    };
    const person = useForm(learnerValues);
    // Neu: Art und Datum sind vorbelegt, damit ist schon ein gültiger Eintrag da
    const edited = events.find((event) => event.id === editing);
    const unsaved =
        edited === undefined || hasChanges(form.data, toForm(edited));

    const openNew = () => {
        form.clearErrors();
        form.setData({
            ...emptyCareerEvent(today),
            event_type: learner.active ? 'promotion' : 'entry',
            lock_version: '',
        });
        setEditing('');
    };
    const openEdit = (event: CareerEvent) => {
        form.clearErrors();
        form.setData(toForm(event));
        setEditing(event.id);
    };
    const saveEvent = () => {
        const options = { onSuccess: () => setEditing(null) };
        if (editing === '') {
            form.post(`${base}/ereignisse`, options);
        } else if (editing) {
            form.put(`${base}/ereignisse/${editing}`, options);
        }
    };

    const pageErrors = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props.errors;
    // Fehler «learner» sagt der offene Löschdialog selbst an; im Seiten-Alert nur, wenn er zu ist (keine Doppelansage)
    const deleteError =
        (house === null ? pageErrors?.lock_version : undefined) ??
        (learnerDeleteOpen ? undefined : pageErrors?.learner);
    const sections = 1 + (showHouses ? 1 : 0) + (measures ? 1 : 0);

    return (
        <AdminLayout>
            <Head title={`Schullaufbahn ${learner.name}`} />
            <PageBand
                title={learner.name}
                back={{
                    href: '/verwaltung/schullaufbahn',
                    label: 'Zurück zur Schullaufbahn',
                }}
                badges={
                    <>
                        <Badge variant="outline">
                            geboren {formatDate(learner.born_on)}
                        </Badge>
                        <Badge variant={learner.active ? 'success' : 'outline'}>
                            {learner.active
                                ? `aktiv${learner.placement ? `, ${learner.placement}` : ''}`
                                : 'ausgetreten'}
                        </Badge>
                        {learner.linked ? (
                            <Badge variant="outline">
                                mit connect verknüpft
                            </Badge>
                        ) : null}
                    </>
                }
                actions={
                    canWrite ? (
                        <>
                            <Button
                                variant="outline"
                                onClick={() => {
                                    person.setData(learnerValues);
                                    person.clearErrors();
                                    setPersonOpen(true);
                                }}
                            >
                                Personalien bearbeiten
                            </Button>
                            <Button onClick={openNew}>Ereignis erfassen</Button>
                        </>
                    ) : null
                }
            />
            {deleteError && editing === null ? (
                <Alert variant="destructive" announce>
                    {deleteError}
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Ereignisse"
                description={
                    <>
                        <p>Ereignisse in zeitlicher Folge.</p>
                        {!sensitive ? (
                            <p>
                                Abteilung und Bemerkungen sehen nur Schulleitung
                                und Administration.
                            </p>
                        ) : null}
                    </>
                }
                panel={false}
            >
                <TablePanel>
                    <Table scrollLabel="Ereignisse der Schullaufbahn">
                        <TableCaption>
                            Ereignisse in zeitlicher Folge
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Datum</TableHead>
                                <TableHead>Schuljahr</TableHead>
                                <TableHead>Ereignis</TableHead>
                                <TableHead>Stufe danach</TableHead>
                                {sensitive ? (
                                    <TableHead>
                                        {events.some((e) => e.levels)
                                            ? 'Abteilung und Anforderungsstufen'
                                            : 'Abteilung'}
                                    </TableHead>
                                ) : null}
                                <TableHead>Herkunft</TableHead>
                                <TableHead>Ziel</TableHead>
                                {sensitive ? (
                                    <TableHead>Bemerkung</TableHead>
                                ) : null}
                                {canWrite || canDelete ? (
                                    <TableHead>
                                        <span className="sr-only">
                                            Aktionen
                                        </span>
                                    </TableHead>
                                ) : null}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {events.length === 0 ? (
                                <TableEmpty colSpan={9}>
                                    Keine Ereignisse.
                                </TableEmpty>
                            ) : (
                                events.map((event) => (
                                    <TableRow key={event.id}>
                                        <TableCell>
                                            {formatDate(event.occurred_on)}
                                        </TableCell>
                                        <TableCell>
                                            {event.school_year}
                                        </TableCell>
                                        <TableCell>
                                            {event.type_label}
                                        </TableCell>
                                        <TableCell>
                                            {event.placement ?? '–'}
                                        </TableCell>
                                        {sensitive ? (
                                            <TableCell>
                                                {event.division ?? '–'}
                                                {event.levels ? (
                                                    <span className="block text-sm text-muted-foreground">
                                                        {event.levels}
                                                    </span>
                                                ) : null}
                                            </TableCell>
                                        ) : null}
                                        <TableCell>
                                            {event.origin_school ?? '–'}
                                        </TableCell>
                                        <TableCell>
                                            {event.destination_school ?? '–'}
                                        </TableCell>
                                        {sensitive ? (
                                            <TableCell className="whitespace-pre-line">
                                                {event.note ?? '–'}
                                            </TableCell>
                                        ) : null}
                                        {canWrite || canDelete ? (
                                            <TableCell>
                                                <div className="flex flex-wrap gap-2">
                                                    {canWrite ? (
                                                        <Button
                                                            variant="outline"
                                                            onClick={() =>
                                                                openEdit(event)
                                                            }
                                                            aria-label={`${event.type_label} vom ${formatDate(event.occurred_on)} bearbeiten`}
                                                        >
                                                            Bearbeiten
                                                        </Button>
                                                    ) : null}
                                                    {canDelete ? (
                                                        <Button
                                                            variant="outline"
                                                            onClick={() =>
                                                                setDeleting(
                                                                    event,
                                                                )
                                                            }
                                                            aria-label={`${event.type_label} vom ${formatDate(event.occurred_on)} löschen`}
                                                        >
                                                            Löschen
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
                </TablePanel>
            </PageSection>
            {showHouses ? (
                <PageSection
                    number={2}
                    id="klassen-titel"
                    title="Schulhaus und Klasse"
                    description={
                        <>
                            <p>Klassenzuteilungen, neueste zuerst.</p>
                            {house_choices !== null &&
                            class_assignments.length === 0 ? (
                                <p>
                                    Ohne Eintrag gilt das Schulhaus aus dem
                                    Übertritt. Fehlt es auch dort, sehen alle
                                    Schulleitungen die Person.
                                </p>
                            ) : null}
                            {house_choices !== null ? (
                                <Button
                                    variant="outline"
                                    className="mt-3 w-fit"
                                    onClick={() => setHouse('new')}
                                >
                                    Schulhaus zuordnen
                                </Button>
                            ) : null}
                        </>
                    }
                    panel={false}
                >
                    <TablePanel>
                        <Table scrollLabel="Schulhaus und Klasse">
                            <TableCaption>
                                Klassenzuteilungen, neueste zuerst
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Schuljahr</TableHead>
                                    <TableHead>Zeitraum</TableHead>
                                    <TableHead>Schulhaus</TableHead>
                                    <TableHead>Klasse</TableHead>
                                    {house_choices !== null ? (
                                        <TableHead>
                                            <span className="sr-only">
                                                Aktionen
                                            </span>
                                        </TableHead>
                                    ) : null}
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {class_assignments.length === 0 ? (
                                    <TableEmpty colSpan={5}>
                                        Noch kein Schulhaus erfasst.
                                    </TableEmpty>
                                ) : null}
                                {class_assignments.map((a) => (
                                    <TableRow key={a.id}>
                                        <TableCell>{a.school_year}</TableCell>
                                        <TableCell>
                                            ab {formatDate(a.starts_on)}
                                            {a.ends_on
                                                ? ` bis ${formatDate(a.ends_on)}`
                                                : ''}
                                        </TableCell>
                                        <TableCell>
                                            <HouseLabel
                                                name={a.school_house_name}
                                            />
                                        </TableCell>
                                        <TableCell>
                                            {a.class_name ??
                                                'Klasse noch offen'}
                                        </TableCell>
                                        {house_choices !== null ? (
                                            <TableCell>
                                                <Button
                                                    variant="outline"
                                                    onClick={() => setHouse(a)}
                                                    aria-label={`Schulhaus ab ${formatDate(a.starts_on)} korrigieren`}
                                                >
                                                    Korrigieren
                                                </Button>
                                            </TableCell>
                                        ) : null}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </TablePanel>
                </PageSection>
            ) : null}
            {measures ? (
                <CareerMeasures
                    base={base}
                    measures={measures}
                    canWrite={canWriteMeasures}
                    today={today}
                    number={showHouses ? 3 : 2}
                />
            ) : null}
            {measures_hidden ? (
                <Alert
                    variant="info"
                    title="Sonderpädagogische Massnahmen nicht sichtbar"
                >
                    Eine Schulleitung sieht Massnahmen nur, wenn das Schulhaus
                    der Person bekannt und ihr eigenes ist.
                </Alert>
            ) : null}
            {subject_access ? (
                <PageSection
                    id="subject-access-heading"
                    number={sections + 1}
                    title="Auskunft nach § 20 IDG"
                    description="Auf schriftliches Gesuch der Person oder ihrer gesetzlichen Vertretung: die Daten der Schullaufbahn als Datei (PDF oder JSON). Verlangt die Bestätigung des zweiten Faktors."
                    columns={1}
                >
                    <div>
                        <Link
                            href={`${base}/auskunft`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Auskunft erstellen …
                        </Link>
                    </div>
                </PageSection>
            ) : null}
            {deletion ? (
                <PageSection
                    number={sections + (subject_access ? 2 : 1)}
                    title="Löschvorschlag"
                    panel={false}
                    description={
                        deletion.due
                            ? !deletion.deletable
                                ? deletion.held
                                    ? `Ausgetreten am ${formatDate(deletion.exit_on)}. Zum Löschen vorgeschlagen seit ${formatDate(deletion.due_on)}, aber zurückgestellt: Zum Übertritt ist ein Rekurs hängig oder die Rekursfrist läuft noch.`
                                    : `Ausgetreten am ${formatDate(deletion.exit_on)}. Zum Löschen vorgeschlagen seit ${formatDate(deletion.due_on)}, aber zurzeit nicht löschbar.`
                                : `Ausgetreten am ${formatDate(deletion.exit_on)}. Zum Löschen vorgeschlagen seit ${formatDate(deletion.due_on)}. Vor dem Löschen prüfen, ob die Daten in die Schulverwaltungsanwendung übernommen sind.`
                            : `Ausgetreten am ${formatDate(deletion.exit_on)}. Zum Löschen vorgeschlagen ab ${formatDate(deletion.due_on)}.`
                    }
                >
                    {deletion.deletable ? (
                        <DeleteLearnerButton
                            learnerId={learner.id}
                            name={learner.name}
                            onOpenChange={setLearnerDeleteOpen}
                        />
                    ) : null}
                </PageSection>
            ) : null}
            <Dialog
                open={editing !== null}
                onOpenChange={(value) => (value ? null : setEditing(null))}
                title={
                    editing === '' ? 'Ereignis erfassen' : 'Ereignis bearbeiten'
                }
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={unsaved}
                            onClick={saveEvent}
                            loading={form.processing}
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                {(form.errors as Record<string, string>).lock_version ? (
                    <Alert variant="destructive" announce>
                        {(form.errors as Record<string, string>).lock_version}
                    </Alert>
                ) : null}
                <CareerEventFields
                    data={form.data}
                    errors={form.errors}
                    setData={(key, value) => form.setData(key, value)}
                    options={options}
                    sensitive={sensitive}
                />
            </Dialog>
            <Dialog
                open={personOpen}
                onOpenChange={setPersonOpen}
                title="Personalien bearbeiten"
                description="Bis connect die Personen liefert, hält registry nur Name, Vorname und Geburtsdatum."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setPersonOpen(false)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(person.data, learnerValues)}
                            onClick={() =>
                                person.put(base, {
                                    onSuccess: () => setPersonOpen(false),
                                })
                            }
                            loading={person.processing}
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {(person.errors as Record<string, string>).lock_version ? (
                        <Alert variant="destructive" announce>
                            {
                                (person.errors as Record<string, string>)
                                    .lock_version
                            }
                        </Alert>
                    ) : null}
                    <Field
                        label="Name"
                        error={person.errors.family_name}
                        required
                    >
                        <Input
                            maxLength={100}
                            value={person.data.family_name}
                            onChange={(e) =>
                                person.setData('family_name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Vorname"
                        error={person.errors.given_name}
                        required
                    >
                        <Input
                            maxLength={100}
                            value={person.data.given_name}
                            onChange={(e) =>
                                person.setData('given_name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Geburtsdatum"
                        error={person.errors.born_on}
                        required
                    >
                        <Input
                            type="date"
                            value={person.data.born_on}
                            onChange={(e) =>
                                person.setData('born_on', e.target.value)
                            }
                        />
                    </Field>
                </div>
            </Dialog>
            {house !== null && house_choices !== null ? (
                <LearnerHouseDialog
                    key={house === 'new' ? 'new' : house.id}
                    base={base}
                    houses={house_choices}
                    period={house === 'new' ? null : house}
                    today={today}
                    onClose={() => setHouse(null)}
                />
            ) : null}
            <AlertDialog
                open={deleting !== null}
                onOpenChange={(value) => (value ? null : setDeleting(null))}
                title="Ereignis löschen?"
                description="Nur für falsch erfasste Ereignisse. Die Löschung wird in der Historie festgehalten."
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    const event = deleting;
                    setDeleting(null);
                    if (event) {
                        router.delete(`${base}/ereignisse/${event.id}`, {
                            data: { lock_version: event.lock_version },
                            preserveScroll: true,
                        });
                    }
                }}
            />
        </AdminLayout>
    );
}
