import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Avatar,
    Badge,
    Button,
    EmptyState,
    IconButton,
    NativeSelect,
} from '@eduksx/ui';
import {
    ImageIcon,
    Pencil,
    Plus,
    School as SchoolIcon,
} from '@eduksx/ui/lucide';
import { TextButton, useStil } from '@eduksx/ui/experimental';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import {
    AgreementCard,
    AgreementPanel,
    agreementNeedsAction,
    type Agreement,
} from '@/components/agreement-actions';
import {
    useClassSheet,
    useSchoolSheet,
    type Klass,
    type Round,
    type School,
    type SchoolClasses,
} from '@/components/municipality-classes';
import {
    MunicipalityBandActions,
    MunicipalityClassic,
} from '@/components/municipality-classic';
import {
    formValues,
    useMunicipalitySheet,
    type Municipality,
} from '@/components/municipality-details';
import {
    IdentOrganizationCard,
    type IdentOrganizationState,
} from '@/components/ident-organization';
import { LogoFields, type Logos } from '@/components/logo-fields';
import { OwnPictureSheet } from '@/components/own-picture-sheet';
import {
    fullName,
    useHeadSheet,
    useTeacherSheet,
    type Head as SchoolHead,
    type People,
    type Teacher,
} from '@/components/municipality-people';
import { MunicipalityStaff } from '@/components/municipality-staff';
import { MunicipalityStudents } from '@/components/municipality-students';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import type { ListRights } from '@/components/person-list-parts';
import { PictureHero } from '@/components/picture-hero';
import { ActionMenu, SchoolCard, menuItem } from '@/components/school-card';
import AdminLayout from '@/layouts/admin-layout';
import type { SharedProps } from '@/types/shared';

type Confirm = {
    title: string;
    description: string;
    label: string;
    /** Vorgabe: rot, weil etwas gelöscht oder gesperrt wird */
    tone?: 'default';
    run: () => void;
};

const TABS = [
    'schulhaeuser',
    'lernende',
    'personal',
    'kontakte',
    'vereinbarung',
];

/**
 * Schulgemeinde als Dossier (#44, #158, #581, #585, #596): Kopf mit Bild, darunter die Schulhäuser mit ihren 6. Klassen
 * und Klassenlehrpersonen, Kontakte und Vereinbarung. Fehlendes steht dort, wo es sich ergänzen lässt; bearbeitet wird
 * in eigenen Fenstern. Archivieren, Löschen und Importprofil im Kontextmenü.
 */
export default function SchoolShow({
    municipality,
    image_url: imageUrl,
    logos,
    has_signature: signed,
    show_details: showDetails,
    ident_organization: identOrganization,
    agreement,
    school_classes: { schools, rounds },
    people,
    lists,
    can_release,
}: {
    municipality: Municipality;
    image_url: string | null;
    logos: Logos;
    /** eigene Mail-Signatur, gepflegt von der Schulgemeinde */
    has_signature: boolean;
    agreement: Agreement;
    /** «Weitere Angaben» (Administration › Einstellungen › Primarschulgemeinden, Vorgabe aus) */
    show_details: boolean;
    /** Organisation in EduKSX-Ident (#1045); null ohne Zugänge über EduKSX-Ident */
    ident_organization: IdentOrganizationState | null;
    school_classes: SchoolClasses;
    /** je Einschulung; null ohne das Recht, Einladungen zu versenden */
    people: Record<string, People> | null;
    /** Rechte an den Registern «Lernende» und «Personal» (#1029) */
    lists: ListRights;
    /** Freigaben geschützter Angaben in den Listen der Gemeinde (#1031) */
    can_release: boolean;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string | undefined> }
    >().props;
    const base = `/verwaltung/schulen/${municipality.id}`;
    const { archived } = municipality;
    const classic = useStil() === 'klassisch';
    const [tab, selectTab] = usePageTab(
        // ohne offene Einschulung oder ohne Recht fehlen die Listen
        TABS.filter(
            (id) =>
                (id !== 'lernende' || (lists.students && rounds.length > 0)) &&
                (id !== 'personal' || (lists.staff && rounds.length > 0)),
        ),
    );
    const [roundId, setRoundId] = useState(rounds[0]?.id ?? '');
    const [confirm, setConfirm] = useState<Confirm | null>(null);
    const [imageOpen, setImageOpen] = useState(false);
    const [archiveError, setArchiveError] = useState<string | null>(null);
    // jede weitere Aktion löst die Meldung zum Archivieren ab
    useEffect(() => router.on('start', () => setArchiveError(null)), []);
    const round = rounds.find((r) => r.id === roundId) ?? rounds[0] ?? null;
    const listProps = (current: Round) => ({
        base,
        rounds,
        round: current,
        onRound: setRoundId,
        rights: lists,
    });
    const own = round === null ? null : (people?.[round.id] ?? null);
    const teachers = own?.teachers ?? null;
    const heads = own?.heads ?? null;
    const unassigned =
        teachers?.filter((t) => t.class_ids.length === 0).length ?? 0;

    const details = useMunicipalitySheet({ base, municipality, showDetails });
    const schoolSheet = useSchoolSheet(base);
    const classSheet = useClassSheet({ base, round, schools });
    const teacherSheet = useTeacherSheet({
        base,
        round,
        teachers: teachers ?? [],
    });
    const headSheet = useHeadSheet({ base, round, schools });

    const remove = (title: string, description: string, url: string) =>
        setConfirm({
            title,
            description,
            label: 'Löschen',
            run: () => router.delete(url, { preserveScroll: true }),
        });
    const deleteSchool = (s: School) =>
        remove(
            'Schulhaus löschen?',
            `${s.name} wird gelöscht.`,
            `${base}/schulhaeuser/${s.id}`,
        );
    const deleteClass = (c: Klass) =>
        remove(
            'Klasse löschen?',
            `Die Klasse ${c.name} (${c.school}) wird gelöscht.`,
            `${base}/klassen/${c.id}`,
        );
    const deleteTeacher = (t: Teacher) =>
        remove(
            'Klassenlehrperson löschen?',
            `${fullName(t)} wird gelöscht.`,
            `${base}/lehrpersonen/${t.id}`,
        );
    const deleteHead = (h: SchoolHead) =>
        remove(
            'Schulleitung löschen?',
            `${fullName(h)} (${schoolName(h.school_id)}) wird gelöscht.`,
            `${base}/schulleitungen/${h.id}`,
        );
    const deleteMunicipality = () =>
        remove(
            'Schulgemeinde löschen?',
            `${municipality.name} wird gelöscht.`,
            base,
        );
    const setArchived = (next: boolean) =>
        router.put(
            base,
            { ...formValues(municipality), archived: next },
            {
                preserveScroll: true,
                onError: (e) =>
                    setArchiveError(
                        Object.values(e)[0] ?? 'Nicht gespeichert.',
                    ),
            },
        );
    const pageError =
        archiveError ??
        errors.municipality ??
        errors.school ??
        errors.class ??
        errors.person;
    const contactMissing = municipality.contact_email === '';
    const addressMissing =
        municipality.postal_street === '' ||
        municipality.postal_locality === '';
    const schoolsMissing =
        schools.some(
            (s) => s.postal_street === '' || s.postal_locality === '',
        ) ||
        (teachers !== null &&
            (round?.classes ?? []).some(
                (c) => !teachers.some((t) => t.class_ids.includes(c.id)),
            ));
    const schoolName = (id: string) =>
        schools.find((s) => s.id === id)?.name ?? '';

    const schoolList = (
        <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div className="flex min-w-0 flex-col gap-8">
                <section
                    aria-labelledby="schulhaeuser-titel"
                    className="flex flex-col gap-4"
                >
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2
                            id="schulhaeuser-titel"
                            className="text-2xl font-semibold"
                        >
                            Schulhäuser
                        </h2>
                        <div className="flex flex-wrap items-center gap-3">
                            {rounds.length > 1 ? (
                                <NativeSelect
                                    aria-label="Einschulung"
                                    className="w-auto"
                                    value={round?.id ?? ''}
                                    onChange={(e) => setRoundId(e.target.value)}
                                >
                                    {rounds.map((r) => (
                                        <option key={r.id} value={r.id}>
                                            {r.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            ) : round !== null ? (
                                <Badge variant="outline">{round.name}</Badge>
                            ) : null}
                            <Button
                                disabled={archived}
                                aria-label="Schulhaus hinzufügen"
                                onClick={() => schoolSheet.open('new')}
                            >
                                <Plus aria-hidden />
                                Schulhaus
                            </Button>
                        </div>
                    </div>
                    {schools.length === 0 ? (
                        <EmptyState
                            icon={<SchoolIcon />}
                            title="Noch kein Schulhaus"
                            description="Von Hand erfassen oder mit der Liste importieren. Der Import legt fehlende Schulhäuser und Klassen selbst an."
                        />
                    ) : (
                        schools.map((school, index) => (
                            <SchoolCard
                                key={school.id}
                                school={school}
                                classes={
                                    round?.classes.filter(
                                        (c) => c.school_id === school.id,
                                    ) ?? null
                                }
                                teachers={teachers}
                                archived={archived}
                                collapsible={schools.length > 1}
                                defaultOpen={schools.length < 3 || index === 0}
                                actions={{
                                    editSchool: schoolSheet.open,
                                    deleteSchool,
                                    addClass: (s) =>
                                        classSheet.open(null, s.id),
                                    editClass: (c) => classSheet.open(c),
                                    deleteClass,
                                    editTeacher: (t) => teacherSheet.open(t),
                                    assignTeacher: (c) =>
                                        teacherSheet.open('new', c.id),
                                }}
                            />
                        ))
                    )}
                    {unassigned > 0 ? (
                        <p className="flex flex-wrap items-center gap-x-3 text-sm text-muted-foreground">
                            {unassigned === 1
                                ? '1 Lehrperson ist noch keiner Klasse zugewiesen.'
                                : `${unassigned} Lehrpersonen sind noch keiner Klasse zugewiesen.`}
                            <TextButton onClick={() => selectTab('kontakte')}>
                                Unter «Kontakte» ansehen
                            </TextButton>
                        </p>
                    ) : null}
                </section>
                {heads !== null ? (
                    <section
                        aria-labelledby="schulleitung-titel"
                        className="flex flex-col gap-3 border-t border-border pt-6"
                    >
                        <SectionHead
                            id="schulleitung-titel"
                            title="Schulleitung"
                            note="(optional)"
                            action={
                                <TextButton
                                    icon={<Plus />}
                                    disabled={archived || schools.length === 0}
                                    aria-label="Schulleitung erfassen"
                                    onClick={() => headSheet.open('new')}
                                >
                                    Erfassen
                                </TextButton>
                            }
                        />
                        {schools.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Zuerst ein Schulhaus erfassen.
                            </p>
                        ) : heads.length > 0 ? (
                            <PersonList>
                                {heads.map((h) => (
                                    <PersonRow
                                        key={h.id}
                                        name={fullName(h)}
                                        lines={[
                                            h.email,
                                            schoolName(h.school_id),
                                        ]}
                                        archived={archived}
                                        deleteBlocked={null}
                                        onEdit={() => headSheet.open(h)}
                                        onDelete={() => deleteHead(h)}
                                    />
                                ))}
                            </PersonList>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Noch keine Schulleitung erfasst.
                            </p>
                        )}
                    </section>
                ) : null}
            </div>
            <AgreementCard
                base={base}
                municipality={municipality}
                agreement={agreement}
                onDetails={() => selectTab('vereinbarung')}
            />
        </div>
    );

    const organizationCard =
        identOrganization === null ? null : (
            <IdentOrganizationCard
                base={base}
                lockVersion={municipality.lock_version}
                organization={identOrganization}
                archived={archived}
            />
        );

    const logoFields = (
        <LogoFields
            logos={logos}
            base={base}
            owner="municipality"
            signed={signed}
            editable={!archived}
        />
    );

    const contacts = (
        <div className="flex flex-col gap-8">
            <div className="grid items-start gap-6 lg:grid-cols-2">
                <DetailCard
                    id="kontakt"
                    title="Schulverwaltung"
                    archived={archived}
                    onEdit={() => details.open('kontakt')}
                    rows={[
                        [
                            'Funktions-E-Mail',
                            municipality.contact_email,
                            contactMissing,
                        ],
                        ['Telefon', municipality.contact_phone, false],
                        [
                            'E-Mail der Schulleitungen',
                            municipality.school_head_emails,
                            false,
                        ],
                    ]}
                />
                <DetailCard
                    id="anschrift"
                    title="Anschrift für Briefe"
                    archived={archived}
                    onEdit={() => details.open('anschrift')}
                    rows={[
                        [
                            'Empfänger',
                            municipality.postal_name || municipality.name,
                            false,
                        ],
                        [
                            'Strasse und Nummer',
                            municipality.postal_street,
                            municipality.postal_street === '',
                        ],
                        [
                            'PLZ und Ort',
                            municipality.postal_locality,
                            municipality.postal_locality === '',
                        ],
                    ]}
                />
                {organizationCard}
            </div>
            <section
                aria-labelledby="logos-titel"
                className="flex flex-col gap-3 border-t border-border pt-6"
            >
                <SectionHead id="logos-titel" title="Logos" action={null} />
                {logoFields}
            </section>
            {teachers !== null && round !== null ? (
                <section
                    aria-labelledby="lehrpersonen-titel"
                    className="flex flex-col gap-3 border-t border-border pt-6"
                >
                    <SectionHead
                        id="lehrpersonen-titel"
                        title="Klassenlehrpersonen"
                        note={round.name}
                        action={
                            <TextButton
                                icon={<Plus />}
                                disabled={archived}
                                aria-label="Klassenlehrperson erfassen"
                                onClick={() => teacherSheet.open('new')}
                            >
                                Erfassen
                            </TextButton>
                        }
                    />
                    {teachers.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Noch keine Klassenlehrperson erfasst.
                        </p>
                    ) : (
                        <PersonList>
                            {teachers.map((t) => (
                                <PersonRow
                                    key={t.id}
                                    name={fullName(t)}
                                    lines={[
                                        [t.email, t.phone]
                                            .filter(Boolean)
                                            .join(', '),
                                        t.class_ids.length === 0
                                            ? 'Noch keiner Klasse zugewiesen'
                                            : round.classes
                                                  .filter((c) =>
                                                      t.class_ids.includes(
                                                          c.id,
                                                      ),
                                                  )
                                                  .map(
                                                      (c) =>
                                                          `${c.name}, ${c.school}`,
                                                  )
                                                  .join('; '),
                                    ]}
                                    archived={archived}
                                    deleteBlocked={t.delete_blocked}
                                    onEdit={() => teacherSheet.open(t)}
                                    onDelete={() => deleteTeacher(t)}
                                />
                            ))}
                        </PersonList>
                    )}
                </section>
            ) : null}
        </div>
    );

    return (
        <AdminLayout>
            <Head title={municipality.name} />
            <PictureHero
                eyebrow="Primarschulgemeinde"
                title={municipality.name}
                page="municipality"
                image={imageUrl}
                back={{
                    href: '/verwaltung/schulen',
                    label: 'Alle Schulgemeinden',
                }}
                badges={
                    archived ? (
                        <Badge variant="outline">Archiviert</Badge>
                    ) : null
                }
                action={
                    classic ? undefined : (
                        <TextButton
                            icon={<Pencil />}
                            onClick={() => details.open('stammdaten')}
                        >
                            Stammdaten bearbeiten
                        </TextButton>
                    )
                }
                tools={
                    classic ? (
                        <MunicipalityBandActions
                            base={base}
                            canRelease={can_release}
                        />
                    ) : (
                        <>
                            <IconButton
                                label="Bild der Schulgemeinde ändern"
                                icon={<ImageIcon />}
                                size="icon-sm"
                                tooltipSide="bottom"
                                onClick={() => setImageOpen(true)}
                            />
                            <ActionMenu
                                label={`Weitere Aktionen für ${municipality.name}`}
                                items={[
                                    {
                                        id: 'importprofil',
                                        label: 'Importprofil',
                                        onSelect: () =>
                                            router.visit(
                                                `${base}/importprofil`,
                                            ),
                                    },
                                    ...(can_release
                                        ? [
                                              {
                                                  id: 'freigaben',
                                                  label: 'Freigaben für die Listen',
                                                  onSelect: () =>
                                                      router.visit(
                                                          `${base}/freigaben`,
                                                      ),
                                              },
                                          ]
                                        : []),
                                    {
                                        id: 'archivieren',
                                        label: archived
                                            ? 'Archivierung aufheben …'
                                            : 'Archivieren …',
                                        onSelect: () =>
                                            setConfirm(
                                                archived
                                                    ? {
                                                          title: 'Archivierung aufheben?',
                                                          description:
                                                              'Importe sind wieder möglich. Gesperrte Konten der Schulverwaltung bleiben gesperrt.',
                                                          label: 'Aufheben',
                                                          tone: 'default',
                                                          run: () =>
                                                              setArchived(
                                                                  false,
                                                              ),
                                                      }
                                                    : {
                                                          title: 'Schulgemeinde archivieren?',
                                                          description:
                                                              'Die Konten der Schulverwaltung dieser Schulgemeinde werden gesperrt, neue Importe sind nicht mehr möglich.',
                                                          label: 'Archivieren',
                                                          run: () =>
                                                              setArchived(true),
                                                      },
                                            ),
                                    },
                                    menuItem(
                                        'loeschen',
                                        'Löschen …',
                                        municipality.can_delete
                                            ? null
                                            : 'Es gibt Schulhäuser, Importe, Lieferaufträge oder Konten.',
                                        deleteMunicipality,
                                        true,
                                    ),
                                ]}
                            />
                        </>
                    )
                }
            />
            {pageError !== undefined ? (
                <Alert variant="destructive">{pageError}</Alert>
            ) : null}
            {archived ? (
                <Alert variant="info">
                    Die Schulgemeinde ist archiviert. Schulhäuser, Klassen und
                    Personen sind nur lesbar.
                </Alert>
            ) : null}
            {classic ? (
                <MunicipalityClassic
                    base={base}
                    municipality={municipality}
                    showDetails={showDetails}
                    agreement={agreement}
                    agreementError={errors.agreement}
                    logos={logoFields}
                    organization={organizationCard}
                    school_classes={{ schools, rounds }}
                    people={people}
                    lists={lists}
                    round={round}
                    onRound={setRoundId}
                    actions={{
                        editSchool: schoolSheet.open,
                        deleteSchool,
                        editClass: (r, c) => {
                            setRoundId(r.id);
                            classSheet.open(
                                c,
                                schools.length === 1 ? schools[0].id : '',
                            );
                        },
                        deleteClass,
                        editTeacher: (r, t, classId) => {
                            setRoundId(r.id);
                            teacherSheet.open(t, classId);
                        },
                        deleteTeacher,
                        editHead: (r, h) => {
                            setRoundId(r.id);
                            headSheet.open(h);
                        },
                        deleteHead,
                        deleteMunicipality,
                    }}
                />
            ) : (
                <PageTabs
                    label="Bereiche der Schulgemeinde"
                    value={tab}
                    onChange={selectTab}
                    tabs={[
                        {
                            id: 'schulhaeuser',
                            title: 'Schulhäuser & Klassen',
                            attention:
                                !archived && schoolsMissing && 'Angaben fehlen',
                            content: schoolList,
                        },
                        // Listen erst beim Öffnen laden, beim Wechsel des Registers verwerfen (#1029)
                        ...(lists.students && round !== null
                            ? [
                                  {
                                      id: 'lernende',
                                      title: 'Lernende',
                                      content: tab === 'lernende' && (
                                          <MunicipalityStudents
                                              {...listProps(round)}
                                          />
                                      ),
                                  },
                              ]
                            : []),
                        ...(lists.staff && round !== null
                            ? [
                                  {
                                      id: 'personal',
                                      title: 'Personal',
                                      content: tab === 'personal' && (
                                          <MunicipalityStaff
                                              {...listProps(round)}
                                          />
                                      ),
                                  },
                              ]
                            : []),
                        {
                            id: 'kontakte',
                            title: 'Kontakte',
                            attention:
                                !archived &&
                                (contactMissing || addressMissing) &&
                                'Angaben fehlen',
                            content: contacts,
                        },
                        {
                            id: 'vereinbarung',
                            title: 'Vereinbarung',
                            attention:
                                agreementNeedsAction(municipality, agreement) &&
                                'Versand blockiert',
                            content: (
                                <AgreementPanel
                                    base={base}
                                    municipality={municipality}
                                    agreement={agreement}
                                    error={errors.agreement}
                                    onEdit={details.open}
                                />
                            ),
                        },
                    ]}
                />
            )}

            {details.sheet}
            {schoolSheet.sheet}
            {classSheet.sheet}
            {teacherSheet.sheet}
            {headSheet.sheet}
            <OwnPictureSheet
                base={base}
                imageUrl={imageUrl}
                texts={{
                    title: 'Bild der Schulgemeinde',
                    description:
                        'Steht im Kopf dieser Seite. Ohne eigenes Bild erscheint die gezeichnete Schullandschaft.',
                    format: 'am besten im Querformat mit dem Schulhaus rechts',
                    reset: 'Standardbild verwenden',
                    fallback:
                        'Danach erscheint die gezeichnete Schullandschaft.',
                }}
                previewClass="aspect-[5/2] object-[85%_50%]"
                open={imageOpen}
                onClose={() => setImageOpen(false)}
            />
            <AlertDialog
                open={confirm !== null}
                onOpenChange={(open) => (open ? undefined : setConfirm(null))}
                title={confirm?.title ?? ''}
                description={confirm?.description ?? ''}
                confirmLabel={confirm?.label ?? ''}
                tone={confirm?.tone ?? 'destructive'}
                onConfirm={() => {
                    confirm?.run();
                    setConfirm(null);
                }}
            />
        </AdminLayout>
    );
}

function SectionHead({
    id,
    title,
    note,
    action,
}: {
    id: string;
    title: string;
    note?: string;
    action: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 id={id} className="text-xl font-semibold">
                {title}{' '}
                {note !== undefined ? (
                    <span className="text-base font-normal text-muted-foreground">
                        {note}
                    </span>
                ) : null}
            </h2>
            {action}
        </div>
    );
}

/** Angaben einer Karte zum Lesen, mit «Bearbeiten»; fehlt etwas Nötiges, steht es dort hervorgehoben. */
function DetailCard({
    id,
    title,
    rows,
    archived,
    onEdit,
}: {
    id: string;
    title: string;
    /** Bezeichnung, Wert, nötig und leer */
    rows: [string, string, boolean][];
    archived: boolean;
    onEdit: () => void;
}) {
    return (
        <section
            aria-labelledby={`${id}-titel`}
            className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5 text-card-foreground shadow-card sm:p-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id={`${id}-titel`} className="text-xl font-semibold">
                    {title}
                </h2>
                <TextButton
                    icon={<Pencil />}
                    aria-label={`${title} bearbeiten`}
                    onClick={onEdit}
                >
                    Bearbeiten
                </TextButton>
            </div>
            <dl className="flex flex-col gap-3 text-sm">
                {rows.map(([label, value, missing]) => (
                    <div key={label}>
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="text-base wrap-anywhere">
                            {missing && !archived ? (
                                <TextButton
                                    className="text-value-amber-foreground"
                                    aria-label={`${label} fehlt, ergänzen`}
                                    onClick={onEdit}
                                >
                                    Fehlt, ergänzen
                                </TextButton>
                            ) : (
                                value || '–'
                            )}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

function PersonList({ children }: { children: ReactNode }) {
    return (
        <ul className="divide-y divide-border rounded-xl border border-border bg-card px-4 text-card-foreground shadow-card sm:px-6">
            {children}
        </ul>
    );
}

function PersonRow({
    name,
    lines,
    archived,
    deleteBlocked,
    onEdit,
    onDelete,
}: {
    name: string;
    lines: string[];
    archived: boolean;
    deleteBlocked: string | null;
    onEdit: () => void;
    onDelete: () => void;
}) {
    return (
        <li className="flex items-center gap-3 py-3">
            <span aria-hidden className="contents">
                <Avatar name={name} />
            </span>
            <div className="min-w-0 flex-1">
                <p className="font-medium wrap-anywhere">{name}</p>
                {lines.map((line) => (
                    <p
                        key={line}
                        className="text-sm wrap-anywhere text-muted-foreground"
                    >
                        {line}
                    </p>
                ))}
            </div>
            {archived ? null : (
                <ActionMenu
                    label={`Aktionen für ${name}`}
                    items={[
                        menuItem('edit', 'Bearbeiten …', null, onEdit),
                        menuItem(
                            'delete',
                            'Löschen …',
                            deleteBlocked,
                            onDelete,
                            true,
                        ),
                    ]}
                />
            )}
        </li>
    );
}
