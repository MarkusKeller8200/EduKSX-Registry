import { Link, useForm } from '@inertiajs/react';
import {
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    TableCell,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import { TextButton } from '@eduksx/ui/experimental';
import { useState, type ReactNode } from 'react';
import {
    AgreementClassic,
    agreementNeedsAction,
    type Agreement,
} from '@/components/agreement-actions';
import { ClassicTable, ACTIONS_WIDTH } from '@/components/classic-table';
import { SheetError } from '@/components/edit-sheet';
import { MissingPoints } from '@/components/missing-points';
import { MunicipalityStaff } from '@/components/municipality-staff';
import { MunicipalityStudents } from '@/components/municipality-students';
import type { ListRights } from '@/components/person-list-parts';
import type {
    Klass,
    Round,
    School,
    SchoolClasses,
} from '@/components/municipality-classes';
import {
    MunicipalityFields,
    formValues,
    type DetailSection,
    type Municipality,
} from '@/components/municipality-details';
import {
    fullName,
    type Head,
    type People,
    type Teacher,
} from '@/components/municipality-people';
import { PageSection } from '@/components/page-layout';
import { RowActions } from '@/components/row-actions';
import { SaveButton } from '@/components/save-button';
import { useSectionJump } from '@/hooks/use-section-jump';

export type MunicipalityActions = {
    editSchool: (school: School | 'new') => void;
    deleteSchool: (school: School) => void;
    editClass: (round: Round, klass: Klass | null) => void;
    deleteClass: (klass: Klass) => void;
    editTeacher: (
        round: Round,
        teacher: Teacher | 'new',
        classId?: string,
    ) => void;
    deleteTeacher: (teacher: Teacher) => void;
    editHead: (round: Round, head: Head | 'new') => void;
    deleteHead: (head: Head) => void;
    deleteMunicipality: () => void;
};

/** Zum Abschnitt springen und das erste Feld wählen, das leer ist */
function openSection(section: DetailSection) {
    const target = document.getElementById(section);
    target?.scrollIntoView();
    const inputs = [...(target?.querySelectorAll('input') ?? [])];
    (inputs.find((i) => i.value === '') ?? inputs[0])?.focus({
        preventScroll: true,
    });
}

/**
 * Schulgemeinde im Stil «Klassisch»: die ursprüngliche Seite mit Feldern zum direkten Ausfüllen und Tabellen, alles
 * untereinander. Schulhäuser, Klassen und Personen öffnen dieselben Detailansichten wie in den anderen Stilen.
 */
export function MunicipalityClassic({
    base,
    municipality,
    showDetails,
    agreement,
    agreementError,
    logos,
    organization,
    school_classes: { schools, rounds },
    people,
    lists,
    round: listRound,
    onRound,
    actions,
}: {
    base: string;
    municipality: Municipality;
    showDetails: boolean;
    agreement: Agreement;
    agreementError?: string;
    /** Logos der Schulgemeinde (#812), für sich gespeichert */
    logos: ReactNode;
    /** Organisation in EduKSX-Ident (#1045), null ohne diese Zugänge */
    organization: ReactNode;
    school_classes: SchoolClasses;
    people: Record<string, People> | null;
    /** Listen «Lernende» und «Personal» (#1029) mit der gewählten Einschulung */
    lists: ListRights;
    round: Round | null;
    onRound: (id: string) => void;
    actions: MunicipalityActions;
}) {
    const { archived } = municipality;
    const [confirmArchive, setConfirmArchive] = useState(false);
    const form = useForm(formValues(municipality));
    useSectionJump({
        schulhaeuser: 'schulhaeuser',
        lernende: 'lernende',
        personal: 'personal',
        kontakte: 'kontakt',
        vereinbarung: 'vereinbarung',
    });
    // Danach gilt der gespeicherte Stand: Speichern ist wieder inaktiv, und die neue lock_version zählt (#596)
    const save = () =>
        form.put(base, {
            preserveScroll: true,
            onSuccess: (page) => {
                const values = formValues(
                    (page.props as unknown as { municipality: Municipality })
                        .municipality,
                );
                form.setDefaults(values);
                form.setData(values);
            },
        });
    const fields = (section: DetailSection) => (
        <MunicipalityFields
            section={section}
            form={form}
            municipality={municipality}
            showDetails={showDetails}
        />
    );

    /** Klassen eines Schulhauses; bei mehreren Einschulungen mit deren Namen */
    const classesOf = (school: string) =>
        rounds
            .map((round) => ({
                name: round.name,
                classes: round.classes
                    .filter((c) => c.school_id === school)
                    .map((c) => c.name)
                    .join(', '),
            }))
            .filter((round) => round.classes !== '')
            .map((round) =>
                rounds.length > 1
                    ? `${round.classes} (${round.name})`
                    : round.classes,
            )
            .join('; ') || 'keine';
    const withoutAddress = schools.filter(
        (s) => s.postal_street === '' || s.postal_locality === '',
    ).length;
    const withoutTeacher = rounds.reduce(
        (sum, round) =>
            sum +
            (people?.[round.id] === undefined
                ? 0
                : round.classes.filter(
                      (c) =>
                          !people[round.id].teachers.some((t) =>
                              t.class_ids.includes(c.id),
                          ),
                  ).length),
        0,
    );
    const points = archived
        ? []
        : [
              municipality.contact_email === '' && {
                  text: 'Funktions-E-Mail der Schulverwaltung',
                  target: 'kontakt',
              },
              (municipality.postal_street === '' ||
                  municipality.postal_locality === '') && {
                  text: 'Anschrift für Briefe',
                  target: 'anschrift',
              },
              agreementNeedsAction(municipality, agreement) && {
                  text: 'Vereinbarung: Versand blockiert',
                  target: 'vereinbarung',
              },
              withoutAddress > 0 && {
                  text:
                      withoutAddress === 1
                          ? 'Anschrift von 1 Schulhaus'
                          : `Anschrift von ${withoutAddress} Schulhäusern`,
                  target: 'schulhaeuser',
              },
              withoutTeacher > 0 && {
                  text:
                      withoutTeacher === 1
                          ? 'Klassenlehrperson für 1 Klasse'
                          : `Klassenlehrperson für ${withoutTeacher} Klassen`,
                  target: 'klassen',
              },
          ].filter((p) => p !== false);

    return (
        <>
            <MissingPoints points={points} />
            <form
                className="flex flex-col gap-6"
                noValidate
                onSubmit={(e) => {
                    e.preventDefault();
                    // Archivieren sperrt Konten, Aufheben entsperrt sie nicht: zuerst nachfragen
                    if (form.data.archived !== archived) {
                        setConfirmArchive(true);
                        return;
                    }
                    save();
                }}
            >
                <PageSection
                    number={1}
                    id="stammdaten"
                    title="Schulgemeinde"
                    description="Name, Domains und Stand der Schulgemeinde."
                    columns={1}
                >
                    {fields('stammdaten')}
                    <Checkbox
                        label="Archiviert"
                        hint="Keine neuen Importe; die Konten der Schulverwaltung dieser Schulgemeinde werden beim Archivieren gesperrt."
                        checked={form.data.archived}
                        onChange={(e) =>
                            form.setData('archived', e.target.checked)
                        }
                    />
                </PageSection>
                <PageSection
                    number={2}
                    id="kontakt"
                    title="Kontakt"
                    description="Nur Funktionsadresse und Funktionsnummer, keine persönlichen Angaben."
                    columns={1}
                >
                    {fields('kontakt')}
                </PageSection>
                <PageSection
                    number={3}
                    id="anschrift"
                    title="Anschrift für Briefe"
                    description="Empfänger und Adresse der Schulverwaltung, für Briefe aus Vorlagen. Keine Namen von Personen."
                    columns={1}
                >
                    {fields('anschrift')}
                </PageSection>
                <PageSection
                    number={4}
                    id="vereinbarung"
                    title="Vereinbarung"
                    description="Als PDF aus der Vorlage erzeugen, unterschreiben lassen und danach Datum und Ablageort eintragen. Kein Upload."
                    columns={1}
                >
                    <AgreementClassic
                        base={base}
                        municipality={municipality}
                        agreement={agreement}
                        unsaved={form.isDirty}
                        error={agreementError}
                        onEdit={openSection}
                    />
                    {fields('vereinbarung')}
                </PageSection>
                {/* ohne eigenes Feld, z. B. eine Änderung durch eine andere Person */}
                <SheetError
                    errors={form.errors}
                    fields={Object.keys(form.data).filter(
                        (key) =>
                            !['archived', 'lock_version'].includes(key) &&
                            (showDetails ||
                                !['platform_id', 'sort_order'].includes(key)),
                    )}
                />
                <div className="flex justify-end">
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                    />
                </div>
            </form>

            <PageSection number={5} id="logos" title="Logos" columns={1}>
                {logos}
            </PageSection>
            {organization}

            <PageSection
                number={6}
                id="schulhaeuser"
                className="border-t pt-6"
                title="Schulhäuser und 6. Klassen"
                panel={false}
                description={
                    <p>
                        Von Hand erfassen oder mit der Liste importieren. Der
                        Import legt fehlende Schulhäuser und Klassen selbst an.
                        Er erkennt sie am Namen, darum hier gleich schreiben wie
                        in der Liste.
                    </p>
                }
            >
                <ClassicTable
                    title="Schulhäuser"
                    empty="Noch kein Schulhaus erfasst."
                    actions={
                        <NewButton
                            label="Neues Schulhaus …"
                            disabled={archived}
                            onClick={() => actions.editSchool('new')}
                        />
                    }
                    columns={COLUMNS('Schulhaus', 'Anschrift', 'Klassen')}
                >
                    {schools.map((s) => (
                        <TableRow key={s.id}>
                            <TableCell className="font-medium">
                                {s.name}
                            </TableCell>
                            <TableCell>
                                {[s.postal_street, s.postal_locality]
                                    .filter(Boolean)
                                    .map((line) => (
                                        <span key={line} className="block">
                                            {line}
                                        </span>
                                    ))}
                                {s.postal_street === '' ||
                                s.postal_locality === '' ? (
                                    <TextButton
                                        disabled={archived}
                                        className="text-value-amber-foreground"
                                        aria-label={`Anschrift ergänzen, ${s.name}`}
                                        onClick={() => actions.editSchool(s)}
                                    >
                                        Fehlt, ergänzen
                                    </TextButton>
                                ) : null}
                            </TableCell>
                            <TableCell>{classesOf(s.id)}</TableCell>
                            <TableCell>
                                <RowActions
                                    id={s.id}
                                    name={s.name}
                                    disabled={archived}
                                    deleteBlocked={s.delete_blocked}
                                    onEdit={() => actions.editSchool(s)}
                                    onDelete={() => actions.deleteSchool(s)}
                                />
                            </TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
                {rounds.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Klassen gehören zu einer Einschulung. Sie lassen sich
                        erfassen, sobald eine angelegt ist.
                    </p>
                ) : null}
                <div id="klassen" className="flex scroll-mt-20 flex-col gap-4">
                    {rounds.map((round) => (
                        <RoundTables
                            key={round.id}
                            round={round}
                            schools={schools}
                            people={people?.[round.id] ?? null}
                            archived={archived}
                            actions={actions}
                        />
                    ))}
                </div>
            </PageSection>

            {/* Listen erst auf Knopfdruck, damit die Seite keine Personendaten lädt, die niemand braucht (#1029) */}
            {lists.students && listRound !== null ? (
                <ListSection id="lernende" number={7} title="Lernende">
                    <MunicipalityStudents
                        base={base}
                        rounds={rounds}
                        round={listRound}
                        onRound={onRound}
                        rights={lists}
                    />
                </ListSection>
            ) : null}
            {lists.staff && listRound !== null ? (
                <ListSection
                    id="personal"
                    number={lists.students ? 8 : 7}
                    title="Personal"
                >
                    <MunicipalityStaff
                        base={base}
                        rounds={rounds}
                        round={listRound}
                        onRound={onRound}
                        rights={lists}
                    />
                </ListSection>
            ) : null}

            <PageSection
                number={
                    7 +
                    (listRound === null
                        ? 0
                        : Number(lists.students) + Number(lists.staff))
                }
                id="loeschen"
                title="Löschen"
                description={
                    municipality.can_delete
                        ? 'Möglich, weil die Schulgemeinde keine Schulhäuser und keine Importe hat.'
                        : `Nicht möglich, weil die Schulgemeinde Schulhäuser, Importe, Lieferaufträge oder Konten hat.${archived ? '' : ' Sie lässt sich oben archivieren.'}`
                }
                panel={false}
            >
                <div>
                    <Button
                        variant="destructive"
                        disabled={!municipality.can_delete}
                        onClick={actions.deleteMunicipality}
                    >
                        Schulgemeinde löschen …
                    </Button>
                </div>
            </PageSection>
            <AlertDialog
                open={confirmArchive}
                onOpenChange={setConfirmArchive}
                title={
                    archived
                        ? 'Archivierung aufheben?'
                        : 'Schulgemeinde archivieren?'
                }
                description={`${archived ? 'Importe sind wieder möglich. Gesperrte Konten der Schulverwaltung bleiben gesperrt.' : 'Die Konten der Schulverwaltung dieser Schulgemeinde werden gesperrt, neue Importe sind nicht mehr möglich.'} Die übrigen Änderungen werden mitgespeichert.`}
                confirmLabel={archived ? 'Aufheben' : 'Archivieren'}
                tone={archived ? 'default' : 'destructive'}
                onConfirm={() => {
                    setConfirmArchive(false);
                    save();
                }}
            />
        </>
    );
}

const LIST_TEXT = {
    lernende:
        'Alle Lernenden dieser Schulgemeinde als Tabelle, mit weiteren Feldern unter «Spalten».',
    personal:
        'Klassenlehrpersonen, Schulleitungen und Schulverwaltung dieser Schulgemeinde als Tabelle.',
};

function ListSection({
    id,
    number,
    title,
    children,
}: {
    id: keyof typeof LIST_TEXT;
    number: number;
    title: string;
    children: ReactNode;
}) {
    // ein Link auf das Register öffnet die Liste gleich
    const [open, setOpen] = useState(
        () => new URLSearchParams(window.location.search).get('reiter') === id,
    );

    return (
        <PageSection
            number={number}
            id={id}
            title={title}
            description={LIST_TEXT[id]}
            panel={false}
        >
            <div>
                <Button
                    variant="outline"
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                >
                    {open ? `${title} schliessen` : `${title} öffnen`}
                </Button>
            </div>
            {open ? children : null}
        </PageSection>
    );
}

/** Gleiche Spaltenbreiten in allen Tabellen der Seite, damit sie untereinander fluchten */
const COLUMNS = (first: string, second: string, third: string) => [
    { label: first },
    { label: second },
    { label: third },
    { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
];

function NewButton({
    label,
    context,
    disabled,
    reason,
    onClick,
}: {
    label: string;
    /** für Bildschirmleser, z. B. die Einschulung */
    context?: string;
    disabled: boolean;
    reason?: string;
    onClick: () => void;
}) {
    return (
        <div className="flex flex-wrap items-center justify-end gap-3">
            {reason ? (
                <span className="text-sm text-muted-foreground">{reason}</span>
            ) : null}
            <Button
                variant="outline"
                // gleich breit wie die zwei Knöpfe der Zeilen darunter
                className="w-[19.5rem] max-w-full"
                disabled={disabled}
                aria-label={
                    context
                        ? `${label.replace(' …', '')}, ${context}`
                        : undefined
                }
                onClick={onClick}
            >
                {label}
            </Button>
        </div>
    );
}

function RoundTables({
    round,
    schools,
    people,
    archived,
    actions,
}: {
    round: Round;
    schools: School[];
    /** null ohne das Recht, Einladungen zu versenden (Auflage 1596) */
    people: People | null;
    archived: boolean;
    actions: MunicipalityActions;
}) {
    const needsSchool =
        schools.length === 0 ? 'Zuerst ein Schulhaus erfassen.' : undefined;
    const schoolName = (id: string) =>
        schools.find((s) => s.id === id)?.name ?? '';
    const teachersOf = (klass: Klass) =>
        people?.teachers.filter((t) => t.class_ids.includes(klass.id)) ?? [];

    return (
        <>
            <ClassicTable
                title="6. Klassen"
                note={round.name}
                empty="Noch keine 6. Klasse erfasst."
                actions={
                    <NewButton
                        label="Neue 6. Klasse …"
                        context={round.name}
                        disabled={archived || schools.length === 0}
                        reason={needsSchool}
                        onClick={() => actions.editClass(round, null)}
                    />
                }
                columns={COLUMNS('Klasse', 'Schulhaus', 'Klassenlehrperson')}
            >
                {round.classes.map((c) => (
                    <TableRow key={c.id}>
                        <TableCell className="font-medium">{c.name}</TableCell>
                        <TableCell>{c.school}</TableCell>
                        <TableCell>
                            {people === null ? (
                                '–'
                            ) : (
                                <>
                                    {teachersOf(c).map((t) => (
                                        <span key={t.id} className="block">
                                            {fullName(t)}
                                        </span>
                                    ))}
                                    <TextButton
                                        disabled={archived}
                                        className={
                                            teachersOf(c).length === 0
                                                ? 'text-value-amber-foreground'
                                                : undefined
                                        }
                                        aria-label={
                                            teachersOf(c).length === 0
                                                ? `Lehrperson zuweisen, Klasse ${c.name}`
                                                : `Weitere Lehrperson zuweisen, Klasse ${c.name}`
                                        }
                                        onClick={() =>
                                            actions.editTeacher(
                                                round,
                                                'new',
                                                c.id,
                                            )
                                        }
                                    >
                                        {teachersOf(c).length === 0
                                            ? 'Fehlt, zuweisen'
                                            : 'Weitere zuweisen'}
                                    </TextButton>
                                </>
                            )}
                        </TableCell>
                        <TableCell>
                            <RowActions
                                id={c.id}
                                name={`Klasse ${c.name}, ${c.school}`}
                                disabled={archived}
                                editBlocked={c.edit_blocked}
                                deleteBlocked={c.delete_blocked}
                                onEdit={() => actions.editClass(round, c)}
                                onDelete={() => actions.deleteClass(c)}
                            />
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
            {people === null ? null : (
                <>
                    <ClassicTable
                        title="Klassenlehrpersonen"
                        note={round.name}
                        empty="Noch keine Klassenlehrperson erfasst."
                        actions={
                            <NewButton
                                label="Neue Klassenlehrperson …"
                                context={round.name}
                                disabled={archived}
                                onClick={() =>
                                    actions.editTeacher(round, 'new')
                                }
                            />
                        }
                        columns={COLUMNS('Name', 'Kontakt', 'Klassen')}
                    >
                        {people.teachers.map((t) => (
                            <TableRow key={t.id}>
                                <TableCell className="font-medium">
                                    {fullName(t)}
                                </TableCell>
                                <TableCell>
                                    <Lines lines={[t.email, t.phone]} />
                                </TableCell>
                                <TableCell>
                                    {t.class_ids.length === 0 ? (
                                        <Badge variant="warning">keine</Badge>
                                    ) : (
                                        <Lines
                                            lines={round.classes
                                                .filter((c) =>
                                                    t.class_ids.includes(c.id),
                                                )
                                                .map(
                                                    (c) =>
                                                        `${c.name}, ${c.school}`,
                                                )}
                                        />
                                    )}
                                </TableCell>
                                <TableCell>
                                    <RowActions
                                        id={t.id}
                                        name={fullName(t)}
                                        disabled={archived}
                                        deleteBlocked={t.delete_blocked}
                                        onEdit={() =>
                                            actions.editTeacher(round, t)
                                        }
                                        onDelete={() =>
                                            actions.deleteTeacher(t)
                                        }
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </ClassicTable>
                    <ClassicTable
                        title="Schulleitungen"
                        note={`freiwillig, ${round.name}`}
                        empty="Noch keine Schulleitung erfasst."
                        actions={
                            <NewButton
                                label="Neue Schulleitung …"
                                context={round.name}
                                disabled={archived || schools.length === 0}
                                reason={needsSchool}
                                onClick={() => actions.editHead(round, 'new')}
                            />
                        }
                        columns={COLUMNS('Name', 'E-Mail', 'Schulhaus')}
                    >
                        {people.heads.map((h) => (
                            <TableRow key={h.id}>
                                <TableCell className="font-medium">
                                    {fullName(h)}
                                </TableCell>
                                <TableCell>{h.email}</TableCell>
                                <TableCell>{schoolName(h.school_id)}</TableCell>
                                <TableCell>
                                    <RowActions
                                        id={h.id}
                                        name={`${fullName(h)}, ${schoolName(h.school_id)}`}
                                        disabled={archived}
                                        deleteBlocked={null}
                                        onEdit={() =>
                                            actions.editHead(round, h)
                                        }
                                        onDelete={() => actions.deleteHead(h)}
                                    />
                                </TableCell>
                            </TableRow>
                        ))}
                    </ClassicTable>
                </>
            )}
        </>
    );
}

function Lines({ lines }: { lines: (string | null)[] }) {
    return (
        <>
            {lines.filter(Boolean).map((line) => (
                <span key={line} className="block">
                    {line}
                </span>
            ))}
        </>
    );
}

/** Knöpfe im Kopfband der Schulgemeinde; `ClassicBand` stellt sie gleich gross nebeneinander. */
export function MunicipalityBandActions({
    base,
    canRelease,
}: {
    base: string;
    canRelease: boolean;
}) {
    return (
        <>
            <a
                href="#schulhaeuser"
                className={buttonClasses({ variant: 'outline' })}
            >
                Schulhäuser und Klassen
            </a>
            <Link
                href={`${base}/importprofil`}
                className={buttonClasses({ variant: 'outline' })}
            >
                Importprofil
            </Link>
            {canRelease ? (
                <Link
                    href={`${base}/freigaben`}
                    className={buttonClasses({ variant: 'outline' })}
                >
                    Freigaben für die Listen
                </Link>
            ) : null}
        </>
    );
}
