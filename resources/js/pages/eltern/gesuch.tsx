import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Field,
    Input,
    NativeSelect,
    RadioGroup,
    Textarea,
} from '@eduksx/ui';
import { useState } from 'react';
import { PageSection, SectionNote } from '@/components/page-layout';
import type { Option } from '@/components/placement-wishes';
import { SaveButton } from '@/components/save-button';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import type { PortalHeader } from '@/lib/parent-portal';
import { formatDate } from '@/types/shared';

type OwnWish = {
    id: string;
    kind: string;
    kind_label: string;
    /** null bei «mit / nicht mit Kind»: Der Name wird nicht mehr angezeigt */
    detail: string | null;
    reason: string | null;
    /** eigener Hinweis; null auch bei «mit Kind», dort zeigen wir ihn nicht mehr */
    note: string | null;
    received_on: string | null;
};

type Props = {
    portal: PortalHeader;
    wishes: OwnWish[];
    open: boolean;
    due_on: string | null;
    kinds: Option[];
    houses: Option[];
    reasons: Option[];
    session: ParentSessionTime;
};

const MAX_NAME = 100;
const MAX_NOTE = 300;

const EMPTY = {
    kind: '',
    secondary_school_house_id: '',
    named_person: '',
    teacher_name: '',
    reason_code: '',
    reason_note: '',
};

/**
 * Einteilungsgesuch im Elternzugang (#746): freiwillig, bis zur Frist im Terminplan. Ein Gesuch je Art; ein neues ersetzt
 * das bisherige. Freitext nur für Namen und einen kurzen Hinweis zum Grund, keine Suche nach Kindern, kein Ergebnis.
 */
export default function ParentWishes({
    portal,
    wishes,
    open,
    due_on: dueOn,
    kinds,
    houses,
    reasons,
    session,
}: Props) {
    const [withdrawing, setWithdrawing] = useState<OwnWish | null>(null);
    const form = useForm(EMPTY);
    // auch Meldungen vom Zurückziehen, das nicht über das Formular läuft
    const errors = usePage<{ errors: Record<string, string | undefined> }>()
        .props.errors;
    const { data, setData } = form;
    const withStudent =
        data.kind === 'with_student' || data.kind === 'not_with_student';
    const replaces = wishes.some((w) => w.kind === data.kind);

    return (
        <ParentLayout
            signedIn
            session={session}
            hero={{
                title: 'Einteilungsgesuch',
                subtitle: `Übertritt von ${portal.given_name} · ${portal.school_year}`,
            }}
        >
            <Head title="Einteilungsgesuch – Zugang Übertritt" />
            <div className="flex flex-col items-start gap-2">
                {wishes.length > 0 ? (
                    <Badge variant="success">Eingegangen</Badge>
                ) : open ? (
                    <Badge variant="outline">Kein Gesuch</Badge>
                ) : null}
                <p>
                    Haben Sie einen Wunsch, wie Ihr Kind in der Sekundarschule
                    eingeteilt wird? Das Gesuch ist freiwillig.
                    {dueOn ? ` Möglich bis ${formatDate(dueOn)}.` : ''}
                </p>
            </div>
            {errors.wish ? (
                <Alert variant="destructive" announce>
                    {errors.wish}
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title="Ihre Gesuche"
                columns={1}
                description={
                    <SectionNote>
                        Die Schule prüft Ihr Gesuch bei der Einteilung. Ein
                        Anspruch besteht nicht. Die andere erziehungsberechtigte
                        Person sieht Ihr Gesuch hier nicht.
                    </SectionNote>
                }
            >
                {wishes.length === 0 ? (
                    <p>
                        {open
                            ? 'Kein Gesuch gestellt.'
                            : 'Kein Gesuch zum Anzeigen.'}
                    </p>
                ) : (
                    <ul className="flex flex-col gap-4">
                        {wishes.map((wish) => (
                            <li
                                key={wish.id}
                                className="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-4 last:border-b-0 last:pb-0"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium wrap-anywhere">
                                        {wish.kind_label}
                                        {wish.detail ? `: ${wish.detail}` : ''}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {`Eingegangen am ${formatDate(wish.received_on)}`}
                                        {wish.reason
                                            ? `. Grund: ${wish.reason}`
                                            : ''}
                                    </p>
                                    {wish.note ? (
                                        <p className="text-sm wrap-anywhere whitespace-pre-wrap text-muted-foreground">
                                            {`Ihr Hinweis: ${wish.note}`}
                                        </p>
                                    ) : null}
                                    {wish.detail === null ? (
                                        <p className="text-sm text-muted-foreground">
                                            {wish.kind === 'not_with_student'
                                                ? 'Der Name ist bei der Schule. Hier wird er zum Schutz des anderen Kindes nicht mehr angezeigt.'
                                                : 'Der Name und ein allfälliger Hinweis sind bei der Schule. Hier werden sie zum Schutz des anderen Kindes nicht mehr angezeigt.'}
                                        </p>
                                    ) : null}
                                </div>
                                {open ? (
                                    <Button
                                        variant="outline"
                                        size="lg"
                                        aria-label={`Gesuch «${wish.kind_label}» zurückziehen`}
                                        onClick={() => setWithdrawing(wish)}
                                    >
                                        Zurückziehen
                                    </Button>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
                <p className="text-sm text-muted-foreground">
                    {open
                        ? 'Die Schule kann Gesuche früher löschen, wenn sie sie nicht mehr braucht. Gesuche zu anderen Kindern zeigen wir nach der Frist nicht mehr an.'
                        : 'Gesuche zu anderen Kindern zeigen wir nach der Frist nicht mehr an.'}
                </p>
            </PageSection>
            <PageSection
                number={2}
                title={
                    wishes.length > 0
                        ? 'Gesuch ergänzen oder ändern'
                        : 'Gesuch stellen'
                }
                columns={1}
            >
                {!open ? (
                    <p>
                        {dueOn
                            ? 'Eine Eingabe ist hier nicht mehr möglich. Bitte wenden Sie sich an die Schule.'
                            : 'Die Schule hat noch keine Frist für Einteilungsgesuche festgelegt. Bitte schauen Sie später wieder vorbei.'}
                    </p>
                ) : (
                    <form
                        noValidate
                        className="flex flex-col gap-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post('/eltern/gesuch', {
                                preserveScroll: 'errors',
                                onSuccess: () => form.reset(),
                            });
                        }}
                    >
                        <Alert variant="info" title="Bitte beachten">
                            Die Verwaltung und die Schulleitung der
                            Sekundarschule lesen Ihr Gesuch und brauchen es nur
                            für die Einteilung. Die jetzige Klassenlehrperson
                            sieht nur, dass und wann ein Gesuch eingegangen ist.
                            Es wird einen Monat nach Beginn des neuen Schuljahrs
                            gelöscht, bei einem Rekurs nach dessen Abschluss.
                            Kann die Schule den Namen eines Kindes nicht
                            zuordnen, löscht sie das Gesuch 30 Tage nach der
                            Frist. Schreiben Sie keine Angaben zur Gesundheit.
                        </Alert>
                        <RadioGroup
                            legend="Was wünschen Sie?"
                            name="kind"
                            required
                            value={data.kind || null}
                            onChange={(kind) =>
                                setData({ ...EMPTY, kind: String(kind) })
                            }
                            error={errors.kind}
                            options={kinds}
                        />
                        {replaces ? (
                            <Alert variant="info" announce>
                                Zu dieser Art haben Sie schon ein Gesuch. Das
                                neue ersetzt das bisherige.
                            </Alert>
                        ) : null}
                        {data.kind === 'school_house' ? (
                            <Field
                                label="Schulhaus"
                                required
                                error={errors.secondary_school_house_id}
                            >
                                <NativeSelect
                                    placeholder="Bitte wählen"
                                    value={data.secondary_school_house_id}
                                    onChange={(e) =>
                                        setData(
                                            'secondary_school_house_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    {houses.map((h) => (
                                        <option key={h.value} value={h.value}>
                                            {h.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        ) : null}
                        {withStudent ? (
                            <Field
                                label="Vorname und Name des anderen Kindes"
                                hint="Nur den Namen, keine weiteren Angaben zum Kind."
                                required
                                error={errors.named_person}
                            >
                                <Input
                                    maxLength={MAX_NAME}
                                    autoComplete="off"
                                    value={data.named_person}
                                    onChange={(e) =>
                                        setData('named_person', e.target.value)
                                    }
                                />
                            </Field>
                        ) : null}
                        {data.kind === 'with_teacher' ? (
                            <Field
                                label="Name der Lehrperson der Sekundarschule"
                                required
                                error={errors.teacher_name}
                            >
                                <Input
                                    maxLength={MAX_NAME}
                                    autoComplete="off"
                                    value={data.teacher_name}
                                    onChange={(e) =>
                                        setData('teacher_name', e.target.value)
                                    }
                                />
                            </Field>
                        ) : null}
                        {data.kind !== '' &&
                        data.kind !== 'not_with_student' ? (
                            <Field
                                label="Grund (freiwillig)"
                                error={errors.reason_code}
                            >
                                <NativeSelect
                                    value={data.reason_code}
                                    onChange={(e) =>
                                        setData({
                                            ...data,
                                            reason_code: e.target.value,
                                            // ohne Grund kein Hinweis
                                            reason_note: e.target.value
                                                ? data.reason_note
                                                : '',
                                        })
                                    }
                                >
                                    <option value="">Kein Grund</option>
                                    {reasons.map((r) => (
                                        <option key={r.value} value={r.value}>
                                            {r.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        ) : null}
                        {data.reason_code !== '' ? (
                            <Field
                                label="Kurzer Hinweis zum Grund (freiwillig)"
                                hint={`Höchstens ${MAX_NOTE} Zeichen. Keine Angaben zur Gesundheit und nichts über andere Kinder. Den Hinweis lesen nur die Schulleitung und die Administration der Sekundarschule.`}
                                error={errors.reason_note}
                            >
                                <Textarea
                                    maxLength={MAX_NOTE}
                                    rows={3}
                                    autoComplete="off"
                                    value={data.reason_note}
                                    onChange={(e) =>
                                        setData('reason_note', e.target.value)
                                    }
                                />
                            </Field>
                        ) : null}
                        {data.kind === 'not_with_student' ? (
                            <p className="text-sm">
                                Einen Grund erfassen wir hier nicht. Die Schule
                                fragt nach, wenn es nötig ist.
                            </p>
                        ) : null}
                        <div>
                            <SaveButton
                                changed={form.isDirty}
                                type="submit"
                                size="lg"
                                loading={form.processing}
                            >
                                {replaces ? 'Gesuch ersetzen' : 'Gesuch senden'}
                            </SaveButton>
                        </div>
                    </form>
                )}
            </PageSection>
            <AlertDialog
                open={withdrawing !== null}
                onOpenChange={(isOpen) =>
                    isOpen ? null : setWithdrawing(null)
                }
                title="Gesuch zurückziehen?"
                description="Das Gesuch wird sofort gelöscht. Bis zur Frist können Sie ein neues stellen."
                confirmLabel="Zurückziehen"
                tone="destructive"
                onConfirm={() => {
                    if (withdrawing) {
                        router.delete(`/eltern/gesuch/${withdrawing.id}`, {
                            preserveScroll: true,
                        });
                    }
                    setWithdrawing(null);
                }}
            />
        </ParentLayout>
    );
}
