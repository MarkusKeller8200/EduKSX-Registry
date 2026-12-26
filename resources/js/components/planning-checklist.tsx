import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Checkbox,
    Dialog,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import { useState } from 'react';
import { PageSection, SectionNote } from '@/components/page-layout';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';
import { formatDate } from '@/types/shared';

type PointKey =
    | 'schedule'
    | 'school_model'
    | 'administration_contact'
    | 'technology_contact'
    | 'mail_server';

type ContactKey = 'administration_contact' | 'technology_contact';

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

function modelSummary(model: Planning['model']): string {
    const divisions = `Abteilungen ${model.divisions.split(',').join(', ')}`;
    if (model.subjects.length === 0) {
        return `${divisions}; keine Niveaufächer`;
    }
    const subjects = model.subjects.map((s) => SUBJECT_NAMES[s] ?? s);

    return `${divisions}; Niveaufächer ${subjects.join(', ')} (Stufen ${model.levels.split(',').join(', ')})`;
}

export function PlanningChecklist({
    roundId,
    lockVersion,
    draft,
    accessEnded,
    planning,
    onEditSchedule,
    onEditDeadlines,
}: {
    roundId: string;
    lockVersion: number;
    draft: boolean;
    accessEnded: boolean;
    planning: Planning;
    /** bestehende Dialoge der Einschulung */
    onEditSchedule: () => void;
    onEditDeadlines: () => void;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const base = `/verwaltung/einschulungen/${roundId}/planung`;
    const [contactPoint, setContactPoint] = useState<ContactKey | null>(null);
    const [editingModel, setEditingModel] = useState(false);
    const contact = useForm({
        contact_id: '',
        function: '',
        phone: '',
        lock_version: lockVersion,
    });
    const model = useForm({
        divisions: planning.model.divisions,
        subjects: planning.model.subjects,
        levels: planning.model.levels,
        lock_version: lockVersion,
    });
    const open = planning.points.filter((p) => p.state !== 'confirmed');

    // gespeicherter Stand der Person, deren Dialog offen ist
    const storedContact = (key: ContactKey | null = contactPoint) => {
        const current = key ? planning.contacts?.[key] : undefined;

        return {
            contact_id: current?.contact_id ?? '',
            function: current?.function ?? '',
            phone: current?.phone ?? '',
        };
    };
    const editContact = (key: ContactKey) => {
        const data = storedContact(key);
        contact.setData({
            ...data,
            // Vorschlag für die Technik: eine Person mit Administration
            contact_id:
                data.contact_id ||
                (key === 'technology_contact'
                    ? (planning.technology_suggestion ?? '')
                    : ''),
            lock_version: lockVersion,
        });
        contact.clearErrors();
        setContactPoint(key);
    };
    const editModel = () => {
        model.setData({ ...planning.model, lock_version: lockVersion });
        model.clearErrors();
        setEditingModel(true);
    };

    const summary = (point: Point): string | null => {
        if (point.key === 'school_model') {
            return modelSummary(planning.model);
        }
        if (isContact(point.key)) {
            const person = planning.contacts?.[point.key];

            return person?.name
                ? [person.name, person.function, person.email, person.phone]
                      .filter(Boolean)
                      .join(' · ')
                : null;
        }
        if (point.key === 'mail_server' && point.missing.length === 0) {
            return point.simulated
                ? 'Testmail simuliert, es wurde nichts gesendet.'
                : 'Standard-Verbindung mit Testmail geprüft.';
        }
        if (point.key === 'schedule' && point.missing.length === 0) {
            return 'Alle nötigen Termine sind gesetzt.';
        }

        return null;
    };

    return (
        <PageSection
            id="planung"
            title="Planung bestätigen"
            columns={1}
            description={
                <>
                    <p>
                        {draft
                            ? 'Eröffnen lässt sich die Einschulung erst, wenn alle fünf Punkte bestätigt sind.'
                            : 'Stand der Planung. Die Einschulung läuft unabhängig davon weiter.'}
                    </p>
                    {draft && !accessEnded && open.length > 0 ? (
                        <SectionNote>
                            Noch nicht bestätigt:{' '}
                            {open.map((p) => p.label).join(', ')}
                        </SectionNote>
                    ) : null}
                </>
            }
        >
            {errors.planning ? (
                <Alert variant="destructive" announce>
                    {errors.planning}
                </Alert>
            ) : null}
            <ol className="flex flex-col divide-y divide-border">
                {planning.points.map((point) => (
                    <li
                        key={point.key}
                        className="flex flex-col gap-2 py-3 text-sm first:pt-0 last:pb-0"
                    >
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="font-medium">{point.label}</h3>
                            <Badge
                                variant={
                                    point.state === 'confirmed'
                                        ? 'success'
                                        : point.state === 'changed'
                                          ? 'warning'
                                          : 'outline'
                                }
                            >
                                {point.state === 'confirmed'
                                    ? 'Bestätigt'
                                    : point.state === 'changed'
                                      ? 'Geändert, bitte neu bestätigen'
                                      : 'Offen'}
                            </Badge>
                            {point.simulated ? (
                                <Badge variant="info">simuliert</Badge>
                            ) : null}
                        </div>
                        <p className="text-muted-foreground">{stand(point)}</p>
                        {summary(point) ? (
                            <p className="wrap-anywhere">{summary(point)}</p>
                        ) : null}
                        {point.missing.length > 0 ? (
                            <p>Es fehlt: {point.missing.join(', ')}</p>
                        ) : null}
                        {planning.editable ? (
                            <div className="flex flex-wrap items-center gap-2">
                                {point.key === 'schedule' ? (
                                    <>
                                        <Button
                                            variant="outline"
                                            onClick={onEditSchedule}
                                        >
                                            Termine bearbeiten
                                        </Button>
                                        <Button
                                            variant="outline"
                                            onClick={onEditDeadlines}
                                        >
                                            Fristen bearbeiten
                                        </Button>
                                    </>
                                ) : null}
                                {point.key === 'school_model' && draft ? (
                                    <Button
                                        variant="outline"
                                        onClick={editModel}
                                        aria-label="Modell bearbeiten"
                                    >
                                        Bearbeiten
                                    </Button>
                                ) : null}
                                {isContact(point.key) ? (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            editContact(point.key as ContactKey)
                                        }
                                        aria-label={`${point.label} bearbeiten`}
                                    >
                                        Bearbeiten
                                    </Button>
                                ) : null}
                                {point.key === 'mail_server' &&
                                planning.mail?.can_configure &&
                                !planning.mail.locked ? (
                                    <Link
                                        href="/admin/mail/verbindungen"
                                        className="underline underline-offset-4"
                                    >
                                        Verbindung und Testmail
                                    </Link>
                                ) : null}
                                {point.key === 'mail_server' &&
                                planning.mail?.simulation ? (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            router.post(
                                                `${base}/testmail-simulieren`,
                                                { lock_version: lockVersion },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Testmail simulieren
                                    </Button>
                                ) : null}
                                {point.state !== 'confirmed' ? (
                                    <Button
                                        disabled={point.missing.length > 0}
                                        aria-label={`${point.label} bestätigen`}
                                        onClick={() =>
                                            router.post(
                                                `${base}/${point.key}/bestaetigen`,
                                                {
                                                    fingerprint:
                                                        point.fingerprint,
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Bestätigen
                                    </Button>
                                ) : null}
                            </div>
                        ) : null}
                    </li>
                ))}
            </ol>

            <Dialog
                open={contactPoint !== null}
                onOpenChange={(value) => {
                    if (!value) {
                        setContactPoint(null);
                    }
                }}
                title={
                    contactPoint === 'technology_contact'
                        ? 'Verantwortliche Person Technik'
                        : 'Verantwortliche Person Administration'
                }
                description="Konten der Verwaltung Sek. Name und E-Mail kommen aus dem Konto."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setContactPoint(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(contact.data, storedContact())}
                            loading={contact.processing}
                            onClick={() =>
                                contact.put(`${base}/${contactPoint}/person`, {
                                    preserveScroll: true,
                                    onSuccess: () => setContactPoint(null),
                                })
                            }
                        />
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {contact.errors.lock_version ? (
                        <Alert variant="destructive" announce>
                            {contact.errors.lock_version}
                        </Alert>
                    ) : null}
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
                                const same =
                                    e.target.value === stored.contact_id;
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
                        hint="Diese Angaben erscheinen in den Briefen der Einschulung (Übertritt › Briefe)."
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
                        hint="Diese Angaben erscheinen in den Briefen der Einschulung (Übertritt › Briefe)."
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
                </div>
            </Dialog>

            <Dialog
                open={editingModel}
                onOpenChange={setEditingModel}
                title="Modell der Sekundarstufe"
                description="Gilt für diese Einschulung. Die Vorgabe für neue Einschulungen steht in den Einstellungen."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditingModel(false)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(model.data, planning.model)}
                            loading={model.processing}
                            onClick={() =>
                                model.put(`${base}/modell`, {
                                    preserveScroll: true,
                                    onSuccess: () => setEditingModel(false),
                                })
                            }
                        />
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {model.errors.lock_version ? (
                        <Alert variant="destructive" announce>
                            {model.errors.lock_version}
                        </Alert>
                    ) : null}
                    <Field label="Abteilungen" error={model.errors.divisions}>
                        <NativeSelect
                            value={model.data.divisions}
                            onChange={(e) =>
                                model.setData('divisions', e.target.value)
                            }
                        >
                            {Object.entries(
                                planning.choices?.divisions ?? {},
                            ).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <fieldset className="flex flex-col gap-1">
                        <legend className="text-sm font-medium">
                            Niveaufächer
                        </legend>
                        {(planning.choices?.subjects ?? []).map((subject) => (
                            <Checkbox
                                key={subject.value}
                                id={`niveau-${subject.value}`}
                                label={subject.label}
                                checked={model.data.subjects.includes(
                                    subject.value,
                                )}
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
                </div>
            </Dialog>
        </PageSection>
    );
}
