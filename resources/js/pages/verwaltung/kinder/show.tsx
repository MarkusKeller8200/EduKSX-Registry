import { MailPreview } from '@/components/mail-preview';
import { AUTHORITY_HINT } from '@/lib/guardian-authority';
import {
    FormDocuments,
    decisionDocument,
    personalDocuments,
} from '@/components/form-documents';
import { REFERRAL_RESPONSIBLE } from '@/lib/board-case';
import { DOCUMENT_PATH } from '@/lib/document-path';
import { ImageConsentResult } from '@/components/image-consent-result';
import type { ImageConsent } from '@/components/image-consent-result';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Badge,
    Alert,
    AlertDialog,
    Button,
    buttonClasses,
    Checkbox,
    Dialog,
    Field,
    Input,
    NativeSelect,
    cn,
} from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';
import { HearingAbsence } from '@/components/board-step-form';
import { ChoiceGroup } from '@/components/choice-group';
import {
    type Option,
    type Wish,
    WishesSection,
} from '@/components/placement-wishes';
import {
    type SignatureSignee,
    SigneeList,
} from '@/components/signature-status';
import { PageBand, PageSection } from '@/components/page-layout';
import { HouseLabel } from '@/components/house-label';
import {
    REVIEW_SCOPE,
    REVIEW_STATUS,
    isPending,
} from '@/components/review-badge';
import { ReviewBar } from '@/components/review-bar';
import { FOCUS_RING } from '@/lib/focus';
import type { ReviewQueue, ReviewStatus } from '@/types/form-review';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import {
    type SignedOriginal,
    SignedOriginals,
} from '@/components/signed-originals';
import { hasChanges } from '@/lib/form-changes';
import { afterSave } from '@/lib/after-save';

type ExitOutcomeProps = {
    value: string | null;
    label: string | null;
    recorded_at: string | null;
    recorded_by: string | null;
    editable: boolean;
    not_placed: boolean;
};

/**
 * Resultat nach dem Abschluss (#324, U65/U66): Gymiprüfung, Sportschule, Privatschule. Erfasst die Sek-Verwaltung nach
 * Meldung der Lehrperson; das Formular bleibt abgeschlossen, die Unterschriften bleiben gültig. Ohne Recht nur
 * «nicht einzuteilen» (Auflage 1233).
 */
function ExitOutcomeSection({
    studentId,
    outcome,
    options,
}: {
    studentId: string;
    outcome: ExitOutcomeProps;
    options: Option[];
}) {
    const form = useForm<{ exit_outcome: string }>({
        exit_outcome: outcome.value ?? '',
    });

    return (
        <PageSection
            id="exit-outcome-heading"
            title="Resultat nach dem Abschluss"
            description="Gymiprüfung, Sportschule oder Privatschule, sobald die Lehrperson das Resultat meldet. Das Formular muss dafür nicht wieder geöffnet werden; die Unterschriften der Eltern bleiben gültig."
            columns={1}
        >
            {outcome.label !== null ? (
                <p>
                    <Badge variant="outline">{outcome.label}</Badge>
                    {outcome.recorded_at !== null
                        ? ` Erfasst am ${formatDate(outcome.recorded_at)}${outcome.recorded_by ? ` von ${outcome.recorded_by}` : ''}.`
                        : null}
                </p>
            ) : null}
            {outcome.not_placed ? (
                <p className="text-sm">
                    Das Kind wird nicht eingeteilt. Steht der Eintritt an die
                    andere Schule fest, bitte das Kind als «nicht eintretend»
                    markieren; erst dann werden die erweiterten Angaben
                    gelöscht.
                </p>
            ) : null}
            {outcome.editable ? (
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(`/verwaltung/kinder/${studentId}/resultat`, {
                            preserveScroll: true,
                            onSuccess: afterSave(form),
                        });
                    }}
                >
                    <Field label="Resultat" error={form.errors.exit_outcome}>
                        <NativeSelect
                            value={form.data.exit_outcome}
                            onChange={(e) =>
                                form.setData('exit_outcome', e.target.value)
                            }
                        >
                            <option value="">Kein Resultat</option>
                            {options.map((o) => (
                                <option key={o.value} value={o.value}>
                                    {o.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <SaveButton
                        changed={form.isDirty}
                        type="submit"
                        loading={form.processing}
                    >
                        Resultat speichern
                    </SaveButton>
                </form>
            ) : null}
        </PageSection>
    );
}

type Guardian = {
    position: number;
    /** erziehungsberechtigt, nur informationsberechtigt oder keines von beiden (#877) */
    authority: 'parental' | 'information' | 'none';
    relationship: string;
    last_name: string;
    first_name: string | null;
    email: string | null;
    mobile_phone: string | null;
    /** Vermerk «keine Zustellung» (#327) */
    no_delivery?: boolean;
    /** darf laut Schulverwaltung Primar die Adresse des Kindes sehen (#874) */
    address_released?: boolean;
};

type StudentView = {
    id: string;
    family_name: string;
    given_name: string;
    born_on: string;
    class: string;
    personal?: {
        street_address: string | null;
        postal_code: string | null;
        locality: string | null;
        phone: string | null;
        reviewed_at: string | null;
        guardians: Guardian[];
        image_consent: ImageConsent;
    };
    /** Sprache und Herkunft: je ein eigenes Recht (#322), ohne Recht fehlt der Schlüssel */
    first_language_code?: string | null;
    nationality_code?: string | null;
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

type SocialSecurityNumberProps = {
    editable: boolean;
    /** Stand des Kindes beim Laden, gegen Überschreiben */
    version: number;
    /** Fehler der gespeicherten Nummer, nur mit Leserecht */
    problem: string | null;
    /** andere Kinder derselben Einschulung mit derselben Nummer, nur mit Leserecht */
    duplicates: { id: string; name: string }[];
};

type Props = {
    student: StudentView;
    authorities: { value: string; label: string }[];
    /** null ohne Personalien */
    contact_protected: boolean | null;
    /** Personen, deren Adresse nur wenig von jener des Kindes abweicht (#874) */
    similar_addresses: string[];
    social_security_number: SocialSecurityNumberProps;
    round_id: string;
    status_label: string;
    decisions:
        | {
              stage: number;
              division: string | null;
              /** Anforderungsstufen als Kurztext (#124), leer ohne Niveaus */
              levels: string;
              parent_consent: string | null;
              conversation_held_on: string | null;
              talk_waived: boolean;
              by_correspondence: boolean;
              /** Beziehung der Personen am Gespräch (#831), leer ohne Angabe oder Recht */
              present: string[];
              paper_received_on: string | null;
              /** Aktennotiz zum Zweitgespräch (#325), nur ZE2 */
              file_note?: string | null;
          }[]
        | null;
    /** Prozess nach VSA (#66), nur mit Recht «Zuteilung lesen» nach dem Abschluss */
    preliminary_talk_on: string | null;
    /** PDF der Zuteilungsentscheide nach VSA (mit Bemerkungen zum Gespräch) */
    decision_pdfs: boolean;
    /** massgebende Zuteilung samt Schulpflege und Rekurs sichtbar (#747) */
    effective_visible: boolean;
    board: Board | null;
    placement: string | null;
    gymnasium: boolean | null;
    private_school: boolean | null;
    sport_school?: boolean | null;
    /** Formular der Sekundarschule (#124, M6); ohne: kein Gymnasium/Privatschule und kein PDF Formular */
    school_form: boolean;
    /** Formulare V8 (#825) */
    forms_v8: boolean;
    has_attachments: boolean | null;
    /** Rückseite «Sonderpädagogische Massnahmen» (#124, M6, Entscheid B); ohne: keine Rückseite und keine Papierbestätigung */
    special_needs_page: boolean;
    special_needs_completed: boolean;
    paper_confirmed: boolean;
    form_paper_confirmed_on: string | null;
    /** Scans unterschriebener Blätter (#231), nur Dokumente mit Recht */
    scans: {
        document: string;
        label: string;
        pages: number;
        stored_on: string | null;
        delete_after: string;
        /** null: altes Formular, auf dem die AHV-Nummer stehen kann, ohne Recht darauf (#446) */
        url: string | null;
    }[];
    /** Unterschriebene Blätter im Original, geltend und ersetzt (#833), nur Dokumente mit Recht */
    signed_originals: SignedOriginal[];
    /** Kontaktangaben geschützt: vor dem Weitergeben warnen */
    signed_originals_protected: boolean;
    submitted: boolean;
    reopened_at: string | null;
    reopen_reason: string | null;
    reopen_reasons: { value: string; label: string }[];
    /** Prüfstand der Sek-Verwaltung (#113) */
    review: {
        state: 'none' | ReviewStatus;
        state_label: string;
        reviewed_at: string | null;
        /** angezeigter Stand; «geprüft» gilt nur dafür */
        version: string;
        decisions_visible: boolean;
    };
    /** Prüfmodus aus der Prüfliste (#691), sonst null */
    review_queue: ReviewQueue | null;
    round_closed: boolean;
    due_on: string;
    deadline_passed: boolean;
    class_id: string;
    /** Rückseite nur, wenn die Einschulung sie verwendet (#124, Auflage 338) */
    // ze2: Zuteilungsentscheid 2 als eigenes Dokument (ohne Formular der Sekundarschule, bei Nichteinigung, #124)
    signatures: { form: Signature; ze2?: Signature; special_needs?: Signature };
    signature_downloads: {
        form: boolean;
        ze2: boolean;
        special_needs: boolean;
    };
    /** Zurückziehen, erneut senden, Papier bestätigen je Dokument (Rückseite mit eigenem Recht, Z7, #202) */
    signature_control: {
        form: boolean;
        ze2: boolean;
        special_needs: boolean;
    };
    not_entering: NotEntering;
    /** Resultat nach dem Abschluss (#324): Wert nur mit Recht, sonst nur «nicht einzuteilen» */
    exit_outcome?: ExitOutcomeProps | null;
    exit_outcomes?: Option[];
    /** Einteilungswünsche (#115): null ohne Recht «Wünsche erfassen» */
    wishes: Wish[] | null;
    wish_kinds: Option[];
    /** Auswahl (#204): Sek-Schulhäuser und Kinder derselben Einschulung (ohne dieses Kind) */
    wish_houses: Option[];
    wish_students: Option[];
    wish_outcomes: Option[];
    wish_reasons: Option[];
    wish_hint: string;
    /** Klasseneinteilung (#31): null ohne «Einteilen» und «Zuteilung lesen» */
    class_assignment: {
        house: string | null;
        class: string | null;
        division_changed: boolean;
        changed_after_completion: boolean;
    } | null;
    /** Auskunft nach § 20 IDG (#23): nur mit der Zusatzrolle «Auskunft» */
    subject_access: boolean;
};

/** «Kind tritt nicht in die Sekundarschule ein» (#67, U31); Zahlen vom Server, ohne Inhalte */
type NotEntering = {
    at: string | null;
    can_mark: boolean;
    /** ohne das Recht: Hinweis, wer das Kind markieren kann */
    ask_others: boolean;
    preview: {
        signatures_running: number;
        signed_documents: number;
        escola_files: number;
        /** eingeteilt in Sek-Schulhaus bzw. Sek-Klasse (#31, Auflage 542) */
        class_assignment: boolean;
    } | null;
    escola_open: number;
    deepsign_open: number;
};

/** Stufe 3: Schulpflege der Sekundarstufe mit Rekurs (#66, U29, U38) */
type Board = {
    /** nur mit board_write (Auflage 2240) */
    hearing_held_on?: string | null;
    hearing_absence?: string | null;
    lock_version: number;
    referred_on: string | null;
    referral_responsible: string | null;
    referral_responsible_label: string | null;
    decided_on: string | null;
    division: string | null;
    /** Anforderungsstufe je Niveaufach (#124), z. B. { mathematics: 'II' } */
    levels: Record<string, string>;
    /** Kurztext, z. B. «Mathematik II, Englisch I»; leer ohne Niveaus */
    levels_label: string;
    decision_reference: string | null;
    notified_on: string | null;
    appeal_filed_on: string | null;
    appeal_decided_on: string | null;
    appeal_outcome: string | null;
    appeal_outcome_label: string | null;
    appeal_division: string | null;
    appeal_levels: Record<string, string>;
    appeal_levels_label: string;
    appeal_reference: string | null;
    /** Sek-Modell der Einschulung (#124): Abteilungen, Niveaufächer, Stufen */
    school_model: {
        divisions: Option[];
        subjects: Option[];
        levels: Option[];
    };
};

type Signature = {
    kind: 'form' | 'ze2' | 'special_needs';
    label: string;
    status: string | null;
    status_label: string;
    failure: string | null;
    sent_at: string | null;
    completed_at: string | null;
    stored: boolean;
    active: boolean;
    withdrawable: boolean;
    /** Unterschrift vor Ort (#201): nur das Datum, nie das Bild */
    onsite_signed_on: string | null;
    signees: SignatureSignee[];
};

/** Pfadteil je Dokument (Routen der Verwaltung) */
const KIND_PATH: Record<Signature['kind'], string> = {
    form: 'formular',
    ze2: DOCUMENT_PATH.ze2,
    special_needs: 'rueckseite',
};

const CONSENT: Record<string, string> = {
    agreed: 'einverstanden',
    disagreed: 'nicht einverstanden',
};

/**
 * «Kontaktangaben schützen» (#841, Auflage 2214): Der Elternzugang zeigt dann keiner Person Adresse, Telefon und Notfallkontakte des
 * Kindes oder Angaben der anderen Person. Ohne Grund.
 */
function ContactProtectionToggle({
    studentId,
    active,
}: {
    studentId: string;
    active: boolean;
}) {
    const [confirming, setConfirming] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const submit = () =>
        router.put(
            `/verwaltung/kinder/${studentId}/kontaktschutz`,
            { protected: !active },
            {
                preserveScroll: true,
                onSuccess: () => setError(null),
                onError: (errors) =>
                    setError(
                        Object.values(errors)[0] ??
                            'Der Schutz liess sich nicht speichern.',
                    ),
                onFinish: () => setConfirming(false),
            },
        );

    return (
        <>
            <Button
                variant="ghost"
                size="sm"
                className="ml-2"
                onClick={() => setConfirming(true)}
            >
                {active
                    ? 'Schutz der Kontaktangaben aufheben'
                    : 'Kontaktangaben schützen'}
            </Button>
            {error ? (
                <span role="alert" className="block text-sm text-destructive">
                    {error}
                </span>
            ) : null}
            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={
                    active
                        ? 'Schutz der Kontaktangaben aufheben?'
                        : 'Kontaktangaben schützen?'
                }
                description={
                    active
                        ? 'Erziehungsberechtigte an der gleichen Anschrift sehen danach im Elternzugang wieder Anschrift, Telefon und Notfallkontakte des Kindes und die andere Person.'
                        : 'Im Elternzugang sieht danach niemand mehr Anschrift, Telefon und Notfallkontakte des Kindes, die Klassenlehrperson, den Ort des Gesprächs oder Angaben der anderen erziehungsberechtigten Person. Auf Zuteilungsentscheiden und Fördermassnahmen fehlen Schule, Klasse und Klassenlehrperson; schon gedruckte oder versendete Blätter ändern sich nicht. Den Ort des Gesprächs bitte persönlich mitteilen. Bitte keinen Grund notieren.'
                }
                confirmLabel={active ? 'Schutz aufheben' : 'Schützen'}
                onConfirm={submit}
            />
        </>
    );
}

/** Berechtigung einer Person (#877): Auswahl und Knopf, damit ein falscher Griff in der Liste nichts ändert. */
function AuthoritySelect({
    studentId,
    position,
    name,
    value,
    options,
}: {
    studentId: string;
    position: number;
    name: string;
    value: Guardian['authority'];
    options: { value: string; label: string }[];
}) {
    const form = useForm({ authority: value as string });

    return (
        <form
            className="flex flex-wrap items-end gap-2 py-1"
            onSubmit={(e) => {
                e.preventDefault();
                form.put(
                    `/verwaltung/kinder/${studentId}/eltern/${position}/berechtigung`,
                    { preserveScroll: true },
                );
            }}
        >
            <Field
                label={`Erziehungsberechtigt: ${name}`}
                error={form.errors.authority}
                hint={AUTHORITY_HINT}
            >
                <NativeSelect
                    value={form.data.authority}
                    onChange={(e) => form.setData('authority', e.target.value)}
                >
                    {options.map((o) => (
                        <option key={o.value} value={o.value}>
                            {o.label}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <SaveButton
                changed={form.data.authority !== value}
                loading={form.processing}
                aria-label={`Berechtigung speichern: ${name}`}
            />
        </form>
    );
}

/** Haken der Primarschule «Adresse des Kindes zeigen» entfernen (#881); setzen kann ihn nur die Primarschule. */
function AddressReleaseRemove({
    studentId,
    position,
    name,
}: {
    studentId: string;
    position: number;
    name: string;
}) {
    const [confirming, setConfirming] = useState(false);
    const [error, setError] = useState<string | null>(null);

    return (
        <>
            <Button
                variant="ghost"
                size="sm"
                className="ml-2"
                aria-label={`Adresse des Kindes nicht mehr zeigen: ${name}`}
                onClick={() => setConfirming(true)}
            >
                Adresse nicht mehr zeigen
            </Button>
            {error ? (
                <span role="alert" className="block text-sm text-destructive">
                    {error}
                </span>
            ) : null}
            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Adresse nicht mehr zeigen?"
                description={`${name} sieht die Adresse des Kindes im Elternzugang danach nicht mehr. Wieder freigeben kann sie nur die Schulverwaltung der Primarschule.`}
                confirmLabel="Nicht mehr zeigen"
                onConfirm={() =>
                    router.delete(
                        `/verwaltung/kinder/${studentId}/eltern/${position}/adressfreigabe`,
                        {
                            preserveScroll: true,
                            onSuccess: () => setError(null),
                            onError: (errors) =>
                                setError(
                                    Object.values(errors)[0] ??
                                        'Die Freigabe liess sich nicht entfernen.',
                                ),
                            onFinish: () => setConfirming(false),
                        },
                    )
                }
            />
        </>
    );
}

/** Widerruf der Bildverwendung, der auf Papier, am Telefon oder per E-Mail eingeht (#886); ein Ja erfasst die Schule nie. */
function ImageWithdrawal({
    studentId,
    guardians,
}: {
    studentId: string;
    guardians: { position: number; name: string }[];
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        position: String(guardians[0]?.position ?? ''),
        scope: '',
    });

    if (guardians.length === 0) {
        return null;
    }
    if (!open) {
        return (
            <Button
                variant="ghost"
                size="sm"
                className="ml-2"
                onClick={() => setOpen(true)}
            >
                Widerruf erfassen
            </Button>
        );
    }

    return (
        <form
            className="flex flex-wrap items-end gap-2 py-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform(({ scope }) => ({ scope }));
                form.put(
                    `/verwaltung/kinder/${studentId}/eltern/${form.data.position}/bildverwendung`,
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            form.reset();
                            setOpen(false);
                        },
                    },
                );
            }}
        >
            <Field label="Widerruf der Bildverwendung von">
                <NativeSelect
                    value={form.data.position}
                    onChange={(e) => form.setData('position', e.target.value)}
                >
                    {guardians.map((g) => (
                        <option key={g.position} value={g.position}>
                            {g.name}
                        </option>
                    ))}
                </NativeSelect>
            </Field>
            <Field label="Was die Person widerruft" error={form.errors.scope}>
                <NativeSelect
                    value={form.data.scope}
                    onChange={(e) => form.setData('scope', e.target.value)}
                >
                    <option value="">Bitte wählen</option>
                    <option value="all">Aufnahmen und Weitergabe</option>
                    <option value="sharing">
                        nur die Weitergabe in der Klasse
                    </option>
                </NativeSelect>
            </Field>
            <SaveButton
                changed={form.data.scope !== ''}
                loading={form.processing}
                aria-label="Widerruf speichern"
            />
            <Button
                type="button"
                variant="outline"
                onClick={() => {
                    form.reset();
                    setOpen(false);
                }}
            >
                Abbrechen
            </Button>
            <p className="w-full text-sm text-muted-foreground">
                Es gilt sofort Nein. Den Grund bitte nicht notieren.
            </p>
        </form>
    );
}

/** Kind im Detail nach Kategorie (K1–K4, StudentView); Rückseite erst nach Abschluss und Bestätigung. */
/**
 * Vermerk «keine Zustellung» je erziehungsberechtigte Person (#327, U70): mit Nachfrage vor dem Setzen, Fehler (z. B.
 * abgeschlossene Einschulung) direkt beim Knopf, Beschriftung mit dem Namen der Person (WCAG 2.4.6).
 */
function NoDeliveryToggle({
    studentId,
    position,
    name,
    active,
}: {
    studentId: string;
    position: number;
    name: string;
    active: boolean;
}) {
    const [confirming, setConfirming] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const submit = () =>
        router.put(
            `/verwaltung/kinder/${studentId}/eltern/${position}/zustellung`,
            { no_delivery: !active },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setConfirming(false);
                    setError(null);
                },
                onError: (errors) => {
                    setConfirming(false);
                    setError(
                        Object.values(errors)[0] ??
                            'Der Vermerk liess sich nicht speichern.',
                    );
                },
            },
        );

    return (
        <>
            <Button
                variant="ghost"
                size="sm"
                className="ml-2"
                aria-label={
                    active
                        ? `«Keine Zustellung» aufheben für ${name}`
                        : `Keine Zustellung vermerken für ${name}`
                }
                onClick={() => (active ? submit() : setConfirming(true))}
            >
                {active
                    ? '«Keine Zustellung» aufheben'
                    : 'Keine Zustellung vermerken'}
            </Button>
            {error ? (
                <span role="alert" className="block text-sm text-destructive">
                    {error}
                </span>
            ) : null}
            <AlertDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Keine Zustellung vermerken?"
                description={`${name} erhält danach keine Mitteilungen der Registry mehr (digitale Unterschrift, Elternzugang, Zuteilungsentscheid, Zweitgespräch). Bitte keinen Grund notieren.`}
                confirmLabel="Vermerken"
                onConfirm={submit}
            />
        </>
    );
}

/** AHV-Nummer erfassen, korrigieren oder löschen (RS11); leer speichern löscht sie. */
function SocialSecurityNumberEditor({
    studentId,
    current,
    info,
}: {
    studentId: string;
    current: string | null;
    info: SocialSecurityNumberProps;
}) {
    const [open, setOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const form = useForm({ social_security_number: current ?? '' });
    const save = () =>
        new Promise<void>((resolve) => {
            form.transform((data) => ({ ...data, version: info.version }));
            form.put(`/verwaltung/kinder/${studentId}/ahv-nummer`, {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setOpen(false),
                // Fehler stehen beim Feld; der Dialog schliesst so oder so
                onFinish: () => resolve(),
            });
        });

    return (
        <>
            {info.problem ? (
                <Alert variant="warning" title="AHV-Nummer prüfen">
                    {info.problem}
                </Alert>
            ) : null}
            {info.duplicates.length > 0 ? (
                <Alert variant="warning" title="AHV-Nummer mehrfach erfasst">
                    <p>Dieselbe Nummer steht auch bei:</p>
                    <ul className="list-disc pl-5">
                        {info.duplicates.map((d) => (
                            <li key={d.id}>
                                <Link
                                    href={`/verwaltung/kinder/${d.id}`}
                                    className="underline underline-offset-4"
                                >
                                    {d.name}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Alert>
            ) : null}
            {info.editable && !open ? (
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => {
                            form.setData(
                                'social_security_number',
                                current ?? '',
                            );
                            form.clearErrors();
                            setOpen(true);
                        }}
                    >
                        AHV-Nummer bearbeiten
                    </Button>
                </div>
            ) : null}
            {info.editable && open ? (
                <form
                    className="flex max-w-md flex-col gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (
                            current &&
                            form.data.social_security_number.trim() === ''
                        ) {
                            setDeleting(true);
                        } else {
                            void save();
                        }
                    }}
                >
                    <Field
                        label="AHV-Nummer"
                        hint="Beispiel: 756.1234.5678.97. Leer speichern löscht die Nummer."
                        error={form.errors.social_security_number}
                    >
                        <Input
                            type="text"
                            autoComplete="off"
                            maxLength={16}
                            value={form.data.social_security_number}
                            onChange={(e) =>
                                form.setData(
                                    'social_security_number',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <div className="flex flex-wrap gap-2">
                        <SaveButton
                            changed={hasChanges(form.data, {
                                social_security_number: current,
                            })}
                            type="submit"
                            loading={form.processing}
                        >
                            Speichern
                        </SaveButton>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Abbrechen
                        </Button>
                    </div>
                </form>
            ) : null}
            <AlertDialog
                open={deleting}
                onOpenChange={setDeleting}
                title="AHV-Nummer löschen?"
                description="Die Nummer wird bei diesem Kind entfernt und gilt danach als fehlend."
                tone="destructive"
                confirmLabel="Löschen"
                onConfirm={save}
            />
        </>
    );
}

function scanLabel(scan: { label: string; pages: number }): string {
    return `${scan.label} (Scan, ${scan.pages === 1 ? '1 Seite' : `${scan.pages} Seiten`})`;
}

/** Je Kind neu aufgebaut: Im Prüfmodus (#691) gingen sonst offene Eingaben auf das nächste Kind über. */
export default function AdminStudentShow(props: Props) {
    return <StudentPage key={props.student.id} {...props} />;
}

function StudentPage(props: Props) {
    const { auth, errors, features } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    // Deepsign ist eine Option (#347): ohne sie kein «erneut senden»; zurückziehen bleibt
    const deepsign = features?.deepsign === true;
    const { student } = props;
    const documentBase = `/verwaltung/kinder/${student.id}`;
    // «nicht eintretend» (#67): nichts mehr bearbeiten, versenden oder herunterladen
    const notEntering = props.not_entering.at !== null;
    // Recht je Dokument vom Server: Rückseite mit signature_requests.write_special_needs (Z7, #202, Auflage 650)
    const canManage = (kind: Signature['kind']) =>
        props.signature_control[kind] && !notEntering;
    const canConfirm =
        canManage('special_needs') &&
        props.special_needs_page &&
        props.submitted &&
        props.special_needs_completed &&
        !props.paper_confirmed &&
        props.signatures.special_needs?.stored !== true &&
        !props.round_closed;
    const [confirmingPaper, setConfirmingPaper] = useState(false);
    const [pending, setPending] = useState<{
        kind: Signature['kind'];
        action: 'zurueckziehen' | 'erneut-senden';
    } | null>(null);
    const post = (url: string, data: Record<string, boolean> = {}) =>
        new Promise<void>((resolve, reject) => {
            router.post(url, data, {
                preserveScroll: true,
                onSuccess: () => resolve(),
                onError: () => reject(new Error('fehlgeschlagen')),
            });
        });
    // Wiederöffnen (D4, #19): nur abgeschlossene Formulare, nicht nach Abschluss der Einschulung
    const canReopen =
        auth?.can['transition_rounds.write'] === true &&
        props.submitted &&
        !props.round_closed &&
        !notEntering;
    const [reopening, setReopening] = useState(false);
    const reopen = useForm({ reason: '', discard_sheets: false });
    // Prüfstand (#113): «geprüft» nur bei abgeschlossenem Formular; Rückfrage = wieder öffnen mit Grund (ohne Mail)
    const canReview =
        auth?.can['transition_rounds.write'] === true &&
        !props.round_closed &&
        !notEntering;
    const [querying, setQuerying] = useState(false);
    // Prüfmodus (#691): Danach folgt das nächste Formular der Auswahl
    const queue = props.review_queue;
    const query = useForm({
        result: 'query',
        reason: '',
        version: props.review.version,
        selection: queue?.selection ?? null,
    });
    // Ladezustand gegen Doppelklick
    const [reviewing, setReviewing] = useState(false);
    const setReview = (result: 'reviewed' | 'unreviewed') =>
        router.post(
            `/verwaltung/kinder/${student.id}/pruefung`,
            {
                result,
                version: props.review.version,
                selection: queue?.selection ?? null,
            },
            {
                // im Prüfmodus beginnt das nächste Kind oben
                preserveScroll: queue === null || result === 'unreviewed',
                onStart: () => setReviewing(true),
                onFinish: () => setReviewing(false),
            },
        );
    // Ein Doppelklick bestätigte sonst auch das nächste, noch ungelesene Formular
    const [ready, setReady] = useState(false);
    const nameRef = useRef<HTMLSpanElement>(null);
    const inQueue = queue !== null;
    useEffect(() => {
        if (inQueue) {
            // Der Name des nächsten Kindes wird vorgelesen
            nameRef.current?.focus({ preventScroll: true });
        }
        const timer = window.setTimeout(() => setReady(true), 700);

        return () => window.clearTimeout(timer);
    }, [inQueue]);
    // Schulpflege und Rekurs (#66): eigenes Recht, frischer zweiter Faktor (Server); auch nach Abschluss der Einschulung
    const canBoard =
        auth?.can['placement_decisions.board_write'] === true &&
        props.board !== null;
    const [editingBoard, setEditingBoard] = useState(false);
    const [editingAppeal, setEditingAppeal] = useState(false);
    const board = props.board;
    // Werte beim Öffnen aus dem aktuellen Stand übernehmen (Stand steigt mit jedem Speichern)
    const boardValues = () => ({
        lock_version: board?.lock_version ?? 0,
        referred_on: board?.referred_on ?? '',
        referral_responsible: board?.referral_responsible ?? '',
        decided_on: board?.decided_on ?? '',
        division: board?.division ?? '',
        levels: { ...board?.levels } as Record<string, string>,
        decision_reference: board?.decision_reference ?? '',
        notified_on: board?.notified_on ?? '',
        hearing_absence: board?.hearing_absence ?? '',
    });
    const appealValues = () => ({
        lock_version: board?.lock_version ?? 0,
        appeal_filed_on: board?.appeal_filed_on ?? '',
        appeal_decided_on: board?.appeal_decided_on ?? '',
        appeal_outcome: board?.appeal_outcome ?? '',
        appeal_division: board?.appeal_division ?? '',
        // bei «geändert» mit den Stufen der Schulpflege vorbelegen: nur Abweichendes wählen
        appeal_levels: {
            ...(Object.keys(board?.appeal_levels ?? {}).length > 0
                ? board?.appeal_levels
                : board?.levels),
        } as Record<string, string>,
        appeal_reference: board?.appeal_reference ?? '',
    });
    const [markingNotEntering, setMarkingNotEntering] = useState(false);
    const [notEnteringConfirmed, setNotEnteringConfirmed] = useState(false);
    const [notEnteringError, setNotEnteringError] = useState<string | null>(
        null,
    );
    // Fehler ansagen: Fokus auf die Bestätigung, deren Beschreibung den Fehler enthält
    const showNotEnteringError = (message: string) => {
        setNotEnteringError(message);
        window.requestAnimationFrame(() =>
            document.getElementById('not-entering-confirm')?.focus(),
        );
    };
    const markNotEntering = () =>
        new Promise<void>((resolve, reject) => {
            if (!notEnteringConfirmed) {
                showNotEnteringError(
                    'Bitte bestätigen, dass das Kind nicht in die Sekundarschule eintritt.',
                );
                reject(new Error('nicht bestätigt'));

                return;
            }
            // Endet in jedem Fall, auch wenn der zweite Faktor nochmals nötig ist (#584); sonst bleibt der Dialog hängen
            let settled = false;
            let stepUp = false;
            router.post(
                `/verwaltung/kinder/${student.id}/nicht-eintretend`,
                { confirm: true },
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        settled = true;
                        resolve();
                    },
                    onHttpException: ({ status }) => {
                        stepUp = status === 423;
                    },
                    onFinish: () => {
                        if (settled) {
                            return;
                        }
                        if (!stepUp) {
                            showNotEnteringError(
                                'Das hat nicht geklappt. Bitte erneut versuchen.',
                            );
                        }
                        reject(new Error('abgebrochen'));
                    },
                    onError: (e) => {
                        settled = true;
                        showNotEnteringError(
                            e.not_entering ??
                                e.confirm ??
                                'Das hat nicht geklappt. Bitte erneut versuchen.',
                        );
                        reject(new Error('fehlgeschlagen'));
                    },
                },
            );
        });
    const preview = props.not_entering.preview;
    const boardForm = useForm(boardValues());
    const appealForm = useForm(appealValues());

    // Laufende Nummern der Abschnitte (Stil D): nur sichtbare Abschnitte zählen
    const sections = [
        true,
        board !== null,
        props.class_assignment !== null,
        student.special_needs !== undefined,
        props.submitted && !notEntering,
        true,
        props.review.state !== 'none',
        props.not_entering.can_mark,
        props.subject_access,
    ];
    const sectionNumber = (index: number): number =>
        sections.slice(0, index + 1).filter(Boolean).length;

    return (
        <AdminLayout>
            <Head title="Kind – Übertritt" />
            <PageBand
                title={
                    <span
                        ref={nameRef}
                        tabIndex={-1}
                        className={cn('rounded-sm', FOCUS_RING)}
                    >
                        {student.family_name}, {student.given_name}
                    </span>
                }
                back={
                    queue !== null
                        ? {
                              href: queue.list_url,
                              label: 'Zuteilungsentscheid 1',
                          }
                        : {
                              href: `/verwaltung/klassen/${props.class_id}`,
                              label: `Klasse ${student.class}`,
                          }
                }
                badges={
                    <>
                        <Badge variant="outline">{props.status_label}</Badge>
                        <Badge
                            variant={
                                props.deadline_passed ? 'warning' : 'outline'
                            }
                        >
                            Frist {formatDate(props.due_on)}
                            {props.deadline_passed ? ' (abgelaufen)' : ''}
                        </Badge>
                        {props.placement ? (
                            <Badge variant="outline">{props.placement}</Badge>
                        ) : null}
                    </>
                }
            />
            <PageSection
                number={sectionNumber(0)}
                title="Angaben"
                description="Personalien, Stand, Zuteilungsentscheide und Unterschriften auf Papier."
                columns={1}
            >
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
                            <dd>
                                {formatDate(props.reopened_at)}
                                {props.reopen_reason
                                    ? ` (${props.reopen_reason})`
                                    : ''}
                            </dd>
                        </>
                    ) : null}
                    {student.social_security_number ? (
                        <>
                            <dt className="font-medium">AHV-Nummer</dt>
                            <dd>{student.social_security_number}</dd>
                        </>
                    ) : null}
                    {student.nationality_code !== undefined ? (
                        <>
                            <dt className="font-medium">Nationalität</dt>
                            <dd>{student.nationality_code ?? '–'}</dd>
                        </>
                    ) : null}
                    {student.first_language_code !== undefined ? (
                        <>
                            <dt className="font-medium">Erstsprache</dt>
                            <dd>{student.first_language_code ?? '–'}</dd>
                        </>
                    ) : null}
                    {student.personal ? (
                        <>
                            <dt className="font-medium">Adresse</dt>
                            <dd>
                                {student.personal.street_address ?? '–'},{' '}
                                {student.personal.postal_code ?? ''}{' '}
                                {student.personal.locality ?? ''}
                                {props.contact_protected === true ? (
                                    <>
                                        {' '}
                                        <Badge variant="outline">
                                            Kontaktangaben geschützt
                                        </Badge>
                                    </>
                                ) : null}
                                {auth?.can['transition_rounds.write'] ===
                                    true && !props.round_closed ? (
                                    <ContactProtectionToggle
                                        studentId={student.id}
                                        active={
                                            props.contact_protected === true
                                        }
                                    />
                                ) : null}
                                {props.similar_addresses.length > 0 &&
                                props.contact_protected !== true ? (
                                    <Alert variant="info" className="mt-2">
                                        Die Adresse von{' '}
                                        {props.similar_addresses.join(' und ')}{' '}
                                        weicht nur wenig ab. Bitte prüfen, ob es
                                        ein Schreibfehler ist. Sind beide
                                        Adressen gleich, zeigt der Elternzugang
                                        dieser Person Adresse, Telefon,
                                        Notfallkontakte, Schulhaus und Klasse
                                        des Kindes.
                                    </Alert>
                                ) : null}
                            </dd>
                            <dt className="font-medium">Telefon</dt>
                            <dd>{student.personal.phone ?? '–'}</dd>
                            <dt className="font-medium">Bildverwendung</dt>
                            <dd>
                                <ImageConsentResult
                                    consent={student.personal.image_consent}
                                />
                                {auth?.can['transition_rounds.write'] ===
                                    true && !props.round_closed ? (
                                    <ImageWithdrawal
                                        studentId={student.id}
                                        guardians={student.personal.guardians.map(
                                            (g) => ({
                                                position: g.position,
                                                name: `${g.first_name ?? ''} ${g.last_name}`.trim(),
                                            }),
                                        )}
                                    />
                                ) : null}
                            </dd>
                            {student.personal.guardians.map((g) => (
                                <div key={g.position} className="contents">
                                    <dt className="font-medium">
                                        {g.relationship}
                                    </dt>
                                    <dd>
                                        {g.first_name} {g.last_name} ·{' '}
                                        {g.email ?? '–'} ·{' '}
                                        {g.mobile_phone ?? '–'}
                                        {g.authority !== 'parental' ? (
                                            <>
                                                {' '}
                                                <Badge variant="outline">
                                                    {g.authority ===
                                                    'information'
                                                        ? 'nur informationsberechtigt'
                                                        : 'nicht erziehungsberechtigt'}
                                                </Badge>
                                            </>
                                        ) : null}
                                        {g.no_delivery ? (
                                            <>
                                                {' '}
                                                <Badge variant="outline">
                                                    keine Zustellung
                                                </Badge>
                                            </>
                                        ) : null}
                                        {g.address_released ? (
                                            <>
                                                {' '}
                                                <Badge variant="outline">
                                                    sieht die Adresse des Kindes
                                                    im Elternzugang
                                                </Badge>
                                            </>
                                        ) : null}
                                        {auth?.can[
                                            'transition_rounds.write'
                                        ] === true && !props.round_closed ? (
                                            <>
                                                <AuthoritySelect
                                                    studentId={student.id}
                                                    position={g.position}
                                                    name={`${g.first_name ?? ''} ${g.last_name}`.trim()}
                                                    value={g.authority}
                                                    options={props.authorities}
                                                />
                                                <NoDeliveryToggle
                                                    studentId={student.id}
                                                    position={g.position}
                                                    name={`${g.first_name ?? ''} ${g.last_name}`.trim()}
                                                    active={
                                                        g.no_delivery === true
                                                    }
                                                />
                                                {g.address_released ? (
                                                    <AddressReleaseRemove
                                                        studentId={student.id}
                                                        position={g.position}
                                                        name={`${g.first_name ?? ''} ${g.last_name}`.trim()}
                                                    />
                                                ) : null}
                                            </>
                                        ) : null}
                                    </dd>
                                </div>
                            ))}
                        </>
                    ) : null}
                    {props.placement ? (
                        <>
                            <dt className="font-medium">
                                Massgebende Zuteilung
                            </dt>
                            <dd>{props.placement}</dd>
                        </>
                    ) : null}
                    {props.decisions ? (
                        <>
                            <dt className="font-medium">
                                Gespräch voraussichtliche Zuteilung
                            </dt>
                            <dd>{formatDate(props.preliminary_talk_on)}</dd>
                        </>
                    ) : null}
                    {props.decisions
                        ? props.decisions.map((d) => (
                              <div key={d.stage} className="contents">
                                  <dt className="font-medium">ZE{d.stage}</dt>
                                  <dd>
                                      Abteilung {d.division ?? '–'}
                                      {d.levels ? ` (${d.levels})` : ''}, Eltern{' '}
                                      {d.parent_consent
                                          ? CONSENT[d.parent_consent]
                                          : '–'}
                                      ,{' '}
                                      {d.talk_waived
                                          ? 'kein Gespräch gewünscht, nur digital unterschrieben gültig'
                                          : d.by_correspondence
                                            ? 'Einigung auf dem Korrespondenzweg'
                                            : `Gespräch ${formatDate(d.conversation_held_on)}`}
                                      {d.present.length > 0
                                          ? `, dabei: ${d.present.join(' und ')}`
                                          : ''}
                                      {d.paper_received_on
                                          ? `, auf Papier unterschrieben (bestätigt am ${formatDate(d.paper_received_on)})`
                                          : ''}
                                      {d.file_note ? (
                                          <span className="mt-1 block whitespace-pre-line">
                                              <span className="font-medium">
                                                  Aktennotiz:
                                              </span>{' '}
                                              {d.file_note}
                                          </span>
                                      ) : null}
                                  </dd>
                              </div>
                          ))
                        : null}
                    {props.decisions && !props.effective_visible ? (
                        <>
                            <dt className="font-medium">Hinweis</dt>
                            <dd>
                                Gezeigt ist die Zuteilung auf dem Formular. Die
                                massgebende Zuteilung kann bei jedem Kind davon
                                abweichen.
                            </dd>
                        </>
                    ) : null}
                    {props.form_paper_confirmed_on ? (
                        <>
                            <dt className="font-medium">Formular</dt>
                            <dd>
                                Auf Papier unterschrieben (bestätigt am{' '}
                                {formatDate(props.form_paper_confirmed_on)})
                            </dd>
                        </>
                    ) : null}
                    {props.scans.length > 0 ? (
                        <>
                            <dt className="font-medium">Scans</dt>
                            <dd>
                                <ul className="flex flex-col gap-1">
                                    {props.scans.map((scan) => (
                                        <li key={scan.document}>
                                            {scan.url !== null ? (
                                                <a
                                                    href={scan.url}
                                                    className="inline-flex min-h-11 items-center underline underline-offset-4"
                                                >
                                                    {scanLabel(scan)}
                                                </a>
                                            ) : (
                                                <>
                                                    {scanLabel(scan)}
                                                    <span className="block text-xs text-muted-foreground">
                                                        Altes Blatt, auf dem die
                                                        AHV-Nummer stehen kann.
                                                        Öffnen nur mit dem Recht
                                                        auf die AHV-Nummer.
                                                    </span>
                                                </>
                                            )}
                                            <span className="block text-xs text-muted-foreground">
                                                abgelegt am{' '}
                                                {formatDate(scan.stored_on)},
                                                wird gelöscht am{' '}
                                                {formatDate(scan.delete_after)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </dd>
                        </>
                    ) : null}
                    {props.signed_originals.length > 0 ? (
                        <>
                            <dt className="font-medium">
                                Unterschriebene Blätter
                            </dt>
                            <dd>
                                <SignedOriginals
                                    studentId={student.id}
                                    sheets={props.signed_originals}
                                    contactProtected={
                                        props.signed_originals_protected
                                    }
                                    canDelete={
                                        auth?.can['transition_rounds.write'] ===
                                        true
                                    }
                                />
                            </dd>
                        </>
                    ) : null}
                    {props.gymnasium !== null ? (
                        <>
                            <dt className="font-medium">Angemeldet für</dt>
                            <dd>
                                {[
                                    props.gymnasium ? 'Gymnasium' : null,
                                    props.private_school
                                        ? 'Privatschule'
                                        : null,
                                    props.sport_school ? 'Sportschule' : null,
                                ]
                                    .filter(Boolean)
                                    .join(', ') || '–'}
                            </dd>
                        </>
                    ) : null}
                    {props.has_attachments !== null ? (
                        <>
                            <dt className="font-medium">
                                Weitere Beilagen vorhanden
                            </dt>
                            <dd>{props.has_attachments ? 'ja' : 'nein'}</dd>
                        </>
                    ) : null}
                </dl>
                <SocialSecurityNumberEditor
                    studentId={student.id}
                    current={student.social_security_number ?? null}
                    info={props.social_security_number}
                />
            </PageSection>

            {notEntering ? (
                <Alert
                    variant="info"
                    title="Tritt nicht in die Sekundarschule ein"
                >
                    Seit {formatDate(props.not_entering.at)}. Erweiterte
                    Personalien, Eltern, AHV-Nummer, Beilage «Fördermassnahmen»,
                    Bemerkungen und signierte Dokumente sind gelöscht. Name,
                    Vorname, Geburtsdatum und Klasse bleiben bis zur
                    ordentlichen Löschfrist.
                </Alert>
            ) : null}
            {notEntering &&
            (props.not_entering.escola_open > 0 ||
                props.not_entering.deepsign_open > 0) ? (
                <Alert variant="warning" title="Nicht zurückgerufen">
                    <ul className="list-disc pl-5">
                        {props.not_entering.escola_open > 0 ? (
                            <li>
                                {props.not_entering.escola_open === 1
                                    ? 'Ein Dokument liegt'
                                    : `${props.not_entering.escola_open} Dokumente liegen`}{' '}
                                noch im Escola-Dossier. Aufgabe für die
                                Administration: unter{' '}
                                {auth?.can['escola_transfers.write'] ===
                                true ? (
                                    <Link
                                        href="/verwaltung/escola"
                                        className="underline underline-offset-4"
                                    >
                                        Escola › «Escola-Entfernung offen»
                                    </Link>
                                ) : (
                                    'Escola › «Escola-Entfernung offen»'
                                )}{' '}
                                entfernen.
                            </li>
                        ) : null}
                        {props.not_entering.deepsign_open > 0 ? (
                            <li>
                                {props.not_entering.deepsign_open === 1
                                    ? 'Ein Dokument ist'
                                    : `${props.not_entering.deepsign_open} Dokumente sind`}{' '}
                                bei Deepsign noch nicht gelöscht. Der Abgleich
                                versucht es automatisch erneut; bleibt dieser
                                Hinweis bestehen, bitte bei Deepsign prüfen.
                            </li>
                        ) : null}
                    </ul>
                </Alert>
            ) : null}

            {board !== null ? (
                <PageSection
                    id="board-heading"
                    number={sectionNumber(1)}
                    title="Schulpflege der Sekundarstufe"
                    description="Die Eltern haben dem Zuteilungsentscheid 2 nicht zugestimmt. Begründung und Akten werden nicht erfasst; sie bleiben bei der Schulpflege. Die Anhörung steht unter «Schulpflege und Rekurse», nur mit dem Datum."
                    columns={1}
                >
                    {errors.board ? (
                        <Alert variant="destructive" announce>
                            {errors.board}
                        </Alert>
                    ) : null}
                    <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                        <dt className="font-medium">Akten überwiesen am</dt>
                        <dd>
                            {formatDate(board.referred_on)}
                            {board.referral_responsible_label
                                ? `, ${board.referral_responsible_label}`
                                : ''}
                        </dd>
                        <dt className="font-medium">Entschieden am</dt>
                        <dd>{formatDate(board.decided_on)}</dd>
                        <dt className="font-medium">Zugeteilte Abteilung</dt>
                        <dd>{board.division ?? '–'}</dd>
                        {board.school_model.subjects.length > 0 ? (
                            <>
                                <dt className="font-medium">
                                    Anforderungsstufen
                                </dt>
                                <dd>{board.levels_label || '–'}</dd>
                            </>
                        ) : null}
                        <dt className="font-medium">Geschäftsnummer</dt>
                        <dd>{board.decision_reference ?? '–'}</dd>
                        <dt className="font-medium">Eröffnet am</dt>
                        <dd>{formatDate(board.notified_on)}</dd>
                    </dl>
                    {canBoard ? (
                        <div>
                            <Button
                                variant="outline"
                                onClick={() => {
                                    boardForm.clearErrors();
                                    boardForm.setData(boardValues());
                                    setEditingBoard(true);
                                }}
                            >
                                Angaben der Schulpflege erfassen
                            </Button>
                        </div>
                    ) : null}
                    <h3 className="font-semibold">Rekurs</h3>
                    {board.appeal_filed_on ? (
                        <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                            <dt className="font-medium">Eingereicht am</dt>
                            <dd>{formatDate(board.appeal_filed_on)}</dd>
                            <dt className="font-medium">Entschieden am</dt>
                            <dd>{formatDate(board.appeal_decided_on)}</dd>
                            <dt className="font-medium">Ergebnis</dt>
                            <dd>
                                {board.appeal_outcome_label ?? 'hängig'}
                                {board.appeal_division
                                    ? `, neue Abteilung ${board.appeal_division}`
                                    : ''}
                                {board.appeal_levels_label
                                    ? `, ${board.appeal_levels_label}`
                                    : ''}
                            </dd>
                            <dt className="font-medium">
                                Geschäftsnummer Rekurs
                            </dt>
                            <dd>{board.appeal_reference ?? '–'}</dd>
                        </dl>
                    ) : (
                        <p className="text-sm">Kein Rekurs erfasst.</p>
                    )}
                    {canBoard && board.decided_on ? (
                        <div>
                            <Button
                                variant="outline"
                                onClick={() => {
                                    appealForm.clearErrors();
                                    appealForm.setData(appealValues());
                                    setEditingAppeal(true);
                                }}
                            >
                                Rekurs erfassen
                            </Button>
                        </div>
                    ) : null}
                </PageSection>
            ) : null}

            {props.class_assignment !== null ? (
                <PageSection
                    id="class-assignment-heading"
                    number={sectionNumber(2)}
                    title="Klasseneinteilung Sek"
                    description="Schulhaus und Klasse der Sekundarschule."
                    columns={1}
                >
                    <p>
                        {props.class_assignment.house ? (
                            <>
                                <HouseLabel
                                    name={props.class_assignment.house}
                                />
                                {props.class_assignment.class
                                    ? `, Klasse ${props.class_assignment.class}`
                                    : ', Klasse noch offen'}
                            </>
                        ) : (
                            'Noch nicht eingeteilt.'
                        )}
                    </p>
                    {props.class_assignment.division_changed ? (
                        <Alert variant="warning">
                            Abteilung geändert seit Einteilung: Bitte die
                            Einteilung prüfen.
                        </Alert>
                    ) : null}
                    {props.class_assignment.changed_after_completion ? (
                        <p className="text-sm">
                            Nach dem Abschluss der Einteilung geändert.
                        </p>
                    ) : null}
                    <p className="text-sm">
                        <Link
                            href={`/verwaltung/einschulungen/${props.round_id}/klasseneinteilung`}
                            className="underline underline-offset-4"
                        >
                            Zur Klasseneinteilung
                        </Link>
                    </p>
                </PageSection>
            ) : null}

            {props.wishes !== null ? (
                <WishesSection
                    studentId={student.id}
                    studentName={`${student.given_name} ${student.family_name}`}
                    wishes={props.wishes}
                    kinds={props.wish_kinds}
                    houses={props.wish_houses}
                    students={props.wish_students}
                    outcomes={props.wish_outcomes}
                    reasons={props.wish_reasons}
                    hint={props.wish_hint}
                    readOnly={notEntering}
                />
            ) : null}

            {student.special_needs !== undefined ? (
                <PageSection
                    number={sectionNumber(3)}
                    title="Sonderpädagogische Massnahmen"
                    description="Rückseite des Formulars."
                    columns={1}
                >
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
                            <FormDocuments
                                documents={[
                                    {
                                        label: 'Beilage «Fördermassnahmen»',
                                        href: `${documentBase}/rueckseite.pdf`,
                                    },
                                ]}
                            />
                        </>
                    )}
                </PageSection>
            ) : null}

            {props.submitted && !notEntering ? (
                <PageSection
                    id="signature-heading"
                    number={sectionNumber(4)}
                    title="Unterschrift"
                    description="Stand der Unterschriften je Dokument."
                    columns={1}
                >
                    {errors.signature ? (
                        <Alert variant="destructive" announce>
                            {errors.signature}
                        </Alert>
                    ) : null}
                    {(['form', 'ze2', 'special_needs'] as const).map((kind) => {
                        const sig = props.signatures[kind];
                        if (sig === undefined) {
                            return null;
                        }
                        const download =
                            sig.stored && props.signature_downloads[kind];

                        return (
                            <div key={kind} className="flex flex-col gap-2">
                                <h3 className="font-medium">{sig.label}</h3>
                                <p className="text-sm">
                                    {sig.status_label}
                                    {sig.sent_at
                                        ? `, versendet am ${formatDate(sig.sent_at)}`
                                        : ''}
                                    {sig.completed_at
                                        ? `, unterschrieben am ${formatDate(sig.completed_at)}`
                                        : ''}
                                </p>
                                {sig.failure ? (
                                    <p className="text-sm">{sig.failure}</p>
                                ) : null}
                                {sig.onsite_signed_on ? (
                                    <p className="text-sm font-medium">
                                        Vor Ort unterschrieben am{' '}
                                        {formatDate(sig.onsite_signed_on)}
                                    </p>
                                ) : null}
                                <SigneeList signees={sig.signees} />
                                <div className="flex flex-wrap gap-2">
                                    {download ? (
                                        <a
                                            href={`/verwaltung/kinder/${student.id}/unterschrift/signiert-${KIND_PATH[kind]}.pdf`}
                                            target="_blank"
                                            rel="noreferrer noopener"
                                            className={buttonClasses({
                                                variant: 'outline',
                                            })}
                                        >
                                            Signiertes PDF {sig.label}
                                        </a>
                                    ) : null}
                                    {canManage(kind) && sig.withdrawable ? (
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                setPending({
                                                    kind,
                                                    action: 'zurueckziehen',
                                                })
                                            }
                                        >
                                            {sig.label}: zurückziehen
                                        </Button>
                                    ) : null}
                                    {deepsign &&
                                    canManage(kind) &&
                                    !sig.stored &&
                                    !props.round_closed ? (
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                setPending({
                                                    kind,
                                                    action: 'erneut-senden',
                                                })
                                            }
                                        >
                                            {sig.label}: erneut senden
                                        </Button>
                                    ) : null}
                                </div>
                            </div>
                        );
                    })}
                    {canConfirm ? (
                        <div>
                            <Button
                                variant="outline"
                                onClick={() => setConfirmingPaper(true)}
                            >
                                Beilage «Fördermassnahmen» auf Papier
                                unterschrieben
                            </Button>
                        </div>
                    ) : null}
                    {props.paper_confirmed ? (
                        <Alert variant="success">
                            Unterschrift der Eltern (Beilage «Fördermassnahmen»)
                            auf Papier bestätigt.
                        </Alert>
                    ) : null}
                </PageSection>
            ) : null}

            <PageSection
                number={sectionNumber(5)}
                title="Dokumente"
                description={`PDF ansehen oder das Formular wieder öffnen. Gespeicherte PDFs tragen die Registry-ID ${student.id} im Dateinamen (wie in den Dateien für CMI und Escola). Nur in der schuleigenen Ablage speichern und nach der Ablage im Dossier löschen.`}
                panel={false}
            >
                <FormDocuments
                    documents={
                        notEntering
                            ? []
                            : [
                                  ...(props.forms_v8 && student.personal
                                      ? personalDocuments(
                                            documentBase,
                                            student.personal.guardians.map(
                                                (g) => ({
                                                    position: g.position,
                                                    name: `${g.first_name ?? ''} ${g.last_name}`.trim(),
                                                    no_delivery: g.no_delivery,
                                                }),
                                            ),
                                        )
                                      : []),
                                  ...(props.decisions && props.school_form
                                      ? [
                                            {
                                                label: 'Formular der Sekundarschule',
                                                href: `${documentBase}/formular.pdf`,
                                            },
                                        ]
                                      : []),
                                  ...(props.decision_pdfs
                                      ? (props.decisions ?? [])
                                      : []
                                  ).map((d) =>
                                      decisionDocument(
                                          documentBase,
                                          d.stage === 2 ? 2 : 1,
                                          props.forms_v8,
                                      ),
                                  ),
                              ]
                    }
                />
                <div className="flex flex-wrap gap-2">
                    {canReopen ? (
                        <Button
                            variant="outline"
                            onClick={() => setReopening(true)}
                        >
                            Formular wieder öffnen …
                        </Button>
                    ) : null}
                </div>
            </PageSection>

            {props.review.state !== 'none' ? (
                <PageSection
                    id="review-heading"
                    number={sectionNumber(6)}
                    title="Prüfstand"
                    description={
                        props.review.decisions_visible
                            ? 'Prüfung des Formulars durch die Verwaltung. «Geprüft» bestätigt das ganze Formular, auch Zuteilung und Einverständnis.'
                            : 'Prüfung des Formulars durch die Verwaltung.'
                    }
                    columns={1}
                >
                    <p>
                        {props.review.state_label}
                        {props.review.state === 'reviewed' &&
                        props.review.reviewed_at
                            ? ` am ${formatDate(props.review.reviewed_at)}`
                            : ''}
                        {props.review.state === 'query' ||
                        props.review.state === 'answered' ||
                        props.review.state === 'changed'
                            ? `: ${REVIEW_STATUS[props.review.state].meaning}`
                            : ''}
                    </p>
                    {canReview &&
                    queue === null &&
                    isPending(props.review.state) &&
                    !props.review.decisions_visible ? (
                        <p className="text-sm text-muted-foreground">
                            {REVIEW_SCOPE}
                        </p>
                    ) : null}
                    {errors.review && queue === null ? (
                        <Alert variant="destructive" announce>
                            {errors.review}
                        </Alert>
                    ) : null}
                    {canReview &&
                    props.review.state !== 'query' &&
                    // im Prüfmodus stehen die Knöpfe in der Leiste, ausser zum Zurücksetzen
                    (queue === null || props.review.state === 'reviewed') ? (
                        <div className="flex flex-wrap gap-2">
                            {props.review.state !== 'reviewed' ? (
                                <Button
                                    loading={reviewing}
                                    onClick={() => setReview('reviewed')}
                                >
                                    Als geprüft markieren
                                </Button>
                            ) : (
                                <Button
                                    variant="outline"
                                    loading={reviewing}
                                    onClick={() => setReview('unreviewed')}
                                >
                                    Prüfung zurücksetzen
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                disabled={reviewing}
                                onClick={() => setQuerying(true)}
                            >
                                Rückfrage …
                            </Button>
                        </div>
                    ) : null}
                </PageSection>
            ) : null}

            {props.exit_outcome ? (
                <ExitOutcomeSection
                    studentId={student.id}
                    outcome={props.exit_outcome}
                    options={props.exit_outcomes ?? []}
                />
            ) : null}
            {props.not_entering.ask_others ? (
                <p className="text-sm text-muted-foreground">
                    Tritt das Kind nicht in die Sekundarschule ein, zum Beispiel
                    bei Wegzug? Das markiert die Schulleitung der Sekundarschule
                    oder die Administration auf dieser Seite.
                </p>
            ) : null}
            {props.not_entering.can_mark ? (
                <PageSection
                    id="not-entering-heading"
                    number={sectionNumber(7)}
                    title="Kind tritt nicht in die Sekundarschule ein"
                    description="Zum Beispiel bei Wegzug. Die erweiterten Personalien, die Angaben der Eltern, die AHV-Nummer und die Beilage «Fördermassnahmen» werden sofort und endgültig gelöscht. Ein Grund wird nicht erfasst."
                    columns={1}
                >
                    {errors.not_entering ? (
                        <Alert variant="destructive" announce>
                            {errors.not_entering}
                        </Alert>
                    ) : null}
                    <div>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                setNotEnteringConfirmed(false);
                                setNotEnteringError(null);
                                setMarkingNotEntering(true);
                            }}
                        >
                            Als nicht eintretend markieren …
                        </Button>
                    </div>
                </PageSection>
            ) : null}
            {props.subject_access ? (
                <PageSection
                    id="subject-access-heading"
                    number={sectionNumber(8)}
                    title="Auskunft nach § 20 IDG"
                    description="Auf schriftliches Gesuch: alle Daten über das Kind oder eine erziehungsberechtigte Person als Datei (PDF oder JSON). Verlangt die Bestätigung des zweiten Faktors."
                    columns={1}
                >
                    <div>
                        <Link
                            href={`/verwaltung/kinder/${student.id}/auskunft`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Auskunft erstellen …
                        </Link>
                    </div>
                </PageSection>
            ) : null}
            {queue !== null && props.review.state !== 'none' ? (
                <ReviewBar
                    queue={queue}
                    state={props.review.state}
                    editable={canReview}
                    decisionsVisible={props.review.decisions_visible}
                    error={errors.review}
                    busy={reviewing}
                    ready={ready}
                    onReviewed={() => setReview('reviewed')}
                    onQuery={() => setQuerying(true)}
                />
            ) : null}
            <AlertDialog
                open={markingNotEntering}
                onOpenChange={setMarkingNotEntering}
                title="Kind als nicht eintretend markieren?"
                description="Das lässt sich nicht rückgängig machen."
                tone="destructive"
                confirmLabel="Endgültig markieren"
                onConfirm={markNotEntering}
            >
                <div className="flex flex-col gap-3 text-sm">
                    <p>
                        {student.family_name}, {student.given_name} (
                        {formatDate(student.born_on)}), Klasse {student.class}
                    </p>
                    <div>
                        <p className="font-medium">Gelöscht werden:</p>
                        <ul className="list-disc pl-5">
                            <li>
                                Erweiterte Personalien (Adresse, Telefon,
                                Nationalität, Erstsprache) und AHV-Nummer
                            </li>
                            <li>Angaben der Eltern</li>
                            {props.special_needs_page ? (
                                <li>Beilage «Fördermassnahmen»</li>
                            ) : null}
                            <li>
                                Bemerkungen, Gesprächsbemerkung, Grund des
                                Wiederöffnens, Gespräch voraussichtliche
                                Zuteilung und E-Mail-Adressen für den
                                Zuteilungsentscheid 2
                            </li>
                            <li>Signierte Dokumente in der Registry</li>
                            {preview?.class_assignment ? (
                                <li>
                                    Einteilung in Schulhaus und Klasse der Sek
                                </li>
                            ) : null}
                        </ul>
                    </div>
                    <div>
                        <p className="font-medium">Es bleiben:</p>
                        <ul className="list-disc pl-5">
                            <li>
                                Name, Vorname, Geburtsdatum und Klasse bis zur
                                ordentlichen Löschfrist
                            </li>
                        </ul>
                    </div>
                    {preview && preview.signatures_running > 0 ? (
                        <p>
                            {preview.signatures_running === 1
                                ? 'Eine laufende digitale Unterschrift wird'
                                : `${preview.signatures_running} laufende digitale Unterschriften werden`}{' '}
                            bei Deepsign abgebrochen und dort gelöscht.
                        </p>
                    ) : null}
                    {preview && preview.signed_documents > 0 ? (
                        <p>
                            {preview.signed_documents === 1
                                ? 'Ein signiertes Dokument wird'
                                : `${preview.signed_documents} signierte Dokumente werden`}{' '}
                            gelöscht.
                        </p>
                    ) : null}
                    {preview && preview.escola_files > 0 ? (
                        <p>
                            {preview.escola_files === 1
                                ? 'Ein Dokument liegt'
                                : `${preview.escola_files} Dokumente liegen`}{' '}
                            im Escola-Dossier. Es wird nicht automatisch
                            entfernt; die Administration entfernt es danach
                            unter Escola.
                        </p>
                    ) : null}
                    {props.gymnasium !== null ? (
                        <p>
                            Eine Anmeldung fürs Gymnasium oder an eine
                            Privatschule ist noch kein Nicht-Eintritt.
                        </p>
                    ) : null}
                    <Checkbox
                        id="not-entering-confirm"
                        label="Ich bestätige: Das Kind tritt nicht in die Sekundarschule ein. Die Angaben werden endgültig gelöscht."
                        checked={notEnteringConfirmed}
                        error={notEnteringError ?? undefined}
                        onChange={(e) => {
                            setNotEnteringConfirmed(e.target.checked);
                            setNotEnteringError(null);
                        }}
                    />
                </div>
            </AlertDialog>
            <Dialog
                open={editingBoard}
                onOpenChange={setEditingBoard}
                title="Angaben der Schulpflege erfassen"
                description="Begründung und Akten werden nicht erfasst. Sie bleiben bei der Schulpflege."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditingBoard(false)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(boardForm.data, boardValues())}
                            loading={boardForm.processing}
                            onClick={() =>
                                boardForm.put(
                                    `/verwaltung/kinder/${student.id}/schulpflege`,
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => setEditingBoard(false),
                                    },
                                )
                            }
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {boardForm.errors.lock_version ||
                    (boardForm.errors as Record<string, string>).board ? (
                        <Alert variant="destructive" announce>
                            {boardForm.errors.lock_version ??
                                (boardForm.errors as Record<string, string>)
                                    .board}
                        </Alert>
                    ) : null}
                    <Field
                        label="Akten überwiesen am"
                        error={boardForm.errors.referred_on}
                        required
                    >
                        <Input
                            type="date"
                            value={boardForm.data.referred_on}
                            onChange={(e) =>
                                boardForm.setData('referred_on', e.target.value)
                            }
                        />
                    </Field>
                    <ChoiceGroup
                        legend="Überwiesen durch"
                        name="board-referral-responsible"
                        value={boardForm.data.referral_responsible}
                        options={REFERRAL_RESPONSIBLE}
                        error={boardForm.errors.referral_responsible}
                        onChange={(v) =>
                            boardForm.setData('referral_responsible', v)
                        }
                    />
                    <Field
                        label="Entschieden am"
                        error={boardForm.errors.decided_on}
                    >
                        <Input
                            type="date"
                            value={boardForm.data.decided_on}
                            onChange={(e) =>
                                boardForm.setData('decided_on', e.target.value)
                            }
                        />
                    </Field>
                    {boardForm.data.decided_on !== '' &&
                    !board?.hearing_held_on ? (
                        <HearingAbsence
                            value={boardForm.data.hearing_absence}
                            error={boardForm.errors.hearing_absence}
                            onChange={(v) =>
                                boardForm.setData('hearing_absence', v)
                            }
                        />
                    ) : null}
                    <ChoiceGroup
                        legend="Zugeteilte Abteilung"
                        name="board-division"
                        value={boardForm.data.division}
                        options={board?.school_model.divisions ?? []}
                        error={boardForm.errors.division}
                        onChange={(v) => boardForm.setData('division', v)}
                    />
                    {/* Anforderungsstufe je Niveaufach (#124); ohne Niveaufächer nichts */}
                    {/* erst mit Datum des Entscheids: ohne Entscheid verwirft der Server die Stufen */}
                    {(boardForm.data.decided_on !== ''
                        ? (board?.school_model.subjects ?? [])
                        : []
                    ).map((subject) => (
                        <ChoiceGroup
                            key={subject.value}
                            legend={`Anforderungsstufe ${subject.label}`}
                            name={`board-level-${subject.value}`}
                            value={boardForm.data.levels[subject.value] ?? ''}
                            options={board?.school_model.levels ?? []}
                            error={
                                (boardForm.errors as Record<string, string>)[
                                    `levels.${subject.value}`
                                ]
                            }
                            onChange={(v) =>
                                boardForm.setData('levels', {
                                    ...boardForm.data.levels,
                                    [subject.value]: v,
                                })
                            }
                        />
                    ))}
                    <Field
                        label="Geschäftsnummer"
                        hint="Nur die Nummer der Schulpflege, ohne Namen."
                        error={boardForm.errors.decision_reference}
                    >
                        <Input
                            maxLength={50}
                            value={boardForm.data.decision_reference}
                            onChange={(e) =>
                                boardForm.setData(
                                    'decision_reference',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Eröffnet am"
                        error={boardForm.errors.notified_on}
                    >
                        <Input
                            type="date"
                            value={boardForm.data.notified_on}
                            onChange={(e) =>
                                boardForm.setData('notified_on', e.target.value)
                            }
                        />
                    </Field>
                </div>
            </Dialog>
            <Dialog
                open={editingAppeal}
                onOpenChange={setEditingAppeal}
                title="Rekurs erfassen"
                description="Begründung und Akten werden hier nicht erfasst. Ändert der Rekursentscheid die Zuteilung, gelten die neue Abteilung und die neuen Anforderungsstufen als massgebende Zuteilung."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditingAppeal(false)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={hasChanges(
                                appealForm.data,
                                appealValues(),
                            )}
                            loading={appealForm.processing}
                            onClick={() =>
                                appealForm.put(
                                    `/verwaltung/kinder/${student.id}/rekurs`,
                                    {
                                        preserveScroll: true,
                                        onSuccess: () =>
                                            setEditingAppeal(false),
                                    },
                                )
                            }
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {appealForm.errors.lock_version ||
                    (appealForm.errors as Record<string, string>).board ? (
                        <Alert variant="destructive" announce>
                            {appealForm.errors.lock_version ??
                                (appealForm.errors as Record<string, string>)
                                    .board}
                        </Alert>
                    ) : null}
                    <Field
                        label="Eingereicht am"
                        hint="Leer: kein Rekurs."
                        error={appealForm.errors.appeal_filed_on}
                    >
                        <Input
                            type="date"
                            value={appealForm.data.appeal_filed_on}
                            onChange={(e) =>
                                appealForm.setData(
                                    'appeal_filed_on',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Entschieden am"
                        error={appealForm.errors.appeal_decided_on}
                    >
                        <Input
                            type="date"
                            value={appealForm.data.appeal_decided_on}
                            onChange={(e) =>
                                appealForm.setData(
                                    'appeal_decided_on',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <ChoiceGroup
                        legend="Ergebnis"
                        name="appeal-outcome"
                        value={appealForm.data.appeal_outcome}
                        error={appealForm.errors.appeal_outcome}
                        options={[
                            { value: 'confirmed', label: 'Bestätigt' },
                            { value: 'changed', label: 'Geändert' },
                        ]}
                        onChange={(v) =>
                            appealForm.setData('appeal_outcome', v)
                        }
                    />
                    {appealForm.data.appeal_outcome === 'changed' ? (
                        <ChoiceGroup
                            legend="Neue Abteilung"
                            name="appeal-division"
                            value={appealForm.data.appeal_division}
                            options={board?.school_model.divisions ?? []}
                            error={appealForm.errors.appeal_division}
                            onChange={(v) =>
                                appealForm.setData('appeal_division', v)
                            }
                        />
                    ) : null}
                    {appealForm.data.appeal_outcome === 'changed'
                        ? (board?.school_model.subjects ?? []).map(
                              (subject) => (
                                  <ChoiceGroup
                                      key={subject.value}
                                      legend={`Neue Anforderungsstufe ${subject.label}`}
                                      name={`appeal-level-${subject.value}`}
                                      value={
                                          appealForm.data.appeal_levels[
                                              subject.value
                                          ] ?? ''
                                      }
                                      options={board?.school_model.levels ?? []}
                                      error={
                                          (
                                              appealForm.errors as Record<
                                                  string,
                                                  string
                                              >
                                          )[`appeal_levels.${subject.value}`]
                                      }
                                      onChange={(v) =>
                                          appealForm.setData('appeal_levels', {
                                              ...appealForm.data.appeal_levels,
                                              [subject.value]: v,
                                          })
                                      }
                                  />
                              ),
                          )
                        : null}
                    <Field
                        label="Geschäftsnummer Rekurs"
                        hint="Nur die Nummer, ohne Namen."
                        error={appealForm.errors.appeal_reference}
                    >
                        <Input
                            maxLength={50}
                            value={appealForm.data.appeal_reference}
                            onChange={(e) =>
                                appealForm.setData(
                                    'appeal_reference',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                </div>
            </Dialog>
            <AlertDialog
                open={confirmingPaper}
                onOpenChange={setConfirmingPaper}
                title="Unterschrift auf Papier bestätigen?"
                description="Bestätigen Sie nur, wenn die Beilage «Fördermassnahmen» auf Papier vorliegt und alle nötigen Unterschriften auf dem Blatt sind. Im Zweifel bei der Klassenlehrperson nachfragen. Eine laufende digitale Unterschrift der Beilage «Fördermassnahmen» wird zurückgezogen. Die Bestätigung wird mit Ihrem Namen protokolliert."
                confirmLabel="Bestätigen"
                onConfirm={() =>
                    post(
                        `/verwaltung/kinder/${student.id}/unterschrift-bestaetigen`,
                        { confirm: true },
                    )
                }
            />
            <AlertDialog
                open={pending !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setPending(null);
                    }
                }}
                title={
                    pending?.action === 'zurueckziehen'
                        ? 'Unterschrift zurückziehen?'
                        : 'Erneut zur Unterschrift senden?'
                }
                description={
                    pending?.action === 'zurueckziehen'
                        ? 'Der laufende Auftrag bei Deepsign wird endgültig beendet; bereits geleistete Unterschriften verfallen.'
                        : 'Ein laufender Auftrag wird zurückgezogen und ein neuer an dieselben Personen versendet.'
                }
                tone={
                    pending?.action === 'zurueckziehen'
                        ? 'destructive'
                        : 'default'
                }
                confirmLabel={
                    pending?.action === 'zurueckziehen'
                        ? 'Zurückziehen'
                        : 'Senden'
                }
                onConfirm={() =>
                    pending === null
                        ? undefined
                        : post(
                              `/verwaltung/kinder/${student.id}/unterschrift/${KIND_PATH[pending.kind]}/${pending.action}`,
                          )
                }
            />
            <Dialog
                open={reopening}
                onOpenChange={(open) => {
                    setReopening(open);
                    if (!open) {
                        reopen.reset();
                    }
                }}
                title="Formular wieder öffnen?"
                description="Die Klassenlehrperson kann das Formular danach über ihren Link wieder bearbeiten und muss es erneut abschliessen. Eine bestätigte Unterschrift der Beilage «Fördermassnahmen» fällt weg. Laufende digitale Unterschriften werden zurückgezogen, bereits geleistete gelten nicht mehr; nach dem erneuten Abschluss wird neu gesendet. Fertig unterschriebene Formulare und Entscheide bleiben als «Ersetzt» bis zu ihrer Löschfrist, eine unterschriebene Beilage «Fördermassnahmen» wird gelöscht. Ein bereits ins Escola-Dossier übertragenes Dokument bleibt dort unverändert."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => {
                                setReopening(false);
                                reopen.reset();
                            }}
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
                    label="Grund"
                    hint="Feste Auswahl, damit keine Angaben zum Kind gespeichert werden."
                    error={reopen.errors.reason}
                    required
                >
                    <NativeSelect
                        value={reopen.data.reason}
                        onChange={(e) =>
                            reopen.setData('reason', e.target.value)
                        }
                    >
                        <option value="">Bitte auswählen</option>
                        {props.reopen_reasons.map((reason) => (
                            <option key={reason.value} value={reason.value}>
                                {reason.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Checkbox
                    label="Ein unterschriebenes Blatt zeigt eine falsche Person"
                    hint="Die unterschriebenen Blätter werden dann sofort gelöscht statt als «Ersetzt» aufbewahrt."
                    checked={reopen.data.discard_sheets}
                    onChange={(e) =>
                        reopen.setData('discard_sheets', e.target.checked)
                    }
                />
                {props.deadline_passed ? (
                    <Alert variant="warning">
                        Die Frist ist abgelaufen. Damit die Klassenlehrperson
                        ändern kann, verlängern Sie bitte auch die Frist der
                        Klasse.
                    </Alert>
                ) : null}
            </Dialog>
            <Dialog
                open={querying}
                onOpenChange={setQuerying}
                title="Rückfrage an die Klassenlehrperson?"
                description="Das Formular wird dafür wieder geöffnet (wie «Formular wieder öffnen»). Die Klassenlehrperson sieht die Rückfrage mit dem Grund beim Kind. Am nächsten Morgen erhält sie dazu eine E-Mail ohne Angaben zum Kind. Unterschriebene Formulare und Entscheide bleiben als «Ersetzt» bis zu ihrer Löschfrist, eine unterschriebene Beilage «Fördermassnahmen» wird gelöscht. Zeigt ein Blatt eine falsche Person, wählen Sie stattdessen «Formular wieder öffnen»."
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setQuerying(false)}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            loading={query.processing}
                            onClick={() => {
                                query.transform((data) => ({
                                    ...data,
                                    version: props.review.version,
                                }));
                                query.post(
                                    `/verwaltung/kinder/${student.id}/pruefung`,
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            setQuerying(false);
                                            query.reset();
                                        },
                                    },
                                );
                            }}
                        >
                            Rückfrage stellen
                        </Button>
                    </>
                }
            >
                {errors.review ? (
                    <Alert variant="destructive" announce>
                        {errors.review}
                    </Alert>
                ) : null}
                <ChoiceGroup
                    legend="Grund"
                    name="query-reason"
                    value={query.data.reason}
                    options={props.reopen_reasons}
                    onChange={(value) => query.setData('reason', value)}
                    error={query.errors.reason}
                />
                <MailPreview mails={[{ template: 'rueckfrage-klp' }]} />
                {props.deadline_passed ? (
                    <Alert variant="warning">
                        Die Frist ist abgelaufen. Damit die Klassenlehrperson
                        ändern kann, verlängern Sie bitte auch die Frist der
                        Klasse.
                    </Alert>
                ) : null}
            </Dialog>
        </AdminLayout>
    );
}
