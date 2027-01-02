import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import type { InertiaFormProps } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Field,
    Input,
    NativeSelect,
    Tabs,
    Textarea,
    cn,
    buttonClasses,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import {
    ArrowLeft,
    ArrowRight,
    CalendarDays,
    Camera,
    MessageCircleQuestion,
    CircleAlert,
    CircleCheck,
    ClipboardCheck,
    FileText,
    GraduationCap,
    HandHeart,
    IdCard,
    Info,
    PenLine,
    Send,
    StickyNote,
    Users,
    UsersRound,
} from '@eduksx/ui/lucide';
import { useEffect, useRef, useState } from 'react';
import { postJson } from '@/lib/post-json';
import { AttendanceChoice } from '@/components/attendance-choice';
import { ChoiceGroup } from '@/components/choice-group';
import DemoHint from '@/components/demo-hint';
import {
    DigitalSignatures,
    joinLabels,
    signatureStateOf,
    signedOnsite,
} from '@/components/digital-signatures';
import {
    FormDocuments,
    decisionDocument,
    personalDocuments,
} from '@/components/form-documents';
import { menuSteps, PageStepNav } from '@/components/form-menu';
import { FormPart, PartState } from '@/components/form-part';
import {
    Decision1View,
    Decision2View,
    guardianNames,
    GuardiansView,
    ParentTalkView,
    PersonalView,
    PreliminaryTalkView,
    RemarksView,
    SchoolingView,
    SecondTalkView,
} from '@/components/form-read-view';
import { GuideHelp } from '@/components/guide-help';
import { HandoverConsent } from '@/components/handover-consent';
import { ImageConsentResult } from '@/components/image-consent-result';
import { OnsiteSignatures } from '@/components/onsite-signature';
import { ParentDecisionMail } from '@/components/parent-decision-mail';
import { ParentWishesSection } from '@/components/parent-wishes';
import { PersonSwitch } from '@/components/person-switch';
import { PictureBand } from '@/components/picture-band';
import { SaveButton } from '@/components/save-button';
import { SaveConflict, showSaveConflict } from '@/components/save-conflict';
import { SchoolDetails } from '@/components/school-details';
import type { SchoolDetailValues } from '@/components/school-details';
import { SecondTalkAppointment } from '@/components/second-talk-appointment';
import { SecondTalkRequest } from '@/components/second-talk-request';
import { StickyActions } from '@/components/sticky-actions';
import { TalkDateMail } from '@/components/talk-date-mail';
import { useLeaveGuard } from '@/hooks/use-leave-guard';
import TransitionLayout from '@/layouts/transition-layout';
import { afterOwnSave } from '@/lib/after-save';
import {
    availableStep,
    FORM_STEPS,
    isStep,
    partOfField,
    stepFromHash,
    stepHash,
    stepOfField,
    visibleSteps,
} from '@/lib/form-steps';
import type { StepId } from '@/lib/form-steps';
import { AUTHORITY_HINT } from '@/lib/guardian-authority';
import { formatDate } from '@/types/shared';
import type {
    TeacherNumber,
    Decision,
    Guardian,
    TransitionFormData,
    TransitionFormProps,
} from '@/types/transition-form';

const EMPTY_REMARKS: TransitionFormData['remarks'] = {
    remarks: '',
    remarks_signed_place: '',
    remarks_signed_on: '',
};

/** Formular ohne die weiteren Angaben, die nach einem Nein der Eltern gelöscht sind (#1081) */
function withoutFurther(
    data: TransitionFormData,
    stored: TransitionFormProps,
): TransitionFormData {
    return {
        ...data,
        schooling: stored.schooling,
        special_needs_required: false,
        ze1: { ...data.ze1, conversation_remark: '', has_attachments: false },
        ze2: { ...data.ze2, conversation_remark: '', file_note: '' },
        remarks: EMPTY_REMARKS,
    };
}

/** Termin des Zuteilungsgesprächs (#198) in den Schritten «Gespräch» und «Zuteilungsentscheid 1». */
function AppointmentHint({
    appointment,
}: {
    appointment: TransitionFormProps['conversation_appointment'];
}) {
    return (
        <Alert variant="info">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                <p className="mr-auto">
                    <strong>Zuteilungsgespräch</strong>
                    {appointment?.date
                        ? ` · ${formatDate(appointment.date)}${appointment.time ? `, ${appointment.time} Uhr` : ''} · Ort: ${appointment.place ?? 'noch offen'}`
                        : ' · Kein Termin geplant'}
                </p>
                <Link
                    href="/uebertritt/gespraeche"
                    className="underline underline-offset-4"
                >
                    Gespräche planen
                </Link>
            </div>
        </Alert>
    );
}

/**
 * Fehlende AHV-Nummer nachtragen (RS11): eigener Weg neben dem Formular. Die Nummer wird nach dem Speichern nicht mehr angezeigt;
 * ungespeicherte Angaben im Formular bleiben stehen.
 */
function MissingSocialSecurityNumber({
    studentId,
    number,
    form,
}: {
    studentId: string;
    number: TeacherNumber;
    /** in der Seite geführt, damit die Eingabe einen Schrittwechsel übersteht */
    form: InertiaFormProps<{ social_security_number: string }>;
}) {
    if (!number.editable) {
        return number.viewable ? (
            <NumberCheck studentId={studentId} />
        ) : number.state === 'received' ? (
            <p className="text-sm">
                Der Nachtrag der AHV-Nummer ist eingegangen. Die Schulverwaltung
                prüft ihn.
            </p>
        ) : number.state === 'mismatch' ? (
            <p className="text-sm">
                Sie haben gemeldet, dass die AHV-Nummer nicht stimmt. Die
                Schulverwaltung prüft sie.
            </p>
        ) : number.state === 'recorded' ? (
            <p className="text-sm">
                Die AHV-Nummer ist erfasst. Sie wird hier aus Datenschutzgründen
                nicht angezeigt. Korrekturen macht die Schulverwaltung.
            </p>
        ) : (
            <Alert variant="warning">
                Die AHV-Nummer fehlt. Die Schulverwaltung ergänzt sie.
            </Alert>
        );
    }

    return (
        <>
            <Field
                label="Fehlende AHV-Nummer"
                hint="Beispiel: 756.1234.5678.97. Die Schulverwaltung prüft den Nachtrag. Ohne Nummer können Sie das Formular trotzdem abschliessen."
                error={form.errors.social_security_number}
            >
                <Input
                    type="text"
                    name="ahv-nummer"
                    autoComplete="off"
                    maxLength={16}
                    value={form.data.social_security_number}
                    onChange={(e) =>
                        form.setData('social_security_number', e.target.value)
                    }
                />
            </Field>
            <div>
                <SaveButton
                    changed={form.data.social_security_number.trim() !== ''}
                    type="button"
                    variant="outline"
                    loading={form.processing}
                    onClick={() =>
                        form.put(
                            `/uebertritt/kinder/${studentId}/ahv-nummer${stepHash('daten')}`,
                            {
                                preserveScroll: true,
                                preserveState: true,
                                // lock_version bleibt beim Ladestand, sonst übersähe das Formular eine Änderung von anderswo
                                only: [
                                    'social_security_number',
                                    'errors',
                                    'flash',
                                ],
                                onSuccess: () => form.reset(),
                            },
                        )
                    }
                >
                    AHV-Nummer speichern
                </SaveButton>
            </div>
        </>
    );
}

/** Erfasste AHV-Nummer kontrollieren (#1081): auf Knopfdruck anzeigen, mit Eintrag im Protokoll, und eine falsche melden */
function NumberCheck({ studentId }: { studentId: string }) {
    const base = `/uebertritt/kinder/${studentId}/ahv-nummer`;
    const [value, setValue] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);
    const [asking, setAsking] = useState(false);
    const show = async () => {
        setBusy(true);
        const result = await postJson<{ social_security_number: string }>(
            `${base}/anzeigen`,
        ).catch(() => null);
        setBusy(false);
        setFailed(!result?.ok);
        setValue(
            result?.ok ? (result.data?.social_security_number ?? null) : null,
        );
    };
    const report = () =>
        new Promise<void>((resolve) => {
            router.post(
                `${base}/abweichung${stepHash('daten')}`,
                {},
                {
                    preserveScroll: true,
                    preserveState: true,
                    only: ['social_security_number', 'errors', 'flash'],
                    onFinish: () => resolve(),
                },
            );
        });

    return (
        <div className="flex flex-col gap-3">
            <p className="text-sm">
                Bitte kontrollieren Sie die erfasste AHV-Nummer, zum Beispiel
                anhand der Angaben der Eltern. Jede Anzeige wird protokolliert.
            </p>
            <p
                role="status"
                className={cn('text-sm', value === null && 'sr-only')}
            >
                {value !== null ? (
                    <>
                        AHV-Nummer:{' '}
                        <strong className="tabular-nums">{value}</strong>
                    </>
                ) : null}
            </p>
            {failed ? (
                <Alert variant="destructive" announce>
                    Die AHV-Nummer lässt sich nicht anzeigen. Bitte die Seite
                    neu laden.
                </Alert>
            ) : null}
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    loading={busy}
                    onClick={() =>
                        value === null ? void show() : setValue(null)
                    }
                >
                    {value === null ? 'AHV-Nummer anzeigen' : 'Ausblenden'}
                </Button>
                {value !== null ? (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setAsking(true)}
                    >
                        Die Nummer stimmt nicht
                    </Button>
                ) : null}
            </div>
            <AlertDialog
                open={asking}
                onOpenChange={setAsking}
                title="AHV-Nummer als falsch melden?"
                description="Die Schulverwaltung prüft die Nummer und berichtigt sie. Hier können Sie sie danach nicht mehr anzeigen, bis sie geprüft ist."
                confirmLabel="Melden"
                onConfirm={report}
            />
        </div>
    );
}

/** nach dem Personenwechsel den Fokus auf die Überschrift des Schritts setzen: Die Seite wird neu aufgebaut */
let focusAfterSwitch = false;

const currentStep = (): StepId =>
    stepFromHash(typeof window === 'undefined' ? '' : window.location.hash);

function firstOpenPart(props: TransitionFormProps, readOnly: boolean): string {
    if (readOnly || !props.personal.reviewed) {
        return 'personal';
    }
    if (!props.schooling.reviewed) {
        return 'schooling';
    }

    return props.data_checked ? 'special_needs' : 'guardians';
}

/**
 * L4 Formular je Kind nach Formular der Sekundarschule (Stories D1–D3, E1–E2, #919): ein Schritt aufs Mal, gewählt im Menü
 * «Zuteilung»; nach dem Abschluss als Datenansicht. Beilage «Fördermassnahmen» als eigene Seite. Seitentitel ohne Namen
 * (UI-Plan §5).
 */
export default function TransitionStudentForm(props: TransitionFormProps) {
    const { student, missing } = props;
    // nach dem Abschluss oder nach Ablauf der Frist (H1) nur noch lesen
    const readOnly = student.submitted || student.locked;
    const classic = useStil() === 'klassisch';
    const ssnForm = useForm({ social_security_number: '' });
    // beim Öffnen: der erste Teil, der noch etwas braucht; zum Lesen die Personalien
    const [openPart] = useState(() => firstOpenPart(props, readOnly));
    const [signatureWay, setSignatureWay] = useState<'onsite' | 'digital'>(() =>
        props.onsite.documents.some((d) => d.signers.some((x) => x.signed))
            ? 'onsite'
            : 'digital',
    );
    // Stand beim Laden: Wird die Klasse inzwischen wieder geöffnet, darf ein nicht angezeigtes Feld nichts überschreiben
    const [originVisible] = useState(props.origin_visible);
    const [confirming, setConfirming] = useState(false);
    const [sending, setSending] = useState<'offen' | 'vor-ort' | null>(null);
    const ready = props.signature.documents.filter(
        (d) => !d.active && d.problems.length === 0,
    );
    const sendable = ready.filter((d) => !signedOnsite(d));
    // vor Ort fertig: nur auf ausdrücklichen Wunsch auch digital (#858, Auflage 610)
    const again = ready.filter(signedOnsite);
    const form = useForm<TransitionFormData>({
        // Stand zu diesen Eingaben, folgt nur dem eigenen Speichern (#604)
        lock_version: props.lock_version,
        personal: props.personal,
        schooling: props.schooling,
        data_checked: props.data_checked,
        special_needs_required: props.special_needs_required,
        guardians: props.guardians,
        preliminary_talk_on: props.preliminary_talk_on,
        preliminary_talk_planned_on: props.preliminary_talk_planned_on,
        preliminary_talk_shared: props.preliminary_talk_shared,
        preliminary_talk_with: props.preliminary_talk_with,
        ze1: props.ze1,
        ze2: props.ze2,
        remarks: props.remarks ?? EMPTY_REMARKS,
    });
    const schoolForm = props.school_form;
    // nach einem Nein der Eltern keine weiteren Angaben mehr (#1081)
    const further = props.handover.collects;
    const formsV8 = props.forms_v8;
    /** gemeinsames Dokument «Formular» für beide Zuteilungsentscheide (Blätter vor V8) */
    const combinedForm = schoolForm && !formsV8;
    const documentBase = `/uebertritt/kinder/${props.student.id}`;
    const decisionPdf = (stage: 1 | 2) =>
        decisionDocument(
            documentBase,
            stage,
            formsV8,
            props.signature_placeholders,
        );
    const specialNeedsPage = props.special_needs_page;
    // Zusatzformular (Z7, #202): gespeicherter Stand; die Rückseite gibt es nur, wenn sie erforderlich ist
    const specialNeedsRequired =
        specialNeedsPage && props.special_needs_required;
    // Ausschalten mit vorhandenen Angaben: erst nach Rückfrage, dann löscht das Speichern die Angaben der Rückseite
    const [discardAsk, setDiscardAsk] = useState(false);
    const [discard, setDiscard] = useState(false);
    // Fehler vom Abschliessen (router.post) stehen in den Seiten-Props, nicht im Formular
    const page = usePage<{
        errors: Record<string, string | undefined>;
        features?: Record<string, boolean> | null;
    }>();
    // Deepsign ist eine Option (#347): ohne sie kein Hinweis darauf
    const deepsign = page.props.features?.deepsign === true;
    const pageErrors = page.props.errors;
    const errors: Record<string, string | undefined> = {
        ...pageErrors,
        ...(form.errors as Record<string, string | undefined>),
    };
    const ze2Visible = form.data.ze1.parent_consent === 'disagreed';

    // Schritte (#193): ein Formular-Zustand, der Schritt steht im URL-Fragment
    // Schritt «Sonderpädagogik» nur mit «Ja» (gespeichert oder gerade gewählt, #293 L7)
    const specialNeedsVisible =
        specialNeedsPage && form.data.special_needs_required;
    const steps = visibleSteps(ze2Visible, specialNeedsVisible);
    const [requestedStep, setRequestedStep] = useState<StepId>(currentStep);
    const step = availableStep(requestedStep, steps);
    const stepIndex = steps.findIndex((s) => s.id === step);
    const errorSteps = new Set(
        Object.entries(errors)
            .filter(([, message]) => message)
            .map(([key]) => stepOfField(key))
            .filter((id): id is StepId => id !== null),
    );
    const headingRef = useRef<HTMLHeadingElement>(null);
    const focusHeading = useRef(false);
    /** Teil des Schritts, zu dem ein Link «Noch offen» führt */
    const [wantedPart, setWantedPart] = useState<{
        id: string | null;
        count: number;
    }>({ id: null, count: 0 });
    const goTo = (id: StepId, part: string | null = null) => {
        if (part !== null) {
            setWantedPart(({ count }) => ({ id: part, count: count + 1 }));
        }
        if (id === step) {
            headingRef.current?.focus();
        } else {
            focusHeading.current = true;
            setRequestedStep(id);
        }
    };
    const errorParts = new Set(
        Object.entries(errors)
            .filter(([, message]) => message)
            .map(([key]) => partOfField(key)),
    );
    const partState = (part: string) => ({
        error:
            errorParts.has(part) ||
            (part === 'personal' &&
                ssnForm.errors.social_security_number !== undefined),
        reveal: wantedPart.id === part ? wantedPart.count : 0,
    });
    // Fragment nachführen, auch nach dem Speichern (Inertia setzt die Adresse neu)
    useEffect(() => {
        const hash = stepHash(step);
        if (window.location.hash !== hash) {
            window.history.replaceState(window.history.state, '', hash);
        }
    });
    // Zurück/Vorwärts im Browser oder ein geänderter Link mit Fragment
    useEffect(() => {
        const onHashChange = () => setRequestedStep(currentStep());
        window.addEventListener('hashchange', onHashChange);

        return () => window.removeEventListener('hashchange', onHashChange);
    }, []);
    // Fokus nach einem Schrittwechsel auf die Überschrift des Schritts (nicht beim ersten Laden)
    useEffect(() => {
        if (focusHeading.current) {
            focusHeading.current = false;
            headingRef.current?.focus();
        }
    }, [step]);
    useEffect(() => {
        if (focusAfterSwitch) {
            focusAfterSwitch = false;
            headingRef.current?.focus();
        }
    }, []);
    const next = steps[stepIndex + 1] ?? null;
    const previous = stepIndex > 0 ? steps[stepIndex - 1] : null;
    // ohne Gespräch: Verzicht (#879), früher Korrespondenzweg (U35); kein Gesprächsdatum und kein Ort
    const talkMode = form.data.ze1.conversation_mode;
    const withoutTalk = talkMode === 'waived' || talkMode === 'correspondence';

    const set = (
        section: 'personal' | 'ze1' | 'ze2' | 'remarks',
        key: string,
        value: unknown,
    ) =>
        form.setData((data) => ({
            ...data,
            [section]: { ...data[section], [key]: value },
        }));
    const setGuardian = (
        position: '1' | '2',
        key: keyof Guardian,
        value: string,
    ) =>
        form.setData((data) => ({
            ...data,
            guardians: {
                ...data.guardians,
                [position]: { ...data.guardians[position], [key]: value },
            },
            // anderer Name, vielleicht andere Person: Anwesenheit neu wählen (#831, Auflage 2247)
            ...(key === 'last_name' || key === 'first_name'
                ? {
                      ze1: { ...data.ze1, guardians_present: [] },
                      ze2: { ...data.ze2, guardians_present: [] },
                  }
                : {}),
        }));
    // Erziehungsberechtigte mit Namen; die Anwesenheit braucht es nur bei zweien (#831), nur sie unterschreiben (#877)
    const persons = (['1', '2'] as const)
        .filter(
            (p) =>
                form.data.guardians[p].last_name.trim() !== '' &&
                form.data.guardians[p].authority === 'parental',
        )
        .map((p) => {
            const g = form.data.guardians[p];
            const relation = props.relationships.find(
                (r) => r.value === g.relationship_type,
            )?.label;

            return {
                position: Number(p),
                label: [
                    `${g.first_name} ${g.last_name}`.trim(),
                    relation ? `(${relation})` : '',
                ]
                    .filter(Boolean)
                    .join(' '),
            };
        });

    /** eigener Knopf neben dem Formular: eine getippte Nummer nicht stillschweigend liegen lassen */
    const socialSecurityNumberTyped = (): boolean => {
        if (ssnForm.data.social_security_number.trim() === '') {
            return false;
        }
        ssnForm.setError(
            'social_security_number',
            'Die AHV-Nummer ist noch nicht gespeichert. Bitte zuerst «AHV-Nummer speichern» wählen oder das Feld leeren.',
        );
        goTo('daten', 'personal');
        // erst nach dem Aufklappen ist das Feld ansteuerbar
        window.setTimeout(() =>
            document
                .querySelector<HTMLInputElement>('input[name="ahv-nummer"]')
                ?.focus(),
        );

        return true;
    };

    /** Entwurf speichern; mit `then` danach zu diesem Schritt («Weiter»), mit `after` danach abschliessen. */
    const save = (
        then?: StepId,
        after?: { saved: (lockVersion: number) => void; failed: () => void },
    ) => {
        if (step === 'daten' && socialSecurityNumberTyped()) {
            after?.failed();

            return;
        }
        // ohne Formular der Sekundarschule keine Bemerkungen und kein Gymnasium/Privatschule senden (#124)
        form.transform(
            ({
                remarks,
                special_needs_required: required,
                personal: { nationality_code: nationality, ...personal },
                schooling,
                preliminary_talk_with: talkWith,
                ...rest
            }) => {
                const data = {
                    ...rest,
                    // nur geändert (#1080): eine offene Seite trägt keine inzwischen ersetzte Person ein
                    ...(talkWith === props.preliminary_talk_with
                        ? {}
                        : { preliminary_talk_with: talkWith || null }),
                    // nur Geändertes: eine offene Seite löscht nicht, was ein Import inzwischen ergänzt hat
                    schooling: Object.fromEntries(
                        Object.entries(schooling).filter(
                            ([key, value]) =>
                                key === 'reviewed' ||
                                value !==
                                    props.schooling[
                                        key as keyof SchoolDetailValues
                                    ],
                        ),
                    ),
                    personal: originVisible
                        ? { ...personal, nationality_code: nationality }
                        : personal,
                };
                // Zusatzformular nur mit Rückseite in der Einschulung (Z7)
                const specialNeeds = specialNeedsPage
                    ? {
                          special_needs_required: required,
                          special_needs_discard: discard,
                      }
                    : {};
                if (schoolForm) {
                    return {
                        ...data,
                        ...specialNeeds,
                        remarks,
                    };
                }
                const {
                    is_registered_gymnasium: _gymnasium,
                    is_registered_private_school: _privateSchool,
                    is_registered_sport_school: _sportSchool,
                    ...ze1
                } = data.ze1;

                return {
                    ...data,
                    ...specialNeeds,
                    ze1,
                };
            },
        );
        const saved = afterOwnSave(form);
        const sent = form.data;
        // Fragment in der Adresse: Inertia behält es nach der Weiterleitung zurück auf diese Seite
        form.put(`/uebertritt/kinder/${student.id}${stepHash(then ?? step)}`, {
            preserveScroll: true,
            onSuccess: (page) => {
                saved(page);
                // Standortgespräch (#744): Die Registry leert Datum und Freigabe, sobald das Gespräch stattgefunden hat
                const stored = page.props as unknown as TransitionFormProps;
                const talk = {
                    preliminary_talk_planned_on:
                        stored.preliminary_talk_planned_on,
                    preliminary_talk_shared: stored.preliminary_talk_shared,
                    preliminary_talk_with: stored.preliminary_talk_with,
                };
                form.setDefaults(talk);
                form.setData((data) =>
                    data.preliminary_talk_planned_on ===
                        sent.preliminary_talk_planned_on &&
                    data.preliminary_talk_shared ===
                        sent.preliminary_talk_shared &&
                    data.preliminary_talk_with === sent.preliminary_talk_with
                        ? { ...data, ...talk }
                        : data,
                );
                setDiscard(false);
                if (then) {
                    goTo(then);
                }
                after?.saved(stored.saved_version ?? sent.lock_version);
            },
            // Fehler: zum ersten Schritt mit Fehler (sonst bleibt der Fehler unsichtbar); Fragment nachführen,
            // weil die Anfrage den Folgeschritt in der Adresse trug
            onError: (fieldErrors) => {
                const target =
                    FORM_STEPS.map((s) => s.id).find((id) =>
                        Object.keys(fieldErrors).some(
                            (key) => stepOfField(key) === id,
                        ),
                    ) ?? step;
                goTo(target);
                window.history.replaceState(
                    window.history.state,
                    '',
                    stepHash(target),
                );
                if (fieldErrors.lock_version !== undefined) {
                    showSaveConflict();
                }
                after?.failed();
            },
        });
    };
    /** Offene Eingaben oder eine vorausgefüllte Planung, die erst mit dem Speichern gilt */
    const unsaved =
        !readOnly &&
        (form.isDirty ||
            (ze2Visible && props.ze2_prefilled && !form.wasSuccessful));
    // Verlassen über das Menü: nachfragen; beim Personenwechsel ist vorher gespeichert
    const leaving = useRef(false);
    const leaveGuard = useLeaveGuard(
        (!readOnly && form.isDirty) ||
            ssnForm.data.social_security_number.trim() !== '',
        'Ihre Eingaben in diesem Formular sind noch nicht gespeichert.',
        leaving,
    );
    const visitPerson = (id: string) => {
        leaving.current = true;
        focusAfterSwitch = true;
        router.visit(`/uebertritt/kinder/${id}${stepHash(step)}`, {
            onFinish: () => {
                leaving.current = false;
            },
        });
    };
    /** Person, zu der nach dem Speichern gewechselt wird (Auflage 2319) */
    const [switching, setSwitching] = useState<string | null>(null);
    const saveAndSwitch = () =>
        new Promise<void>((resolve) => {
            const id = switching;
            // Fehler stehen im Formular: das Fenster schliesst in jedem Fall
            save(undefined, {
                saved: () => {
                    resolve();
                    if (id) {
                        visitPerson(id);
                    }
                },
                failed: resolve,
            });
        });
    /** Personen mit elterlicher Sorge zur Wahl, mit wem das Standortgespräch vereinbart ist (#1080). */
    const guardianName = (place: '1' | '2') =>
        `${form.data.guardians[place].first_name} ${form.data.guardians[place].last_name}`.trim();
    const parental = (['1', '2'] as const).filter(
        (place) =>
            guardianName(place) !== '' &&
            form.data.guardians[place].authority === 'parental',
    );
    // was am Speichern hängt, steht in der Rückfrage
    const saveEffects = [
        ze2Visible && props.ze1.parent_consent !== 'disagreed'
            ? 'Die Sekundarschule erhält eine Anfrage für das Zweitgespräch.'
            : '',
        form.data.preliminary_talk_shared &&
        form.data.preliminary_talk_planned_on !== '' &&
        (!props.preliminary_talk_shared ||
            form.data.preliminary_talk_planned_on !==
                props.preliminary_talk_planned_on)
            ? 'Das Datum des Standortgesprächs wird im Elternzugang freigegeben.'
            : '',
        discard
            ? 'Die Angaben der Beilage «Fördermassnahmen» werden gelöscht.'
            : '',
    ].filter((text) => text !== '');
    /** Andere Person, gleicher Schritt (#919): offene Eingaben zuerst speichern, nach Rückfrage. */
    const switchTo = (id: string) => {
        if (socialSecurityNumberTyped()) {
            return;
        }
        if (unsaved) {
            setSwitching(id);
        } else {
            visitPerson(id);
        }
    };
    const forward = () => {
        if (next === null) {
            return;
        }
        if (readOnly) {
            goTo(next.id);
        } else {
            save(next.id);
        }
    };
    const submit = () =>
        new Promise<void>((resolve, reject) => {
            const failed = () => reject(new Error('nicht abschliessbar'));
            const close = (lockVersion: number) =>
                router.post(
                    `/uebertritt/kinder/${student.id}/abschliessen`,
                    { lock_version: lockVersion },
                    {
                        preserveScroll: true,
                        onSuccess: () => resolve(),
                        onError: failed,
                    },
                );
            // Abschliessen speichert mit: sonst gingen offene Eingaben verloren und das Formular wäre gesperrt
            if (unsaved) {
                save(undefined, { saved: close, failed });
            } else {
                close(form.data.lock_version);
            }
        });
    const conflict = errors.lock_version ?? pageErrors.lock_version;

    const sendForSignature = (onsite: boolean) =>
        new Promise<void>((resolve, reject) => {
            router.post(
                `/uebertritt/kinder/${student.id}/unterschrift${stepHash('abschluss')}`,
                { vor_ort: onsite },
                {
                    preserveScroll: true,
                    onSuccess: () => resolve(),
                    onError: () => reject(new Error('nicht versendet')),
                },
            );
        });

    const text = (
        section: 'personal' | 'remarks',
        key: string,
        label: string,
        options: {
            type?: string;
            max?: number;
            required?: boolean;
            hint?: string;
        } = {},
    ) => (
        <Field
            label={label}
            required={options.required}
            hint={options.hint}
            error={errors[`${section}.${key}`]}
        >
            <Input
                type={options.type ?? 'text'}
                maxLength={options.max}
                disabled={readOnly}
                value={(() => {
                    const v = (form.data[section] as Record<string, unknown>)[
                        key
                    ];

                    return typeof v === 'string' ? v : '';
                })()}
                onChange={(e) => set(section, key, e.target.value)}
            />
        </Field>
    );

    const decision = (stage: 'ze1' | 'ze2') => {
        const d = form.data[stage];
        const field = (
            key: Exclude<keyof Decision, 'levels' | 'guardians_present'>,
            label: string,
            type = 'text',
        ) => (
            <Field label={label} error={errors[`${stage}.${key}`]}>
                <Input
                    type={type}
                    disabled={readOnly}
                    value={d[key]}
                    onChange={(e) => set(stage, key, e.target.value)}
                />
            </Field>
        );

        // Anforderungsstufen je Niveaufach (#124); ohne Niveaufächer nichts
        const levels = (legendSuffix = '') =>
            props.school_model.subjects.map((subject) => (
                <ChoiceGroup
                    key={subject.value}
                    legend={`Anforderungsstufe ${subject.label}${legendSuffix}`}
                    name={`${stage}-level-${subject.value}`}
                    value={d.levels[subject.value] ?? ''}
                    options={props.school_model.levels}
                    disabled={readOnly}
                    error={errors[`${stage}.levels.${subject.value}`]}
                    onChange={(v) =>
                        set(stage, 'levels', {
                            ...d.levels,
                            [subject.value]: v,
                        })
                    }
                />
            ));

        return { d, field, levels };
    };

    const ze1 = decision('ze1');
    const ze2 = decision('ze2');

    const menu = menuSteps(
        ze2Visible,
        specialNeedsVisible,
        props.progress,
        errorSteps,
    );
    const imageConsent = props.image_consent ? (
        <p className="text-sm" role="note">
            <ImageConsentResult consent={props.image_consent} />
        </p>
    ) : null;
    const checkedState = (done: boolean) => (
        <PartState icon={done ? CircleCheck : CircleAlert} done={done}>
            {done ? 'Geprüft' : 'Noch zu bestätigen'}
        </PartState>
    );
    const remarksGiven = Object.values(form.data.remarks).some(
        (value) => value !== '',
    );

    // Stand des Formulars und der Unterschriften getrennt (#919)
    const formBadge = student.submitted ? (
        <Badge variant="success">Formular: abgeschlossen</Badge>
    ) : student.locked ? (
        <Badge variant="warning">Formular: Frist abgelaufen</Badge>
    ) : student.query_reason ? (
        <Badge variant="warning">Formular: Rückfrage</Badge>
    ) : (
        <Badge variant="secondary">Formular: in Arbeit</Badge>
    );
    const signatureState = signatureStateOf(
        props.signed,
        props.signature,
        props.onsite,
    );
    const signatureBadge = (
        <Badge variant={signatureState.variant}>
            Unterschriften: {signatureState.label}
        </Badge>
    );
    const onsitePanel = props.onsite.available ? (
        <OnsiteSignatures
            studentId={student.id}
            onsite={props.onsite}
            errors={errors}
        />
    ) : null;
    const canSend = sendable.length > 0 && !student.locked;
    // «Campus»: Hauptknopf unten in der Leiste, solange der digitale Weg gewählt ist
    const sendInBar =
        !classic &&
        step === 'abschluss' &&
        props.signature.available &&
        canSend &&
        (onsitePanel === null || signatureWay === 'digital');
    const digitalPanel = props.signature.available ? (
        <DigitalSignatures
            signature={props.signature}
            combinedForm={combinedForm}
            specialNeedsRequired={specialNeedsRequired}
            locked={student.locked}
            errors={errors}
            onSend={canSend && classic ? () => setSending('offen') : null}
            onSendAgain={again.length > 0 ? () => setSending('vor-ort') : null}
        />
    ) : null;

    return (
        <TransitionLayout
            form={{
                studentId: student.id,
                name: `${props.personal.given_name} ${props.personal.family_name}`,
                className: student.class,
                steps: menu,
                current: step,
                onSelect: goTo,
            }}
        >
            <Head title="Formular – Übertritt" />
            <PictureBand
                page="teacher_student"
                title={`${form.data.personal.given_name} ${form.data.personal.family_name}`}
                back={{
                    href: '/uebertritt/uebersicht',
                    label: 'Zur Klassenübersicht',
                }}
                badges={
                    <>
                        <Badge variant="outline">
                            Klasse {student.class}, {student.school}
                        </Badge>
                        {!student.submitted && !student.locked ? (
                            <Badge variant="outline">
                                Frist: {formatDate(student.due_on)}
                            </Badge>
                        ) : null}
                        {formBadge}
                        {signatureBadge}
                    </>
                }
                tools={
                    <PersonSwitch
                        persons={props.classmates}
                        current={student.id}
                        busy={form.processing}
                        onSelect={switchTo}
                    />
                }
            />
            <DemoHint />
            <SaveConflict message={conflict} />
            {student.query_reason ? (
                <Alert variant="warning" title="Rückfrage der Verwaltung">
                    Die Verwaltung hat das Formular wieder geöffnet. Grund:{' '}
                    {student.query_reason}. Bitte ergänzen oder korrigieren Sie
                    die Angaben und schliessen Sie das Formular erneut ab.
                    {student.query_contact
                        ? ` Ist nicht klar, welche Angabe gemeint ist, fragen Sie nach: ${student.query_contact}.`
                        : null}
                </Alert>
            ) : null}
            {student.submitted ? (
                <Alert variant="info">
                    Formular abgeschlossen · Nur Leserechte
                </Alert>
            ) : student.locked ? (
                <Alert variant="warning" title="Frist abgelaufen">
                    {student.locked_message}
                </Alert>
            ) : null}
            {Object.keys(missing).length > 0 && !readOnly ? (
                <Alert variant="warning" title="Noch offen für den Abschluss">
                    <ul className="list-disc pl-5">
                        {Object.entries(missing).map(([key, message]) => {
                            const target = stepOfField(key);

                            return (
                                <li key={key}>
                                    {target &&
                                    steps.some((s) => s.id === target) ? (
                                        <a
                                            href={stepHash(target)}
                                            className="underline underline-offset-4"
                                            onClick={(e) => {
                                                e.preventDefault();
                                                goTo(target, partOfField(key));
                                            }}
                                        >
                                            {message}
                                        </a>
                                    ) : (
                                        message
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </Alert>
            ) : null}

            <PageStepNav
                steps={menu}
                current={step}
                href={stepHash}
                onSelect={(id) => {
                    if (isStep(id)) {
                        goTo(id);
                    }
                }}
            />

            <div className="flex flex-col gap-6">
                {classic ? (
                    <h2
                        ref={headingRef}
                        tabIndex={-1}
                        className="text-xl font-semibold"
                    >
                        Schritt {stepIndex + 1} von {steps.length}:{' '}
                        {steps[stepIndex]?.label}
                    </h2>
                ) : (
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                        <h2
                            ref={headingRef}
                            tabIndex={-1}
                            className="font-title text-2xl font-bold tracking-tight sm:text-3xl"
                        >
                            {steps[stepIndex]?.label}
                        </h2>
                        <Badge variant="secondary">
                            Schritt {stepIndex + 1} von {steps.length}
                        </Badge>
                    </div>
                )}

                {step === 'daten' ? (
                    <>
                        <FormPart
                            title="Personalien"
                            icon={IdCard}
                            tone="sky"
                            open={openPart === 'personal'}
                            {...partState('personal')}
                            summary={
                                props.social_security_number?.state ===
                                    'missing' &&
                                (readOnly || form.data.personal.reviewed) ? (
                                    <PartState icon={CircleAlert} done={false}>
                                        AHV-Nummer fehlt
                                    </PartState>
                                ) : readOnly ? (
                                    `${props.personal.given_name} ${props.personal.family_name}`
                                ) : (
                                    checkedState(form.data.personal.reviewed)
                                )
                            }
                        >
                            {readOnly ? (
                                <PersonalView form={props} />
                            ) : (
                                <>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {text(
                                            'personal',
                                            'family_name',
                                            'Name',
                                            {
                                                max: 100,
                                                required: true,
                                            },
                                        )}
                                        {text(
                                            'personal',
                                            'given_name',
                                            'Vorname',
                                            {
                                                max: 100,
                                                required: true,
                                            },
                                        )}
                                        {text(
                                            'personal',
                                            'born_on',
                                            'Geburtsdatum',
                                            {
                                                type: 'date',
                                                required: true,
                                            },
                                        )}
                                        {originVisible
                                            ? text(
                                                  'personal',
                                                  'nationality_code',
                                                  'Nationalität (z. B. CH)',
                                                  {
                                                      max: 2,
                                                  },
                                              )
                                            : null}
                                        {text(
                                            'personal',
                                            'first_language_code',
                                            'Erstsprache (z. B. de)',
                                            {
                                                max: 3,
                                            },
                                        )}
                                        {text(
                                            'personal',
                                            'street_address',
                                            'Adresse',
                                            {
                                                max: 200,
                                            },
                                        )}
                                        {text(
                                            'personal',
                                            'postal_code',
                                            'PLZ',
                                            {
                                                max: 10,
                                            },
                                        )}
                                        {text('personal', 'locality', 'Ort', {
                                            max: 100,
                                        })}
                                        {text('personal', 'phone', 'Telefon', {
                                            max: 40,
                                        })}
                                    </div>
                                    <Checkbox
                                        label="Personalien geprüft und bestätigt"
                                        checked={form.data.personal.reviewed}
                                        disabled={readOnly}
                                        onChange={(e) =>
                                            set(
                                                'personal',
                                                'reviewed',
                                                e.target.checked,
                                            )
                                        }
                                        error={errors['personal.reviewed']}
                                    />
                                </>
                            )}{' '}
                            {props.social_security_number ? (
                                <MissingSocialSecurityNumber
                                    studentId={student.id}
                                    number={props.social_security_number}
                                    form={ssnForm}
                                />
                            ) : null}
                        </FormPart>
                        {props.special_needs_link ? (
                            <FormPart
                                title="Beilage «Fördermassnahmen»"
                                icon={Info}
                                tone="amber"
                            >
                                <p className="text-sm">
                                    Nur für ein Kind mit Massnahmen,
                                    Nachteilsausgleich oder besonderem
                                    Augenmerk. Zum Öffnen brauchen Sie einen
                                    Code der Sekundarschule. Schreiben Sie
                                    nichts davon in die Bemerkungen oder in eine
                                    E-Mail.
                                </p>
                                <Link
                                    href={`/uebertritt/kinder/${student.id}/rueckseite`}
                                    className={buttonClasses({
                                        variant: 'outline',
                                        className: 'self-start',
                                    })}
                                >
                                    Beilage öffnen
                                </Link>
                            </FormPart>
                        ) : props.protected_elsewhere ? (
                            <FormPart
                                title="Weitere Angaben"
                                icon={Info}
                                tone="amber"
                            >
                                <p className="text-sm">
                                    {props.protected_elsewhere === 'all'
                                        ? 'AHV-Nummer und sonderpädagogische Massnahmen'
                                        : 'Sonderpädagogische Massnahmen'}{' '}
                                    erfassen Sie hier nicht. Hat ein Kind
                                    Massnahmen, einen Nachteilsausgleich oder
                                    braucht es ein besonderes Augenmerk, melden
                                    Sie sich bei der Sekundarschule. Schreiben
                                    Sie nichts davon in die Bemerkungen oder in
                                    eine E-Mail.
                                </p>
                            </FormPart>
                        ) : null}

                        <FormPart
                            title="Schule und Unterricht"
                            icon={GraduationCap}
                            tone="violet"
                            open={openPart === 'schooling'}
                            {...partState('schooling')}
                            summary={
                                readOnly
                                    ? `${student.school} · ${student.class}`
                                    : checkedState(form.data.schooling.reviewed)
                            }
                        >
                            {readOnly ? (
                                <SchoolingView form={props} />
                            ) : (
                                <>
                                    <SchoolDetails
                                        fixed={{
                                            municipality: props.municipality,
                                            school: student.school,
                                            class: student.class,
                                        }}
                                        values={form.data.schooling}
                                        disabled={readOnly}
                                        errors={errors}
                                        onChange={(values) =>
                                            form.setData('schooling', values)
                                        }
                                    />
                                </>
                            )}
                        </FormPart>

                        <FormPart
                            title="Erziehungsberechtigte"
                            icon={Users}
                            tone="teal"
                            open={openPart === 'guardians'}
                            {...partState('guardians')}
                            summary={
                                props.parent_reports?.open ? (
                                    <PartState icon={CircleAlert} done={false}>
                                        Korrektur der Eltern offen
                                    </PartState>
                                ) : (
                                    guardianNames(form.data.guardians) ||
                                    'Keine Personen erfasst'
                                )
                            }
                        >
                            {props.parent_reports &&
                            (props.parent_reports.open ||
                                props.parent_reports.confirmed_on) ? (
                                <p className="text-sm" role="note">
                                    {props.parent_reports.confirmed_on
                                        ? `Die Eltern haben die Angaben im Elternzugang am ${formatDate(props.parent_reports.confirmed_on)} bestätigt. `
                                        : ''}
                                    {props.parent_reports.open
                                        ? 'Eine Korrektur der Eltern ist beim Sekretariat offen; es übernimmt sie in die Personalien.'
                                        : ''}
                                </p>
                            ) : null}
                            {classic ? imageConsent : null}
                            {readOnly ? (
                                <GuardiansView form={props} />
                            ) : (
                                (['1', '2'] as const).map((position) => (
                                    <fieldset
                                        key={position}
                                        className="grid gap-4 rounded-md border border-border p-4 sm:grid-cols-2"
                                    >
                                        <legend className="px-1 font-medium">
                                            Person {position}
                                        </legend>
                                        <Field
                                            label="Erziehungsberechtigt"
                                            className="sm:col-span-2"
                                            hint={`${AUTHORITY_HINT} Eine gespeicherte Einschränkung hebt nur das Sekretariat auf.`}
                                            error={
                                                errors[
                                                    `guardians.${position}.authority`
                                                ]
                                            }
                                        >
                                            <NativeSelect
                                                value={
                                                    form.data.guardians[
                                                        position
                                                    ].authority
                                                }
                                                disabled={readOnly}
                                                onChange={(e) =>
                                                    setGuardian(
                                                        position,
                                                        'authority',
                                                        e.target.value,
                                                    )
                                                }
                                            >
                                                {props.authorities
                                                    .slice(
                                                        props.authorities.findIndex(
                                                            (a) =>
                                                                a.value ===
                                                                props.guardians[
                                                                    position
                                                                ].authority,
                                                        ),
                                                    )
                                                    .map((a) => (
                                                        <option
                                                            key={a.value}
                                                            value={a.value}
                                                        >
                                                            {a.label}
                                                        </option>
                                                    ))}
                                            </NativeSelect>
                                        </Field>
                                        <Field label="Beziehung zum Kind">
                                            <NativeSelect
                                                value={
                                                    form.data.guardians[
                                                        position
                                                    ].relationship_type
                                                }
                                                placeholder="Bitte wählen"
                                                disabled={readOnly}
                                                onChange={(e) =>
                                                    setGuardian(
                                                        position,
                                                        'relationship_type',
                                                        e.target.value,
                                                    )
                                                }
                                            >
                                                {props.relationships.map(
                                                    (r) => (
                                                        <option
                                                            key={r.value}
                                                            value={r.value}
                                                        >
                                                            {r.label}
                                                        </option>
                                                    ),
                                                )}
                                            </NativeSelect>
                                        </Field>
                                        {(
                                            [
                                                ['last_name', 'Name', 'text'],
                                                [
                                                    'first_name',
                                                    'Vorname',
                                                    'text',
                                                ],
                                                ['email', 'E-Mail', 'email'],
                                                [
                                                    'mobile_phone',
                                                    'Mobile',
                                                    'tel',
                                                ],
                                            ] as const
                                        ).map(([key, label, type]) => (
                                            <Field
                                                key={key}
                                                label={label}
                                                error={
                                                    errors[
                                                        `guardians.${position}.${key}`
                                                    ]
                                                }
                                            >
                                                <Input
                                                    type={type}
                                                    disabled={readOnly}
                                                    value={
                                                        form.data.guardians[
                                                            position
                                                        ][key]
                                                    }
                                                    onChange={(e) =>
                                                        setGuardian(
                                                            position,
                                                            key,
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                        ))}
                                    </fieldset>
                                ))
                            )}
                        </FormPart>
                        {props.image_consent && !classic ? (
                            <FormPart
                                title="Aufnahmen und Weitergabe"
                                icon={Camera}
                                tone="rose"
                                open={false}
                                summary={
                                    <PartState
                                        icon={
                                            props.image_consent.answered <
                                            props.image_consent.persons
                                                ? CircleAlert
                                                : CircleCheck
                                        }
                                        done={
                                            props.image_consent.answered >=
                                            props.image_consent.persons
                                        }
                                    >
                                        {`${props.image_consent.answered} von ${props.image_consent.persons} Antworten`}
                                    </PartState>
                                }
                            >
                                {imageConsent}
                            </FormPart>
                        ) : null}

                        <FormPart
                            title="Mit den Eltern geprüft"
                            icon={ClipboardCheck}
                            tone="emerald"
                            open={openPart === 'data_checked'}
                            {...partState('data_checked')}
                            summary={
                                <PartState
                                    icon={
                                        form.data.data_checked
                                            ? CircleCheck
                                            : CircleAlert
                                    }
                                    done={form.data.data_checked}
                                >
                                    {form.data.data_checked
                                        ? props.data_checked_on
                                            ? formatDate(props.data_checked_on)
                                            : 'Wird mit dem Speichern vermerkt'
                                        : 'Noch offen'}
                                </PartState>
                            }
                        >
                            {readOnly ? (
                                <p className="text-sm">
                                    {props.data_checked && props.data_checked_on
                                        ? `Personalien und Erziehungsberechtigte mit den Eltern geprüft, vermerkt am ${formatDate(props.data_checked_on)}.`
                                        : 'Nicht vermerkt.'}
                                </p>
                            ) : (
                                <>
                                    <Checkbox
                                        label="Personalien und Erziehungsberechtigte mit den Eltern geprüft"
                                        checked={form.data.data_checked}
                                        disabled={readOnly}
                                        onChange={(e) =>
                                            form.setData(
                                                'data_checked',
                                                e.target.checked,
                                            )
                                        }
                                        error={errors.data_checked}
                                    />
                                    <p className="text-sm">
                                        {props.data_checked &&
                                        props.data_checked_on
                                            ? `Vermerkt am ${formatDate(props.data_checked_on)}. `
                                            : ''}
                                        Gespeichert wird nur der Zeitpunkt des
                                        Vermerks, keine Kopie der Angaben.
                                    </p>
                                </>
                            )}
                        </FormPart>
                        {specialNeedsPage ? (
                            <FormPart
                                title="Sonderpädagogische Massnahmen"
                                icon={HandHeart}
                                tone="amber"
                                open={openPart === 'special_needs'}
                                {...partState('special_needs')}
                                summary={
                                    form.data.special_needs_required
                                        ? 'Ja'
                                        : 'Nein'
                                }
                            >
                                {readOnly ? (
                                    <p className="text-sm">
                                        {form.data.special_needs_required
                                            ? 'Ja, mit der Beilage «Fördermassnahmen».'
                                            : 'Nein, keine Beilage erforderlich.'}
                                    </p>
                                ) : (
                                    <>
                                        <ChoiceGroup
                                            legend="Hat das Kind sonderpädagogische Massnahmen, einen Nachteilsausgleich oder braucht es ein besonderes Augenmerk?"
                                            name="special-needs-required"
                                            value={
                                                form.data.special_needs_required
                                                    ? 'yes'
                                                    : 'no'
                                            }
                                            disabled={readOnly}
                                            error={
                                                errors.special_needs_required
                                            }
                                            options={[
                                                { value: 'no', label: 'Nein' },
                                                {
                                                    value: 'yes',
                                                    label: 'Ja – Zusatzformular «Sonderpädagogische Massnahmen» ausfüllen',
                                                },
                                            ]}
                                            onChange={(v) => {
                                                if (
                                                    v === 'no' &&
                                                    props.special_needs_has_data
                                                ) {
                                                    setDiscardAsk(true);
                                                    return;
                                                }
                                                setDiscard(false);
                                                form.setData(
                                                    'special_needs_required',
                                                    v === 'yes',
                                                );
                                            }}
                                        />
                                        <p className="text-sm">
                                            Bei «Ja» folgt der Schritt
                                            «Sonderpädagogische Massnahmen» mit
                                            dem Zusatzformular (Beilage
                                            «Fördermassnahmen»). Aus
                                            Datenschutzgründen wird es getrennt
                                            vom übrigen Formular gedruckt und
                                            abgelegt; die Registry versendet es
                                            nie per E-Mail.
                                        </p>
                                        {discard ? (
                                            <Alert variant="warning">
                                                Beim Speichern werden die
                                                Angaben der Beilage
                                                «Fördermassnahmen» gelöscht.
                                            </Alert>
                                        ) : null}
                                    </>
                                )}
                            </FormPart>
                        ) : null}
                    </>
                ) : null}

                {step === 'gespraech' ? (
                    <>
                        <FormPart
                            title="Standortgespräch"
                            icon={UsersRound}
                            tone="teal"
                            help={
                                <GuideHelp
                                    chapter="gespraeche"
                                    label="Gesprächsvorbereitung anzeigen"
                                />
                            }
                            aside={
                                <Badge variant="outline">
                                    <CalendarDays aria-hidden />
                                    {student.preliminary_talk_due_on
                                        ? `Frist ${formatDate(student.preliminary_talk_due_on)}`
                                        : 'Frist Mitte Februar'}
                                </Badge>
                            }
                        >
                            <p className="text-sm">
                                Besprechen Sie mit den Eltern die
                                voraussichtliche Zuteilung.
                            </p>
                            {props.conversation_appointment?.date ? (
                                <AppointmentHint
                                    appointment={props.conversation_appointment}
                                />
                            ) : null}
                            {readOnly ? (
                                <>
                                    <PreliminaryTalkView form={props} />
                                    {props.talk_mail !== null &&
                                    props.preliminary_talk_on === '' ? (
                                        <TalkDateMail
                                            studentId={student.id}
                                            mail={props.talk_mail}
                                            planned={
                                                props.preliminary_talk_planned_on
                                            }
                                            stored={
                                                props.preliminary_talk_planned_on
                                            }
                                            readOnly
                                        />
                                    ) : null}
                                </>
                            ) : (
                                <>
                                    {form.data.preliminary_talk_on === '' ? (
                                        <>
                                            <p className="text-sm">
                                                Sprechen Sie das Datum mit der
                                                Lehrperson der Sekundarschule
                                                ab, bei Bedarf auch mit Ihrer
                                                Schulleitung.
                                                {props.talk_mail === null
                                                    ? ' Die Registry sendet dazu keine E-Mails.'
                                                    : ' Eine E-Mail geht nur hinaus, wenn Sie sie selbst auslösen.'}
                                            </p>
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <Field
                                                    label="Gespräch geplant am"
                                                    hint="Nur das Datum. Es wird gelöscht, sobald Sie eintragen, wann das Gespräch stattgefunden hat."
                                                    error={
                                                        errors.preliminary_talk_planned_on
                                                    }
                                                >
                                                    <Input
                                                        type="date"
                                                        disabled={readOnly}
                                                        value={
                                                            form.data
                                                                .preliminary_talk_planned_on
                                                        }
                                                        onChange={(e) =>
                                                            form.setData(
                                                                'preliminary_talk_planned_on',
                                                                e.target.value,
                                                            )
                                                        }
                                                        // ohne Datum keine Freigabe; erst beim Verlassen, weil das Feld
                                                        // auch während des Tippens leer ist
                                                        onBlur={(e) => {
                                                            if (
                                                                e.target
                                                                    .value ===
                                                                ''
                                                            ) {
                                                                form.setData(
                                                                    'preliminary_talk_shared',
                                                                    false,
                                                                );
                                                            }
                                                        }}
                                                    />
                                                </Field>
                                                {props.parent_preinfo !==
                                                    null &&
                                                parental.length > 0 ? (
                                                    <Field
                                                        label="Vereinbart mit"
                                                        hint="Sind Kontaktangaben geschützt, sieht nur diese Person das Datum online und erhält die E-Mail. Ohne Angabe sieht es dann niemand."
                                                        error={
                                                            errors.preliminary_talk_with
                                                        }
                                                    >
                                                        <NativeSelect
                                                            value={
                                                                form.data
                                                                    .preliminary_talk_with
                                                            }
                                                            disabled={
                                                                form.data
                                                                    .preliminary_talk_planned_on ===
                                                                ''
                                                            }
                                                            onChange={(e) =>
                                                                form.setData(
                                                                    'preliminary_talk_with',
                                                                    e.target
                                                                        .value as TransitionFormProps['preliminary_talk_with'],
                                                                )
                                                            }
                                                        >
                                                            <option value="">
                                                                Keine Angabe
                                                            </option>
                                                            {parental.map(
                                                                (place) => (
                                                                    <option
                                                                        key={
                                                                            place
                                                                        }
                                                                        value={
                                                                            place
                                                                        }
                                                                    >
                                                                        {guardianName(
                                                                            place,
                                                                        )}
                                                                    </option>
                                                                ),
                                                            )}
                                                        </NativeSelect>
                                                    </Field>
                                                ) : null}
                                            </div>
                                            {props.parent_preinfo !== null ? (
                                                <Checkbox
                                                    label="Datum den Eltern im Elternzugang zeigen"
                                                    checked={
                                                        form.data
                                                            .preliminary_talk_shared &&
                                                        form.data
                                                            .preliminary_talk_planned_on !==
                                                            ''
                                                    }
                                                    disabled={
                                                        readOnly ||
                                                        form.data
                                                            .preliminary_talk_planned_on ===
                                                            ''
                                                    }
                                                    onChange={(e) =>
                                                        form.setData(
                                                            'preliminary_talk_shared',
                                                            e.target.checked,
                                                        )
                                                    }
                                                    hint="Eltern ohne Elternzugang informieren Sie selbst, ebenso über Zeit und Ort."
                                                />
                                            ) : (
                                                <p className="text-sm text-muted-foreground">
                                                    Die Eltern informieren Sie
                                                    selbst über Datum, Zeit und
                                                    Ort.
                                                </p>
                                            )}
                                            {props.talk_mail !== null ? (
                                                <TalkDateMail
                                                    studentId={student.id}
                                                    mail={props.talk_mail}
                                                    planned={
                                                        form.data
                                                            .preliminary_talk_planned_on
                                                    }
                                                    stored={
                                                        props.preliminary_talk_planned_on
                                                    }
                                                    readOnly={readOnly}
                                                />
                                            ) : null}
                                        </>
                                    ) : null}
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field
                                            label="Gespräch stattgefunden am"
                                            error={errors.preliminary_talk_on}
                                        >
                                            <Input
                                                type="date"
                                                disabled={readOnly}
                                                value={
                                                    form.data
                                                        .preliminary_talk_on
                                                }
                                                onChange={(e) =>
                                                    form.setData(
                                                        'preliminary_talk_on',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    </div>
                                </>
                            )}
                        </FormPart>
                        <ParentWishesSection
                            studentId={student.id}
                            wishes={props.wishes}
                            readOnly={readOnly}
                        />
                    </>
                ) : null}

                {step === 'ze1' ? (
                    <>
                        <AppointmentHint
                            appointment={props.conversation_appointment}
                        />
                        <FormPart
                            title="Empfehlung der Klassenlehrperson"
                            icon={GraduationCap}
                            tone="violet"
                            help={
                                <GuideHelp
                                    chapter="gesamtbeurteilung"
                                    label="Beurteilungskriterien anzeigen"
                                />
                            }
                        >
                            {readOnly ? (
                                <Decision1View form={props} />
                            ) : (
                                <>
                                    {props.ze1_proposal && !readOnly ? (
                                        <Alert
                                            variant="info"
                                            title="Provisorische Zuteilung"
                                        >
                                            <p>
                                                Ihre provisorische Zuteilung:{' '}
                                                {[
                                                    props.ze1_proposal.division
                                                        ? `Abteilung ${props.ze1_proposal.division}`
                                                        : null,
                                                    ...props.school_model.subjects
                                                        .filter(
                                                            (s) =>
                                                                props
                                                                    .ze1_proposal
                                                                    ?.levels[
                                                                    s.value
                                                                ],
                                                        )
                                                        .map(
                                                            (s) =>
                                                                `${s.label} ${props.ze1_proposal?.levels[s.value]}`,
                                                        ),
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ')}
                                                . Massgebend ist, was Sie hier
                                                im Gespräch festhalten.
                                            </p>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="mt-2"
                                                onClick={() => {
                                                    const p =
                                                        props.ze1_proposal;
                                                    if (!p) {
                                                        return;
                                                    }
                                                    if (p.division) {
                                                        set(
                                                            'ze1',
                                                            'division',
                                                            p.division,
                                                        );
                                                    }
                                                    set('ze1', 'levels', {
                                                        ...ze1.d.levels,
                                                        ...p.levels,
                                                    });
                                                }}
                                            >
                                                In den ZE1 übernehmen
                                            </Button>
                                        </Alert>
                                    ) : null}
                                    <p className="text-sm">
                                        Gestützt auf die Gesamtbeurteilung,
                                        welche die schulischen Leistungen in
                                        allen Fächern, das Arbeits-, Lern- und
                                        Sozialverhalten sowie die Persönlichkeit
                                        des Kindes berücksichtigt, empfiehlt die
                                        Klassenlehrperson die Zuteilung in die
                                        Sekundarschule der Abteilung:
                                    </p>
                                    <ChoiceGroup
                                        legend="Abteilung"
                                        name="ze1-division"
                                        value={ze1.d.division}
                                        options={props.school_model.divisions}
                                        disabled={readOnly}
                                        error={errors['ze1.division']}
                                        onChange={(v) =>
                                            form.setData((data) => ({
                                                ...data,
                                                ze1: {
                                                    ...data.ze1,
                                                    division: v,
                                                    // Wunsch gleich dem Antrag: keine Angabe (#214)
                                                    parent_division:
                                                        data.ze1
                                                            .parent_division ===
                                                        v
                                                            ? ''
                                                            : data.ze1
                                                                  .parent_division,
                                                },
                                            }))
                                        }
                                    />
                                    {ze1.levels()}
                                    {schoolForm ? (
                                        <fieldset className="flex flex-col gap-2">
                                            <legend className="mb-1 text-sm font-medium">
                                                Das Kind ist angemeldet für
                                            </legend>
                                            <Checkbox
                                                label="Gymnasium"
                                                checked={
                                                    form.data.ze1
                                                        .is_registered_gymnasium ??
                                                    false
                                                }
                                                disabled={readOnly}
                                                onChange={(e) =>
                                                    set(
                                                        'ze1',
                                                        'is_registered_gymnasium',
                                                        e.target.checked,
                                                    )
                                                }
                                            />
                                            <Checkbox
                                                label="Privatschule"
                                                checked={
                                                    form.data.ze1
                                                        .is_registered_private_school ??
                                                    false
                                                }
                                                disabled={readOnly}
                                                onChange={(e) =>
                                                    set(
                                                        'ze1',
                                                        'is_registered_private_school',
                                                        e.target.checked,
                                                    )
                                                }
                                            />
                                            <Checkbox
                                                label="Sportschule"
                                                checked={
                                                    form.data.ze1
                                                        .is_registered_sport_school ??
                                                    false
                                                }
                                                disabled={readOnly}
                                                onChange={(e) =>
                                                    set(
                                                        'ze1',
                                                        'is_registered_sport_school',
                                                        e.target.checked,
                                                    )
                                                }
                                            />
                                        </fieldset>
                                    ) : null}
                                    {formsV8 && further ? (
                                        <fieldset className="flex flex-col gap-2">
                                            <legend className="mb-1 text-sm font-medium">
                                                Beilagen
                                            </legend>
                                            <Checkbox
                                                label="Weitere Beilagen vorhanden"
                                                checked={
                                                    form.data.ze1
                                                        .has_attachments ??
                                                    false
                                                }
                                                disabled={readOnly}
                                                onChange={(e) =>
                                                    set(
                                                        'ze1',
                                                        'has_attachments',
                                                        e.target.checked,
                                                    )
                                                }
                                            />
                                            <p className="text-sm text-muted-foreground">
                                                Zum Beispiel Berichte,
                                                Anmeldungen oder ergänzende
                                                Formulare. Die neue Schule sieht
                                                das Kästchen nur mit dem Ja der
                                                Eltern.
                                            </p>
                                        </fieldset>
                                    ) : null}
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {ze1.field('decided_place', 'Ort')}
                                        {ze1.field(
                                            'decided_on',
                                            'Datum',
                                            'date',
                                        )}
                                    </div>
                                </>
                            )}
                        </FormPart>

                        <FormPart
                            title="Elterngespräch"
                            icon={UsersRound}
                            tone="teal"
                        >
                            {readOnly ? (
                                <ParentTalkView
                                    form={props}
                                    persons={persons}
                                />
                            ) : (
                                <>
                                    {props.talk_waiver_allowed ||
                                    withoutTalk ? (
                                        <ChoiceGroup
                                            legend="Art des Elterngesprächs"
                                            name="ze1-conversation-mode"
                                            value={
                                                withoutTalk
                                                    ? talkMode
                                                    : 'in_person'
                                            }
                                            disabled={readOnly}
                                            error={
                                                errors['ze1.conversation_mode']
                                            }
                                            options={[
                                                {
                                                    value: 'in_person',
                                                    label: 'Im Gespräch',
                                                },
                                                ...(props.talk_waiver_allowed ||
                                                talkMode === 'waived'
                                                    ? [
                                                          {
                                                              value: 'waived',
                                                              label: 'Kein Gespräch gewünscht',
                                                          },
                                                      ]
                                                    : []),
                                                ...(talkMode ===
                                                'correspondence'
                                                    ? [
                                                          {
                                                              value: 'correspondence',
                                                              label: 'Auf dem Korrespondenzweg',
                                                          },
                                                      ]
                                                    : []),
                                            ]}
                                            onChange={(v) =>
                                                set(
                                                    'ze1',
                                                    'conversation_mode',
                                                    v,
                                                )
                                            }
                                        />
                                    ) : null}
                                    {withoutTalk ? (
                                        <p className="text-sm">
                                            {talkMode === 'waived'
                                                ? 'Die Eltern verzichten auf das Gespräch. Alle erfassten Erziehungsberechtigten unterschreiben das Formular mit Deepsign, dafür braucht es ihre E-Mail-Adressen. Papier und Unterschrift vor Ort genügen nicht.'
                                                : 'Auf dem Korrespondenzweg gab es kein Gesprächsdatum und keinen Ort.'}
                                        </p>
                                    ) : (
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            {ze1.field(
                                                'conversation_held_on',
                                                'Gespräch stattgefunden am',
                                                'date',
                                            )}
                                            {ze1.field(
                                                'conversation_place',
                                                'Ort',
                                            )}
                                        </div>
                                    )}
                                    {withoutTalk ? null : (
                                        <AttendanceChoice
                                            persons={persons}
                                            present={
                                                form.data.ze1.guardians_present
                                            }
                                            disabled={readOnly}
                                            error={
                                                errors['ze1.guardians_present']
                                            }
                                            onChange={(v) =>
                                                set(
                                                    'ze1',
                                                    'guardians_present',
                                                    v,
                                                )
                                            }
                                        />
                                    )}
                                    {props.parent_preinfo &&
                                    props.parent_preinfo !== 'none' &&
                                    !ze1.d.parent_consent ? (
                                        <p className="text-sm" role="note">
                                            {props.parent_preinfo === 'agreed'
                                                ? 'Vorinformation aus dem Elternzugang: Die Eltern sind mit der voraussichtlichen Zuteilung einverstanden.'
                                                : 'Vorinformation aus dem Elternzugang: Die Eltern möchten die Zuteilung im Gespräch besprechen.'}{' '}
                                            Massgebend ist die Erklärung der
                                            Eltern hier; die Vorinformation wird
                                            gelöscht, sobald die Erklärung
                                            gespeichert ist.
                                        </p>
                                    ) : null}
                                    <ChoiceGroup
                                        legend="Erklärung der Eltern"
                                        name="ze1-consent"
                                        value={ze1.d.parent_consent}
                                        disabled={readOnly}
                                        error={errors['ze1.parent_consent']}
                                        options={[
                                            {
                                                value: 'agreed',
                                                label: 'Die Eltern sind einverstanden.',
                                            },
                                            {
                                                value: 'disagreed',
                                                label: 'Die Eltern sind nicht einverstanden und verlangen eine Aussprache (Elterngespräch bei Uneinigkeit).',
                                            },
                                        ]}
                                        onChange={(v) =>
                                            set('ze1', 'parent_consent', v)
                                        }
                                    />
                                    {ze1.d.parent_consent === 'disagreed' ? (
                                        <>
                                            {student.second_talk_report_due_on ? (
                                                <Alert
                                                    variant="info"
                                                    title="Gespräch ohne Einigung"
                                                >
                                                    {`Bitte erfassen Sie die Erklärung «nicht einverstanden» bis ${formatDate(student.second_talk_report_due_on)} und informieren Sie Ihre Schulleitung. Die Sekundarschule teilt danach eine Lehrperson für das zweite Gespräch zu.`}
                                                </Alert>
                                            ) : null}
                                            {!readOnly &&
                                            !props.second_talk &&
                                            (props.second_talk_request
                                                ?.status ?? 'none') ===
                                                'none' ? (
                                                <p className="text-sm">
                                                    Mit dem Speichern erhält die
                                                    Sekundarschule automatisch
                                                    eine Anfrage für das
                                                    Zweitgespräch. Eine
                                                    Nachricht dazu können Sie im
                                                    Schritt «Zweitgespräch»
                                                    ergänzen.
                                                </p>
                                            ) : null}
                                            <ChoiceGroup
                                                legend="Abteilung gemäss Wunsch der Eltern (freiwillig)"
                                                name="ze1-parent-division"
                                                value={
                                                    form.data.ze1
                                                        .parent_division
                                                }
                                                options={[
                                                    {
                                                        value: '',
                                                        label: 'Keine Angabe',
                                                    },
                                                    ...props.school_model.divisions.filter(
                                                        (option) =>
                                                            option.value !==
                                                            ze1.d.division,
                                                    ),
                                                ]}
                                                disabled={readOnly}
                                                error={
                                                    errors[
                                                        'ze1.parent_division'
                                                    ]
                                                }
                                                onChange={(v) =>
                                                    set(
                                                        'ze1',
                                                        'parent_division',
                                                        v,
                                                    )
                                                }
                                            />
                                            <p className="text-sm">
                                                Nur die Abteilung, keine
                                                Begründung. Die Sekundarschule
                                                wählt damit die Lehrperson für
                                                das zweite Gespräch.
                                            </p>
                                        </>
                                    ) : null}
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {ze1.field(
                                            'parents_declared_place',
                                            'Ort der Erklärung',
                                        )}
                                        {ze1.field(
                                            'parents_declared_on',
                                            'Datum der Erklärung',
                                            'date',
                                        )}
                                    </div>
                                    {further ? (
                                        <Field
                                            label="Bemerkung zum Gespräch"
                                            hint="Höchstens 500 Zeichen. Keine Gesundheitsangaben oder Details zu Abklärungen."
                                            error={
                                                errors[
                                                    'ze1.conversation_remark'
                                                ]
                                            }
                                        >
                                            <Textarea
                                                maxLength={500}
                                                disabled={readOnly}
                                                value={
                                                    ze1.d.conversation_remark
                                                }
                                                onChange={(e) =>
                                                    set(
                                                        'ze1',
                                                        'conversation_remark',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    ) : null}
                                </>
                            )}
                        </FormPart>
                        <FormDocuments documents={[decisionPdf(1)]} />
                    </>
                ) : null}

                {step === 'zweitgespraech' ? (
                    <FormPart
                        title="Elterngespräch bei Uneinigkeit"
                        icon={UsersRound}
                        tone="teal"
                        help={
                            <GuideHelp
                                chapter="uneinigkeit"
                                label="Vorgehen bei Uneinigkeit anzeigen"
                            />
                        }
                    >
                        {props.second_talk_request ? (
                            <SecondTalkRequest
                                studentId={student.id}
                                request={props.second_talk_request}
                            />
                        ) : null}
                        {props.second_talk ? (
                            <>
                                <SecondTalkAppointment
                                    studentId={student.id}
                                    talk={props.second_talk}
                                />
                                <p className="text-sm">
                                    Name und E-Mail der Lehrperson
                                    Sekundarschule und der erfassten
                                    Schulleitung sind unten vorausgefüllt, wo
                                    die Felder leer waren; Ihre Eingaben bleiben
                                    unverändert.
                                </p>
                            </>
                        ) : null}
                        {props.school_head_missing && !readOnly ? (
                            <Alert variant="info">
                                Zu Ihrem Schulhaus ist keine Schulleitung
                                erfasst. Tragen Sie Name und E-Mail unten ein.
                                Für alle Klassen erfasst sie die Schulverwaltung
                                der Primarschule oder der Sekundarschule.
                            </Alert>
                        ) : null}
                        {readOnly ? (
                            <SecondTalkView form={props} persons={persons} />
                        ) : (
                            <>
                                {' '}
                                <AttendanceChoice
                                    persons={persons}
                                    present={form.data.ze2.guardians_present}
                                    disabled={readOnly}
                                    error={errors['ze2.guardians_present']}
                                    onChange={(v) =>
                                        set('ze2', 'guardians_present', v)
                                    }
                                />
                                <div className="grid gap-4 sm:grid-cols-2">
                                    {ze2.field(
                                        'conversation_held_on',
                                        'Zweites Gespräch am',
                                        'date',
                                    )}
                                    {ze2.field('conversation_place', 'Ort')}
                                    <Field
                                        label="Lehrperson(en) Sekundarschule (Name)"
                                        error={
                                            errors['ze2.secondary_teacher_name']
                                        }
                                    >
                                        <Input
                                            maxLength={200}
                                            disabled={readOnly}
                                            value={
                                                form.data.ze2
                                                    .secondary_teacher_name
                                            }
                                            onChange={(e) =>
                                                set(
                                                    'ze2',
                                                    'secondary_teacher_name',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Schulleitung Primarschule (Name)"
                                        error={errors['ze2.school_head_name']}
                                    >
                                        <Input
                                            maxLength={200}
                                            disabled={readOnly}
                                            value={
                                                form.data.ze2.school_head_name
                                            }
                                            onChange={(e) =>
                                                set(
                                                    'ze2',
                                                    'school_head_name',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="E-Mail Lehrperson Sekundarschule"
                                        hint={
                                            deepsign
                                                ? 'Für die digitale Unterschrift des ZE2.'
                                                : undefined
                                        }
                                        error={
                                            errors[
                                                'ze2.secondary_teacher_email'
                                            ]
                                        }
                                    >
                                        <Input
                                            type="email"
                                            maxLength={254}
                                            autoComplete="off"
                                            disabled={readOnly}
                                            value={
                                                form.data.ze2
                                                    .secondary_teacher_email
                                            }
                                            onChange={(e) =>
                                                set(
                                                    'ze2',
                                                    'secondary_teacher_email',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="E-Mail Schulleitung Primarschule"
                                        hint={
                                            deepsign
                                                ? 'Für die digitale Unterschrift des ZE2.'
                                                : undefined
                                        }
                                        error={errors['ze2.school_head_email']}
                                    >
                                        <Input
                                            type="email"
                                            maxLength={254}
                                            autoComplete="off"
                                            disabled={readOnly}
                                            value={
                                                form.data.ze2.school_head_email
                                            }
                                            onChange={(e) =>
                                                set(
                                                    'ze2',
                                                    'school_head_email',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                </div>
                                {further ? (
                                    <Field
                                        label="Aktennotiz zum Zweitgespräch"
                                        hint="Höchstens 1000 Zeichen. Nur den Sachverhalt festhalten: Teilnehmende, Standpunkte, Ergebnis. Keine Gesundheitsangaben, keine Diagnosen, keine Angaben zu Familienkonflikten. Die Notiz steht auf dem Blatt «Weitere Angaben» für die Eltern; die Sekundarschule erhält sie nur mit ihrem Ja."
                                        error={errors['ze2.file_note']}
                                    >
                                        <Textarea
                                            maxLength={1000}
                                            rows={6}
                                            disabled={readOnly}
                                            value={ze2.d.file_note ?? ''}
                                            onChange={(e) =>
                                                set(
                                                    'ze2',
                                                    'file_note',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                ) : null}
                            </>
                        )}
                    </FormPart>
                ) : null}

                {step === 'ze2' ? (
                    <>
                        <FormPart
                            title="Zuteilungsentscheid 2"
                            headingId="ze2-heading"
                            icon={GraduationCap}
                            tone="violet"
                        >
                            {readOnly ? (
                                <Decision2View form={props} />
                            ) : (
                                <>
                                    {' '}
                                    <ChoiceGroup
                                        legend="Antrag auf Abteilung"
                                        name="ze2-division"
                                        value={ze2.d.division}
                                        options={props.school_model.divisions}
                                        disabled={readOnly}
                                        error={errors['ze2.division']}
                                        onChange={(v) =>
                                            set('ze2', 'division', v)
                                        }
                                    />
                                    {ze2.levels(' (Antrag)')}
                                    <ChoiceGroup
                                        legend="Erklärung der Eltern zum Zuteilungsentscheid 2"
                                        name="ze2-consent"
                                        value={ze2.d.parent_consent}
                                        disabled={readOnly}
                                        error={errors['ze2.parent_consent']}
                                        options={[
                                            {
                                                value: 'agreed',
                                                label: 'Die Eltern sind einverstanden.',
                                            },
                                            {
                                                value: 'disagreed',
                                                label: 'Die Eltern sind nicht einverstanden und verlangen einen Entscheid durch die Sekundarschulpflege.',
                                            },
                                        ]}
                                        onChange={(v) =>
                                            set('ze2', 'parent_consent', v)
                                        }
                                    />
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        {ze2.field('decided_place', 'Ort')}
                                        {ze2.field(
                                            'decided_on',
                                            'Datum',
                                            'date',
                                        )}
                                    </div>
                                </>
                            )}
                        </FormPart>
                        <FormDocuments documents={[decisionPdf(2)]} />
                    </>
                ) : null}

                {step === 'sonderpaedagogik' && specialNeedsVisible ? (
                    <FormPart
                        title="Beilage «Fördermassnahmen»"
                        icon={HandHeart}
                        tone="amber"
                    >
                        <p className="text-sm">
                            Die Beilage «Fördermassnahmen» füllen Sie auf einer
                            eigenen Seite aus; sie wird von Ihnen und den Eltern
                            unterschrieben.
                            {deepsign
                                ? ' Für die digitale Unterschrift lädt Deepsign per Link ein.'
                                : ' Unterschrieben wird auf dem Ausdruck.'}
                        </p>
                        {readOnly ? (
                            specialNeedsRequired ? (
                                <p>
                                    {student.submitted
                                        ? 'Nach dem Abschluss ist die Beilage «Fördermassnahmen» für Sie nicht mehr einsehbar.'
                                        : 'Nach Ablauf der Frist ist die Beilage «Fördermassnahmen» für Sie nicht mehr einsehbar.'}
                                </p>
                            ) : null
                        ) : specialNeedsRequired ? (
                            <p>
                                {student.special_needs_completed
                                    ? 'Ausgefüllt.'
                                    : 'Noch nicht ausgefüllt.'}{' '}
                                <Link
                                    href={`/uebertritt/kinder/${student.id}/rueckseite`}
                                    className="underline underline-offset-4"
                                >
                                    Beilage «Fördermassnahmen» öffnen
                                </Link>
                            </p>
                        ) : (
                            <p>
                                Bitte speichern; danach können Sie die Beilage
                                «Fördermassnahmen» öffnen.
                            </p>
                        )}
                    </FormPart>
                ) : null}
                {step === 'abschluss' ? (
                    <>
                        <FormPart
                            title="Weitere Angaben an die neue Schule"
                            icon={MessageCircleQuestion}
                            tone="violet"
                            open={props.handover.state === 'open'}
                            summary={
                                <PartState
                                    icon={
                                        props.handover.state === 'open'
                                            ? CircleAlert
                                            : CircleCheck
                                    }
                                    done={props.handover.state !== 'open'}
                                >
                                    {
                                        {
                                            yes: 'Ja',
                                            no: 'Nein',
                                            open: 'Antwort der Eltern offen',
                                        }[props.handover.state]
                                    }
                                </PartState>
                            }
                        >
                            {further ? (
                                <>
                                    <p className="text-sm">
                                        Bemerkungen, Aktennotiz, Werdegang und
                                        Fördermassnahmen erhält die neue Schule
                                        nur mit dem Ja der Eltern. Zeigen Sie
                                        ihnen die erfassten Angaben und lassen
                                        Sie das Blatt «Einwilligung» ankreuzen
                                        und unterschreiben. Ohne Antwort werden
                                        die Angaben nach dem Abschluss der
                                        Klasse gelöscht.
                                    </p>
                                    {props.handover.editable ? (
                                        <FormDocuments
                                            documents={[
                                                {
                                                    label: 'Weitere Angaben, für die Eltern',
                                                    href: `${documentBase}/weitere-angaben.pdf`,
                                                },
                                            ]}
                                        />
                                    ) : null}
                                </>
                            ) : (
                                <p className="text-sm">
                                    Die weiteren Angaben gehen nicht an die neue
                                    Schule und lassen sich nicht mehr erfassen.
                                    Blätter auf Papier bitte vernichten.
                                </p>
                            )}
                            <HandoverConsent
                                base={documentBase}
                                handover={props.handover}
                                editable={props.handover.editable}
                                onSaved={({ props: page }) => {
                                    const stored = page as TransitionFormProps;
                                    // das Löschen erhöht den Stand des Formulars; offene Eingaben bleiben offen
                                    const lock = {
                                        lock_version:
                                            stored.saved_version ??
                                            form.data.lock_version,
                                    };
                                    // nach einem Nein kein gelöschter Text im Formular, sonst käme er mit dem nächsten Speichern zurück
                                    const erased = (data: TransitionFormData) =>
                                        stored.handover.collects
                                            ? { ...data, ...lock }
                                            : withoutFurther(
                                                  { ...data, ...lock },
                                                  stored,
                                              );
                                    form.setDefaults(erased(form.data));
                                    form.setData(erased);
                                }}
                            />
                        </FormPart>
                        {schoolForm && further ? (
                            <FormPart
                                title="Bemerkungen, Ort und Datum"
                                icon={StickyNote}
                                tone="sky"
                                open={!readOnly}
                                {...partState('remarks')}
                                summary={
                                    remarksGiven ? 'Erfasst' : 'Keine Angaben'
                                }
                            >
                                {readOnly ? (
                                    <RemarksView
                                        remarks={props.remarks ?? EMPTY_REMARKS}
                                    />
                                ) : (
                                    <>
                                        <Field
                                            label="Bemerkungen"
                                            hint={
                                                specialNeedsPage
                                                    ? 'Höchstens 500 Zeichen. Keine Gesundheitsangaben; sonderpädagogische Massnahmen gehören auf die Beilage «Fördermassnahmen».'
                                                    : 'Höchstens 500 Zeichen. Keine Gesundheitsangaben und keine sonderpädagogischen Massnahmen.'
                                            }
                                            error={errors['remarks.remarks']}
                                        >
                                            <Textarea
                                                maxLength={500}
                                                disabled={readOnly}
                                                value={
                                                    form.data.remarks.remarks
                                                }
                                                onChange={(e) =>
                                                    set(
                                                        'remarks',
                                                        'remarks',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            {text(
                                                'remarks',
                                                'remarks_signed_place',
                                                'Ort',
                                                {
                                                    max: 100,
                                                },
                                            )}
                                            {text(
                                                'remarks',
                                                'remarks_signed_on',
                                                'Datum',
                                                {
                                                    type: 'date',
                                                },
                                            )}
                                        </div>
                                    </>
                                )}
                            </FormPart>
                        ) : null}

                        <FormPart title="Dokumente" icon={FileText} tone="sky">
                            <FormDocuments
                                documents={[
                                    ...(formsV8
                                        ? personalDocuments(
                                              documentBase,
                                              props.personal_sheets,
                                              props.social_security_number
                                                  ?.printable === true,
                                          )
                                        : []),
                                    ...(combinedForm
                                        ? [
                                              {
                                                  label: 'Formular der Sekundarschule',
                                                  href: `${documentBase}/formular.pdf`,
                                              },
                                          ]
                                        : []),
                                    decisionPdf(1),
                                    ...(ze2Visible ? [decisionPdf(2)] : []),
                                ]}
                            />
                            <p className="text-sm text-muted-foreground">
                                Alle Blätter zeigen den gespeicherten Stand. Die
                                Vorschau dient der Kontrolle; zum Unterschreiben
                                das PDF verwenden.
                                {props.social_security_number?.printable ===
                                true
                                    ? ' «PDF zur Unterschrift» enthält die AHV-Nummer, falls Sie sie hier sehen. Den Eltern nur das Blatt mit ihrem Namen geben, das vollständige unterschreiben Sie selbst. Fehlendes und Falsches von Hand ergänzen und das Papier dem Sekretariat der Sekundarschule persönlich übergeben. Nach dem Druck hier nichts mehr ändern; Korrekturen trägt das Sekretariat ein. Nie per E-Mail senden und die Datei danach löschen. Jeder Abruf wird protokolliert.'
                                    : ''}
                                {props.signature_placeholders
                                    ? ' «Für DeepSign» ist die Datei zum Hochladen von Hand. Nur mit dem Konto der Schule hochladen. Unterschriebenes in der Schule speichern und danach bei DeepSign löschen. Nicht Unterschriebenes nach spätestens 14 Tagen zurückziehen und löschen.'
                                    : ''}
                            </p>
                            {specialNeedsRequired ? (
                                <p className="text-sm text-muted-foreground">
                                    Die Beilage «Fördermassnahmen» ist ein
                                    eigenes PDF. Für die Unterschrift auf Papier
                                    drucken Sie sie vor dem Abschluss unter
                                    «Beilage öffnen» und geben sie zusammen mit
                                    dem Formular ab.
                                </p>
                            ) : null}
                        </FormPart>

                        {props.parent_mail ? (
                            <ParentDecisionMail
                                studentId={student.id}
                                parentMail={props.parent_mail}
                            />
                        ) : null}

                        {onsitePanel && digitalPanel && !classic ? (
                            <FormPart
                                title="Unterschriften"
                                headingId="signature-heading"
                                icon={PenLine}
                                tone="violet"
                                aside={signatureBadge}
                            >
                                <Tabs
                                    label="Weg der Unterschrift"
                                    value={signatureWay}
                                    onValueChange={(id) =>
                                        setSignatureWay(
                                            id === 'onsite'
                                                ? 'onsite'
                                                : 'digital',
                                        )
                                    }
                                    tabs={[
                                        {
                                            id: 'onsite',
                                            title: 'Vor Ort',
                                            content: (
                                                <div className="flex flex-col gap-4 pt-2">
                                                    {onsitePanel}
                                                </div>
                                            ),
                                        },
                                        {
                                            id: 'digital',
                                            title: 'Digital mit DeepSign',
                                            content: (
                                                <div className="flex flex-col gap-4 pt-2">
                                                    {digitalPanel}
                                                </div>
                                            ),
                                        },
                                    ]}
                                />
                            </FormPart>
                        ) : (
                            <>
                                {onsitePanel ? (
                                    <FormPart
                                        title="Unterschrift vor Ort"
                                        headingId="onsite-heading"
                                        icon={PenLine}
                                        tone="violet"
                                        aside={signatureBadge}
                                    >
                                        {onsitePanel}
                                    </FormPart>
                                ) : null}
                                {digitalPanel ? (
                                    <FormPart
                                        title="Digitale Unterschrift"
                                        headingId="signature-heading"
                                        icon={PenLine}
                                        tone="violet"
                                        aside={
                                            onsitePanel ? null : signatureBadge
                                        }
                                    >
                                        {digitalPanel}
                                    </FormPart>
                                ) : null}
                            </>
                        )}
                    </>
                ) : null}
            </div>

            <StickyActions className="flex flex-wrap gap-2 border-t border-border bg-background py-3">
                {previous !== null ? (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => goTo(previous.id)}
                    >
                        <ArrowLeft aria-hidden />
                        Zurück {previous.to}
                    </Button>
                ) : null}
                {!readOnly ? (
                    <SaveButton
                        changed={unsaved}
                        type="button"
                        variant="outline"
                        onClick={() => save()}
                        loading={form.processing}
                    >
                        Entwurf speichern
                    </SaveButton>
                ) : null}
                {next !== null ? (
                    <Button
                        type="button"
                        onClick={forward}
                        loading={form.processing}
                        className={classic ? undefined : 'ml-auto'}
                    >
                        Weiter {next.to}
                        <ArrowRight aria-hidden />
                    </Button>
                ) : null}
                {next === null && !readOnly ? (
                    <Button
                        type="button"
                        className={classic ? undefined : 'ml-auto'}
                        onClick={() => {
                            if (!socialSecurityNumberTyped()) {
                                setConfirming(true);
                            }
                        }}
                    >
                        Abschliessen
                    </Button>
                ) : null}
                {sendInBar ? (
                    <Button
                        type="button"
                        className="ml-auto"
                        onClick={() => setSending('offen')}
                    >
                        <Send aria-hidden />
                        Zur Unterschrift senden
                    </Button>
                ) : null}
            </StickyActions>
            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Formular abschliessen?"
                description={
                    specialNeedsRequired
                        ? 'Ihre Eingaben werden gespeichert. Danach können Sie das Formular nur noch über die Verwaltung ändern lassen, und die Beilage «Fördermassnahmen» ist für Sie nicht mehr einsehbar.'
                        : 'Ihre Eingaben werden gespeichert. Danach können Sie das Formular nur noch über die Verwaltung ändern lassen.'
                }
                confirmLabel="Abschliessen"
                onConfirm={submit}
            />
            <AlertDialog
                open={discardAsk}
                onOpenChange={setDiscardAsk}
                title="Angaben der Beilage «Fördermassnahmen» löschen?"
                description="Für die Beilage «Fördermassnahmen» sind schon Angaben erfasst. Ist das Zusatzformular nicht erforderlich, werden sie beim Speichern gelöscht (Massnahmen, Nachteilsausgleich, besonderes Augenmerk, Daten und Dokumentcodes). Das lässt sich nicht rückgängig machen."
                confirmLabel="Beim Speichern löschen"
                onConfirm={() => {
                    setDiscard(true);
                    form.setData('special_needs_required', false);
                    setDiscardAsk(false);
                }}
            />
            <AlertDialog
                open={sending !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setSending(null);
                    }
                }}
                title={
                    sending === 'vor-ort'
                        ? 'Zusätzlich digital unterschreiben lassen?'
                        : 'Zur Unterschrift senden?'
                }
                description={`${sending === 'vor-ort' ? 'Alle haben schon vor Ort unterschrieben. ' : ''}Deepsign schickt die Einladungen für: ${joinLabels((sending === 'vor-ort' ? again : sendable).map((d) => d.label))}. Ein laufender Versand lässt sich nur über die Verwaltung zurückziehen.`}
                confirmLabel="Senden"
                onConfirm={() => sendForSignature(sending === 'vor-ort')}
            />
            <AlertDialog
                open={switching !== null}
                onOpenChange={(open) => (open ? undefined : setSwitching(null))}
                title="Speichern und wechseln?"
                description={[
                    'Ihre Eingaben werden als Entwurf gespeichert, danach öffnet sich die gewählte Person.',
                    ...saveEffects,
                ].join(' ')}
                confirmLabel="Speichern und wechseln"
                tone={discard ? 'destructive' : 'default'}
                onConfirm={saveAndSwitch}
            />
            {leaveGuard}
        </TransitionLayout>
    );
}
