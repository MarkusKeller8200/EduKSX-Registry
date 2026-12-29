import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    buttonClasses,
    Card,
    Checkbox,
    cn,
    Dialog,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { Check, GraduationCap, TriangleAlert, Users } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ICON_TONES, IconCard, type IconTone } from '@/components/icon-card';
import { PageSection } from '@/components/page-layout';
import { PrimaryBand } from '@/components/primary-band';
import { ReimportButton, StatusRow } from '@/components/primary-delivery';
import { PrimaryStudentsTable } from '@/components/primary-students-table';
import { SaveButton } from '@/components/save-button';
import PrimaryLayout from '@/layouts/primary-layout';
import { FOCUS_RING } from '@/lib/focus';
import { hasChanges } from '@/lib/form-changes';
import type { PrimaryDeliveryState } from '@/lib/primary-delivery';
import {
    classLabel,
    inView,
    isFiltered,
    NO_FILTER,
    type BistaField,
    type PrimaryStudent,
    type DetailsFilter,
    type StudentFilter,
    type StudentView,
} from '@/lib/primary-students';
import type { SharedProps } from '@/types/shared';
import { formatDate } from '@/types/shared';

type Props = {
    round: { id: string; name: string };
    municipality: string;
    delivery: {
        state: PrimaryDeliveryState;
        due_on: string;
        delivered_on: string | null;
        completed_on: string | null;
        expired: boolean;
        bista_incomplete: number;
        can_complete: boolean;
        editable: boolean;
        schools_without_head: string[];
    };
    students: PrimaryStudent[];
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

/** Vorgewählter Filter: `?angaben=offen` von der Statistik, `?fehlend=1` von der Übersicht */
function detailsFilter(wanted: URLSearchParams): DetailsFilter {
    const value = wanted.get('angaben');

    return value === 'offen' || value === 'vollstaendig'
        ? value
        : wanted.has('fehlend')
          ? 'offen'
          : '';
}

/**
 * «Lernende prüfen» (#159 Teil B, #904), früher «Kinder prüfen»: Stand der Lieferung, Kennzahlen als Filter und Tabelle; in
 * «Klassisch» die bisherigen nummerierten Abschnitte mit denselben Funktionen. Lernende «ohne Klasse» einer Klasse zuteilen
 * (Mehrfachauswahl), fehlende BISTA-Angaben nachtragen (nur leere Felder, vorhandene Werte werden nie angezeigt) und
 * die Lieferung abschliessen. Abschliessen geht erst, wenn kein eintretendes Kind BISTA-Lücken hat. Vor dem Abschluss
 * auch von Hand erfassen und bearbeiten (#180, eigene Seite je Kind).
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
    const { errors } = usePage<SharedProps>().props as unknown as {
        errors: Record<string, string | undefined>;
    };
    const base = `/primar/einschulungen/${round.id}`;
    const unassigned = students.filter((s) => s.class_id === null);
    const [selected, setSelected] = useState<string[]>([]);
    const [assigning, setAssigning] = useState(false);
    const [editing, setEditing] = useState<PrimaryStudent | null>(null);
    const [completing, setCompleting] = useState(false);
    const classic = useStil() === 'klassisch';
    const { url } = usePage();
    const [filter, setFilter] = useState<StudentFilter>(() => {
        // «Fehlende Angaben prüfen» auf der Übersicht, Klasse aus «Schulhäuser und Klassen»
        const wanted = new URLSearchParams(url.split('?')[1]?.split('#')[0]);
        const klass = classes.find((c) => c.id === wanted.get('klasse'));

        return {
            ...NO_FILTER,
            details: detailsFilter(wanted),
            className: klass ? classLabel(klass.school, klass.name) : '',
        };
    });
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

    const openBista = (student: PrimaryStudent) => {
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

    const buttons = (
        <>
            {delivery.editable ? (
                <Link
                    href={`${base}/kinder/neu`}
                    className={buttonClasses({
                        variant: open ? 'outline' : 'default',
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
                    className={buttonClasses({ variant: 'outline' })}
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
    );

    const headless = open && delivery.schools_without_head.length > 0;
    const status = deliveryStatus(delivery, open);
    const notices = (
        <>
            {headless ? (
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
        </>
    );

    const withoutClass = (
        <PageSection
            id="ohne"
            number={classic ? 1 : undefined}
            title={`Lernende ohne Klasse (${unassigned.length})`}
            description={
                unassigned.length > 0 && delivery.editable ? (
                    <p>
                        Wählen Sie Lernende und teilen Sie sie einer Klasse zu.
                        Die Sekundarschule kann die Klassen erst prüfen, wenn
                        niemand mehr ohne Klasse ist.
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
    );

    const table = (
        <PrimaryStudentsTable
            students={students}
            labels={labels}
            filter={filter}
            onFilter={setFilter}
            viewSelect={classic}
            actions={
                delivery.editable
                    ? (s) => (
                          <div className="grid w-60 grid-cols-2 gap-2">
                              <Link
                                  href={`${base}/kinder/${s.id}`}
                                  className={buttonClasses({
                                      variant: 'outline',
                                  })}
                                  aria-label={`Bearbeiten: ${s.family_name} ${s.given_name}`}
                              >
                                  Bearbeiten
                              </Link>
                              {s.missing.length > 0 ? (
                                  <Button
                                      variant="outline"
                                      onClick={() => openBista(s)}
                                      aria-label={`BISTA-Angaben nachtragen: ${s.family_name} ${s.given_name}`}
                                  >
                                      Nachtragen …
                                  </Button>
                              ) : null}
                          </div>
                      )
                    : undefined
            }
        />
    );

    const closing = open ? (
        <PageSection
            id="abschliessen"
            number={classic ? 3 : undefined}
            title="Lieferung abschliessen"
            description={
                <p>
                    Mit dem Abschluss bestätigen Sie, dass die Liste vollständig
                    ist. Die Sekundarschule sieht den Stand. Die erfassten
                    Angaben sehen Sie danach nicht mehr.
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
                    Noch nicht möglich: zuerst die fehlenden BISTA-Angaben
                    nachtragen.
                </p>
            ) : null}
        </PageSection>
    ) : delivery.completed_on !== null && !delivery.expired ? (
        <Alert
            variant="warning"
            title="Klassenliste erneut importieren"
            action={<ReimportButton href={`${base}/liste`} name={round.name} />}
        >
            <p>
                Ein erneuter Import öffnet die Lieferung wieder. Früher erfasste
                Angaben sehen Sie dann nicht mehr. Schliessen Sie die Lieferung
                danach erneut ab.
            </p>
            <p className="mt-2">
                Zieht jemand neu zu, gibt es zwei Wege: Melden Sie die lernende
                Person der Sekundarschule telefonisch, nicht per E-Mail, oder
                importieren Sie die ergänzte Klassenliste.
            </p>
        </Alert>
    ) : null;

    return (
        <PrimaryLayout>
            <Head title="Lernende prüfen" />
            <PrimaryBand
                page="primary_students"
                title="Lernende prüfen"
                back={{ href: '/primar', label: 'Zurück zur Übersicht' }}
                round={round.name}
                municipality={municipality}
                actions={classic ? buttons : undefined}
            />
            {classic ? (
                <>
                    {status}
                    {notices}
                    {withoutClass}
                    <PageSection
                        number={2}
                        title="Lernende der Schulgemeinde"
                        columns={1}
                    >
                        {table}
                    </PageSection>
                    {closing}
                </>
            ) : (
                <>
                    <StatusRow status={status}>{buttons}</StatusRow>
                    {notices}
                    <StudentFigures
                        students={students}
                        filter={filter}
                        onFilter={setFilter}
                    />
                    {unassigned.length > 0 ? withoutClass : null}
                    <IconCard
                        icon={GraduationCap}
                        tone="violet"
                        title="Lernende der Schulgemeinde"
                    >
                        {table}
                    </IconCard>
                    {closing}
                </>
            )}

            <Dialog
                open={assigning}
                onOpenChange={(o) => setAssigning(o)}
                title="Klasse zuteilen"
                description={`${selected.length} ${selected.length === 1 ? 'lernende Person' : 'Lernende'} gewählt.`}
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
                description={`Es werden nur die fehlenden Angaben abgefragt. ${(editing?.invalid.length ?? 0) > 0 ? 'Die ungültige AHV-Nummer wird ersetzt, andere vorhandene Angaben bleiben unverändert.' : 'Vorhandene Angaben bleiben unverändert.'}`}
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
                description="Die Sekundarschule sieht, dass die Liste vollständig ist. Wenn Sie die Liste später erneut importieren, ist die Lieferung wieder offen."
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

/** Stand der Datenlieferung, getrennt von den Angaben zu den Lernenden (#904). */
function deliveryStatus(delivery: Props['delivery'], open: boolean) {
    if (delivery.expired && delivery.state !== 'completed') {
        return (
            <Alert variant="info">
                Die Frist ist abgelaufen, die Lieferung ist geschlossen. Für
                Änderungen braucht es eine neue Frist der Sekundarschule.
            </Alert>
        );
    }
    if (delivery.completed_on !== null) {
        return (
            <Alert variant="success">
                Datenlieferung am {formatDate(delivery.completed_on)}{' '}
                abgeschlossen
                {delivery.expired
                    ? '. Die Frist ist abgelaufen, für Änderungen braucht es eine neue Frist der Sekundarschule.'
                    : null}
            </Alert>
        );
    }
    const late =
        delivery.state === 'overdue'
            ? `Die Abgabefrist war am ${formatDate(delivery.due_on)}. `
            : '';
    if (delivery.bista_incomplete > 0) {
        return (
            <Alert variant="warning">
                {late}Bei {delivery.bista_incomplete}{' '}
                {delivery.bista_incomplete === 1
                    ? 'lernenden Person'
                    : 'Lernenden'}{' '}
                fehlen noch Angaben für die Bildungsstatistik (BISTA). Bitte
                nachtragen; erst dann können Sie die Lieferung abschliessen.
            </Alert>
        );
    }

    return open || late !== '' ? (
        <Alert variant={late === '' ? 'info' : 'warning'}>
            {late}
            {open
                ? 'Die Lieferung ist noch offen. Prüfen Sie die Lernenden und wählen Sie danach «Lieferung abschliessen».'
                : 'Sie können die Klassenliste trotzdem noch importieren.'}
        </Alert>
    ) : null;
}

/** Kennzahlen, die beim Anklicken die Tabelle filtern; ein zweiter Klick hebt die Auswahl auf (#904). */
function StudentFigures({
    students,
    filter,
    onFilter,
}: {
    students: PrimaryStudent[];
    filter: StudentFilter;
    onFilter: (filter: StudentFilter) => void;
}) {
    const count = (view: StudentView) =>
        students.filter((s) => inView(s, view)).length;
    const figures: {
        view: StudentView;
        label: string;
        icon: LucideIcon;
        tone: IconTone;
    }[] = [
        { view: 'all', label: 'Lernende', icon: Users, tone: 'sky' },
        {
            view: 'unassigned',
            label: 'ohne Klasse',
            icon: count('unassigned') === 0 ? Check : TriangleAlert,
            tone: count('unassigned') === 0 ? 'emerald' : 'amber',
        },
        {
            view: 'ahv',
            label: 'ohne gültige AHV-Nummer',
            icon: count('ahv') === 0 ? Check : TriangleAlert,
            tone: count('ahv') === 0 ? 'emerald' : 'amber',
        },
    ];

    return (
        <ul
            aria-label="Kennzahlen, filtern die Tabelle"
            className="grid gap-4 md:grid-cols-3"
        >
            {figures.map(({ view, label, icon: Icon, tone }) => (
                <li key={view}>
                    <button
                        type="button"
                        aria-pressed={
                            view === 'all'
                                ? !isFiltered(filter)
                                : filter.view === view
                        }
                        onClick={() =>
                            onFilter(
                                // allein, damit die Tabelle so viele zeigt wie die Kennzahl
                                filter.view === view
                                    ? NO_FILTER
                                    : { ...NO_FILTER, view },
                            )
                        }
                        className={cn(
                            'group block h-full w-full cursor-pointer rounded-xl text-left',
                            FOCUS_RING,
                        )}
                    >
                        <Card className="flex h-full flex-row items-center justify-start gap-4 p-4 group-hover:border-primary-mark group-aria-pressed:border-primary-mark group-aria-pressed:ring-1 group-aria-pressed:ring-primary-mark">
                            <span
                                aria-hidden
                                className={cn(
                                    'flex size-12 shrink-0 items-center justify-center rounded-xl',
                                    ICON_TONES[tone],
                                )}
                            >
                                <Icon className="size-6" />
                            </span>
                            <span className="flex min-w-0 flex-col">
                                <span className="font-title text-3xl leading-tight font-bold tabular-nums">
                                    {count(view)}
                                </span>{' '}
                                <span>{label}</span>
                            </span>
                        </Card>
                    </button>
                </li>
            ))}
        </ul>
    );
}
