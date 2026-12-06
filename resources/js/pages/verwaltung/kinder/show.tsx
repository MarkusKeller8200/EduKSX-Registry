import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    buttonClasses,
    Dialog,
    Field,
    Textarea,
} from '@eduksx/ui';
import { useState } from 'react';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';

type Guardian = {
    position: number;
    relationship: string;
    last_name: string;
    first_name: string | null;
    email: string | null;
    mobile_phone: string | null;
};

type StudentView = {
    id: string;
    family_name: string;
    given_name: string;
    born_on: string;
    class: string;
    personal?: {
        nationality_code: string | null;
        first_language_code: string | null;
        street_address: string | null;
        postal_code: string | null;
        locality: string | null;
        phone: string | null;
        reviewed_at: string | null;
        guardians: Guardian[];
    };
    social_security_number?: string;
    special_needs?: {
        measures: {
            type: string;
            detail: string | null;
            started_in: string | null;
            provider_name: string | null;
            recommendation: string | null;
        }[];
        disadvantage_compensation: boolean | null;
        disadvantage_compensation_note: string | null;
        special_attention: boolean | null;
        special_attention_note: string | null;
        records_access: string | null;
    } | null;
};

type Props = {
    student: StudentView;
    status_label: string;
    decisions:
        | {
              stage: number;
              division: string | null;
              parent_consent: string | null;
              conversation_held_on: string | null;
          }[]
        | null;
    gymnasium: boolean | null;
    private_school: boolean | null;
    special_needs_completed: boolean;
    paper_confirmed: boolean;
    submitted: boolean;
    reopened_at: string | null;
    round_closed: boolean;
    due_on: string;
    deadline_passed: boolean;
    class_id: string;
};

const CONSENT: Record<string, string> = {
    agreed: 'einverstanden',
    disagreed: 'nicht einverstanden',
};

/** Kind im Detail nach Kategorie (K1–K4, StudentView); Rückseite erst nach Abschluss und Bestätigung. */
export default function AdminStudentShow(props: Props) {
    const { auth } = usePage<SharedProps>().props;
    const { student } = props;
    const canConfirm =
        auth?.can['transition_rounds.write'] === true &&
        props.submitted &&
        props.special_needs_completed &&
        !props.paper_confirmed &&
        !props.round_closed;
    // Wiederöffnen (D4, #19): nur abgeschlossene Formulare, nicht nach Abschluss der Einschulung
    const canReopen =
        auth?.can['transition_rounds.write'] === true &&
        props.submitted &&
        !props.round_closed;
    const [reopening, setReopening] = useState(false);
    const reopen = useForm({ reason: '' });

    return (
        <AdminLayout>
            <Head title="Kind – Übertritt" />
            <p className="text-sm">
                <Link
                    href={`/verwaltung/klassen/${props.class_id}`}
                    className="underline underline-offset-4"
                >
                    Klasse {student.class}
                </Link>
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">
                {student.family_name}, {student.given_name}
            </h1>
            <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                <dt className="font-medium">Geburtsdatum</dt>
                <dd>{formatDate(student.born_on)}</dd>
                <dt className="font-medium">Stand</dt>
                <dd>{props.status_label}</dd>
                <dt className="font-medium">Frist</dt>
                <dd>
                    {formatDate(props.due_on)}
                    {props.deadline_passed ? ' (abgelaufen)' : ''}
                </dd>
                {props.reopened_at ? (
                    <>
                        <dt className="font-medium">Wieder geöffnet</dt>
                        <dd>{formatDate(props.reopened_at)}</dd>
                    </>
                ) : null}
                {student.social_security_number ? (
                    <>
                        <dt className="font-medium">AHV-Nummer</dt>
                        <dd>{student.social_security_number}</dd>
                    </>
                ) : null}
                {student.personal ? (
                    <>
                        <dt className="font-medium">Adresse</dt>
                        <dd>
                            {student.personal.street_address ?? '–'},{' '}
                            {student.personal.postal_code ?? ''}{' '}
                            {student.personal.locality ?? ''}
                        </dd>
                        <dt className="font-medium">
                            Nationalität / Erstsprache
                        </dt>
                        <dd>
                            {student.personal.nationality_code ?? '–'} /{' '}
                            {student.personal.first_language_code ?? '–'}
                        </dd>
                        <dt className="font-medium">Telefon</dt>
                        <dd>{student.personal.phone ?? '–'}</dd>
                        {student.personal.guardians.map((g) => (
                            <div key={g.position} className="contents">
                                <dt className="font-medium">
                                    {g.relationship}
                                </dt>
                                <dd>
                                    {g.first_name} {g.last_name} ·{' '}
                                    {g.email ?? '–'} · {g.mobile_phone ?? '–'}
                                </dd>
                            </div>
                        ))}
                    </>
                ) : null}
                {props.decisions
                    ? props.decisions.map((d) => (
                          <div key={d.stage} className="contents">
                              <dt className="font-medium">ZE{d.stage}</dt>
                              <dd>
                                  Abteilung {d.division ?? '–'}, Eltern{' '}
                                  {d.parent_consent
                                      ? CONSENT[d.parent_consent]
                                      : '–'}
                                  , Gespräch{' '}
                                  {formatDate(d.conversation_held_on)}
                              </dd>
                          </div>
                      ))
                    : null}
                {props.gymnasium !== null ? (
                    <>
                        <dt className="font-medium">Angemeldet für</dt>
                        <dd>
                            {[
                                props.gymnasium ? 'Gymnasium' : null,
                                props.private_school ? 'Privatschule' : null,
                            ]
                                .filter(Boolean)
                                .join(', ') || '–'}
                        </dd>
                    </>
                ) : null}
            </dl>

            {student.special_needs !== undefined ? (
                <section className="flex flex-col gap-2">
                    <h2 className="text-lg font-semibold">
                        Sonderpädagogische Massnahmen
                    </h2>
                    {student.special_needs === null ? (
                        <p>
                            Erst sichtbar nach dem Abschluss und der bestätigten
                            Unterschrift der Eltern.
                        </p>
                    ) : (
                        <>
                            <ul className="list-disc pl-5">
                                {student.special_needs.measures.map((m, i) => (
                                    <li key={i}>
                                        {m.type} {m.detail ?? ''}{' '}
                                        {m.started_in
                                            ? `seit ${m.started_in}`
                                            : ''}{' '}
                                        {m.recommendation
                                            ? `(${m.recommendation})`
                                            : ''}
                                    </li>
                                ))}
                            </ul>
                            <p>
                                Nachteilsausgleich:{' '}
                                {student.special_needs.disadvantage_compensation
                                    ? `ja – ${student.special_needs.disadvantage_compensation_note ?? ''}`
                                    : 'nein'}
                            </p>
                            <p>
                                Besonderes Augenmerk:{' '}
                                {student.special_needs.special_attention
                                    ? `ja – ${student.special_needs.special_attention_note ?? ''}`
                                    : 'nein'}
                            </p>
                            <a
                                href={`/verwaltung/kinder/${student.id}/rueckseite.pdf`}
                                target="_blank"
                                rel="noreferrer noopener"
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                PDF Rückseite
                            </a>
                        </>
                    )}
                </section>
            ) : null}

            <div className="flex flex-wrap gap-2">
                {props.decisions ? (
                    <a
                        href={`/verwaltung/kinder/${student.id}/formular.pdf`}
                        target="_blank"
                        rel="noreferrer noopener"
                        className={buttonClasses({ variant: 'outline' })}
                    >
                        PDF Formular
                    </a>
                ) : null}
                {canConfirm ? (
                    <Button
                        onClick={() =>
                            router.post(
                                `/verwaltung/kinder/${student.id}/unterschrift-bestaetigen`,
                            )
                        }
                    >
                        Unterschrift der Eltern (Rückseite) bestätigen
                    </Button>
                ) : null}
                {canReopen ? (
                    <Button
                        variant="outline"
                        onClick={() => setReopening(true)}
                    >
                        Formular wieder öffnen …
                    </Button>
                ) : null}
            </div>
            <Dialog
                open={reopening}
                onOpenChange={setReopening}
                title="Formular wieder öffnen?"
                description="Die Klassenlehrperson kann das Formular danach über ihren Link wieder bearbeiten und muss es erneut abschliessen. Eine bestätigte Unterschrift der Rückseite fällt weg."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setReopening(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={reopen.processing}
                            onClick={() =>
                                reopen.post(
                                    `/verwaltung/kinder/${student.id}/wieder-oeffnen`,
                                    {
                                        onSuccess: () => {
                                            setReopening(false);
                                            reopen.reset();
                                        },
                                    },
                                )
                            }
                        >
                            Wieder öffnen
                        </Button>
                    </>
                }
            >
                <Field
                    label="Begründung"
                    hint="Wird verschlüsselt gespeichert. Bitte keine Gesundheits- oder sonderpädagogischen Angaben."
                    error={reopen.errors.reason}
                    required
                >
                    <Textarea
                        maxLength={500}
                        rows={3}
                        value={reopen.data.reason}
                        onChange={(e) =>
                            reopen.setData('reason', e.target.value)
                        }
                    />
                </Field>
                {props.deadline_passed ? (
                    <Alert variant="warning">
                        Die Frist ist abgelaufen. Damit die Klassenlehrperson
                        ändern kann, verlängern Sie bitte auch die Frist der
                        Klasse.
                    </Alert>
                ) : null}
            </Dialog>
            {props.paper_confirmed ? (
                <Alert variant="success">
                    Unterschrift der Eltern bestätigt.
                </Alert>
            ) : null}
        </AdminLayout>
    );
}
