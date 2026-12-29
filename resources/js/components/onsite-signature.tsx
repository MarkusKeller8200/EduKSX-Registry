import { router } from '@inertiajs/react';
import { Alert, AlertDialog, Button, Field, Input } from '@eduksx/ui';
import { useRef, useState, type PointerEvent } from 'react';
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
 * Bereich «Unterschrift vor Ort» im Schritt «Abschluss»: je Dokument ein Block je Person. Nichts wird im Browser
 * zwischengespeichert (kein localStorage, Auflage 612); gesendet wird erst mit «Übernehmen» bzw. «Name bestätigen».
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
    // zuletzt gesendeter Block: dort stehen die Fehlermeldungen
    const [active, setActive] = useState<string | null>(null);

    return (
        <section
            className="flex flex-col gap-4"
            aria-labelledby="onsite-heading"
        >
            <h3 id="onsite-heading" className="text-lg font-semibold">
                Unterschrift vor Ort
            </h3>
            <p className="text-sm">
                Im Gespräch unterschreiben die Erziehungsberechtigten und Sie
                direkt auf diesem Gerät, mit Maus, Stift oder Finger. Wer nicht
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
        </section>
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

    return (
        <div
            className="flex flex-col gap-3 rounded-md border border-border p-4"
            role="group"
            aria-labelledby={headingId}
        >
            <h4 id={headingId} className="font-medium">
                {doc.label}
            </h4>
            {body}
            {doc.completed_at !== null ||
            doc.code_needed ||
            doc.needs_completion ||
            (doc.signed_elsewhere && doc.completed_at === null)
                ? doc.signers
                      .filter((s) => s.signed)
                      .map((s) => (
                          <SignedView
                              key={s.role}
                              signer={s}
                              document={doc.label}
                          />
                      ))
                : doc.signers.map((signer) => (
                      <SignerBlock
                          key={signer.role}
                          studentId={studentId}
                          document={doc.document}
                          documentLabel={doc.label}
                          signer={signer}
                          errors={
                              active === `${doc.document}.${signer.role}`
                                  ? errors
                                  : {}
                          }
                          onSend={() =>
                              onSend(`${doc.document}.${signer.role}`)
                          }
                      />
                  ))}
        </div>
    );
}

function SignedView({
    signer,
    document,
}: {
    signer: OnsiteSigner;
    document: string;
}) {
    return (
        <div className="flex flex-col gap-1">
            <p className="text-sm">
                {signer.role_label}
                {signer.name ? ` (${signer.name})` : ''}: unterschrieben
                {signer.signed_at ? ` am ${formatDate(signer.signed_at)}` : ''}
            </p>
            {signer.image ? (
                <img
                    src={signer.image}
                    alt={`Unterschrift ${signer.role_label} auf ${document}`}
                    className="h-16 w-auto max-w-full self-start rounded-sm border border-border bg-white"
                />
            ) : null}
            {signer.typed_name ? (
                <p className="text-sm italic">
                    Eingetippter Name: {signer.typed_name}
                </p>
            ) : null}
        </div>
    );
}

function SignerBlock({
    studentId,
    document,
    documentLabel,
    signer,
    errors,
    onSend,
}: {
    studentId: string;
    document: string;
    documentLabel: string;
    signer: OnsiteSigner;
    errors: Errors;
    onSend: () => void;
}) {
    const [editing, setEditing] = useState(!signer.signed);
    const [confirming, setConfirming] = useState(false);
    const [typed, setTyped] = useState('');
    const [differs, setDiffers] = useState(false);
    const [sending, setSending] = useState(false);
    const canvas = useRef<HTMLCanvasElement>(null);
    const drawing = useRef(false);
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
        if (!ctx) {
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
    };
    const clear = () => {
        canvas.current?.getContext('2d')?.clearRect(0, 0, WIDTH, HEIGHT);
        setEmpty(true);
    };
    const send = (payload: Record<string, string | number | null>) => {
        onSend();
        setSending(true);
        router.post(
            `/uebertritt/kinder/${studentId}/unterschrift-vor-ort`,
            {
                document,
                role: signer.role,
                lock_version: signer.lock_version,
                ...payload,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setEditing(false);
                    setTyped('');
                    clear();
                },
                onFinish: () => setSending(false),
            },
        );
    };

    const sendTyped = () => send({ method: 'typed', typed_name: typed });

    if (!editing) {
        return (
            <div className="flex flex-col gap-2">
                <SignedView signer={signer} document={documentLabel} />
                <div>
                    <Button
                        variant="outline"
                        onClick={() => setConfirming(true)}
                    >
                        Neu unterschreiben: {signer.role_label}
                    </Button>
                </div>
                <AlertDialog
                    open={confirming}
                    onOpenChange={setConfirming}
                    title="Neu unterschreiben?"
                    description="Die bisherige Unterschrift wird ersetzt, sobald die neue übernommen ist."
                    confirmLabel="Neu unterschreiben"
                    onConfirm={() => setEditing(true)}
                />
            </div>
        );
    }

    const error = errors.onsite ?? errors.image;

    return (
        <div className="flex flex-col gap-2">
            <p className="text-sm font-medium" id={`${fieldId}-label`}>
                Unterschrift {label}
            </p>
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            <canvas
                ref={canvas}
                width={WIDTH}
                height={HEIGHT}
                role="img"
                aria-labelledby={`${fieldId}-label`}
                aria-describedby={`${fieldId}-hint`}
                className="aspect-[16/7] w-full max-w-[640px] min-w-[320px] cursor-crosshair rounded-sm border-2 border-neutral-700 bg-white"
                style={{ touchAction: 'none' }}
                onPointerDown={down}
                onPointerMove={move}
                onPointerUp={up}
                onPointerCancel={up}
            />
            <p id={`${fieldId}-hint`} className="text-sm">
                Mit Maus, Stift oder Finger im Feld unterschreiben. Ohne
                Zeichnen: unten den Namen eintippen und bestätigen.
            </p>
            <div className="flex flex-wrap gap-2">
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
                                canvas.current?.toDataURL('image/png') ?? null,
                        })
                    }
                    disabled={empty}
                    loading={sending}
                >
                    Übernehmen
                </Button>
                {signer.signed ? (
                    <Button
                        variant="outline"
                        onClick={() => {
                            clear();
                            setEditing(false);
                        }}
                    >
                        Abbrechen
                    </Button>
                ) : null}
            </div>
            <div className="flex flex-wrap items-end gap-2">
                <Field
                    label={`Name eintippen (${signer.role_label})`}
                    error={errors.typed_name}
                    className="min-w-64"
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
            </div>
        </div>
    );
}
