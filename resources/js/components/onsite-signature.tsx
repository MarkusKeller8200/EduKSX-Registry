import { router } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Dialog,
    Field,
    Input,
} from '@eduksx/ui';
import { CircleCheck, UserRound } from '@eduksx/ui/lucide';
import { useRef, useState, type PointerEvent } from 'react';
import { stepHash } from '@/lib/form-steps';
import { sameName } from '@/lib/same-name';
import { formatDate } from '@/types/shared';

/** Unterschrift vor Ort (#201, Z4, U44): Stand einer Person für ein Dokument. */
export type OnsiteSigner = {
    role: string;
    role_label: string;
    name: string;
    signed: boolean;
    signed_at: string | null;
    lock_version: number | null;
    /** PNG als Data-URL, nur für die Klassenlehrperson der eigenen Klasse */
    image: string | null;
    typed_name: string | null;
};

export type OnsiteDocument = {
    document: string;
    label: string;
    completed_at: string | null;
    signed_elsewhere: boolean;
    /** gezeigte Fassung des Formulars (#933), geht mit der Unterschrift zurück */
    form_version: string | null;
    needs_completion: boolean;
    code_needed: boolean;
    signers: OnsiteSigner[];
    /** warum es beide Unterschriften braucht (#831), sonst null */
    attendance_note: string | null;
    /** Verzicht auf das Gespräch: nur digital (#879), sonst null */
    digital_only: string | null;
};

export type OnsiteProps = {
    available: boolean;
    /** null = die Unterschrift vor Ort genügt (#731) */
    legal_note: string | null;
    parent_info: string;
    /** Information für Schulleitung und Lehrperson Sek am Zweitgespräch (#217) */
    second_talk_info: string;
    documents: OnsiteDocument[];
};

/** Interne Auflösung des Felds: doppelte Anzeigegrösse (mindestens 320 × 140 Punkte) für scharfe Striche. */
const WIDTH = 640;
const HEIGHT = 280;

type Errors = Record<string, string | undefined>;

/**
 * Unterschrift vor Ort im Schritt «Abschluss» (Inhalt ohne Titel): je Dokument eine Liste der Personen, unterschrieben wird
 * einzeln in einem grossen Fenster (#919). Nichts wird im Browser zwischengespeichert (kein localStorage, Auflage 612);
 * gesendet wird erst mit «Übernehmen» bzw. «Name bestätigen».
 */
export function OnsiteSignatures({
    studentId,
    onsite,
    errors,
}: {
    studentId: string;
    onsite: OnsiteProps;
    errors: Errors;
}) {
    // zuletzt gesendete Unterschrift: dort stehen die Fehlermeldungen
    const [active, setActive] = useState<string | null>(null);

    return (
        <>
            <p className="text-sm">
                Im Gespräch unterschreiben die Erziehungsberechtigten und Sie
                direkt auf diesem Gerät, eine Person nach der anderen. Wer nicht
                zeichnen kann, tippt den Namen ein und bestätigt ihn.
            </p>
            <Alert
                variant="info"
                title="Wofür die Unterschrift gespeichert wird"
            >
                <p>{onsite.parent_info}</p>
                {onsite.documents.some((doc) =>
                    doc.signers.some((signer) => signer.role === 'school_head'),
                ) ? (
                    <p className="mt-2">{onsite.second_talk_info}</p>
                ) : null}
                {onsite.legal_note ? (
                    <p className="mt-2">{onsite.legal_note}</p>
                ) : null}
            </Alert>
            {onsite.documents.map((doc) => (
                <DocumentBlock
                    key={doc.document}
                    studentId={studentId}
                    doc={doc}
                    errors={errors}
                    active={active}
                    onSend={setActive}
                />
            ))}
        </>
    );
}

function DocumentBlock({
    studentId,
    doc,
    errors,
    active,
    onSend,
}: {
    studentId: string;
    doc: OnsiteDocument;
    errors: Errors;
    active: string | null;
    onSend: (key: string) => void;
}) {
    const headingId = `onsite-${doc.document}`;
    let body;
    if (doc.completed_at !== null) {
        body = (
            <p className="text-sm font-medium">
                Vor Ort unterschrieben am {formatDate(doc.completed_at)}.
                Änderungen sind nur über die Verwaltung (Wiederöffnen) möglich.
            </p>
        );
    } else if (doc.signed_elsewhere) {
        body = (
            <p className="text-sm">
                Bereits auf einem anderen Weg unterschrieben.
            </p>
        );
    } else if (doc.digital_only) {
        body = <p className="text-sm">{doc.digital_only}</p>;
    } else if (doc.needs_completion) {
        body = (
            <p className="text-sm">
                Die Beilage «Fördermassnahmen» ist noch nicht ausgefüllt.
            </p>
        );
    } else if (doc.code_needed) {
        body = (
            <p className="text-sm">
                Für die Unterschrift auf der Beilage «Fördermassnahmen» brauchen
                Sie einen neuen Code.{' '}
                <a
                    href={`/uebertritt/kinder/${studentId}/unterschrift-vor-ort/code`}
                    className="underline underline-offset-4"
                >
                    Neuen Code anfordern
                </a>
            </p>
        );
    } else {
        const open = doc.signers.filter((s) => !s.signed);
        body = (
            <>
                {doc.attendance_note ? (
                    <p className="text-sm">{doc.attendance_note}</p>
                ) : null}
                <div role="status">
                    {open.length > 0 && open.length < doc.signers.length ? (
                        <p className="text-sm font-medium">
                            Unvollständig: Es fehlt noch{' '}
                            {open
                                .map((s) =>
                                    s.name
                                        ? `${s.role_label} (${s.name})`
                                        : s.role_label,
                                )
                                .join(', ')}
                            .
                        </p>
                    ) : null}
                </div>
            </>
        );
    }

    // hier nicht (mehr) zu unterschreiben: nur zeigen, was vorliegt
    const closed =
        doc.completed_at !== null ||
        doc.signed_elsewhere ||
        doc.digital_only !== null ||
        doc.needs_completion ||
        doc.code_needed;

    return (
        <div
            className="flex flex-col gap-3 rounded-md border border-border p-4"
            role="group"
            aria-labelledby={headingId}
        >
            <h4 id={headingId} tabIndex={-1} className="font-medium">
                {doc.label}
            </h4>
            {body}
            <ul className="flex flex-col divide-y divide-border">
                {(closed
                    ? doc.signers.filter((s) => s.signed)
                    : doc.signers
                ).map((signer) => (
                    <SignerRow
                        key={signer.role}
                        studentId={studentId}
                        document={doc.document}
                        documentLabel={doc.label}
                        formVersion={doc.form_version}
                        signer={signer}
                        closed={closed}
                        errors={
                            active === `${doc.document}.${signer.role}`
                                ? errors
                                : {}
                        }
                        onSend={() => onSend(`${doc.document}.${signer.role}`)}
                    />
                ))}
            </ul>
        </div>
    );
}

function SignerRow({
    studentId,
    document,
    documentLabel,
    formVersion,
    signer,
    closed,
    errors,
    onSend,
}: {
    studentId: string;
    document: string;
    documentLabel: string;
    formVersion: string | null;
    signer: OnsiteSigner;
    closed: boolean;
    errors: Errors;
    onSend: () => void;
}) {
    const [open, setOpen] = useState(false);
    const buttonId = `onsite-${document}-${signer.role}-button`;
    const close = () => {
        setOpen(false);
        // das Fenster verschwindet samt Fokus: zurück zum Knopf
        window.setTimeout(
            () =>
                (
                    window.document.getElementById(buttonId) ??
                    // Dokument fertig: den Knopf gibt es nicht mehr
                    window.document.getElementById(`onsite-${document}`)
                )?.focus(),
            50,
        );
    };

    return (
        <li className="flex flex-wrap items-center gap-x-4 gap-y-3 py-3 first:pt-0 last:pb-0">
            <UserRound
                aria-hidden
                className="size-5 shrink-0 text-muted-foreground"
            />
            <div className="min-w-0 flex-1 basis-48">
                <p className="font-medium wrap-anywhere">
                    {signer.name || signer.role_label}
                </p>
                {signer.name ? (
                    <p className="text-sm text-muted-foreground">
                        {signer.role_label}
                    </p>
                ) : null}
            </div>
            {signer.image ? (
                <img
                    src={signer.image}
                    alt={`Unterschrift ${signer.role_label} auf ${documentLabel}`}
                    className="h-12 w-auto max-w-full rounded-sm border border-border bg-white"
                />
            ) : null}
            {signer.typed_name ? (
                <p className="text-sm italic">
                    Eingetippter Name: {signer.typed_name}
                </p>
            ) : null}
            {signer.signed ? (
                <Badge variant="success">
                    <CircleCheck aria-hidden />
                    {`unterschrieben${signer.signed_at ? ` am ${formatDate(signer.signed_at)}` : ''}`}
                </Badge>
            ) : (
                <Badge variant="warning">noch offen</Badge>
            )}
            {closed ? null : (
                <>
                    <Button
                        id={buttonId}
                        variant={signer.signed ? 'outline' : 'default'}
                        className="min-w-44"
                        aria-label={`${signer.signed ? 'Neu unterschreiben' : 'Unterschreiben'}: ${signer.role_label}${signer.name ? ` (${signer.name})` : ''}, ${documentLabel}`}
                        onClick={() => setOpen(true)}
                    >
                        {signer.signed
                            ? 'Neu unterschreiben'
                            : 'Unterschreiben'}
                    </Button>
                    {open ? (
                        <SignatureDialog
                            studentId={studentId}
                            document={document}
                            documentLabel={documentLabel}
                            formVersion={formVersion}
                            signer={signer}
                            errors={errors}
                            onSend={onSend}
                            onClose={close}
                        />
                    ) : null}
                </>
            )}
        </li>
    );
}

/** Ein Strich, der neben dem Feld endet, löst auch einen Klick auf den Hintergrund aus; so lange danach gilt er nicht. */
const STROKE_END_MS = 500;

/** Grosses Fenster für genau eine Unterschrift. */
function SignatureDialog({
    studentId,
    document,
    documentLabel,
    formVersion,
    signer,
    errors,
    onSend,
    onClose,
}: {
    studentId: string;
    document: string;
    documentLabel: string;
    formVersion: string | null;
    signer: OnsiteSigner;
    errors: Errors;
    onSend: () => void;
    onClose: () => void;
}) {
    const [typed, setTyped] = useState('');
    const [differs, setDiffers] = useState(false);
    const [sending, setSending] = useState(false);
    const [sent, setSent] = useState(false);
    const [discardAsk, setDiscardAsk] = useState(false);
    const canvas = useRef<HTMLCanvasElement>(null);
    const drawing = useRef(false);
    const strokeEnd = useRef(-STROKE_END_MS);
    const [empty, setEmpty] = useState(true);
    const label = `${signer.role_label}${signer.name ? ` (${signer.name})` : ''}`;
    const fieldId = `onsite-${document}-${signer.role}`;

    const point = (e: PointerEvent<HTMLCanvasElement>) => {
        const rect = e.currentTarget.getBoundingClientRect();

        return {
            x: ((e.clientX - rect.left) / rect.width) * WIDTH,
            y: ((e.clientY - rect.top) / rect.height) * HEIGHT,
        };
    };
    const down = (e: PointerEvent<HTMLCanvasElement>) => {
        const ctx = e.currentTarget.getContext('2d');
        if (!ctx || sending) {
            return;
        }
        e.currentTarget.setPointerCapture(e.pointerId);
        drawing.current = true;
        const p = point(e);
        ctx.lineWidth = 4;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#000000';
        ctx.beginPath();
        ctx.moveTo(p.x, p.y);
        ctx.lineTo(p.x + 0.1, p.y + 0.1);
        ctx.stroke();
        setEmpty(false);
        setDiscardAsk(false);
    };
    const move = (e: PointerEvent<HTMLCanvasElement>) => {
        if (!drawing.current) {
            return;
        }
        const ctx = e.currentTarget.getContext('2d');
        const p = point(e);
        ctx?.lineTo(p.x, p.y);
        ctx?.stroke();
    };
    const up = () => {
        drawing.current = false;
        strokeEnd.current = performance.now();
    };
    const clear = () => {
        canvas.current?.getContext('2d')?.clearRect(0, 0, WIDTH, HEIGHT);
        setEmpty(true);
        setDiscardAsk(false);
    };
    /** Esc, Kreuz oder Klick daneben: eine gezeichnete Unterschrift geht erst beim zweiten Mal verloren */
    const requestClose = () => {
        if (sending || performance.now() - strokeEnd.current < STROKE_END_MS) {
            return;
        }
        if (!empty && !discardAsk) {
            setDiscardAsk(true);
        } else {
            onClose();
        }
    };
    const send = (payload: Record<string, string | number | null>) => {
        onSend();
        setSending(true);
        setSent(true);
        router.post(
            `/uebertritt/kinder/${studentId}/unterschrift-vor-ort${stepHash('abschluss')}`,
            {
                document,
                role: signer.role,
                lock_version: signer.lock_version,
                form_version: formVersion,
                ...payload,
            },
            {
                preserveScroll: true,
                onSuccess: onClose,
                onFinish: () => setSending(false),
            },
        );
    };
    const sendTyped = () => send({ method: 'typed', typed_name: typed });
    // Meldungen eines früheren Versuchs gehören nicht in ein neu geöffnetes Fenster
    const shown: Errors = sent ? errors : {};
    const error = shown.onsite ?? shown.image;

    return (
        <>
            <Dialog
                open
                onOpenChange={(next) => (next ? undefined : requestClose())}
                size="lg"
                className="sm:max-w-3xl"
                title={`Unterschrift ${label}`}
                description={`Dokument: ${documentLabel}.${signer.signed ? ' Die bisherige Unterschrift wird ersetzt, sobald die neue übernommen ist.' : ''}`}
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={onClose}
                            disabled={sending}
                        >
                            Abbrechen
                        </Button>
                        <Button
                            variant="outline"
                            onClick={clear}
                            disabled={empty || sending}
                        >
                            Löschen
                        </Button>
                        <Button
                            onClick={() =>
                                send({
                                    method: 'image',
                                    image:
                                        canvas.current?.toDataURL(
                                            'image/png',
                                        ) ?? null,
                                })
                            }
                            disabled={empty}
                            loading={sending}
                        >
                            Übernehmen
                        </Button>
                    </>
                }
            >
                {error ? (
                    <Alert variant="destructive" announce>
                        {error}
                    </Alert>
                ) : null}
                {discardAsk ? (
                    <Alert variant="warning" announce>
                        Die Unterschrift ist noch nicht übernommen. Beim
                        nächsten Schliessen geht sie verloren.
                    </Alert>
                ) : null}
                <div className="flex min-w-0 flex-col gap-2">
                    <canvas
                        ref={canvas}
                        width={WIDTH}
                        height={HEIGHT}
                        role="img"
                        aria-label={`Unterschriftsfeld ${label}`}
                        aria-describedby={`${fieldId}-hint`}
                        className="aspect-[16/7] w-full min-w-0 cursor-crosshair rounded-md border-2 border-neutral-700 bg-white"
                        style={{ touchAction: 'none' }}
                        onPointerDown={down}
                        onPointerMove={move}
                        onPointerUp={up}
                        onPointerCancel={up}
                    />
                    <p id={`${fieldId}-hint`} className="text-sm">
                        Mit Maus, Stift oder Finger im Feld unterschreiben. Ohne
                        Zeichnen: den Namen eintippen und bestätigen.
                    </p>
                </div>
                <div className="flex flex-wrap items-end gap-2 border-t border-border pt-4">
                    <Field
                        label="Stattdessen den Namen eintippen"
                        error={shown.typed_name}
                        className="min-w-0 flex-1 basis-56"
                    >
                        <Input
                            value={typed}
                            maxLength={100}
                            autoComplete="off"
                            onChange={(e) => setTyped(e.target.value)}
                        />
                    </Field>
                    <Button
                        variant="outline"
                        onClick={() =>
                            sameName(typed, signer.name)
                                ? sendTyped()
                                : setDiffers(true)
                        }
                        disabled={typed.trim().length < 2}
                        loading={sending}
                    >
                        Name bestätigen
                    </Button>
                </div>
            </Dialog>
            {/* daneben statt darin: Sein Schliessen soll das Unterschriftsfenster nicht mitschliessen */}
            <AlertDialog
                open={differs}
                onOpenChange={setDiffers}
                title="Der Name passt nicht zur Person"
                description={`Hier unterschreibt ${label}. Eingetippt ist «${typed.trim()}». Bitte prüfen Sie, ob das richtige Feld gewählt ist.`}
                confirmLabel="Trotzdem bestätigen"
                onConfirm={() => {
                    setDiffers(false);
                    sendTyped();
                }}
            />
        </>
    );
}
