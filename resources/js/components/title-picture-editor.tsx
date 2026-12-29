import { router } from '@inertiajs/react';
import {
    Alert,
    Checkbox,
    Field,
    FieldError,
    FileDrop,
    Input,
    Slider,
    cn,
} from '@eduksx/ui';
import { useEffect, useRef, useState } from 'react';
import type { CSSProperties, PointerEvent, ReactNode, RefObject } from 'react';
import { SeasonControl } from '@/components/season-control';
import { SeasonParts } from '@/components/season-picture';
import { EditSheet } from '@/components/edit-sheet';
import {
    TitlePicture,
    type ShownPicture,
    useTitlePictures,
} from '@/components/title-picture';
import { useSeason } from '@/hooks/use-season';
import {
    CROP_START,
    type Crop,
    cropBox,
    cropFile,
    dragCrop,
    drawCrop,
    TITLE_FORMAT,
} from '@/lib/crop-image';
import {
    MOTIF_LABELS,
    TITLE_PAGES,
    type TitlePageKey,
    type TitlePictureKey,
} from '@/lib/title-pictures';

export type OwnTitleImage = {
    id: string;
    name: string;
    url: string;
    /** Bewegung der Jahreszeit über dem Bild */
    animated: boolean;
};

const MOTIFS = Object.keys(MOTIF_LABELS) as TitlePictureKey[];
const PAGES = Object.keys(TITLE_PAGES) as TitlePageKey[];

/** Seitenverhältnis der Titelbilder */
export const PICTURE_FORMAT = 'aspect-[1000/230] w-full';

export const shownImage = ({ url, animated }: OwnTitleImage): ShownPicture => ({
    image: url,
    animated,
});

const same = (a: ShownPicture, b: ShownPicture) =>
    a.motif === b.motif && a.image === b.image;

export const pageName = (page: TitlePageKey) =>
    `${TITLE_PAGES[page].area}: ${TITLE_PAGES[page].label}`;

/** So steht das Bild im Kopf der Seite: rechts hinter dem Titel, zum Text hin auslaufend. */
function HeadPreview({
    page,
    children,
}: {
    page: TitlePageKey;
    children: ReactNode;
}) {
    return (
        <figure className="flex flex-col gap-1.5">
            <div
                aria-hidden
                className="relative flex aspect-[1000/173] w-full items-center overflow-hidden rounded-xl border border-border bg-(--stil-hero) bg-(image:--stil-hero-bild)"
            >
                <div className="absolute inset-y-0 right-0 w-3/4 mask-l-from-55% mask-l-to-100% *:h-full *:w-full dark:brightness-75">
                    {children}
                </div>
                <p className="relative w-2/5 px-4 font-title text-lg leading-tight font-bold wrap-anywhere hyphens-auto">
                    {TITLE_PAGES[page].label}
                </p>
            </div>
            <figcaption className="text-sm text-muted-foreground">
                So steht das Bild im Kopf der Seite
            </figcaption>
        </figure>
    );
}

/** Ein Bild zur Wahl: Auswahlfeld mit Bild, Name und Vermerk */
function Choice({
    name,
    note,
    checked,
    onChoose,
    children,
}: {
    name: string;
    note?: string;
    checked: boolean;
    onChoose: () => void;
    children: ReactNode;
}) {
    return (
        <label
            className={cn(
                'flex cursor-pointer flex-col gap-1.5 rounded-lg border bg-card p-2 text-sm has-focus-visible:ring-2 has-focus-visible:ring-ring',
                checked
                    ? 'border-primary-mark ring-1 ring-primary-mark'
                    : 'border-border hover:bg-muted/50',
            )}
        >
            <span className="block overflow-hidden rounded-md">{children}</span>
            <span className="flex items-start gap-2">
                <input
                    type="radio"
                    name="titelbild"
                    checked={checked}
                    onChange={onChoose}
                    className="mt-0.5 size-4 shrink-0 accent-primary-mark outline-none"
                />
                <span className="min-w-0 wrap-anywhere">
                    {name}
                    {note ? (
                        <span className="text-muted-foreground"> ({note})</span>
                    ) : null}
                </span>
            </span>
        </label>
    );
}

/** Ausschnitt des eigenen Bildes: ziehen oder mit den Reglern einstellen. */
function Cropper({
    image,
    crop,
    onCrop,
    canvas,
    animated,
}: {
    image: ImageBitmap;
    animated: boolean;
    crop: Crop;
    onCrop: (crop: Crop) => void;
    canvas: RefObject<HTMLCanvasElement | null>;
}) {
    const from = useRef<{ x: number; y: number; crop: Crop } | null>(null);
    useEffect(() => {
        if (canvas.current !== null) {
            drawCrop(canvas.current, image, crop);
        }
    }, [canvas, image, crop]);
    const { season, paused } = useSeason();
    const box = cropBox(image, crop);
    const move = (event: PointerEvent<HTMLCanvasElement>) => {
        if (from.current === null) {
            return;
        }
        const frame = event.currentTarget.getBoundingClientRect();
        onCrop(
            dragCrop(
                image,
                from.current.crop,
                (event.clientX - from.current.x) / frame.width,
                (event.clientY - from.current.y) / frame.height,
            ),
        );
    };

    return (
        <div className="flex flex-col gap-4">
            <div className="relative rounded-lg border border-border">
                <canvas
                    ref={canvas}
                    role="img"
                    aria-label="Gewählter Ausschnitt"
                    className={cn(
                        PICTURE_FORMAT,
                        'block cursor-move touch-none rounded-[inherit]',
                    )}
                    onPointerDown={(event) => {
                        event.currentTarget.setPointerCapture(event.pointerId);
                        from.current = {
                            x: event.clientX,
                            y: event.clientY,
                            crop,
                        };
                    }}
                    onPointerMove={move}
                    onPointerUp={() => (from.current = null)}
                    onPointerCancel={() => (from.current = null)}
                />
                {animated ? (
                    <span
                        aria-hidden
                        data-season={season}
                        data-ruhig={paused ? '' : undefined}
                        className="titelbild pointer-events-none absolute! inset-0 rounded-[inherit]"
                    >
                        <span
                            className="titelbild-buehne"
                            style={
                                { '--format': TITLE_FORMAT } as CSSProperties
                            }
                        >
                            <SeasonParts season={season} />
                        </span>
                    </span>
                ) : null}
                {animated ? (
                    <SeasonControl className="absolute right-3 bottom-3" />
                ) : null}
            </div>
            <p className="text-sm text-muted-foreground">
                Bild ziehen oder mit den Reglern einstellen. Wichtiges gehört
                nach rechts, links steht der Titel.
            </p>
            <div className="grid gap-4 sm:grid-cols-3">
                <Slider
                    label="Zoom"
                    min={100}
                    max={400}
                    step={5}
                    unit="%"
                    value={Math.round(crop.zoom * 100)}
                    onValueChange={(zoom) =>
                        onCrop({ ...crop, zoom: zoom / 100 })
                    }
                />
                <Slider
                    label="Links – rechts"
                    unit="%"
                    value={Math.round(crop.x)}
                    disabled={image.width - box.width < 1}
                    onValueChange={(x) => onCrop({ ...crop, x })}
                />
                <Slider
                    label="Oben – unten"
                    unit="%"
                    value={Math.round(crop.y)}
                    disabled={image.height - box.height < 1}
                    onValueChange={(y) => onCrop({ ...crop, y })}
                />
            </div>
            {box.width < 1000 ? (
                <Alert variant="warning">
                    Der Ausschnitt ist nur {Math.round(box.width)} Pixel breit
                    und wirkt unscharf. Empfohlen sind mindestens 1000 Pixel.
                </Alert>
            ) : null}
        </div>
    );
}

/** Titelbild einer Seite austauschen (#932): Zeichnung, gespeichertes eigenes Bild oder neues Bild mit Ausschnitt. */
export function TitlePictureEditor({
    page,
    images,
    maxImages,
    onClose,
}: {
    page: TitlePageKey;
    images: OwnTitleImage[];
    maxImages: number;
    onClose: () => void;
}) {
    const pictureOf = useTitlePictures();
    const now = pictureOf(page);
    const [chosen, setChosen] = useState<ShownPicture | 'new'>(now);
    const [all, setAll] = useState(false);
    const [picked, setPicked] = useState<File | null>(null);
    const [bitmap, setBitmap] = useState<ImageBitmap | null>(null);
    const [crop, setCrop] = useState<Crop>(CROP_START);
    const [name, setName] = useState('');
    const [animated, setAnimated] = useState(true);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const canvas = useRef<HTMLCanvasElement>(null);
    /** Zählt jede Auswahl: ein spät gelesenes Bild ersetzt keine neuere Auswahl */
    const choice = useRef(0);
    // Speicher des Bildes freigeben, sobald es ersetzt oder geschlossen wird
    useEffect(() => () => bitmap?.close(), [bitmap]);

    const others = PAGES.filter((p) => p !== page && same(pictureOf(p), now));
    const changed = chosen === 'new' ? bitmap !== null : !same(chosen, now);
    const choose = async (file: File | undefined) => {
        const current = (choice.current += 1);
        setErrors({});
        setPicked(file ?? null);
        setBitmap(null);
        setCrop(CROP_START);
        if (file === undefined) {
            return;
        }
        try {
            const next = await createImageBitmap(file);
            if (current === choice.current) {
                setBitmap(next);
            } else {
                next.close();
            }
        } catch {
            if (current === choice.current) {
                setPicked(null);
                setErrors({
                    image: 'Das Bild lässt sich nicht lesen. Bitte ein PNG oder JPEG wählen.',
                });
            }
        }
    };
    const save = async () => {
        const pages = all ? [page, ...others] : [page];
        const options = {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: onClose,
            onError: setErrors,
        };
        if (chosen !== 'new') {
            const image = images.find((i) => i.url === chosen.image);
            router.put(
                '/admin/titelbilder',
                chosen.motif
                    ? { pages, motif: chosen.motif }
                    : { pages, image_id: image?.id ?? null },
                options,
            );

            return;
        }
        if (name.trim() === '') {
            setErrors({ name: 'Bitte eine Bezeichnung eingeben.' });

            return;
        }
        if (canvas.current === null) {
            return;
        }
        try {
            const image = await cropFile(canvas.current);
            router.post(
                '/admin/titelbilder/bilder',
                { pages, name: name.trim(), animated: animated ? 1 : 0, image },
                options,
            );
        } catch {
            setErrors({ image: 'Das Bild lässt sich nicht speichern.' });
        }
    };
    const { name: nameError, image: imageError, ...rest } = errors;
    const otherErrors = Object.values(rest);

    return (
        <EditSheet
            open
            onClose={onClose}
            title={`Titelbild ändern: ${TITLE_PAGES[page].label}`}
            description={TITLE_PAGES[page].area}
            changed={changed}
            loading={busy}
            onSave={() => void save()}
        >
            {otherErrors.length > 0 ? (
                <Alert variant="destructive" announce>
                    {otherErrors[0]}
                </Alert>
            ) : null}
            {chosen !== 'new' ? (
                <HeadPreview page={page}>
                    <TitlePicture shown={chosen} still="fest" />
                </HeadPreview>
            ) : null}
            <fieldset className="flex flex-col gap-3">
                <legend className="mb-2 font-semibold">Eigenes Bild</legend>
                <div className="grid gap-3 sm:grid-cols-2">
                    {images.map((image) => (
                        <Choice
                            key={image.id}
                            name={image.name}
                            note={now.image === image.url ? 'jetzt' : undefined}
                            checked={
                                chosen !== 'new' && chosen.image === image.url
                            }
                            onChoose={() => setChosen(shownImage(image))}
                        >
                            <TitlePicture
                                shown={shownImage(image)}
                                still="fest"
                                className={PICTURE_FORMAT}
                            />
                        </Choice>
                    ))}
                    {images.length < maxImages ? (
                        <Choice
                            name="Neues Bild hochladen"
                            checked={chosen === 'new'}
                            onChoose={() => setChosen('new')}
                        >
                            <span
                                className={cn(
                                    PICTURE_FORMAT,
                                    'flex items-center justify-center border border-dashed border-border bg-muted text-muted-foreground',
                                )}
                            >
                                PNG oder JPEG
                            </span>
                        </Choice>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Es sind bereits {maxImages} eigene Bilder
                            gespeichert. Für ein neues zuerst eines löschen.
                        </p>
                    )}
                </div>
                {chosen === 'new' ? (
                    <div className="flex flex-col gap-4 rounded-lg border border-border p-4">
                        <Alert variant="info">
                            Nur Bilder, die die Schule verwenden darf, und keine
                            erkennbaren Personen. Auf Seiten der
                            Klassenlehrpersonen und Eltern ist das Bild ohne
                            Anmeldung abrufbar.
                        </Alert>
                        <FileDrop
                            label="Bild hier ablegen oder auswählen"
                            accept=".png,.jpg,.jpeg"
                            typeLabel="PNG oder JPEG, am besten mindestens 2000 Pixel breit"
                            files={picked === null ? [] : [picked]}
                            onFilesChange={(files) => void choose(files.at(-1))}
                            disabled={busy}
                        />
                        {imageError ? (
                            <div role="alert">
                                <FieldError>{imageError}</FieldError>
                            </div>
                        ) : null}
                        {bitmap !== null ? (
                            <>
                                <Cropper
                                    image={bitmap}
                                    crop={crop}
                                    onCrop={setCrop}
                                    canvas={canvas}
                                    animated={animated}
                                />
                                <Checkbox
                                    label="Bewegung der Jahreszeit über dem Bild"
                                    hint="Schnee, Blüten, Samen mit Schmetterlingen oder Blätter. Lässt sich später je Bild ändern."
                                    checked={animated}
                                    onChange={(e) =>
                                        setAnimated(e.target.checked)
                                    }
                                />
                                <Field
                                    label="Bezeichnung"
                                    required
                                    hint="Zum Wiederfinden, z. B. «Pausenplatz im Herbst». Keine Namen von Personen."
                                    error={nameError}
                                >
                                    <Input
                                        value={name}
                                        maxLength={80}
                                        onChange={(e) =>
                                            setName(e.target.value)
                                        }
                                    />
                                </Field>
                            </>
                        ) : null}
                    </div>
                ) : null}
            </fieldset>
            <fieldset className="flex flex-col gap-3">
                <legend className="mb-2 font-semibold">
                    Zeichnung mit Jahreszeit
                </legend>
                <div className="grid gap-3 sm:grid-cols-2">
                    {MOTIFS.map((motif) => (
                        <Choice
                            key={motif}
                            name={MOTIF_LABELS[motif]}
                            note={
                                [
                                    now.motif === motif ? 'jetzt' : null,
                                    TITLE_PAGES[page].motif === motif
                                        ? 'Vorgabe'
                                        : null,
                                ]
                                    .filter(Boolean)
                                    .join(', ') || undefined
                            }
                            checked={chosen !== 'new' && chosen.motif === motif}
                            onChoose={() => setChosen({ motif })}
                        >
                            <TitlePicture
                                shown={{ motif }}
                                still="fest"
                                className={PICTURE_FORMAT}
                            />
                        </Choice>
                    ))}
                </div>
            </fieldset>
            {others.length > 0 ? (
                <Checkbox
                    label={
                        others.length === 1
                            ? 'Das gewählte Bild auch auf der anderen Seite mit dem jetzigen Bild verwenden'
                            : `Das gewählte Bild auch auf den ${others.length} anderen Seiten mit dem jetzigen Bild verwenden`
                    }
                    hint={others.map(pageName).join(', ')}
                    checked={all}
                    onChange={(e) => setAll(e.target.checked)}
                />
            ) : null}
        </EditSheet>
    );
}
