import { router } from '@inertiajs/react';
import {
    AlertDialog,
    Badge,
    Button,
    FieldError,
    FileDrop,
    RadioGroup,
    cn,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { useEffect, useId, useRef, useState } from 'react';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import { prepareLogo } from '@/lib/logo-file';

type Placement = 'right' | 'full';

export type Logo = {
    url: string;
    width: number;
    height: number;
    placement: Placement;
};

export type Logos = { document: Logo | null; mail: Logo | null };

const PLACEMENTS = [
    { value: 'right', label: 'Rechts oben' },
    { value: 'full', label: 'Ganze Seitenbreite' },
];

/** Zeilen Text als Balken */
function Lines({ widths }: { widths: string[] }) {
    return widths.map((width, i) => (
        <span
            key={i}
            className="block h-1 rounded-full bg-neutral-200"
            style={{ width }}
        />
    ));
}

/** Kopf eines A4-Blatts im richtigen Verhältnis: Breite 210 mm, darum Masse in Prozent davon. */
function LetterPreview({ src, placement }: { src: string; placement: string }) {
    return (
        <div className="flex aspect-[210/130] w-full max-w-sm flex-col overflow-hidden rounded-md border border-border bg-white">
            {placement === 'full' ? (
                <img
                    src={src}
                    alt=""
                    className="mx-auto max-h-[31%] w-full object-contain object-top"
                />
            ) : (
                <div className="mx-[12%] flex h-[16%] shrink-0 items-end justify-end border-b border-neutral-300 pb-[1%]">
                    <img
                        src={src}
                        alt=""
                        className="max-h-[68%] max-w-[38%] object-contain object-right-bottom"
                    />
                </div>
            )}
            <div className="mx-[12%] mt-[8%] flex flex-col gap-2">
                <Lines widths={['30%', '24%', '27%']} />
                <span className="mt-3 block h-1.5 w-1/2 rounded-full bg-neutral-400" />
                <Lines widths={['100%', '94%', '97%', '60%']} />
            </div>
        </div>
    );
}

function MailPreview({ src }: { src: string }) {
    return (
        <div className="flex w-full max-w-sm flex-col gap-2 rounded-md border border-border bg-white p-4">
            <Lines widths={['100%', '92%', '55%']} />
            <span className="mt-2 flex flex-col gap-2">
                <Lines widths={['34%', '42%', '28%']} />
            </span>
            <img
                src={src}
                alt=""
                className="mt-1 max-h-[4.75rem] max-w-[14rem] self-start object-contain object-left"
            />
        </div>
    );
}

/** Ein Logo: wählen, Vorschau am Ort der Anzeige, speichern, entfernen. Wird für sich gespeichert, ohne eigenes Formular. */
function LogoField({
    purpose,
    logo,
    base,
    title,
    text,
    missing,
    inactive,
    removal,
    sample,
    framed,
    editable,
}: {
    purpose: keyof Logos;
    logo: Logo | null;
    /** Adresse, unter der `/logo/{purpose}` liegt */
    base: string;
    title: string;
    text: string;
    /** was ohne Logo gilt, ganzer Satz */
    missing: string;
    /** warum das Logo zurzeit nirgends erscheint */
    inactive?: string;
    /** Knopf und Rückfrage, um das eigene Logo aufzugeben */
    removal: { action: string; question: string };
    /** Adresse eines Musterbriefs mit dem gespeicherten Logo */
    sample?: string;
    framed: boolean;
    editable: boolean;
}) {
    const heading = useId();
    /** Zählt jede Auswahl: ein spät umgewandeltes Bild ersetzt keine neuere Auswahl */
    const choice = useRef(0);
    const [picked, setPicked] = useState<File | null>(null);
    const [file, setFile] = useState<File | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [chosen, setChosen] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | undefined>();
    const [removing, setRemoving] = useState(false);
    useEffect(
        () => () => {
            if (preview !== null) {
                URL.revokeObjectURL(preview);
            }
        },
        [preview],
    );
    const placement = chosen ?? logo?.placement ?? 'right';
    const letter = purpose === 'document';
    const moved = letter && logo !== null && placement !== logo.placement;
    const src = preview ?? logo?.url ?? null;
    const url = `${base}/logo/${purpose}`;

    const reset = () => {
        choice.current += 1;
        setPicked(null);
        setFile(null);
        setPreview(null);
        setChosen(null);
        setError(undefined);
    };
    const choose = async (next: File | undefined) => {
        const current = (choice.current += 1);
        setError(undefined);
        setPicked(next ?? null);
        setFile(null);
        setPreview(null);
        if (next === undefined) {
            return;
        }
        try {
            const ready = await prepareLogo(next);
            if (current === choice.current) {
                setFile(ready);
                setPreview(URL.createObjectURL(ready));
            }
        } catch {
            if (current === choice.current) {
                setPicked(null);
                setError(
                    'Die Datei lässt sich nicht lesen. Bitte ein SVG, PNG oder JPG wählen.',
                );
            }
        }
    };
    const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onSuccess: reset,
        onError: (errors: Record<string, string>) =>
            setError(errors.image ?? Object.values(errors)[0]),
    };

    const sampleLink = sample ? (
        <PdfPreviewLink
            href={sample}
            subject="Musterbrief mit dem gespeicherten Logo"
            label="Musterbrief"
        />
    ) : null;

    return (
        <section
            aria-labelledby={heading}
            className={cn(
                'flex min-w-0 flex-col gap-4',
                framed && 'rounded-lg border border-border bg-card p-4',
            )}
        >
            <div className="flex flex-col gap-1">
                <div className="flex flex-wrap items-center gap-2">
                    <h3 id={heading} className="font-semibold">
                        {title}
                    </h3>
                    {inactive ? (
                        <Badge variant="warning" colored>
                            Derzeit ohne Wirkung
                        </Badge>
                    ) : null}
                </div>
                <p className="text-sm text-muted-foreground">
                    {inactive ?? text}
                </p>
            </div>
            {src === null ? (
                <p className="text-sm text-muted-foreground">{missing}</p>
            ) : (
                <figure className="flex flex-col gap-1.5">
                    <div
                        role="img"
                        aria-label={`${title}, ${
                            letter
                                ? placement === 'full'
                                    ? 'über die ganze Seitenbreite'
                                    : 'rechts oben'
                                : 'unter der Signatur'
                        }`}
                    >
                        {letter ? (
                            <LetterPreview src={src} placement={placement} />
                        ) : (
                            <MailPreview src={src} />
                        )}
                    </div>
                    <figcaption className="text-sm text-muted-foreground">
                        {file !== null || moved
                            ? 'Vorschau, noch nicht gespeichert'
                            : 'Gespeichert'}
                    </figcaption>
                </figure>
            )}
            {editable ? (
                <>
                    <div className="flex flex-col gap-2">
                        <p className="text-sm text-muted-foreground">
                            Nur das Logo: keine Personen, keine Web-Adresse,
                            kein QR-Code. Schriften im SVG in Pfade umwandeln.
                        </p>
                        <FileDrop
                            label={`${logo === null ? '' : 'Neues '}${title} hier ablegen oder auswählen`}
                            accept=".svg,.png,.jpg,.jpeg"
                            typeLabel="SVG, PNG oder JPG"
                            files={picked === null ? [] : [picked]}
                            onFilesChange={(files) => void choose(files.at(-1))}
                            disabled={busy}
                        />
                        {error ? (
                            <div role="alert">
                                <FieldError>{error}</FieldError>
                            </div>
                        ) : null}
                    </div>
                    {letter ? (
                        <RadioGroup
                            legend="Platz auf dem Brief"
                            name={`logo-platz-${purpose}`}
                            value={placement}
                            onChange={setChosen}
                            options={PLACEMENTS}
                        />
                    ) : null}
                    <ButtonRow className="mt-auto max-sm:flex-col sm:w-fit">
                        <Button
                            type="button"
                            loading={busy}
                            disabled={file === null && !moved}
                            aria-label={`Logo speichern: ${title}`}
                            onClick={() =>
                                router.post(
                                    url,
                                    {
                                        ...(file === null
                                            ? {}
                                            : { image: file }),
                                        ...(letter ? { placement } : {}),
                                    },
                                    options,
                                )
                            }
                        >
                            Logo speichern
                        </Button>
                        {logo === null ? null : (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                aria-label={`${removal.action} …: ${title}`}
                                onClick={() => setRemoving(true)}
                            >
                                {removal.action} …
                            </Button>
                        )}
                        {sampleLink}
                    </ButtonRow>
                </>
            ) : sampleLink ? (
                <div className="mt-auto flex">{sampleLink}</div>
            ) : null}
            <AlertDialog
                open={removing}
                onOpenChange={setRemoving}
                title={removal.question}
                description={missing}
                confirmLabel={removal.action}
                tone="destructive"
                onConfirm={() => {
                    setRemoving(false);
                    router.delete(url, options);
                }}
            />
        </section>
    );
}

/** Logos für Briefe und Mail-Signatur (#812): der Sekundarschule oder einer Schulgemeinde. */
export function LogoFields({
    logos,
    base,
    owner,
    signed = true,
    editable = true,
    sample,
    framed = true,
}: {
    logos: Logos;
    base: string;
    owner: 'school' | 'municipality';
    /** Schulgemeinde mit eigener Mail-Signatur; ohne sie erscheint das Mail-Logo nicht */
    signed?: boolean;
    editable?: boolean;
    /** Adresse eines Musterbriefs mit dem gespeicherten Logo */
    sample?: string;
    /** jedes Logo in einem eigenen Rahmen; ohne, wenn die Karte darum schon einen hat */
    framed?: boolean;
}) {
    const school = owner === 'school';
    const remove = { action: 'Entfernen', question: 'Logo entfernen?' };

    return (
        <div
            className={cn(
                'grid min-w-0 items-stretch gap-4 lg:grid-cols-2',
                !framed &&
                    'gap-y-8 lg:gap-x-0 lg:divide-x lg:divide-border lg:*:first:pr-6 lg:*:last:pl-6',
            )}
        >
            <LogoField
                purpose="document"
                logo={logos.document}
                base={base}
                title="Logo für Briefe und PDF"
                text={
                    school
                        ? 'Steht auf jedem Brief der Sekundarschule und auf den Übertrittsformularen.'
                        : 'Steht auf den Elternbriefen der Klassenlehrpersonen dieser Schulgemeinde.'
                }
                missing={
                    school
                        ? 'Ohne Logo steht der Name der Schule auf den Briefen.'
                        : 'Ohne eigenes Logo gilt das der Sekundarschule.'
                }
                removal={
                    school
                        ? remove
                        : {
                              action: 'Zurücksetzen',
                              question:
                                  'Auf das Logo der Sekundarschule zurücksetzen?',
                          }
                }
                sample={sample}
                framed={framed}
                editable={editable}
            />
            <LogoField
                purpose="mail"
                logo={logos.mail}
                base={base}
                title="Logo für die E-Mail-Signatur"
                text={
                    school
                        ? 'Steht unter der Signatur der Sekundarschule.'
                        : 'Steht unter der Signatur der Schulgemeinde.'
                }
                inactive={
                    school || signed
                        ? undefined
                        : 'Erscheint erst, wenn die Schulgemeinde eine eigene Signatur für E-Mails gespeichert hat (Seite «Schulgemeinde», Einstellungen).'
                }
                missing={
                    school
                        ? 'Ohne dieses Logo steht das Logo für Briefe zuoberst in der Mail.'
                        : 'Ohne eigenes Logo steht unter der Signatur keines.'
                }
                removal={remove}
                framed={framed}
                editable={editable}
            />
        </div>
    );
}
