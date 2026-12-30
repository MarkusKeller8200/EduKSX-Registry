import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    buttonClasses,
    Card,
    cn,
    Dialog,
    Field,
    Input,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import {
    FolderOpen,
    GraduationCap,
    House,
    Pencil,
    Plus,
    School,
} from '@eduksx/ui/lucide';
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
import { CareerEmpty, CareerStateBadge } from '@/components/career-parts';
import { CareerShowClassic } from '@/components/career-show-classic';
import { CareerTimeline } from '@/components/career-timeline';
import { ICON_TONES } from '@/components/icon-card';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import {
    type CareerEvent,
    careerRows,
    type ClassAssignment,
    currentAssignment,
    currentDivision,
    currentEvent,
} from '@/lib/career-timeline';
import {
    type HouseChoice,
    LearnerHouseDialog,
} from '@/components/learner-house-dialog';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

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
    /** Lernendendossier des Übertritts, solange es besteht und das Konto es sehen darf (Auflage 2562) */
    dossier_url: string | null;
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

/**
 * Schullaufbahn einer Person (#32, #1004): Ereignisse und Schulhaus mit Klasse, neueste zuerst; erfassen, korrigieren,
 * löschen. «Campus» zeigt eine Zeitleiste, «Klassisch» die ursprünglichen Tabellen.
 */
export default function CareerShow({
    learner,
    events,
    sensitive,
    options,
    today,
    dossier_url,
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
    const classic = useStil() === 'klassisch';
    // Nummern der Abschnitte gibt es nur in «Klassisch»
    const sections = 1 + (showHouses ? 1 : 0) + (measures ? 1 : 0);
    const number = (n: number) => (classic ? n : undefined);
    const placement = currentEvent(events, today)?.placement ?? null;
    const division = currentDivision(events, today);
    const houseNow = learner.active
        ? currentAssignment(class_assignments, today)
        : null;
    const facts = [
        // «Campus» nennt das Schulhaus als Titel der Karte
        classic && houseNow ? houseNow.school_house_name : null,
        houseNow?.class_name ? `Klasse ${houseNow.class_name}` : null,
        learner.active ? placement : null,
        learner.active && division ? `Abteilung ${division}` : null,
    ].filter((fact): fact is string => fact !== null);

    const openPerson = () => {
        person.setData(learnerValues);
        person.clearErrors();
        setPersonOpen(true);
    };
    const dossierLink = dossier_url ? (
        <Link
            href={dossier_url}
            className={buttonClasses({ variant: 'outline' })}
        >
            {classic ? null : <FolderOpen className="size-4" aria-hidden />}
            Lernendendossier
        </Link>
    ) : null;

    return (
        <AdminLayout>
            <Head title={`Schullaufbahn ${learner.name}`} />
            <PictureHero
                title={
                    classic
                        ? learner.name
                        : `${learner.given_name} ${learner.family_name}`
                }
                page="career_person"
                back={{
                    href: '/verwaltung/schullaufbahn',
                    label: 'Zurück zur Schullaufbahn',
                }}
                badges={
                    <>
                        <Badge variant="outline">
                            Geboren am {formatDate(learner.born_on)}
                        </Badge>
                        <CareerStateBadge active={learner.active} />
                        {classic
                            ? facts.map((fact) => (
                                  <Badge key={fact} variant="outline">
                                      {fact}
                                  </Badge>
                              ))
                            : null}
                        {learner.linked ? (
                            <Badge variant="outline">
                                mit connect verknüpft
                            </Badge>
                        ) : null}
                    </>
                }
                action={
                    classic && (canWrite || dossierLink) ? (
                        <>
                            {dossierLink}
                            {canWrite ? (
                                <>
                                    <Button
                                        variant="outline"
                                        onClick={openPerson}
                                    >
                                        Personalien bearbeiten
                                    </Button>
                                    <Button onClick={openNew}>
                                        Ereignis erfassen
                                    </Button>
                                </>
                            ) : null}
                        </>
                    ) : undefined
                }
            />
            {deleteError && editing === null ? (
                <Alert variant="destructive" announce>
                    {deleteError}
                </Alert>
            ) : null}
            {classic ? (
                <CareerShowClassic
                    events={events}
                    assignments={class_assignments}
                    showHouses={showHouses}
                    sensitive={sensitive}
                    onEdit={canWrite ? openEdit : null}
                    onDelete={canDelete ? setDeleting : null}
                    onAssign={
                        house_choices !== null ? () => setHouse('new') : null
                    }
                    onCorrect={house_choices !== null ? setHouse : null}
                />
            ) : (
                <>
                    <Card className="flex-row flex-wrap items-center gap-4 p-4 sm:p-5">
                        <span
                            aria-hidden
                            className={cn(
                                'flex size-14 shrink-0 items-center justify-center rounded-xl',
                                ICON_TONES.sky,
                            )}
                        >
                            <School className="size-7" />
                        </span>
                        <div className="min-w-0 flex-1 basis-60">
                            <h2 className="font-title text-xl font-bold wrap-anywhere">
                                {learner.active
                                    ? houseNow
                                        ? `Schulhaus ${houseNow.school_house_name}`.replace(
                                              /^Schulhaus (?=Schulhaus)/,
                                              '',
                                          )
                                        : showHouses
                                          ? 'Zurzeit kein Schulhaus erfasst'
                                          : 'Aktueller Stand'
                                    : 'Ausgetreten'}
                            </h2>
                            <p className="text-muted-foreground">
                                {learner.active
                                    ? facts.join(' · ') || 'Noch keine Stufe'
                                    : 'Die Schullaufbahn ist abgeschlossen.'}
                            </p>
                        </div>
                        {dossierLink || canWrite ? (
                            <ButtonRow className="max-sm:w-full max-sm:flex-col sm:w-fit">
                                {dossierLink}
                                {canWrite ? (
                                    <Button
                                        variant="outline"
                                        onClick={openPerson}
                                    >
                                        <Pencil
                                            className="size-4"
                                            aria-hidden
                                        />
                                        Personalien bearbeiten
                                    </Button>
                                ) : null}
                            </ButtonRow>
                        ) : null}
                    </Card>
                    <section
                        aria-labelledby="laufbahn-titel"
                        className="flex flex-col gap-4"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2
                                id="laufbahn-titel"
                                className="font-title text-2xl font-bold"
                            >
                                Schullaufbahn
                            </h2>
                            {house_choices !== null || canWrite ? (
                                <ButtonRow className="max-sm:w-full max-sm:flex-col sm:w-fit">
                                    {house_choices !== null ? (
                                        <Button
                                            variant="outline"
                                            onClick={() => setHouse('new')}
                                        >
                                            <House
                                                className="size-4"
                                                aria-hidden
                                            />
                                            Schulhaus zuordnen
                                        </Button>
                                    ) : null}
                                    {canWrite ? (
                                        <Button onClick={openNew}>
                                            <Plus
                                                className="size-4"
                                                aria-hidden
                                            />
                                            Ereignis erfassen
                                        </Button>
                                    ) : null}
                                </ButtonRow>
                            ) : null}
                        </div>
                        {!sensitive ? (
                            <p className="text-sm text-muted-foreground">
                                Abteilung und Bemerkungen sehen nur Schulleitung
                                und Administration.
                            </p>
                        ) : null}
                        {house_choices !== null &&
                        class_assignments.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Ohne Eintrag gilt das Schulhaus aus dem
                                Übertritt. Fehlt es auch dort, sehen alle
                                Schulleitungen die Person.
                            </p>
                        ) : null}
                        {events.length + class_assignments.length === 0 ? (
                            <div className="rounded-xl border border-border bg-card text-card-foreground shadow-card">
                                <CareerEmpty
                                    icon={GraduationCap}
                                    tone="sky"
                                    title="Noch keine Ereignisse"
                                    text="Die Schullaufbahn beginnt mit dem Eintritt."
                                />
                            </div>
                        ) : (
                            <CareerTimeline
                                rows={careerRows(events, class_assignments)}
                                today={today}
                                active={learner.active}
                                showHouses={showHouses}
                                onEdit={canWrite ? openEdit : null}
                                onDelete={canDelete ? setDeleting : null}
                                onCorrect={
                                    house_choices !== null ? setHouse : null
                                }
                            />
                        )}
                    </section>
                </>
            )}
            {measures ? (
                <CareerMeasures
                    base={base}
                    measures={measures}
                    canWrite={canWriteMeasures}
                    today={today}
                    number={number(showHouses ? 3 : 2)}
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
                    number={number(sections + 1)}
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
                    number={number(sections + (subject_access ? 2 : 1))}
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
