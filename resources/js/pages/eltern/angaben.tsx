import { Head, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Dialog,
    Field,
    Input,
    NativeSelect,
} from '@eduksx/ui';
import { useState } from 'react';
import type { FormEvent } from 'react';
import FocusMessage from '@/components/focus-message';
import { PageSection, SectionNote } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import type { PortalHeader } from '@/lib/parent-portal';
import { formatDate } from '@/types/shared';

type Target = 'student' | 'guardian';

type Report = {
    id: string;
    target: Target | 'second_guardian';
    field: string;
    label: string;
    status: 'open' | 'accepted' | 'rejected';
    value: string | null;
};

type Props = {
    portal: PortalHeader;
    child: Record<string, string | null>;
    person: Record<string, string | null>;
    /** null bei der Anmeldung ohne Brief (#745) */
    other_person: { recorded: boolean } | null;
    confirmed_on: string | null;
    reports: Report[];
    can_report_second: boolean;
    fields: {
        student: Record<string, string>;
        guardian: Record<string, string>;
    };
    relationships: { value: string; label: string }[];
    session: ParentSessionTime;
    address_hidden: boolean;
    /** Anmeldung ohne Brief: nur ein Teil der Angaben (#745) */
    limited: boolean;
};

/** Adresse des Kindes: nur bei gleicher Adresse der Person (Auflage 751) */
const ADDRESS_FIELDS = ['street_address', 'postal_code', 'locality'];

const STATUS: Record<Report['status'], string> = {
    open: 'eingegangen, die Schule prüft',
    accepted: 'übernommen',
    rejected:
        'nicht übernommen. Bei Fragen wenden Sie sich an die Klassenlehrperson.',
};

/**
 * Angaben im Elternzugang (#225, Paket E2): Personalien des Kindes und eigene Angaben, ohne AHV-Nummer und ohne Angaben
 * der anderen Person (nur «erfasst ja/nein», Auflage 738). «Angaben stimmen» speichert nur den Zeitpunkt; Korrekturen
 * und eine zweite Person gehen als Meldung an die Schule, die sie prüft. Einfache Sprache, mobil zuerst.
 */
export default function ParentDetails({
    portal,
    child,
    person,
    other_person: otherPerson,
    confirmed_on: confirmedOn,
    reports,
    can_report_second: canReportSecond,
    fields,
    relationships,
    session,
    address_hidden: addressHidden,
    limited,
}: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState<{
        target: Target;
        field: string;
        label: string;
    } | null>(null);
    const [second, setSecond] = useState(false);
    const confirm = useForm({});
    const correction = useForm({ target: 'student', field: '', value: '' });
    const secondForm = useForm({
        last_name: '',
        first_name: '',
        relationship_type: '',
        email: '',
        mobile_phone: '',
    });

    // Fehler ohne eigenes Feld (Kind nicht mehr offen, zweite Person schon gemeldet) im jeweiligen Dialog (U4)
    const correctionError = (correction.errors as Record<string, string>)
        .report;
    const secondError = (secondForm.errors as Record<string, string>).second;

    const openReport = (target: Target, field: string) =>
        reports.find(
            (r) =>
                r.target === target && r.field === field && r.status === 'open',
        );

    const startCorrection = (target: Target, field: string, label: string) => {
        correction.clearErrors();
        correction.setData({ target, field, value: '' });
        setEditing({ target, field, label });
    };

    const submitCorrection = (event: FormEvent) => {
        event.preventDefault();
        correction.post('/eltern/angaben/korrektur', {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    };

    const submitSecond = (event: FormEvent) => {
        event.preventDefault();
        secondForm.post('/eltern/angaben/zweite-person', {
            preserveScroll: true,
            onSuccess: () => {
                setSecond(false);
                secondForm.reset();
            },
        });
    };

    const rows = (target: Target, values: Record<string, string | null>) => (
        <dl className="flex flex-col divide-y divide-border">
            {Object.entries(fields[target])
                .filter(
                    ([field]) =>
                        !(
                            target === 'student' &&
                            addressHidden &&
                            ADDRESS_FIELDS.includes(field)
                        ),
                )
                .map(([field, label]) => {
                    const raw = values[field];
                    const shown =
                        field === 'born_on' ? formatDate(raw) : (raw ?? '');
                    const pending = openReport(target, field);

                    return (
                        <div
                            key={field}
                            className="flex flex-col gap-1 py-3 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div className="flex flex-col">
                                <dt className="text-sm text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="font-medium">
                                    {shown !== '' ? shown : '–'}
                                </dd>
                                {pending ? (
                                    <dd className="text-sm">
                                        Korrektur gemeldet: {pending.value}
                                    </dd>
                                ) : null}
                            </div>
                            <Button
                                variant="outline"
                                size="sm"
                                aria-label={`Korrektur melden: ${label}`}
                                onClick={() =>
                                    startCorrection(target, field, label)
                                }
                            >
                                Korrektur melden
                            </Button>
                        </div>
                    );
                })}
        </dl>
    );

    const decided = reports.filter((r) => r.status !== 'open');

    return (
        <ParentLayout
            signedIn
            session={session}
            hero={{
                title: 'Angaben prüfen',
                subtitle: `Übertritt von ${portal.given_name} · ${portal.school_year}`,
            }}
        >
            <Head title="Angaben – Zugang Übertritt" />
            <div className="flex flex-col items-start gap-2">
                {confirmedOn ? (
                    <Badge variant="success">
                        Bestätigt am {formatDate(confirmedOn)}
                    </Badge>
                ) : (
                    <Badge variant="outline">Noch nicht bestätigt</Badge>
                )}
                <p>
                    Bitte prüfen Sie die Angaben. Stimmt etwas nicht, melden Sie
                    eine Korrektur. Die Schule prüft jede Meldung.
                    {limited
                        ? ' Weil Sie sich ohne Brief anmelden, sehen Sie hier nur einen Teil der Angaben.'
                        : null}
                </p>
            </div>
            {/* Fehler zu Korrektur bzw. zweiter Person erscheinen im jeweiligen Dialog (U4) */}
            <FocusMessage
                trigger={
                    editing === null && !second
                        ? (errors.report ?? errors.second)
                        : null
                }
            >
                <Alert variant="destructive" announce>
                    {errors.report ?? errors.second}
                </Alert>
            </FocusMessage>
            <PageSection
                number={1}
                title="Ihr Kind"
                columns={1}
                description={<p>Angaben zu Ihrem Kind.</p>}
            >
                {rows('student', child)}
                {addressHidden ? (
                    <p className="text-sm text-muted-foreground">
                        Die Adresse Ihres Kindes wird hier nicht angezeigt. Bei
                        Fragen wenden Sie sich an die Klassenlehrperson.
                    </p>
                ) : null}
            </PageSection>
            <PageSection
                number={2}
                title="Ihre Angaben"
                columns={1}
                description={
                    <>
                        <p>Angaben zu Ihnen.</p>
                        <SectionNote>
                            Eine neue E-Mail-Adresse müssen Sie danach noch
                            einmal bestätigen.
                        </SectionNote>
                    </>
                }
            >
                {rows('guardian', person)}
            </PageSection>
            {otherPerson ? (
                <PageSection
                    number={3}
                    title="Zweite erziehungsberechtigte Person"
                    columns={1}
                    description={
                        <p>
                            Angaben zur zweiten Person sehen Sie hier nicht. Sie
                            hat einen eigenen Zugang.
                        </p>
                    }
                >
                    <p>
                        {otherPerson.recorded
                            ? 'Eine zweite erziehungsberechtigte Person ist erfasst.'
                            : 'Es ist keine zweite erziehungsberechtigte Person erfasst.'}
                    </p>
                    {canReportSecond ? (
                        <div>
                            <Button
                                variant="outline"
                                onClick={() => setSecond(true)}
                            >
                                Zweite Person melden
                            </Button>
                        </div>
                    ) : null}
                </PageSection>
            ) : null}
            <PageSection
                number={otherPerson ? 4 : 3}
                title="Angaben bestätigen"
                columns={1}
                description={
                    <p>
                        {limited
                            ? 'Bestätigen Sie, wenn die gezeigten Angaben stimmen.'
                            : 'Bestätigen Sie, wenn alle Angaben stimmen.'}
                    </p>
                }
            >
                {confirmedOn ? (
                    <p>Sie haben am {formatDate(confirmedOn)} bestätigt.</p>
                ) : null}
                <div>
                    <Button
                        loading={confirm.processing}
                        onClick={() =>
                            confirm.post('/eltern/angaben/bestaetigen', {
                                preserveScroll: true,
                            })
                        }
                    >
                        {confirmedOn ? 'Erneut bestätigen' : 'Angaben stimmen'}
                    </Button>
                </div>
                {decided.length > 0 ? (
                    <div className="flex flex-col gap-1">
                        <h3 className="font-semibold">Ihre Meldungen</h3>
                        <ul className="flex list-disc flex-col gap-1 pl-5 text-sm">
                            {decided.map((r) => (
                                <li key={r.id}>
                                    {r.label}: {STATUS[r.status]}
                                </li>
                            ))}
                        </ul>
                    </div>
                ) : null}
            </PageSection>

            <Dialog
                open={editing !== null}
                onOpenChange={(open) => (open ? null : setEditing(null))}
                title={`Korrektur melden: ${editing?.label ?? ''}`}
                description="Die Schule prüft Ihre Meldung. Bis dahin bleiben die bisherigen Angaben gültig."
            >
                <form
                    onSubmit={submitCorrection}
                    className="flex flex-col gap-4"
                    noValidate
                >
                    {correctionError ? (
                        <Alert variant="destructive" announce>
                            {correctionError}
                        </Alert>
                    ) : null}
                    <Field
                        label={`Richtiger Wert: ${editing?.label ?? ''}`}
                        hint={
                            editing?.field === 'born_on'
                                ? 'Datum, zum Beispiel 12.03.2015'
                                : undefined
                        }
                        error={correction.errors.value}
                        required
                    >
                        {editing?.field === 'relationship_type' ? (
                            <NativeSelect
                                value={correction.data.value}
                                placeholder="Bitte wählen"
                                onChange={(e) =>
                                    correction.setData('value', e.target.value)
                                }
                            >
                                {relationships.map((r) => (
                                    <option key={r.value} value={r.value}>
                                        {r.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        ) : (
                            <Input
                                type={
                                    editing?.field === 'born_on'
                                        ? 'date'
                                        : editing?.field === 'email'
                                          ? 'email'
                                          : editing?.field === 'phone' ||
                                              editing?.field === 'mobile_phone'
                                            ? 'tel'
                                            : 'text'
                                }
                                value={correction.data.value}
                                maxLength={254}
                                onChange={(e) =>
                                    correction.setData('value', e.target.value)
                                }
                            />
                        )}
                    </Field>
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setEditing(null)}
                        >
                            Abbrechen
                        </Button>
                        <Button type="submit" loading={correction.processing}>
                            Korrektur senden
                        </Button>
                    </div>
                </form>
            </Dialog>

            <Dialog
                open={second}
                onOpenChange={setSecond}
                title="Zweite erziehungsberechtigte Person melden"
                description="Die Schule prüft die Angaben, bevor sie sie übernimmt."
            >
                <form
                    onSubmit={submitSecond}
                    className="flex flex-col gap-4"
                    noValidate
                >
                    {secondError ? (
                        <Alert variant="destructive" announce>
                            {secondError}
                        </Alert>
                    ) : null}
                    <Field
                        label="Name"
                        error={secondForm.errors.last_name}
                        required
                    >
                        <Input
                            value={secondForm.data.last_name}
                            maxLength={100}
                            onChange={(e) =>
                                secondForm.setData('last_name', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Vorname" error={secondForm.errors.first_name}>
                        <Input
                            value={secondForm.data.first_name}
                            maxLength={100}
                            onChange={(e) =>
                                secondForm.setData('first_name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Beziehung zum Kind"
                        error={secondForm.errors.relationship_type}
                    >
                        <NativeSelect
                            value={secondForm.data.relationship_type}
                            placeholder="Bitte wählen"
                            onChange={(e) =>
                                secondForm.setData(
                                    'relationship_type',
                                    e.target.value,
                                )
                            }
                        >
                            {relationships.map((r) => (
                                <option key={r.value} value={r.value}>
                                    {r.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="E-Mail" error={secondForm.errors.email}>
                        <Input
                            type="email"
                            value={secondForm.data.email}
                            maxLength={254}
                            onChange={(e) =>
                                secondForm.setData('email', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Telefon mobil"
                        error={secondForm.errors.mobile_phone}
                    >
                        <Input
                            type="tel"
                            value={secondForm.data.mobile_phone}
                            maxLength={40}
                            onChange={(e) =>
                                secondForm.setData(
                                    'mobile_phone',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setSecond(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button type="submit" loading={secondForm.processing}>
                            Angaben senden
                        </Button>
                    </div>
                </form>
            </Dialog>
        </ParentLayout>
    );
}
