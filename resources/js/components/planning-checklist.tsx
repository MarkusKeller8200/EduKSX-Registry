import { router, useForm } from '@inertiajs/react';
import {
    Badge,
    Button,
    Card,
    Checkbox,
    Field,
    Input,
    NativeSelect,
    TableCell,
    TableRow,
} from '@eduksx/ui';
import { TextButton } from '@eduksx/ui/experimental';
import {
    CalendarDays,
    CircleCheck,
    Laptop,
    Layers,
    Mail,
    TriangleAlert,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import {
    ClassicActions,
    type ClassicAction,
} from '@/components/classic-actions';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { TextLink } from '@/components/text-link';
import { hasChanges } from '@/lib/form-changes';
import { formatDate } from '@/types/shared';

type PointKey =
    | 'schedule'
    | 'school_model'
    | 'administration_contact'
    | 'technology_contact'
    | 'mail_server';

export type ContactKey = 'administration_contact' | 'technology_contact';

type Point = {
    key: PointKey;
    label: string;
    state: 'open' | 'confirmed' | 'changed';
    missing: string[];
    simulated: boolean;
    confirmed_on: string | null;
    /** nur mit `transition_rounds.write` */
    confirmed_by?: string | null;
    fingerprint?: string | null;
};

type Contact = {
    contact_id: string | null;
    name: string | null;
    email: string | null;
    function: string | null;
    phone: string | null;
};

type Option = { value: string; label: string };

/** Liste «Planung bestätigen» (#571). Personen, Auswahl und Mail nur mit `transition_rounds.write`. */
export type Planning = {
    points: Point[];
    editable: boolean;
    model: { divisions: string; subjects: string[]; levels: string };
    contacts?: Record<ContactKey, Contact>;
    candidates?: Option[];
    technology_suggestion?: string | null;
    choices?: {
        divisions: Record<string, string>;
        subjects: Option[];
        levels: Record<string, string>;
    };
    mail?: { simulation: boolean; locked: boolean; can_configure: boolean };
};

const SUBJECT_NAMES: Record<string, string> = {
    mathematics: 'Mathematik',
    german: 'Deutsch',
    french: 'Französisch',
    english: 'Englisch',
};

function isContact(key: PointKey): key is ContactKey {
    return key === 'administration_contact' || key === 'technology_contact';
}

function stand(point: Point): string {
    if (point.state === 'open') {
        return 'Noch nicht bestätigt';
    }
    const by = point.confirmed_by ? ` durch ${point.confirmed_by}` : '';
    const text = `${by} am ${formatDate(point.confirmed_on)}`;

    return point.state === 'confirmed'
        ? `Bestätigt${text}`
        : `Zuletzt bestätigt${text}`;
}

export function modelSummary(model: Planning['model']): string {
    const divisions = `Abteilungen ${model.divisions.split(',').join(', ')}`;
    if (model.subjects.length === 0) {
        return `${divisions}; keine Niveaufächer`;
    }
    const subjects = model.subjects.map((s) => SUBJECT_NAMES[s] ?? s);

    return `${divisions}; Niveaufächer ${subjects.join(', ')} (Stufen ${model.levels.split(',').join(', ')})`;
}

/** Was gerade im Fenster bearbeitet wird */
export type PlanningEdit = ContactKey | 'school_model';

const ICONS: Record<PointKey, LucideIcon> = {
    schedule: CalendarDays,
    school_model: Layers,
    administration_contact: Users,
    technology_contact: Laptop,
    mail_server: Mail,
};

/** Kurze Bezeichnungen der Liste; die vollen stehen in den Meldungen. */
const SHORT: Record<PointKey, string> = {
    schedule: 'Terminplan',
    school_model: 'Sekundarstufenmodell',
    administration_contact: 'Administration',
    technology_contact: 'Technik',
    mail_server: 'Mailserver',
};

/** Name und Kontaktangaben einer verantwortlichen Person in einer Zeile. */
export function contactSummary(contact: Contact | undefined): string | null {
    return contact?.name
        ? [contact.name, contact.function, contact.email, contact.phone]
              .filter(Boolean)
              .join(' · ')
        : null;
}

function summary(point: Point, planning: Planning): string | null {
    if (point.key === 'school_model') {
        return modelSummary(planning.model);
    }
    if (isContact(point.key)) {
        return contactSummary(planning.contacts?.[point.key]);
    }
    if (point.missing.length > 0) {
        return null;
    }
    if (point.key === 'mail_server') {
        return point.simulated
            ? 'Testmail simuliert, es wurde nichts gesendet.'
            : 'Standard-Verbindung mit Testmail geprüft';
    }

    return 'Alle nötigen Termine gesetzt';
}

/** Was fehlt, in zwei Worten; mit `detail` steht der genaue Grund darunter. */
function gap(point: Point): { text: string; detail: string | null } {
    const detail = point.missing.join(', ');
    if (isContact(point.key)) {
        return detail === 'Person wählen'
            ? { text: 'Person fehlt', detail: null }
            : { text: 'Person neu wählen', detail };
    }
    if (point.key === 'mail_server') {
        return { text: 'Verbindung fehlt', detail };
    }

    return {
        text:
            point.missing.length === 1
                ? '1 Termin fehlt'
                : `${point.missing.length} Termine fehlen`,
        detail,
    };
}

/** Karte «Planung prüfen» (#571, #619): fünf Punkte mit Stand und der nächsten Aktion direkt daneben. */
export function PlanningChecklist({
    roundId,
    lockVersion,
    draft,
    planning,
    onEdit,
    onOpenSchedule,
    footer,
}: {
    roundId: string;
    lockVersion: number;
    draft: boolean;
    planning: Planning;
    onEdit: (edit: PlanningEdit) => void;
    onOpenSchedule: () => void;
    /** z. B. «Einschulung eröffnen» */
    footer?: ReactNode;
}) {
    const base = `/verwaltung/einschulungen/${roundId}/planung`;
    const confirmed = planning.points.filter(
        (p) => p.state === 'confirmed',
    ).length;
    const total = planning.points.length;

    return (
        <Card className="flex flex-col p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-2 pb-3">
                <div>
                    <h2 id="planung" className="font-title text-2xl font-bold">
                        Planung prüfen
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {draft
                            ? 'Eröffnen lässt sich die Einschulung, wenn alle fünf Punkte bestätigt sind.'
                            : 'Die Einschulung läuft unabhängig davon weiter.'}
                    </p>
                </div>
                <Badge variant={confirmed === total ? 'success' : 'outline'}>
                    {`${confirmed} von ${total} bestätigt`}
                </Badge>
            </div>
            <ol className="flex flex-col divide-y divide-border border-t border-border">
                {planning.points.map((point) => {
                    const Icon = ICONS[point.key];
                    const missing = point.missing.length > 0;
                    const text = summary(point, planning);
                    const edit = isContact(point.key)
                        ? () => onEdit(point.key as ContactKey)
                        : point.key === 'school_model' && draft
                          ? () => onEdit('school_model')
                          : point.key === 'schedule'
                            ? onOpenSchedule
                            : null;
                    const editLabel =
                        point.key === 'schedule'
                            ? 'Termine ansehen'
                            : 'Bearbeiten';

                    return (
                        <li
                            key={point.key}
                            className="grid grid-cols-[1.5rem_1fr] items-center gap-x-3 gap-y-2 py-3 text-sm md:grid-cols-[1.5rem_12rem_1fr_auto]"
                        >
                            <Icon className="size-5" aria-hidden />
                            <h3 className="text-base font-semibold">
                                {SHORT[point.key]}
                            </h3>
                            <div className="col-start-2 flex min-w-0 flex-col items-start gap-1 md:col-start-auto">
                                {missing ? (
                                    <>
                                        <Badge variant="warning">
                                            <TriangleAlert
                                                className="size-3.5"
                                                aria-hidden
                                            />
                                            {gap(point).text}
                                        </Badge>
                                        {gap(point).detail ? (
                                            <p className="wrap-anywhere text-muted-foreground">
                                                {gap(point).detail}
                                            </p>
                                        ) : null}
                                    </>
                                ) : point.state === 'confirmed' ? (
                                    <p className="flex items-start gap-2 wrap-anywhere">
                                        <CircleCheck
                                            className="mt-0.5 size-4 shrink-0 text-success"
                                            aria-hidden
                                        />
                                        {text ?? 'Angaben vollständig'}
                                    </p>
                                ) : text ? (
                                    <p className="wrap-anywhere">{text}</p>
                                ) : null}
                                {point.state === 'changed' ? (
                                    <Badge variant="warning">
                                        Geändert, bitte neu bestätigen
                                    </Badge>
                                ) : null}
                                {point.state !== 'open' || !missing ? (
                                    <p className="text-muted-foreground">
                                        {stand(point)}
                                    </p>
                                ) : null}
                            </div>
                            <div className="col-start-2 flex flex-wrap items-center gap-x-4 gap-y-2 md:col-start-auto md:justify-end">
                                {planning.editable ? (
                                    <>
                                        {edit !== null &&
                                        !(missing && isContact(point.key)) ? (
                                            <TextButton
                                                className="w-fit"
                                                onClick={edit}
                                                aria-label={`${editLabel}: ${SHORT[point.key]}`}
                                            >
                                                {editLabel}
                                            </TextButton>
                                        ) : null}
                                        {missing && isContact(point.key) ? (
                                            <Button
                                                variant="outline"
                                                onClick={edit ?? undefined}
                                                aria-label={`Person wählen: ${SHORT[point.key]}`}
                                            >
                                                Person wählen
                                            </Button>
                                        ) : null}
                                        {point.key === 'mail_server' &&
                                        planning.mail?.can_configure &&
                                        !planning.mail.locked ? (
                                            <TextLink href="/admin/mail/verbindungen">
                                                {missing
                                                    ? 'Einrichten'
                                                    : 'Verbindung und Testmail'}
                                            </TextLink>
                                        ) : null}
                                        {point.key === 'mail_server' &&
                                        planning.mail?.simulation ? (
                                            <Button
                                                variant="outline"
                                                onClick={() =>
                                                    router.post(
                                                        `${base}/testmail-simulieren`,
                                                        {
                                                            lock_version:
                                                                lockVersion,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                Testmail simulieren
                                            </Button>
                                        ) : null}
                                        {point.state !== 'confirmed' &&
                                        !missing ? (
                                            <Button
                                                aria-label={`${SHORT[point.key]} bestätigen`}
                                                onClick={() =>
                                                    router.post(
                                                        `${base}/${point.key}/bestaetigen`,
                                                        {
                                                            fingerprint:
                                                                point.fingerprint,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                Bestätigen
                                            </Button>
                                        ) : null}
                                    </>
                                ) : null}
                            </div>
                        </li>
                    );
                })}
            </ol>
            {footer ? (
                <div className="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-4">
                    {footer}
                </div>
            ) : null}
        </Card>
    );
}

/** «Planung bestätigen» im Stil «Klassisch»: dieselben fünf Punkte als Tabelle, Aktionen als Knöpfe. */
export function PlanningTable({
    roundId,
    lockVersion,
    draft,
    planning,
    onEdit,
    onOpenSchedule,
}: {
    roundId: string;
    lockVersion: number;
    draft: boolean;
    planning: Planning;
    onEdit: (edit: PlanningEdit) => void;
    onOpenSchedule: () => void;
}) {
    const base = `/verwaltung/einschulungen/${roundId}/planung`;
    const confirmed = planning.points.filter(
        (p) => p.state === 'confirmed',
    ).length;
    const actionsOf = (point: Point): ClassicAction[] => {
        const { key } = point;
        const missing = point.missing.length > 0;
        if (!planning.editable) {
            return [];
        }

        return [
            key === 'schedule' && {
                label: 'Termine ansehen',
                blocked: null,
                run: onOpenSchedule,
            },
            isContact(key) && {
                label: missing ? 'Person wählen …' : 'Bearbeiten …',
                blocked: null,
                run: () => onEdit(key),
            },
            key === 'school_model' &&
                draft && {
                    label: 'Bearbeiten …',
                    blocked: null,
                    run: () => onEdit('school_model'),
                },
            key === 'mail_server' &&
                planning.mail?.can_configure === true &&
                !planning.mail.locked && {
                    label: missing ? 'Einrichten' : 'Verbindung',
                    blocked: null,
                    run: () => router.visit('/admin/mail/verbindungen'),
                },
            key === 'mail_server' &&
                planning.mail?.simulation === true && {
                    label: 'Testmail simulieren',
                    blocked: null,
                    run: () =>
                        router.post(
                            `${base}/testmail-simulieren`,
                            { lock_version: lockVersion },
                            { preserveScroll: true },
                        ),
                },
            point.state !== 'confirmed' &&
                !missing && {
                    label: 'Bestätigen',
                    blocked: null,
                    primary: true,
                    run: () =>
                        router.post(
                            `${base}/${key}/bestaetigen`,
                            { fingerprint: point.fingerprint },
                            { preserveScroll: true },
                        ),
                },
        ].filter((action) => action !== false);
    };

    return (
        <ClassicTable
            title="Punkte der Planung"
            note={`${confirmed} von ${planning.points.length} bestätigt`}
            empty=""
            columns={[
                { label: 'Punkt', width: 'w-[20%]' },
                { label: 'Stand', width: 'w-[25%]' },
                { label: 'Angaben' },
                { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
            ]}
        >
            {planning.points.map((point) => {
                const missing = point.missing.length > 0;

                return (
                    <TableRow key={point.key}>
                        <TableCell className="font-medium">
                            {SHORT[point.key]}
                        </TableCell>
                        <TableCell>
                            <Badge
                                variant={
                                    missing || point.state === 'changed'
                                        ? 'warning'
                                        : point.state === 'confirmed'
                                          ? 'success'
                                          : 'outline'
                                }
                            >
                                {missing
                                    ? gap(point).text
                                    : point.state === 'changed'
                                      ? 'Geändert, neu bestätigen'
                                      : point.state === 'confirmed'
                                        ? 'Bestätigt'
                                        : 'Noch nicht bestätigt'}
                            </Badge>
                            {point.state !== 'open' ? (
                                <span className="mt-1 block text-muted-foreground">
                                    {stand(point)}
                                </span>
                            ) : null}
                        </TableCell>
                        <TableCell>
                            {missing
                                ? (gap(point).detail ?? '–')
                                : (summary(point, planning) ??
                                  'Angaben vollständig')}
                        </TableCell>
                        <TableCell>
                            <ClassicActions
                                id={point.key}
                                name={SHORT[point.key]}
                                columns={1}
                                items={actionsOf(point)}
                            />
                        </TableCell>
                    </TableRow>
                );
            })}
        </ClassicTable>
    );
}

/**
 * Fenster für verantwortliche Personen und Modell. Entstehen beim Öffnen neu (`key`), darum genügt der
 * geladene Stand als Vorgabe.
 */
export function PlanningSheets({
    roundId,
    lockVersion,
    planning,
    editing,
    open,
    onClose,
}: {
    roundId: string;
    lockVersion: number;
    planning: Planning;
    editing: PlanningEdit;
    open: boolean;
    onClose: () => void;
}) {
    const base = `/verwaltung/einschulungen/${roundId}/planung`;
    const storedContact = () => {
        const current = isContact(editing)
            ? planning.contacts?.[editing]
            : undefined;

        return {
            contact_id: current?.contact_id ?? '',
            function: current?.function ?? '',
            phone: current?.phone ?? '',
        };
    };
    const contact = useForm({
        ...storedContact(),
        // Vorschlag für die Technik: eine Person mit Administration
        contact_id:
            storedContact().contact_id ||
            (editing === 'technology_contact'
                ? (planning.technology_suggestion ?? '')
                : ''),
        lock_version: lockVersion,
    });
    const model = useForm({ ...planning.model, lock_version: lockVersion });

    return (
        <>
            <EditSheet
                open={open && isContact(editing)}
                onClose={onClose}
                title={
                    editing === 'technology_contact'
                        ? 'Verantwortliche Person Technik'
                        : 'Verantwortliche Person Administration'
                }
                description="Konten der Verwaltung Sek. Name und E-Mail kommen aus dem Konto."
                changed={hasChanges(contact.data, storedContact())}
                loading={contact.processing}
                onSave={() =>
                    contact.put(`${base}/${editing}/person`, {
                        preserveScroll: true,
                        onSuccess: onClose,
                    })
                }
            >
                <SheetError
                    errors={contact.errors}
                    fields={['contact_id', 'function', 'phone']}
                />
                <Field
                    label="Person"
                    error={contact.errors.contact_id}
                    required
                >
                    <NativeSelect
                        placeholder="Bitte wählen"
                        value={contact.data.contact_id}
                        onChange={(e) => {
                            // Funktion und Telefon gehören zur Person
                            const stored = storedContact();
                            const same = e.target.value === stored.contact_id;
                            contact.setData({
                                ...contact.data,
                                contact_id: e.target.value,
                                function: same ? stored.function : '',
                                phone: same ? stored.phone : '',
                            });
                        }}
                    >
                        {(planning.candidates ?? []).map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    label="Funktion (freiwillig)"
                    hint="Erscheint in den Briefen der Einschulung (Übertritt › Korrespondenzvorlagen). Die Vorinformation an die Schulgemeinden braucht die Funktion."
                    error={contact.errors.function}
                >
                    <Input
                        maxLength={80}
                        value={contact.data.function}
                        onChange={(e) =>
                            contact.setData('function', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Telefon, geschäftlich (freiwillig)"
                    hint="Diese Angaben erscheinen in den Briefen der Einschulung (Übertritt › Korrespondenzvorlagen)."
                    error={contact.errors.phone}
                >
                    <Input
                        type="tel"
                        maxLength={40}
                        value={contact.data.phone}
                        onChange={(e) =>
                            contact.setData('phone', e.target.value)
                        }
                    />
                </Field>
            </EditSheet>
            <EditSheet
                open={open && editing === 'school_model'}
                onClose={onClose}
                title="Modell der Sekundarstufe"
                description="Gilt für diese Einschulung. Die Vorgabe für neue Einschulungen steht in den Einstellungen."
                changed={hasChanges(model.data, planning.model)}
                loading={model.processing}
                onSave={() =>
                    model.put(`${base}/modell`, {
                        preserveScroll: true,
                        onSuccess: onClose,
                    })
                }
            >
                <SheetError
                    errors={model.errors}
                    fields={['divisions', 'levels']}
                />
                <Field label="Abteilungen" error={model.errors.divisions}>
                    <NativeSelect
                        value={model.data.divisions}
                        onChange={(e) =>
                            model.setData('divisions', e.target.value)
                        }
                    >
                        {Object.entries(planning.choices?.divisions ?? {}).map(
                            ([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ),
                        )}
                    </NativeSelect>
                </Field>
                <fieldset className="flex flex-col gap-1">
                    <legend className="text-sm font-medium">
                        Niveaufächer
                    </legend>
                    <p className="text-sm text-muted-foreground">
                        Höchstens drei Fächer.
                    </p>
                    {(planning.choices?.subjects ?? []).map((subject) => (
                        <Checkbox
                            key={subject.value}
                            id={`niveau-${subject.value}`}
                            label={subject.label}
                            checked={model.data.subjects.includes(
                                subject.value,
                            )}
                            disabled={
                                model.data.subjects.length >= 3 &&
                                !model.data.subjects.includes(subject.value)
                            }
                            onChange={(e) =>
                                model.setData(
                                    'subjects',
                                    (planning.choices?.subjects ?? [])
                                        .map((s) => s.value)
                                        .filter((value) =>
                                            value === subject.value
                                                ? e.target.checked
                                                : model.data.subjects.includes(
                                                      value,
                                                  ),
                                        ),
                                )
                            }
                        />
                    ))}
                </fieldset>
                <Field
                    label="Anforderungsstufen"
                    hint="Stufen der Niveaufächer; ohne Niveaufach ohne Wirkung."
                    error={model.errors.levels}
                >
                    <NativeSelect
                        value={model.data.levels}
                        onChange={(e) =>
                            model.setData('levels', e.target.value)
                        }
                    >
                        {Object.entries(planning.choices?.levels ?? {}).map(
                            ([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ),
                        )}
                    </NativeSelect>
                </Field>
            </EditSheet>
        </>
    );
}
