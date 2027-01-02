import { MailPreview } from '@/components/mail-preview';
import {
    FormDocuments,
    decisionDocument,
    personalDocuments,
} from '@/components/form-documents';
import { REFERRAL_RESPONSIBLE } from '@/lib/board-case';
import { HandoverConsent } from '@/components/handover-consent';
import { ImageConsentResult } from '@/components/image-consent-result';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useStil } from '@eduksx/ui/experimental';
import {
    FileCheck,
    FileSearch,
    FileText,
    HeartHandshake,
    MessageCircleQuestion,
    Layers,
    ListChecks,
    MapPin,
    PenLine,
    Scale,
    School,
    ShieldCheck,
    Trophy,
    UserRound,
    UserX,
} from '@eduksx/ui/lucide';
import {
    AddressReleaseRemove,
    AuthoritySelect,
    ContactProtectionToggle,
    ImageWithdrawal,
    NoDeliveryToggle,
    SocialSecurityNumberEditor,
} from '@/components/dossier-controls';
import {
    DossierGuardian,
    DossierImageConsent,
} from '@/components/dossier-guardians';
import { DossierOverview, DossierTasks } from '@/components/dossier-overview';
import { DossierSection } from '@/components/dossier-section';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { PictureHero } from '@/components/picture-hero';
import {
    DOSSIER_TABS,
    dossierTasks,
    signedElsewhere,
} from '@/lib/dossier-tasks';
import type { DossierTab } from '@/lib/dossier-tasks';
import {
    CONTACTS_HIDDEN,
    CONTACTS_HIDDEN_DATA_SHEET,
    CONTACTS_HIDDEN_SHEET,
    sameName,
} from '@/lib/dossier-text';
import { CONSENT, KIND_PATH } from '@/types/dossier';
import type {
    DossierProps,
    ExitOutcomeProps,
    Signature,
} from '@/types/dossier';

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
import { type Option, WishesSection } from '@/components/placement-wishes';
import { SigneeList } from '@/components/signature-status';
import { PageBand, PageSection } from '@/components/page-layout';
import { HouseLabel } from '@/components/house-label';
import {
    REVIEW_SCOPE,
    REVIEW_STATUS,
    isPending,
} from '@/components/review-badge';
import { ReviewBar } from '@/components/review-bar';
import { FOCUS_RING } from '@/lib/focus';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate, type SharedProps } from '@/types/shared';
import { SaveButton } from '@/components/save-button';
import { SignedOriginals } from '@/components/signed-originals';
import { hasChanges } from '@/lib/form-changes';
import { afterSave } from '@/lib/after-save';

const DELIVERY_COPY =
    'Die Liste mit den Angaben, welche die Primarschule geliefert hat, bleibt für sie bis zum Abschluss ihrer Lieferung.';

const TAB_TITLES: Record<DossierTab, string> = {
    uebersicht: 'Übersicht',
    personalien: 'Personalien',
    eltern: 'Erziehungsberechtigte',
    zuteilung: 'Zuteilung',
    dokumente: 'Dokumente & Unterschriften',
    verwaltung: 'Verwaltung',
};

const FACTS =
    'grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]';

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
        <DossierSection
            icon={Trophy}
            tone="amber"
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
        </DossierSection>
    );
}

function scanLabel(scan: { label: string; pages: number }): string {
    return `${scan.label} (Scan, ${scan.pages === 1 ? '1 Seite' : `${scan.pages} Seiten`})`;
}

/** Je Kind neu aufgebaut: Im Prüfmodus (#691) gingen sonst offene Eingaben auf das nächste Kind über. */
export default function AdminStudentShow(props: DossierProps) {
    return <StudentPage key={props.student.id} {...props} />;
}

function StudentPage(props: DossierProps) {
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
    // zusätzliche Sicherung (#999): der Nachname, damit niemand das falsche Kind löscht
    const [notEnteringName, setNotEnteringName] = useState('');
    const [notEnteringNameError, setNotEnteringNameError] = useState<
        string | null
    >(null);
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
            if (!sameName(notEnteringName, student.family_name)) {
                setNotEnteringNameError(
                    'Der Nachname stimmt nicht überein. Bitte genau wie oben eingeben.',
                );
                window.requestAnimationFrame(() =>
                    document.getElementById('not-entering-name')?.focus(),
                );
                reject(new Error('Nachname'));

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

    const classic = useStil() === 'klassisch';
    const contactsHidden = student.personal?.contacts_hidden === true;
    const birthRow = (
        <>
            <dt className="font-medium">Geburtsdatum</dt>
            <dd>{formatDate(student.born_on)}</dd>
        </>
    );
    const stateRows = (
        <>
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
                        {props.reopen_reason ? ` (${props.reopen_reason})` : ''}
                    </dd>
                </>
            ) : null}
        </>
    );
    const identityRows = (
        <>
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
        </>
    );
    const contactRows = student.personal ? (
        <>
            <dt
                id={classic ? 'contact-heading' : undefined}
                className="scroll-mt-20 font-medium"
            >
                Adresse
            </dt>
            <dd>
                {student.personal.contacts_hidden ? (
                    CONTACTS_HIDDEN
                ) : (
                    <>
                        {student.personal.street_address ?? '–'},{' '}
                        {student.personal.postal_code ?? ''}{' '}
                        {student.personal.locality ?? ''}
                    </>
                )}
                {props.contact_protected === true ? (
                    <>
                        {' '}
                        <Badge variant="outline">
                            Kontaktangaben geschützt
                        </Badge>
                    </>
                ) : null}
                {auth?.can['transition_rounds.write'] === true &&
                !props.round_closed ? (
                    <ContactProtectionToggle
                        studentId={student.id}
                        active={props.contact_protected === true}
                    />
                ) : null}
                {props.similar_addresses.length > 0 &&
                props.contact_protected !== true ? (
                    <Alert variant="info" className="mt-2">
                        Die Adresse von {props.similar_addresses.join(' und ')}{' '}
                        weicht nur wenig ab. Bitte prüfen, ob es ein
                        Schreibfehler ist. Sind beide Adressen gleich, zeigt der
                        Elternzugang dieser Person Adresse, Telefon,
                        Notfallkontakte, Schulhaus und Klasse des Kindes.
                    </Alert>
                ) : null}
            </dd>
            <dt className="font-medium">Telefon</dt>
            <dd>
                {student.personal.contacts_hidden
                    ? CONTACTS_HIDDEN
                    : (student.personal.phone ?? '–')}
            </dd>
        </>
    ) : null;
    const imageRow = student.personal ? (
        <>
            <dt className="font-medium">Bildverwendung</dt>
            <dd>
                <ImageConsentResult consent={student.personal.image_consent} />
                {auth?.can['transition_rounds.write'] === true &&
                !props.round_closed ? (
                    <ImageWithdrawal
                        studentId={student.id}
                        guardians={student.personal.guardians.map((g) => ({
                            position: g.position,
                            name: `${g.first_name ?? ''} ${g.last_name}`.trim(),
                        }))}
                    />
                ) : null}
            </dd>
        </>
    ) : null;
    const guardianRows = student.personal ? (
        <>
            {student.personal.guardians.map((g) => (
                <div key={g.position} className="contents">
                    <dt className="font-medium">{g.relationship}</dt>
                    <dd>
                        {g.first_name} {g.last_name} ·{' '}
                        {contactsHidden
                            ? CONTACTS_HIDDEN
                            : `${g.email ?? '–'} · ${g.mobile_phone ?? '–'}`}
                        {g.authority !== 'parental' ? (
                            <>
                                {' '}
                                <Badge variant="outline">
                                    {g.authority === 'information'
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
                                    sieht die Adresse des Kindes im Elternzugang
                                </Badge>
                            </>
                        ) : null}
                        {auth?.can['transition_rounds.write'] === true &&
                        !props.round_closed ? (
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
                                    active={g.no_delivery === true}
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
    ) : null;
    const placementRows = (
        <>
            {props.placement ? (
                <>
                    <dt className="font-medium">Massgebende Zuteilung</dt>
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
        </>
    );
    const paperRows = (
        <>
            {props.personal_data_confirmed_on ? (
                <>
                    <dt className="font-medium">Personaldaten</dt>
                    <dd>
                        Auf Papier unterschrieben (bestätigt am{' '}
                        {formatDate(props.personal_data_confirmed_on)})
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
                                                {scan.contacts_hidden ? (
                                                    CONTACTS_HIDDEN_SHEET
                                                ) : (
                                                    <>
                                                        Altes Blatt, auf dem die
                                                        AHV-Nummer stehen kann.
                                                        Öffnen nur mit dem Recht
                                                        auf die AHV-Nummer.
                                                    </>
                                                )}
                                            </span>
                                        </>
                                    )}
                                    <span className="block text-xs text-muted-foreground">
                                        abgelegt am {formatDate(scan.stored_on)}
                                        , wird gelöscht am{' '}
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
                    <dt className="font-medium">Unterschriebene Blätter</dt>
                    <dd>
                        <SignedOriginals
                            studentId={student.id}
                            sheets={props.signed_originals}
                            contactProtected={props.signed_originals_protected}
                            contactsHidden={contactsHidden}
                            canDelete={
                                auth?.can['transition_rounds.write'] === true
                            }
                        />
                    </dd>
                </>
            ) : null}
        </>
    );
    const registrationRows = (
        <>
            {props.gymnasium !== null ? (
                <>
                    <dt className="font-medium">Angemeldet für</dt>
                    <dd>
                        {[
                            props.gymnasium ? 'Gymnasium' : null,
                            props.private_school ? 'Privatschule' : null,
                            props.sport_school ? 'Sportschule' : null,
                        ]
                            .filter(Boolean)
                            .join(', ') || '–'}
                    </dd>
                </>
            ) : null}
            {props.has_attachments !== null ? (
                <>
                    <dt className="font-medium">Weitere Beilagen vorhanden</dt>
                    <dd>{props.has_attachments ? 'ja' : 'nein'}</dd>
                </>
            ) : null}
        </>
    );
    const boardSection =
        board !== null ? (
            <DossierSection
                icon={Scale}
                tone="violet"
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
                            <dt className="font-medium">Anforderungsstufen</dt>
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
                        <dt className="font-medium">Geschäftsnummer Rekurs</dt>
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
            </DossierSection>
        ) : null;
    const classSection =
        props.class_assignment !== null ? (
            <DossierSection
                icon={School}
                tone="sky"
                id="class-assignment-heading"
                number={sectionNumber(2)}
                title="Klasseneinteilung Sek"
                description="Schulhaus und Klasse der Sekundarschule."
                columns={1}
            >
                <p>
                    {props.class_assignment.house ? (
                        <>
                            <HouseLabel name={props.class_assignment.house} />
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
                        Abteilung geändert seit Einteilung: Bitte die Einteilung
                        prüfen.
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
            </DossierSection>
        ) : null;
    const wishesSection =
        props.wishes !== null ? (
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
        ) : null;
    const specialSection =
        student.handover_hint !== undefined ? (
            <DossierSection
                icon={HeartHandshake}
                tone="amber"
                number={sectionNumber(3)}
                title="Weitere Angaben"
                columns={1}
            >
                <p>{student.handover_hint}</p>
            </DossierSection>
        ) : student.special_needs !== undefined ? (
            <DossierSection
                icon={HeartHandshake}
                tone="amber"
                number={sectionNumber(3)}
                title="Sonderpädagogische Massnahmen"
                description="Rückseite des Formulars."
                columns={1}
            >
                {student.special_needs === null ? (
                    <>
                        <p>
                            Erst sichtbar nach dem Abschluss und der bestätigten
                            Unterschrift der Eltern.
                        </p>
                        {(student.special_needs_open?.unfinished.length ?? 0) >
                        0 ? (
                            <Alert variant="warning">
                                Unvollständig, noch ein Entwurf von{' '}
                                {student.special_needs_open?.unfinished.join(
                                    ', ',
                                )}
                                . Zum Ergänzen öffnen Sie die Klasse wieder.
                            </Alert>
                        ) : !props.special_needs_completed ? (
                            <p>Die Beilage ist noch nicht ausgefüllt.</p>
                        ) : null}
                        {student.special_needs_open?.conflict ? (
                            <Alert variant="warning">
                                Die Lehrpersonen haben Verschiedenes angegeben.
                                Bitte klären Sie das mit ihnen, bevor die Eltern
                                unterschreiben. Zum Korrigieren öffnen Sie die
                                Klasse wieder.
                            </Alert>
                        ) : null}
                    </>
                ) : (
                    <>
                        <ul className="list-disc pl-5">
                            {student.special_needs.measures.map((m, i) => (
                                <li key={i}>
                                    {m.type} {m.detail ?? ''}{' '}
                                    {m.started_in ? `seit ${m.started_in}` : ''}{' '}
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
                        {student.special_needs.conflicts.length > 0 ? (
                            <Alert variant="warning">
                                <p>
                                    Die Lehrpersonen haben Verschiedenes
                                    angegeben. Bitte klären Sie es mit ihnen:
                                </p>
                                <ul className="list-disc pl-5">
                                    {student.special_needs.conflicts.map(
                                        (conflict) => (
                                            <li key={conflict}>{conflict}</li>
                                        ),
                                    )}
                                </ul>
                            </Alert>
                        ) : null}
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
            </DossierSection>
        ) : null;
    const signatureSection =
        props.submitted && !notEntering ? (
            <DossierSection
                icon={PenLine}
                tone="violet"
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
                                ) : sig.stored &&
                                  contactsHidden &&
                                  kind !== 'special_needs' ? (
                                    <p className="text-sm">
                                        {CONTACTS_HIDDEN_SHEET}
                                    </p>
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
                                        {sig.label}:{' '}
                                        {sig.sent_at === null
                                            ? 'senden'
                                            : 'erneut senden'}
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
                            Beilage «Fördermassnahmen» auf Papier unterschrieben
                        </Button>
                    </div>
                ) : null}
                {props.paper_confirmed ? (
                    <Alert variant="success">
                        Unterschrift der Eltern (Beilage «Fördermassnahmen») auf
                        Papier bestätigt.
                    </Alert>
                ) : null}
            </DossierSection>
        ) : null;
    const reviewSection =
        props.review.state !== 'none' ? (
            <DossierSection
                icon={ShieldCheck}
                tone="emerald"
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
            </DossierSection>
        ) : null;
    const exitSection = props.exit_outcome ? (
        <ExitOutcomeSection
            studentId={student.id}
            outcome={props.exit_outcome}
            options={props.exit_outcomes ?? []}
        />
    ) : null;
    const askOthers = props.not_entering.ask_others ? (
        <p className="text-sm text-muted-foreground">
            Tritt das Kind nicht in die Sekundarschule ein, zum Beispiel bei
            Wegzug? Das markiert die Schulleitung der Sekundarschule oder die
            Administration auf dieser Seite.
        </p>
    ) : null;
    const notEnteringSection = props.not_entering.can_mark ? (
        <DossierSection
            icon={UserX}
            tone="rose"
            id="not-entering-heading"
            number={sectionNumber(7)}
            title="Kind tritt nicht in die Sekundarschule ein"
            description={`Zum Beispiel bei Wegzug. Die erweiterten Personalien, die Angaben der Eltern, die AHV-Nummer und die Beilage «Fördermassnahmen» werden sofort und endgültig gelöscht. Ein Grund wird nicht erfasst.${props.not_entering.delivery_copy ? ` ${DELIVERY_COPY}` : ''}`}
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
                        setNotEnteringName('');
                        setNotEnteringNameError(null);
                        setMarkingNotEntering(true);
                    }}
                >
                    Als nicht eintretend markieren …
                </Button>
            </div>
        </DossierSection>
    ) : null;
    const accessSection = props.subject_access ? (
        <DossierSection
            icon={FileSearch}
            tone="sky"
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
        </DossierSection>
    ) : null;
    const reviewBar =
        queue !== null && props.review.state !== 'none' ? (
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
        ) : null;
    const documentsSection = (
        <DossierSection
            icon={FileText}
            tone="sky"
            id="documents-heading"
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
                              ...(props.forms_v8 &&
                              student.personal &&
                              !contactsHidden
                                  ? personalDocuments(
                                        documentBase,
                                        student.personal.guardians.map((g) => ({
                                            position: g.position,
                                            name: `${g.first_name ?? ''} ${g.last_name}`.trim(),
                                            no_delivery: g.no_delivery,
                                        })),
                                        props.social_security_number.printable,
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
            {contactsHidden && props.forms_v8 && !notEntering ? (
                <p className="text-sm">{CONTACTS_HIDDEN_DATA_SHEET}</p>
            ) : null}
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
        </DossierSection>
    );
    const notEnteringAlerts = (
        <>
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
        </>
    );
    const ssnEditor = (
        <div id="ahv-heading" className="scroll-mt-20 empty:hidden">
            <SocialSecurityNumberEditor
                studentId={student.id}
                current={student.social_security_number ?? null}
                info={props.social_security_number}
            />
        </div>
    );

    const canContacts =
        auth?.can['transition_rounds.write'] === true && !props.round_closed;
    const decideWishes =
        auth?.can['placement_decisions.read_sensitive'] === true;
    const tasks = dossierTasks(props, {
        review: canReview,
        contacts: canContacts,
        decideWishes,
        board: canBoard,
        signatures: canManage,
        deepsign,
    });
    const hasPlacement =
        props.review.decisions_visible ||
        board !== null ||
        props.class_assignment !== null ||
        props.wishes !== null ||
        student.special_needs !== undefined;
    const tabIds = DOSSIER_TABS.filter(
        (id) =>
            (id !== 'eltern' || student.personal !== undefined) &&
            (id !== 'zuteilung' || hasPlacement),
    );
    const [chosenTab, setTab] = usePageTab(tabIds);
    const tab = tabIds.find((id) => id === chosenTab) ?? 'uebersicht';
    // Im Prüfmodus (#691) steht alles untereinander, damit vor «Geprüft» nichts in einem Register verborgen bleibt
    const tabbed = !classic && queue === null;
    const jump = (target: DossierTab, anchor?: string) => {
        if (tabbed) {
            setTab(target);
        }
        // nach dem Wechsel des Registers: vorher ist die Überschrift noch verborgen
        window.requestAnimationFrame(() => {
            const heading = anchor ? document.getElementById(anchor) : null;
            if (heading !== null) {
                heading.tabIndex = -1;
                heading.focus({ preventScroll: true });
                heading.scrollIntoView({
                    block: classic ? 'start' : 'center',
                });
            } else {
                // der Knopf ist mit seinem Register verschwunden: Fokus auf das gewählte Register
                document
                    .querySelector<HTMLElement>(
                        '[role=tab][aria-selected=true]',
                    )
                    ?.focus();
            }
        });
    };
    const attention = (id: DossierTab) =>
        tasks.some((task) => task.tab === id) ? 'offene Aufgabe' : false;
    const openTasks = <DossierTasks tasks={tasks} onOpen={jump} />;

    const personalTab = (
        <div className="grid items-start gap-5 xl:grid-cols-2">
            <DossierSection
                id="personal-heading"
                icon={UserRound}
                tone="sky"
                title="Personalien"
            >
                <dl className={FACTS}>
                    {birthRow}
                    {identityRows}
                </dl>
                {ssnEditor}
            </DossierSection>
            {student.personal ? (
                <DossierSection
                    id="contact-heading"
                    icon={MapPin}
                    tone="teal"
                    title="Adresse und Kontakt"
                >
                    <dl className={FACTS}>{contactRows}</dl>
                </DossierSection>
            ) : null}
        </div>
    );
    const guardiansTab = student.personal ? (
        <div className="flex flex-col gap-5">
            <div className="grid items-start gap-5 xl:grid-cols-2">
                {student.personal.guardians.map((g) => (
                    <DossierGuardian
                        key={g.position}
                        studentId={student.id}
                        guardian={g}
                        contactsHidden={contactsHidden}
                        authorities={props.authorities}
                        editable={canContacts}
                    />
                ))}
            </div>
            {student.personal.guardians.length === 0 ? (
                <p className="text-sm">Keine Erziehungsberechtigten erfasst.</p>
            ) : null}
            <DossierImageConsent
                studentId={student.id}
                consent={student.personal.image_consent}
                guardians={student.personal.guardians}
                editable={canContacts}
            />
            {student.personal.handover && !notEntering ? (
                <DossierSection
                    icon={MessageCircleQuestion}
                    tone="violet"
                    title="Weitere Angaben der bisherigen Schule"
                    description="Bemerkungen, Fördermassnahmen und besondere Angaben erhält die Schule nur mit dem Ja der Eltern. Ein Nein geht vor und gilt jederzeit, auch als Widerruf."
                >
                    <HandoverConsent
                        base={documentBase}
                        handover={student.personal.handover}
                        editable
                    />
                </DossierSection>
            ) : null}
        </div>
    ) : null;
    const placementTab = (
        <div className="flex flex-col gap-5">
            {props.review.decisions_visible ? (
                <DossierSection
                    id="placement-heading"
                    icon={Layers}
                    tone="violet"
                    title="Zuteilungsentscheide"
                >
                    {props.decisions !== null ? (
                        <dl className={FACTS}>
                            {placementRows}
                            {registrationRows}
                        </dl>
                    ) : (
                        <p className="text-sm">
                            {notEntering
                                ? 'Keine Angaben: Das Kind tritt nicht in die Sekundarschule ein.'
                                : 'Sichtbar, sobald die Klassenlehrperson das Formular abgeschlossen hat.'}
                        </p>
                    )}
                </DossierSection>
            ) : null}
            {boardSection}
            {classSection}
            {wishesSection}
            {specialSection}
        </div>
    );
    const hasPaper =
        props.form_paper_confirmed_on !== null ||
        props.personal_data_confirmed_on !== null ||
        props.scans.length > 0 ||
        props.signed_originals.length > 0;
    const documentsTab = (
        <div className="flex flex-col gap-5">
            {documentsSection}
            {signatureSection}
            {hasPaper ? (
                <DossierSection
                    icon={FileCheck}
                    tone="teal"
                    title="Abgelegte Blätter"
                >
                    <dl className={FACTS}>{paperRows}</dl>
                </DossierSection>
            ) : null}
        </div>
    );
    const administrationTab = (
        <div className="flex flex-col gap-5">
            <DossierSection icon={ListChecks} tone="sky" title="Stand">
                <dl className={FACTS}>{stateRows}</dl>
            </DossierSection>
            {reviewSection}
            {exitSection}
            {askOthers}
            {notEnteringSection}
            {accessSection}
        </div>
    );
    const badges = (
        <>
            <Badge variant="outline">{props.status_label}</Badge>
            <Badge variant={props.deadline_passed ? 'warning' : 'outline'}>
                Frist {formatDate(props.due_on)}
                {props.deadline_passed ? ' (abgelaufen)' : ''}
            </Badge>
            {props.placement ? (
                <Badge variant="outline">{props.placement}</Badge>
            ) : null}
        </>
    );
    const back =
        queue !== null
            ? {
                  href: queue.list_url,
                  label: 'Zuteilungsentscheid 1',
              }
            : props.class_id !== null
              ? {
                    href: `/verwaltung/klassen/${props.class_id}`,
                    label: `Klasse ${student.class}`,
                }
              : {
                    href: `/verwaltung/einschulungen/${props.round_id}/klassen`,
                    label: 'Klassen und Zugänge',
                };

    return (
        <AdminLayout>
            <Head title="Dossier" />
            {classic ? (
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
                    back={back}
                    badges={badges}
                />
            ) : (
                <PictureHero
                    page="dossier"
                    eyebrow={`${props.class_id !== null ? `Klasse ${student.class}` : student.class} · ${props.school_year}`}
                    title={
                        <span
                            ref={nameRef}
                            tabIndex={-1}
                            className={cn('rounded-sm', FOCUS_RING)}
                        >
                            {student.given_name} {student.family_name}
                        </span>
                    }
                    back={back}
                    badges={badges}
                />
            )}
            {classic ? (
                <>
                    {openTasks}
                    <PageSection
                        id="personal-heading"
                        number={sectionNumber(0)}
                        title="Angaben"
                        description="Personalien, Stand, Zuteilungsentscheide und Unterschriften auf Papier."
                        columns={1}
                    >
                        <dl className={FACTS}>
                            {birthRow}
                            {stateRows}
                            {identityRows}
                            {contactRows}
                            {imageRow}
                            {guardianRows}
                            {placementRows}
                            {paperRows}
                            {registrationRows}
                        </dl>
                        {ssnEditor}
                    </PageSection>
                    {notEnteringAlerts}
                    {boardSection}
                    {classSection}
                    {wishesSection}
                    {specialSection}
                    {signatureSection}
                    {documentsSection}
                    {reviewSection}
                    {exitSection}
                    {askOthers}
                    {notEnteringSection}
                    {accessSection}
                </>
            ) : tabbed ? (
                <>
                    {notEnteringAlerts}
                    <PageTabs
                        label="Dossier"
                        value={tab}
                        onChange={setTab}
                        tabs={tabIds.map((id) => ({
                            id,
                            title: TAB_TITLES[id],
                            attention:
                                id === 'uebersicht' ? false : attention(id),
                            content: (
                                <div className="pt-2">
                                    {id === 'uebersicht' ? (
                                        <div className="flex flex-col gap-5">
                                            {openTasks}
                                            <DossierOverview
                                                dossier={props}
                                                contactProtection={
                                                    canContacts &&
                                                    student.personal ? (
                                                        <ContactProtectionToggle
                                                            studentId={
                                                                student.id
                                                            }
                                                            active={
                                                                props.contact_protected ===
                                                                true
                                                            }
                                                        />
                                                    ) : null
                                                }
                                                error={
                                                    errors.signature ??
                                                    errors.review
                                                }
                                                hasPlacement={hasPlacement}
                                                decideWishes={decideWishes}
                                                onOpen={jump}
                                                onQuery={
                                                    canReview &&
                                                    props.review.state !==
                                                        'none' &&
                                                    props.review.state !==
                                                        'query'
                                                        ? () =>
                                                              setQuerying(true)
                                                        : undefined
                                                }
                                                onSend={
                                                    deepsign &&
                                                    canManage('form') &&
                                                    props.submitted &&
                                                    !props.signatures.form
                                                        .stored &&
                                                    !signedElsewhere(
                                                        props,
                                                        'form',
                                                    ) &&
                                                    !props.round_closed
                                                        ? () =>
                                                              setPending({
                                                                  kind: 'form',
                                                                  action: 'erneut-senden',
                                                              })
                                                        : undefined
                                                }
                                            />
                                        </div>
                                    ) : id === 'personalien' ? (
                                        personalTab
                                    ) : id === 'eltern' ? (
                                        guardiansTab
                                    ) : id === 'zuteilung' ? (
                                        placementTab
                                    ) : id === 'dokumente' ? (
                                        documentsTab
                                    ) : (
                                        administrationTab
                                    )}
                                </div>
                            ),
                        }))}
                    />
                </>
            ) : (
                <>
                    {openTasks}
                    {notEnteringAlerts}
                    {personalTab}
                    {guardiansTab}
                    {hasPlacement ? placementTab : null}
                    {documentsTab}
                    {administrationTab}
                </>
            )}
            {reviewBar}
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
                            <li>
                                Aktennotiz, Anwesenheit und Art der Gespräche,
                                Angaben zur Überweisung an die Schulpflege
                            </li>
                            <li>
                                Anmeldung an Gymnasium, Sport- oder Privatschule
                                und Resultat nach dem Abschluss
                            </li>
                            <li>
                                Termine der Gespräche und der Anhörung,
                                Zuteilungswünsche
                            </li>
                            <li>Zugänge und Meldungen der Eltern</li>
                            <li>
                                Signierte Dokumente, unterschriebene Blätter und
                                Scans in der Registry
                            </li>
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
                    <Alert variant="destructive" title="Endgültige Löschung">
                        Die Angaben lassen sich danach auch durch die
                        Administration nicht wiederherstellen.
                    </Alert>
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
                    <Field
                        label={`Zur Sicherheit den Nachnamen eingeben: ${student.family_name}`}
                        id="not-entering-name"
                        error={notEnteringNameError ?? undefined}
                    >
                        <Input
                            autoComplete="off"
                            value={notEnteringName}
                            onChange={(e) => {
                                setNotEnteringName(e.target.value);
                                setNotEnteringNameError(null);
                            }}
                        />
                    </Field>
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
                        : 'Zur Unterschrift senden?'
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
                    error={reopen.errors.discard_sheets}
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
