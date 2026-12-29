import { ImageConsentResult } from '@/components/image-consent-result';
import { AUTHORITY_HINT } from '@/lib/guardian-authority';
import type { ImageConsent } from '@/components/image-consent-result';
import { SchoolDetails } from '@/components/school-details';
import type { SchoolDetailValues } from '@/components/school-details';
import {
    Head,
    Link,
    router,
    useForm,
    usePage,
    type InertiaFormProps,
} from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    Field,
    Input,
    NativeSelect,
    Textarea,
} from '@eduksx/ui';
import DemoHint from '@/components/demo-hint';
import { useEffect, useId, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { AttendanceChoice } from '@/components/attendance-choice';
import { ChoiceGroup } from '@/components/choice-group';
import {
    type OnsiteProps,
    OnsiteSignatures,
} from '@/components/onsite-signature';
import {
    ParentDecisionMail,
    type ParentMailProps,
} from '@/components/parent-decision-mail';
import {
    type ParentWishes,
    ParentWishesSection,
} from '@/components/parent-wishes';
import { StepNav } from '@/components/step-nav';
import {
    SecondTalkAppointment,
    type SecondTalkProps,
} from '@/components/second-talk-appointment';
import {
    SecondTalkRequest,
    type SecondTalkRequestProps,
} from '@/components/second-talk-request';
import {
    type SignatureSignee,
    SigneeList,
} from '@/components/signature-status';
import { GuideHelp } from '@/components/guide-help';
import { PictureBand } from '@/components/picture-band';
import TransitionLayout from '@/layouts/transition-layout';
import { formatDate } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import {
    FormDocuments,
    decisionDocument,
    personalDocuments,
} from '@/components/form-documents';
import { DOCUMENT_PATH } from '@/lib/document-path';
import { SaveConflict, showSaveConflict } from '@/components/save-conflict';
import { StickyActions } from '@/components/sticky-actions';
import { afterOwnSave } from '@/lib/after-save';
import { TalkDateMail } from '@/components/talk-date-mail';
import type { TalkMail } from '@/components/talk-date-mail';

type Personal = {
    family_name: string;
    given_name: string;
    born_on: string;
    nationality_code: string;
    first_language_code: string;
    street_address: string;
    postal_code: string;
    locality: string;
    phone: string;
    reviewed: boolean;
};

type Guardian = {
    /** erziehungsberechtigt, nur informationsberechtigt oder keines von beiden (#877) */
    authority: string;
    relationship_type: string;
    last_name: string;
    first_name: string;
    email: string;
    mobile_phone: string;
};

type Decision = {
    division: string;
    /** Anforderungsstufe je Niveaufach (#124), z. B. { mathematics: 'II' } */
    levels: Record<string, string>;
    decided_place: string;
    decided_on: string;
    conversation_held_on: string;
    conversation_place: string;
    conversation_remark: string;
    /** Positionen der Personen am Gespräch (#831), leer = nicht festgehalten */
    guardians_present: number[];
    /** Aktennotiz zum Zweitgespräch (#325), nur ZE2 */
    file_note?: string;
    parent_consent: string;
    parents_declared_place: string;
    parents_declared_on: string;
};

type FormData = {
    /** Stand der Eingaben für die Konfliktprüfung (#26, #604) */
    lock_version: number;
    personal: Personal;
    /** «Schule und Unterricht» prüft die Klassenlehrperson (#874) */
    schooling: SchoolDetailValues;
    /** Vermerk «Mit den Eltern geprüft» im Schritt «Daten prüfen» (#193); gespeichert wird nur der Zeitpunkt */
    data_checked: boolean;
    /** Zusatzformular (Rückseite) erforderlich (Z7, #202); nur mit Rückseite in der Einschulung */
    special_needs_required: boolean;
    guardians: Record<'1' | '2', Guardian>;
    /** Gespräch voraussichtliche Zuteilung (#66, U34) */
    preliminary_talk_on: string;
    /** Standortgespräch (#744): geplantes Datum und Freigabe für den Elternzugang */
    preliminary_talk_planned_on: string;
    preliminary_talk_shared: boolean;
    ze1: Decision & {
        /** in_person oder correspondence (#66, U35) */
        conversation_mode: string;
        /** Abteilungswunsch der Eltern bei «nicht einverstanden» (#214); sonst leer */
        parent_division: string;
        /** nur mit dem Formular der Sekundarschule (#124, M6) */
        is_registered_gymnasium?: boolean;
        is_registered_private_school?: boolean;
        is_registered_sport_school?: boolean;
        /** «Weitere Beilagen vorhanden», nur Formulare V8 (#825) */
        has_attachments?: boolean;
    };
    ze2: Decision & {
        secondary_teacher_name: string;
        school_head_name: string;
        secondary_teacher_email: string;
        school_head_email: string;
    };
    remarks: {
        remarks: string;
        remarks_signed_place: string;
        remarks_signed_on: string;
    };
};

type Option = { value: string; label: string };

type Props = Omit<FormData, 'remarks'> & {
    relationships: { value: string; label: string }[];
    authorities: { value: string; label: string }[];
    municipality: string;
    /** Datum per E-Mail mitteilen (#744); null, solange der Schalter aus ist */
    talk_mail: TalkMail | null;
    /** Herkunft nur bis zum Abschluss der Klasse (RS10) */
    origin_visible: boolean;
    /** AHV-Nummer (RS11): nur ob sie fehlt und ob sie hier nachgetragen werden kann, nie der Wert */
    /** null: mit einem Zugang über EduKSX-Ident nie sichtbar (#510, Auflage 1540) */
    social_security_number: { recorded: boolean; editable: boolean } | null;
    /** Zugang über EduKSX-Ident: Rückseite und AHV-Nummer erfasst die Sekundarschule */
    protected_elsewhere: boolean;
    /** ohne Formular der Sekundarschule null (#124, M6) */
    remarks: FormData['remarks'] | null;
    /** Datum des Vermerks «Mit den Eltern geprüft» (Y-m-d, Europe/Zurich), sonst null */
    data_checked_on: string | null;
    /** Lehrperson im ZE2 aus der Planung vorausgefüllt und noch nicht gespeichert (#598) */
    ze2_prefilled: boolean;
    /** Zum Schulhaus ist keine Schulleitung erfasst (#735) */
    school_head_missing: boolean;
    /** Provisorische Zuteilung der Klasse (#288, Auflage 1104): nur Angebot zum Übernehmen; null ohne Vorschlag */
    ze1_proposal: { division: string; levels: Record<string, string> } | null;
    /** Sek-Modell der Einschulung (#124): Abteilungen, Niveaufächer, Stufen */
    school_model: { divisions: Option[]; subjects: Option[]; levels: Option[] };
    /**
     * Formular der Sekundarschule (#124, M6); ohne: nur ZE1/ZE2, kein Gymnasium/Privatschule, keine Bemerkungen und
     * kein PDF des Formulars; digital unterschrieben werden dann die Zuteilungsentscheide
     */
    school_form: boolean;
    /** Formulare V8 (#825): je Dokument ein Blatt, dazu die Personaldaten */
    forms_v8: boolean;
    signature_placeholders: boolean;
    /** Erziehungsberechtigte mit eigenem Blatt der Personaldaten (Auflage 2192) */
    personal_sheets: { position: number; name: string }[];
    /** Rückseite «Sonderpädagogische Massnahmen» (#124, M6, Entscheid B), unabhängig vom Formular */
    special_needs_page: boolean;
    /** Für die Rückseite sind Angaben gespeichert (Rückfrage vor dem Ausschalten, Z7) */
    special_needs_has_data: boolean;
    student: {
        id: string;
        class: string;
        school: string;
        submitted: boolean;
        special_needs_completed: boolean;
        due_on: string;
        locked: boolean;
        locked_message: string | null;
        /** Terminplan: Gespräch voraussichtliche Zuteilung bis (#66) */
        preliminary_talk_due_on: string | null;
        /** Terminplan: Meldung Gespräche ohne Einigung bis (#213) */
        second_talk_report_due_on: string | null;
        /** Rückfrage der Verwaltung (#113): Grund aus fester Auswahl, sonst null */
        query_reason: string | null;
        /** Kontakt der Sekundarschule für Fragen zur Rückfrage (sie nennt bewusst nur einen festen Grund) */
        query_contact: string | null;
    };
    /** Termin des Zuteilungsgesprächs (#198), geplant auf «Gespräche planen»; Datum und Zeit in Europe/Zurich */
    conversation_appointment: {
        date: string | null;
        time: string | null;
        place: string | null;
    } | null;
    /** Planung des zweiten Gesprächs (#114); Termin und Ort legt die KLP fest (#215) */
    second_talk: SecondTalkProps | null;
    /** Anfrage Zweitgespräch (#229) */
    second_talk_request: SecondTalkRequestProps | null;
    /** Zuteilungswünsche der Eltern (#204): nur selbst erfasste und der Hinweis auf ein direktes Gesuch, Auswahl nur aus der eigenen Klasse */
    wishes: ParentWishes;
    /** Stand beim Laden; Speichern und Abschliessen melden einen Konflikt, wenn er nicht mehr aktuell ist (#26). */
    lock_version: number;
    /** Stand des eigenen Speicherns, nur gleich danach (#604) */
    saved_version: number | null;
    missing: Record<string, string>;
    signature: {
        available: boolean;
        test_mode: boolean;
        documents: SignatureDocument[];
    };
    /** Unterschrift vor Ort (#201, U44): nach dem Abschluss, vor Ablauf der Frist */
    onsite: OnsiteProps;
    /** PDF ZE1/ZE2 per E-Mail an die Eltern (#205, Z6); null, solange die Funktion aus ist */
    parent_mail: ParentMailProps | null;
    /** Angaben der Eltern im Elternzugang (#225 E2, O8): nur Stand; null, solange der Elternzugang aus ist */
    parent_reports: {
        open: boolean;
        confirmed_on: string | null;
        partial: boolean;
    } | null;
    /** Bildverwendung (#878): geltendes Ergebnis; null = Elternzugang aus */
    image_consent: ImageConsent | null;
    /** Eltern dürfen auf das Gespräch verzichten (#879) */
    talk_waiver_allowed: boolean;
    /** Vorinformation der Eltern (#228 E5): nur der Stand, ohne wer; null = Elternzugang aus */
    parent_preinfo: 'none' | 'agreed' | 'discuss' | null;
};

type SignatureDocument = {
    kind: string;
    label: string;
    recipients: { role_label: string; name: string; email: string }[];
    problems: string[];
    includes_second_stage: boolean;
    /** alle Unterschriften liegen vor Ort vor (#858) */
    onsite_signed_on: string | null;
    status: string | null;
    status_label: string;
    failure: string | null;
    active: boolean;
    signees: SignatureSignee[];
};

/** Vor Ort fertig und kein digitaler Auftrag: nichts mehr zu versenden */
const signedOnsite = (doc: SignatureDocument): boolean =>
    doc.onsite_signed_on !== null && !doc.active;

const EMPTY_REMARKS: FormData['remarks'] = {
    remarks: '',
    remarks_signed_place: '',
    remarks_signed_on: '',
};

/**
 * Schritte des Formulars (#193); «ze2» nur bei «nicht einverstanden» im ZE1, «sonderpaedagogik» nur mit Rückseite in
 * der Einschulung und «Sonderpädagogische Massnahmen: Ja» im Schritt «Daten prüfen» (#293 L7, Entscheid F3). Im
 * URL-Fragment als `#schritt=…`.
 */
const STEPS = [
    { id: 'daten', label: 'Daten prüfen' },
    { id: 'gespraech', label: 'Gespräch' },
    { id: 'ze1', label: 'Zuteilungsentscheid 1' },
    { id: 'ze2', label: 'Zuteilungsentscheid 2' },
    { id: 'sonderpaedagogik', label: 'Sonderpädagogik' },
    { id: 'abschluss', label: 'Abschluss' },
] as const;

type StepId = (typeof STEPS)[number]['id'];

const STEP_PREFIX = '#schritt=';
/** Fragment eines Schritts; es steht im Verlauf und nennt den Zuteilungsentscheid 2 darum nicht (#716) */
const stepHash = (id: string): string =>
    STEP_PREFIX + (id === 'ze1' || id === 'ze2' ? DOCUMENT_PATH[id] : id);

function isStep(value: string): value is StepId {
    return STEPS.some((s) => s.id === value);
}

/** Schritt aus dem URL-Fragment, sonst der erste. */
function stepFromHash(): StepId {
    if (typeof window === 'undefined') {
        return 'daten';
    }
    const hash = window.location.hash;

    return STEPS.find((s) => stepHash(s.id) === hash)?.id ?? 'daten';
}

/** Schritt eines Feldes (Fehler, «Noch offen»); null für Meldungen ohne Feld (z. B. Konflikt). */
function stepOfField(key: string): StepId | null {
    if (
        key === 'personal' ||
        key.startsWith('personal.') ||
        key.startsWith('guardians') ||
        key.startsWith('schooling') ||
        key === 'data_checked'
    ) {
        return 'daten';
    }
    if (key.startsWith('preliminary_talk')) {
        return 'gespraech';
    }
    if (key === 'ze1' || key.startsWith('ze1.')) {
        return 'ze1';
    }
    if (key === 'ze2' || key.startsWith('ze2.')) {
        return 'ze2';
    }
    // Frage «Sonderpädagogische Massnahmen» steht in «Daten prüfen» (#293 L7)
    if (key === 'special_needs' || key === 'special_needs_required') {
        return 'daten';
    }
    if (key.startsWith('remarks.')) {
        return 'abschluss';
    }

    return null;
}

/** Aufzählung «A», «A und B», «A, B und C». */
function joinLabels(labels: string[]): string {
    if (labels.length < 2) {
        return labels.join('');
    }
    return `${labels.slice(0, -1).join(', ')} und ${labels[labels.length - 1]}`;
}

/**
 * Einleitung zur digitalen Unterschrift je Variante (#124, M6): Formular der Sekundarschule oder Zuteilungsentscheide
 * (ohne Formular bei Nichteinigung ZE1 und ZE2 als zwei Dokumente), mit oder ohne Rückseite.
 */
function signatureIntro(
    schoolForm: boolean,
    specialNeedsPage: boolean,
    secondDecision: boolean,
): string {
    const documents = schoolForm
        ? ['das Formular']
        : secondDecision
          ? ['der Zuteilungsentscheid 1', 'der Zuteilungsentscheid 2']
          : ['der Zuteilungsentscheid 1'];
    if (specialNeedsPage) {
        documents.push('die Beilage «Fördermassnahmen»');
    }
    const verb = documents.length > 1 ? 'werden' : 'wird';
    const separate = documents.length > 1 ? ', je als eigenes Dokument' : '';
    const notes = [
        `Über Deepsign unterschrieben ${verb} ${joinLabels(documents)}${separate}.`,
    ];
    if (!schoolForm && secondDecision) {
        notes.push(
            'Den Zuteilungsentscheid 2 unterschreiben zusätzlich die Lehrperson der Sekundarschule und die Schulleitung.',
        );
    }
    if (specialNeedsPage) {
        notes.push(
            'Die Beilage «Fördermassnahmen» unterschreiben nur Sie und die Eltern.',
        );
    }
    notes.push('Alle erhalten die Einladung per E-Mail von Deepsign.');
    return notes.join(' ');
}

/**
 * L4 Formular je Kind nach Formular der Sekundarschule (Stories D1–D3, E1–E2): Personalien prüfen, Eltern, ZE1 mit
 * Gymnasium/Privatschule, Elterngespräch, ZE2 bei Nichteinigung, Bemerkungen; Rückseite als eigene Seite.
 * Seitentitel ohne Namen (UI-Plan §5).
 */
/** Termin des Zuteilungsgesprächs (#198) in den Schritten «Gespräch» und «Zuteilungsentscheid 1». */
function AppointmentHint({
    appointment,
}: {
    appointment: Props['conversation_appointment'];
}) {
    return (
        <Alert variant="info" title="Geplantes Zuteilungsgespräch">
            {appointment?.date ? (
                <>
                    <p>
                        {`Termin: ${formatDate(appointment.date)}${appointment.time ? `, ${appointment.time} Uhr` : ''}`}
                    </p>
                    <p>{`Ort: ${appointment.place ?? 'noch offen'}`}</p>
                </>
            ) : (
                <p>Noch kein Termin geplant.</p>
            )}
            <p className="mt-1">
                <Link
                    href="/uebertritt/gespraeche"
                    className="underline underline-offset-4"
                >
                    Gespräche planen
                </Link>
            </p>
        </Alert>
    );
}

/**
 * Teil eines Schritts im Seitenstil D (wie `PageSection`, aber mit h3 unter der Schrittüberschrift h2): Titel über
 * dem Inhalt im Rahmen, volle Breite (linke Titelspalte aufgelöst, #299).
 */
function StepPart({
    title,
    headingId,
    help,
    children,
}: {
    title: string;
    headingId?: string;
    /** Hilfesymbol neben dem Titel */
    help?: ReactNode;
    children: ReactNode;
}) {
    const generatedId = useId();
    const id = headingId ?? generatedId;

    return (
        <section
            aria-labelledby={id}
            className="flex flex-col gap-3 border-b border-border pb-6"
        >
            <div className="flex items-center gap-1">
                <h3 id={id} className="font-semibold">
                    {title}
                </h3>
                {help}
            </div>
            <div className="flex min-w-0 flex-col gap-4 rounded-lg border border-border bg-card p-4 sm:p-5">
                {children}
            </div>
        </section>
    );
}

/**
 * Fehlende AHV-Nummer nachtragen (RS11): eigener Weg neben dem Formular. Die Nummer wird nach dem Speichern nicht mehr angezeigt;
 * ungespeicherte Angaben im Formular bleiben stehen.
 */
function MissingSocialSecurityNumber({
    studentId,
    recorded,
    editable,
    form,
}: {
    studentId: string;
    recorded: boolean;
    editable: boolean;
    /** in der Seite geführt, damit die Eingabe einen Schrittwechsel übersteht */
    form: InertiaFormProps<{ social_security_number: string }>;
}) {
    if (!editable) {
        return (
            <StepPart title="AHV-Nummer">
                <p className="text-sm">
                    {recorded
                        ? 'Die AHV-Nummer ist erfasst. Sie wird hier aus Datenschutzgründen nicht angezeigt. Korrekturen macht die Schulverwaltung.'
                        : 'Die AHV-Nummer fehlt. Die Schulverwaltung ergänzt sie.'}
                </p>
            </StepPart>
        );
    }

    return (
        <StepPart title="AHV-Nummer">
            <Field
                label="Fehlende AHV-Nummer"
                hint="Beispiel: 756.1234.5678.97. Nach dem Speichern wird die Nummer hier nicht mehr angezeigt. Ohne Nummer können Sie das Formular trotzdem abschliessen."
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
                            `/uebertritt/kinder/${studentId}/ahv-nummer${STEP_PREFIX}daten`,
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
        </StepPart>
    );
}

export default function TransitionStudentForm(props: Props) {
    const { student, missing } = props;
    // nach dem Abschluss oder nach Ablauf der Frist (H1) nur noch lesen
    const readOnly = student.submitted || student.locked;
    const ssnForm = useForm({ social_security_number: '' });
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
    const form = useForm<FormData>({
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
        ze1: props.ze1,
        ze2: props.ze2,
        remarks: props.remarks ?? EMPTY_REMARKS,
    });
    const schoolForm = props.school_form;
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
    const steps = STEPS.filter(
        (s) =>
            (s.id !== 'ze2' || ze2Visible) &&
            (s.id !== 'sonderpaedagogik' || specialNeedsVisible),
    );
    const [requestedStep, setRequestedStep] = useState<StepId>(stepFromHash);
    // ZE2 entfällt (Eltern einverstanden): weiter mit dem Abschluss
    const step: StepId =
        (requestedStep === 'ze2' && !ze2Visible) ||
        (requestedStep === 'sonderpaedagogik' && !specialNeedsVisible)
            ? 'abschluss'
            : requestedStep;
    const stepIndex = steps.findIndex((s) => s.id === step);
    const errorSteps = new Set(
        Object.entries(errors)
            .filter(([, message]) => message)
            .map(([key]) => stepOfField(key))
            .filter((id): id is StepId => id !== null),
    );
    const headingRef = useRef<HTMLHeadingElement>(null);
    const focusHeading = useRef(false);
    const goTo = (id: StepId) => {
        focusHeading.current = true;
        setRequestedStep(id);
    };
    // Fragment nachführen, auch nach dem Speichern (Inertia setzt die Adresse neu)
    useEffect(() => {
        const hash = stepHash(step);
        if (window.location.hash !== hash) {
            window.history.replaceState(window.history.state, '', hash);
        }
    }, [step, page.url]);
    // Zurück/Vorwärts im Browser oder ein geänderter Link mit Fragment
    useEffect(() => {
        const onHashChange = () => setRequestedStep(stepFromHash());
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
    const next = steps[stepIndex + 1]?.id ?? null;
    const previous = stepIndex > 0 ? steps[stepIndex - 1].id : null;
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

    /** Entwurf speichern; mit `then` danach zu diesem Schritt («Weiter»), mit `after` danach abschliessen. */
    const save = (
        then?: StepId,
        after?: { saved: (lockVersion: number) => void; failed: () => void },
    ) => {
        // eigener Knopf neben dem Formular: eine getippte Nummer nicht stillschweigend liegen lassen
        if (
            step === 'daten' &&
            ssnForm.data.social_security_number.trim() !== ''
        ) {
            ssnForm.setError(
                'social_security_number',
                'Die AHV-Nummer ist noch nicht gespeichert. Bitte zuerst «AHV-Nummer speichern» wählen oder das Feld leeren.',
            );
            document
                .querySelector<HTMLInputElement>('input[name="ahv-nummer"]')
                ?.focus();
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
                ...rest
            }) => {
                const data = {
                    ...rest,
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
                const stored = page.props as unknown as Props;
                const talk = {
                    preliminary_talk_planned_on:
                        stored.preliminary_talk_planned_on,
                    preliminary_talk_shared: stored.preliminary_talk_shared,
                };
                form.setDefaults(talk);
                form.setData((data) =>
                    data.preliminary_talk_planned_on ===
                        sent.preliminary_talk_planned_on &&
                    data.preliminary_talk_shared ===
                        sent.preliminary_talk_shared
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
                    STEPS.map((s) => s.id).find((id) =>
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
        form.isDirty ||
        (ze2Visible && props.ze2_prefilled && !form.wasSuccessful);
    const forward = () => {
        if (next === null) {
            return;
        }
        if (readOnly) {
            goTo(next);
        } else {
            save(next);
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
                `/uebertritt/kinder/${student.id}/unterschrift`,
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

    return (
        <TransitionLayout>
            <Head title="Formular – Übertritt" />
            <PictureBand
                picture="talk"
                title={`${form.data.personal.given_name} ${form.data.personal.family_name}`}
                back={{
                    href: '/uebertritt/uebersicht',
                    label: 'Zurück zur Übersicht',
                }}
                badges={
                    <>
                        <Badge variant="outline">
                            Klasse {student.class}, {student.school}
                        </Badge>
                        {!student.submitted && !student.locked ? (
                            <Badge variant="secondary">
                                Frist: {formatDate(student.due_on)}
                            </Badge>
                        ) : null}
                    </>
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
                    Das Formular ist abgeschlossen und nur noch lesbar.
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
                                                goTo(target);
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

            <StepNav
                steps={steps.map((s) => ({
                    id: s.id,
                    label: s.label,
                    error: errorSteps.has(s.id),
                }))}
                current={step}
                href={stepHash}
                onSelect={(id) => {
                    if (isStep(id)) {
                        goTo(id);
                    }
                }}
            />

            <div className="flex flex-col gap-6">
                <h2
                    ref={headingRef}
                    tabIndex={-1}
                    className="text-xl font-semibold"
                >
                    Schritt {stepIndex + 1} von {steps.length}:{' '}
                    {steps[stepIndex]?.label}
                </h2>

                {step === 'daten' ? (
                    <>
                        <StepPart title="Personalien">
                            <div className="grid gap-4 sm:grid-cols-2">
                                {text('personal', 'family_name', 'Name', {
                                    max: 100,
                                    required: true,
                                })}
                                {text('personal', 'given_name', 'Vorname', {
                                    max: 100,
                                    required: true,
                                })}
                                {text('personal', 'born_on', 'Geburtsdatum', {
                                    type: 'date',
                                    required: true,
                                })}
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
                                {text('personal', 'street_address', 'Adresse', {
                                    max: 200,
                                })}
                                {text('personal', 'postal_code', 'PLZ', {
                                    max: 10,
                                })}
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
                        </StepPart>
                        {props.social_security_number ? (
                            <MissingSocialSecurityNumber
                                studentId={student.id}
                                recorded={props.social_security_number.recorded}
                                editable={props.social_security_number.editable}
                                form={ssnForm}
                            />
                        ) : null}
                        {props.protected_elsewhere ? (
                            <StepPart title="Weitere Angaben">
                                <p className="text-sm">
                                    AHV-Nummer und sonderpädagogische Massnahmen
                                    erfassen Sie hier nicht. Hat ein Kind
                                    Massnahmen, einen Nachteilsausgleich oder
                                    braucht es ein besonderes Augenmerk, melden
                                    Sie sich bei der Sekundarschule. Schreiben
                                    Sie nichts davon in die Bemerkungen oder in
                                    eine E-Mail.
                                </p>
                            </StepPart>
                        ) : null}

                        <StepPart title="Schule und Unterricht">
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
                        </StepPart>

                        <StepPart title="Erziehungsberechtigte">
                            {props.parent_reports &&
                            (props.parent_reports.open ||
                                props.parent_reports.confirmed_on) ? (
                                <p className="text-sm" role="note">
                                    {props.parent_reports.confirmed_on
                                        ? `Die Eltern haben ${props.parent_reports.partial ? 'im Elternzugang nur Namen und Kontaktangaben' : 'die Angaben im Elternzugang'} am ${formatDate(props.parent_reports.confirmed_on)} bestätigt. `
                                        : ''}
                                    {props.parent_reports.open
                                        ? 'Eine Korrektur der Eltern ist beim Sekretariat offen; es übernimmt sie in die Personalien.'
                                        : ''}
                                </p>
                            ) : null}
                            {props.image_consent ? (
                                <p className="text-sm" role="note">
                                    <ImageConsentResult
                                        consent={props.image_consent}
                                    />
                                </p>
                            ) : null}
                            {(['1', '2'] as const).map((position) => (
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
                                                form.data.guardians[position]
                                                    .authority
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
                                                form.data.guardians[position]
                                                    .relationship_type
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
                                            {props.relationships.map((r) => (
                                                <option
                                                    key={r.value}
                                                    value={r.value}
                                                >
                                                    {r.label}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                    </Field>
                                    {(
                                        [
                                            ['last_name', 'Name', 'text'],
                                            ['first_name', 'Vorname', 'text'],
                                            ['email', 'E-Mail', 'email'],
                                            ['mobile_phone', 'Mobile', 'tel'],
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
                            ))}
                        </StepPart>

                        <StepPart title="Mit den Eltern geprüft">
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
                                {props.data_checked && props.data_checked_on
                                    ? `Vermerkt am ${formatDate(props.data_checked_on)}. `
                                    : ''}
                                Gespeichert wird nur der Zeitpunkt des Vermerks,
                                keine Kopie der Angaben.
                            </p>
                        </StepPart>
                        {specialNeedsPage ? (
                            <StepPart title="Sonderpädagogische Massnahmen">
                                <ChoiceGroup
                                    legend="Hat das Kind sonderpädagogische Massnahmen, einen Nachteilsausgleich oder braucht es ein besonderes Augenmerk?"
                                    name="special-needs-required"
                                    value={
                                        form.data.special_needs_required
                                            ? 'yes'
                                            : 'no'
                                    }
                                    disabled={readOnly}
                                    error={errors.special_needs_required}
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
                                    Bei «Ja» folgt der Schritt «Sonderpädagogik»
                                    mit dem Zusatzformular (Beilage
                                    «Fördermassnahmen»). Aus Datenschutzgründen
                                    wird es getrennt vom übrigen Formular
                                    gedruckt und abgelegt; die Registry
                                    versendet es nie per E-Mail.
                                </p>
                                {discard ? (
                                    <Alert variant="warning">
                                        Beim Speichern werden die Angaben der
                                        Beilage «Fördermassnahmen» gelöscht.
                                    </Alert>
                                ) : null}
                            </StepPart>
                        ) : null}
                    </>
                ) : null}

                {step === 'gespraech' ? (
                    <>
                        <StepPart
                            title="Standortgespräch (voraussichtliche Zuteilung)"
                            help={
                                <GuideHelp
                                    chapter="gespraeche"
                                    label="Gesprächsvorbereitung anzeigen"
                                />
                            }
                        >
                            <p className="text-sm">
                                Gespräch mit den Eltern über die
                                voraussichtliche Zuteilung
                                {student.preliminary_talk_due_on
                                    ? ` (bis ${formatDate(student.preliminary_talk_due_on)}).`
                                    : ' (bis Mitte Februar).'}
                            </p>
                            {props.conversation_appointment?.date ? (
                                <AppointmentHint
                                    appointment={props.conversation_appointment}
                                />
                            ) : null}
                            {form.data.preliminary_talk_on === '' ? (
                                <>
                                    <p className="text-sm">
                                        Sprechen Sie das Datum mit der
                                        Lehrperson der Sekundarschule ab, bei
                                        Bedarf auch mit Ihrer Schulleitung.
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
                                                    if (e.target.value === '') {
                                                        form.setData(
                                                            'preliminary_talk_shared',
                                                            false,
                                                        );
                                                    }
                                                }}
                                            />
                                        </Field>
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
                                            Die Eltern informieren Sie selbst
                                            über Datum, Zeit und Ort.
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
                                        value={form.data.preliminary_talk_on}
                                        onChange={(e) =>
                                            form.setData(
                                                'preliminary_talk_on',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                            </div>
                        </StepPart>
                        <ParentWishesSection
                            studentId={student.id}
                            wishes={props.wishes}
                            readOnly={readOnly}
                        />
                    </>
                ) : null}

                {step === 'ze1' ? (
                    <>
                        <StepPart
                            title="Zuteilungsentscheid 1"
                            help={
                                <GuideHelp
                                    chapter="gesamtbeurteilung"
                                    label="Beurteilungskriterien anzeigen"
                                />
                            }
                        >
                            <AppointmentHint
                                appointment={props.conversation_appointment}
                            />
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
                                                        props.ze1_proposal
                                                            ?.levels[s.value],
                                                )
                                                .map(
                                                    (s) =>
                                                        `${s.label} ${props.ze1_proposal?.levels[s.value]}`,
                                                ),
                                        ]
                                            .filter(Boolean)
                                            .join(', ')}
                                        . Massgebend ist, was Sie hier im
                                        Gespräch festhalten.
                                    </p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="mt-2"
                                        onClick={() => {
                                            const p = props.ze1_proposal;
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
                                Gestützt auf die Gesamtbeurteilung, welche die
                                schulischen Leistungen in allen Fächern, das
                                Arbeits-, Lern- und Sozialverhalten sowie die
                                Persönlichkeit des Kindes berücksichtigt,
                                empfiehlt die Klassenlehrperson die Zuteilung in
                                die Sekundarschule der Abteilung:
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
                                                data.ze1.parent_division === v
                                                    ? ''
                                                    : data.ze1.parent_division,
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
                            {formsV8 ? (
                                <fieldset className="flex flex-col gap-2">
                                    <legend className="mb-1 text-sm font-medium">
                                        Beilagen
                                    </legend>
                                    <Checkbox
                                        label="Weitere Beilagen vorhanden"
                                        checked={
                                            form.data.ze1.has_attachments ??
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
                                        Zum Beispiel Berichte, Anmeldungen oder
                                        ergänzende Formulare. Das Kästchen steht
                                        auf dem Zuteilungsentscheid 1, ohne die
                                        Art der Beilage zu nennen.
                                    </p>
                                </fieldset>
                            ) : null}
                            <div className="grid gap-4 sm:grid-cols-2">
                                {ze1.field('decided_place', 'Ort')}
                                {ze1.field('decided_on', 'Datum', 'date')}
                            </div>
                        </StepPart>

                        <StepPart title="Elterngespräch">
                            {props.talk_waiver_allowed || withoutTalk ? (
                                <ChoiceGroup
                                    legend="Art des Elterngesprächs"
                                    name="ze1-conversation-mode"
                                    value={withoutTalk ? talkMode : 'in_person'}
                                    disabled={readOnly}
                                    error={errors['ze1.conversation_mode']}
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
                                        ...(talkMode === 'correspondence'
                                            ? [
                                                  {
                                                      value: 'correspondence',
                                                      label: 'Auf dem Korrespondenzweg',
                                                  },
                                              ]
                                            : []),
                                    ]}
                                    onChange={(v) =>
                                        set('ze1', 'conversation_mode', v)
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
                                    {ze1.field('conversation_place', 'Ort')}
                                </div>
                            )}
                            {withoutTalk ? null : (
                                <AttendanceChoice
                                    persons={persons}
                                    present={form.data.ze1.guardians_present}
                                    disabled={readOnly}
                                    error={errors['ze1.guardians_present']}
                                    onChange={(v) =>
                                        set('ze1', 'guardians_present', v)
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
                                    Massgebend ist die Erklärung der Eltern
                                    hier; die Vorinformation wird gelöscht,
                                    sobald die Erklärung gespeichert ist.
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
                                    (props.second_talk_request?.status ??
                                        'none') === 'none' ? (
                                        <p className="text-sm">
                                            Mit dem Speichern erhält die
                                            Sekundarschule automatisch eine
                                            Anfrage für das Zweitgespräch. Eine
                                            Nachricht dazu können Sie im Schritt
                                            «Zuteilungsentscheid 2» ergänzen.
                                        </p>
                                    ) : null}
                                    <ChoiceGroup
                                        legend="Abteilung gemäss Wunsch der Eltern (freiwillig)"
                                        name="ze1-parent-division"
                                        value={form.data.ze1.parent_division}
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
                                        error={errors['ze1.parent_division']}
                                        onChange={(v) =>
                                            set('ze1', 'parent_division', v)
                                        }
                                    />
                                    <p className="text-sm">
                                        Nur die Abteilung, keine Begründung. Die
                                        Sekundarschule wählt damit die
                                        Lehrperson für das zweite Gespräch.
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
                            <Field
                                label="Bemerkung zum Gespräch"
                                hint="Höchstens 500 Zeichen. Keine Gesundheitsangaben oder Details zu Abklärungen."
                                error={errors['ze1.conversation_remark']}
                            >
                                <Textarea
                                    maxLength={500}
                                    disabled={readOnly}
                                    value={ze1.d.conversation_remark}
                                    onChange={(e) =>
                                        set(
                                            'ze1',
                                            'conversation_remark',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </StepPart>
                        <FormDocuments documents={[decisionPdf(1)]} />
                    </>
                ) : null}

                {step === 'ze2' && ze2Visible ? (
                    <>
                        <StepPart
                            title="Elterngespräch bei Uneinigkeit und Zuteilungsentscheid 2"
                            headingId="ze2-heading"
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
                                        Schulleitung sind unten vorausgefüllt,
                                        wo die Felder leer waren; Ihre Eingaben
                                        bleiben unverändert.
                                    </p>
                                </>
                            ) : null}
                            {props.school_head_missing && !readOnly ? (
                                <Alert variant="info">
                                    Zu Ihrem Schulhaus ist keine Schulleitung
                                    erfasst. Tragen Sie Name und E-Mail unten
                                    ein. Für alle Klassen erfasst sie die
                                    Schulverwaltung der Primarschule oder der
                                    Sekundarschule.
                                </Alert>
                            ) : null}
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
                                    error={errors['ze2.secondary_teacher_name']}
                                >
                                    <Input
                                        maxLength={200}
                                        disabled={readOnly}
                                        value={
                                            form.data.ze2.secondary_teacher_name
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
                                        value={form.data.ze2.school_head_name}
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
                                        errors['ze2.secondary_teacher_email']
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
                                        value={form.data.ze2.school_head_email}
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
                            <ChoiceGroup
                                legend="Antrag auf Abteilung"
                                name="ze2-division"
                                value={ze2.d.division}
                                options={props.school_model.divisions}
                                disabled={readOnly}
                                error={errors['ze2.division']}
                                onChange={(v) => set('ze2', 'division', v)}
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
                                {ze2.field('decided_on', 'Datum', 'date')}
                            </div>
                            <Field
                                label="Aktennotiz zum Zweitgespräch"
                                hint="Höchstens 1000 Zeichen. Nur den Sachverhalt festhalten: Teilnehmende, Standpunkte, Ergebnis. Keine Gesundheitsangaben, keine Diagnosen, keine Angaben zu Familienkonflikten. Die Notiz liegt der Sekundarschule bei einem Entscheid der Schulpflege vor; die Eltern sehen sie nicht."
                                error={errors['ze2.file_note']}
                            >
                                <Textarea
                                    maxLength={1000}
                                    rows={6}
                                    disabled={readOnly}
                                    value={ze2.d.file_note ?? ''}
                                    onChange={(e) =>
                                        set('ze2', 'file_note', e.target.value)
                                    }
                                />
                            </Field>
                        </StepPart>
                        <FormDocuments documents={[decisionPdf(2)]} />
                    </>
                ) : null}

                {step === 'sonderpaedagogik' && specialNeedsVisible ? (
                    <StepPart title="Zusatzformular «Sonderpädagogische Massnahmen»">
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
                    </StepPart>
                ) : null}
                {step === 'abschluss' ? (
                    <>
                        {schoolForm ? (
                            <StepPart title="Bemerkungen">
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
                                        value={form.data.remarks.remarks}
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
                            </StepPart>
                        ) : null}

                        <StepPart title="Dokumente">
                            <FormDocuments
                                documents={[
                                    ...(formsV8
                                        ? personalDocuments(
                                              documentBase,
                                              props.personal_sheets,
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
                        </StepPart>

                        {props.parent_mail ? (
                            <ParentDecisionMail
                                studentId={student.id}
                                parentMail={props.parent_mail}
                            />
                        ) : null}

                        {props.onsite.available ? (
                            <OnsiteSignatures
                                studentId={student.id}
                                onsite={props.onsite}
                                errors={errors}
                            />
                        ) : null}

                        {props.signature.available ? (
                            <StepPart
                                title="Digitale Unterschrift"
                                headingId="signature-heading"
                            >
                                <p className="text-sm">
                                    {signatureIntro(
                                        combinedForm,
                                        specialNeedsRequired,
                                        props.signature.documents.some(
                                            (d) => d.kind === 'ze2',
                                        ),
                                    )}
                                </p>
                                {props.signature.test_mode ? (
                                    <Alert variant="info">
                                        Testbetrieb: Alle Einladungen gehen an
                                        die Test-Empfängerin der Schule, nicht
                                        an die unten genannten Adressen.
                                    </Alert>
                                ) : null}
                                {errors.signature ? (
                                    <Alert variant="destructive" announce>
                                        {errors.signature}
                                    </Alert>
                                ) : null}
                                {props.signature.documents.map((doc) => (
                                    <div
                                        key={doc.kind}
                                        className="flex flex-col gap-2 rounded-md border border-border p-4"
                                    >
                                        <h4 className="font-medium">
                                            {doc.label}
                                            {doc.kind === 'form' &&
                                            doc.includes_second_stage
                                                ? ' (mit Zuteilungsentscheid 2)'
                                                : ''}
                                        </h4>
                                        <p className="text-sm">
                                            Stand:{' '}
                                            {signedOnsite(doc)
                                                ? `Bereits vor Ort unterschrieben am ${formatDate(doc.onsite_signed_on)}`
                                                : doc.status_label}
                                        </p>
                                        {doc.failure ? (
                                            <p className="text-sm">
                                                {doc.failure}
                                            </p>
                                        ) : null}
                                        {errors[`signature.${doc.kind}`] ? (
                                            <Alert
                                                variant="destructive"
                                                announce
                                            >
                                                {
                                                    errors[
                                                        `signature.${doc.kind}`
                                                    ]
                                                }
                                            </Alert>
                                        ) : null}
                                        {doc.active ? (
                                            <SigneeList signees={doc.signees} />
                                        ) : signedOnsite(doc) &&
                                          doc.problems.length === 0 ? null : (
                                            <>
                                                <p className="text-sm font-medium">
                                                    Empfänger:innen
                                                </p>
                                                <ul className="list-disc pl-5 text-sm">
                                                    {doc.recipients.map(
                                                        (r, i) => (
                                                            <li key={i}>
                                                                {r.role_label}:{' '}
                                                                {r.name} (
                                                                {r.email})
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                                {doc.problems.length > 0 ? (
                                                    <Alert
                                                        variant="warning"
                                                        title={
                                                            signedOnsite(doc)
                                                                ? 'Nicht zusätzlich digital versendbar'
                                                                : 'Nicht versendbar'
                                                        }
                                                    >
                                                        <ul className="list-disc pl-5">
                                                            {doc.problems.map(
                                                                (p) => (
                                                                    <li key={p}>
                                                                        {p}
                                                                    </li>
                                                                ),
                                                            )}
                                                        </ul>
                                                    </Alert>
                                                ) : null}
                                            </>
                                        )}
                                    </div>
                                ))}
                                {ready.length > 0 && student.locked ? (
                                    <p className="text-sm">
                                        Die Frist ist abgelaufen. Den Versand
                                        zur Unterschrift übernimmt die
                                        Verwaltung.
                                    </p>
                                ) : null}
                                {ready.length > 0 && !student.locked ? (
                                    <div className="flex flex-wrap gap-2">
                                        {sendable.length > 0 ? (
                                            <Button
                                                onClick={() =>
                                                    setSending('offen')
                                                }
                                            >
                                                Zur Unterschrift senden
                                            </Button>
                                        ) : null}
                                        {again.length > 0 ? (
                                            <Button
                                                variant="outline"
                                                onClick={() =>
                                                    setSending('vor-ort')
                                                }
                                            >
                                                Zusätzlich digital
                                                unterschreiben lassen
                                            </Button>
                                        ) : null}
                                    </div>
                                ) : null}
                            </StepPart>
                        ) : null}
                    </>
                ) : null}
            </div>

            <StickyActions className="flex flex-wrap gap-2 border-t border-border bg-background py-3">
                {previous !== null ? (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => goTo(previous)}
                    >
                        Zurück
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
                    >
                        Weiter
                    </Button>
                ) : null}
                {next === null && !readOnly ? (
                    <Button type="button" onClick={() => setConfirming(true)}>
                        Abschliessen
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
        </TransitionLayout>
    );
}
