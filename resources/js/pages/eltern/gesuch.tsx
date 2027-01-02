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
import { useParentText } from '@/lib/parent-language';

type OwnWish = {
    id: string;
    kind: string;
    kind_label: string;
    /** null bei «mit / nicht mit Kind»: Der Name wird nicht mehr angezeigt */
    detail: string | null;
    received_on: string | null;
    /** ohne Brief gesendet, gilt erst nach der Bestätigung durch die Schule (#1046) */
    pending: boolean;
    /** der Rückzug wartet auf diese Bestätigung */
    withdrawing: boolean;
    /** ein neues Gesuch derselben Art wartet und ersetzt dieses */
    replaced: boolean;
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
    const { t, ts } = useParentText();
    const [withdrawing, setWithdrawing] = useState<OwnWish | null>(null);
    const form = useForm(EMPTY);
    // auch Meldungen vom Zurückziehen, das nicht über das Formular läuft
    const { errors, parentLimited: limited } = usePage<{
        errors: Record<string, string | undefined>;
        parentLimited?: boolean;
    }>().props;
    const { data, setData } = form;
    const withStudent =
        data.kind === 'with_student' || data.kind === 'not_with_student';
    const replaces = wishes.some((w) => w.kind === data.kind);

    return (
        <ParentLayout
            signedIn
            session={session}
            hero={{
                title: t('Einteilungsgesuch'),
                subtitle: t(
                    'Übertritt von {0} · {1}',
                    portal.given_name,
                    ts(portal.school_year),
                ),
            }}
        >
            <Head title={t('Einteilungsgesuch – Zugang Übertritt')} />
            <div className="flex flex-col items-start gap-2">
                {wishes.length > 0 ? (
                    <Badge variant="success">{t('Eingegangen')}</Badge>
                ) : open ? (
                    <Badge variant="outline">{t('Kein Gesuch')}</Badge>
                ) : null}
                <p>
                    {t(
                        'Haben Sie einen Wunsch, wie Ihr Kind in der Sekundarschule eingeteilt wird? Das Gesuch ist freiwillig.',
                    )}
                    {dueOn ? t(' Möglich bis {0}.', formatDate(dueOn)) : ''}
                </p>
            </div>
            {errors.wish ? (
                <Alert variant="destructive" announce>
                    {ts(errors.wish)}
                </Alert>
            ) : null}
            <PageSection
                number={1}
                title={t('Ihre Gesuche')}
                columns={1}
                description={
                    <SectionNote>
                        {t(
                            'Die Schule prüft Ihr Gesuch bei der Einteilung. Ein Anspruch besteht nicht. Die andere erziehungsberechtigte Person sieht Ihr Gesuch hier nicht.',
                        )}
                    </SectionNote>
                }
            >
                {wishes.length === 0 ? (
                    <p>
                        {open
                            ? t('Kein Gesuch gestellt.')
                            : t('Kein Gesuch zum Anzeigen.')}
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
                                        {ts(wish.kind_label)}
                                        {wish.detail ? `: ${wish.detail}` : ''}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {t(
                                            'Eingegangen am {0}',
                                            formatDate(wish.received_on),
                                        )}
                                    </p>
                                    {wish.pending || wish.withdrawing ? (
                                        <Badge variant="warning">
                                            {wish.pending
                                                ? t('Wartet auf Bestätigung')
                                                : t(
                                                      'Rückzug wartet auf Bestätigung',
                                                  )}
                                        </Badge>
                                    ) : null}
                                    {wish.replaced ? (
                                        <Badge variant="info">
                                            {t(
                                                'Wird durch Ihr neues Gesuch ersetzt',
                                            )}
                                        </Badge>
                                    ) : null}
                                    {wish.detail === null ? (
                                        <p className="text-sm text-muted-foreground">
                                            {t(
                                                'Der Name ist bei der Schule. Hier wird er zum Schutz des anderen Kindes nicht mehr angezeigt.',
                                            )}
                                        </p>
                                    ) : null}
                                </div>
                                {open && !wish.withdrawing && !wish.replaced ? (
                                    <Button
                                        variant="outline"
                                        size="lg"
                                        aria-label={t(
                                            'Gesuch «{0}» zurückziehen',
                                            ts(wish.kind_label),
                                        )}
                                        onClick={() => setWithdrawing(wish)}
                                    >
                                        {t('Zurückziehen')}
                                    </Button>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
                {wishes.length > 0 ? (
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Einen Grund oder Hinweis zeigen wir nach dem Senden nicht mehr an.',
                        )}
                    </p>
                ) : null}
                <p className="text-sm text-muted-foreground">
                    {open
                        ? t(
                              'Die Schule kann Gesuche früher löschen, wenn sie sie nicht mehr braucht. Gesuche zu anderen Kindern zeigen wir nach der Frist nicht mehr an.',
                          )
                        : t(
                              'Gesuche zu anderen Kindern zeigen wir nach der Frist nicht mehr an.',
                          )}
                </p>
            </PageSection>
            <PageSection
                number={2}
                title={
                    wishes.length > 0
                        ? t('Gesuch ergänzen oder ändern')
                        : t('Gesuch stellen')
                }
                columns={1}
            >
                {!open ? (
                    <p>
                        {dueOn
                            ? t(
                                  'Eine Eingabe ist hier nicht mehr möglich. Bitte wenden Sie sich an die Schule.',
                              )
                            : t(
                                  'Die Schule hat noch keine Frist für Einteilungsgesuche festgelegt. Bitte schauen Sie später wieder vorbei.',
                              )}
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
                        <Alert variant="info" title={t('Bitte beachten')}>
                            {t(
                                'Die Verwaltung und die Schulleitung der Sekundarschule lesen Ihr Gesuch und brauchen es nur für die Einteilung. Die jetzige Klassenlehrperson sieht nur, dass und wann ein Gesuch eingegangen ist. Es wird einen Monat nach Beginn des neuen Schuljahrs gelöscht, bei einem Rekurs nach dessen Abschluss. Kann die Schule den Namen eines Kindes nicht zuordnen, löscht sie das Gesuch 30 Tage nach der Frist. Schreiben Sie keine Angaben zur Gesundheit.',
                            )}
                        </Alert>
                        <RadioGroup
                            legend={t('Was wünschen Sie?')}
                            name="kind"
                            required
                            value={data.kind || null}
                            onChange={(kind) =>
                                setData({ ...EMPTY, kind: String(kind) })
                            }
                            error={ts(errors.kind)}
                            options={kinds.map((kind) => ({
                                ...kind,
                                label: ts(kind.label),
                            }))}
                        />
                        {replaces ? (
                            <Alert variant="info" announce>
                                {t(
                                    'Zu dieser Art haben Sie schon ein Gesuch. Das neue ersetzt das bisherige.',
                                )}
                            </Alert>
                        ) : null}
                        {data.kind === 'school_house' ? (
                            <Field
                                label={t('Schulhaus')}
                                required
                                error={ts(errors.secondary_school_house_id)}
                            >
                                <NativeSelect
                                    placeholder={t('Bitte wählen')}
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
                                label={t('Vorname und Name des anderen Kindes')}
                                hint={t(
                                    'Nur den Namen, keine weiteren Angaben zum Kind.',
                                )}
                                required
                                error={ts(errors.named_person)}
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
                                label={t(
                                    'Name der Lehrperson der Sekundarschule',
                                )}
                                required
                                error={ts(errors.teacher_name)}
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
                                label={t('Grund (freiwillig)')}
                                error={ts(errors.reason_code)}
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
                                    <option value="">{t('Kein Grund')}</option>
                                    {reasons.map((r) => (
                                        <option key={r.value} value={r.value}>
                                            {ts(r.label)}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Field>
                        ) : null}
                        {data.reason_code !== '' ? (
                            <Field
                                label={t(
                                    'Kurzer Hinweis zum Grund (freiwillig)',
                                )}
                                hint={t(
                                    'Höchstens {0} Zeichen. Keine Angaben zur Gesundheit und nichts über andere Kinder. Den Hinweis lesen nur die Schulleitung und die Administration der Sekundarschule.',
                                    MAX_NOTE,
                                )}
                                error={ts(errors.reason_note)}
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
                                {t(
                                    'Einen Grund erfassen wir hier nicht. Die Schule fragt nach, wenn es nötig ist.',
                                )}
                            </p>
                        ) : null}
                        <div>
                            <SaveButton
                                changed={form.isDirty}
                                type="submit"
                                size="lg"
                                loading={form.processing}
                            >
                                {replaces
                                    ? t('Gesuch ersetzen')
                                    : t('Gesuch senden')}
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
                title={t('Gesuch zurückziehen?')}
                description={
                    limited && !withdrawing?.pending
                        ? t(
                              'Das Gesuch gilt weiter, bis die Schule den Rückzug mit Ihnen bestätigt hat.',
                          )
                        : t(
                              'Das Gesuch wird sofort gelöscht. Bis zur Frist können Sie ein neues stellen.',
                          )
                }
                confirmLabel={t('Zurückziehen')}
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
