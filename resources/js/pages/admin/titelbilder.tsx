import { Head, router } from '@inertiajs/react';
import { AlertDialog, Badge, Button, Switch, cn } from '@eduksx/ui';
import { useRef, useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import { SeasonControl } from '@/components/season-control';
import { SeasonPicture } from '@/components/season-picture';
import { TitlePicture, useTitlePictures } from '@/components/title-picture';
import {
    type OwnTitleImage,
    PICTURE_FORMAT,
    TitlePictureEditor,
    pageName,
    shownImage,
} from '@/components/title-picture-editor';
import { useSeason } from '@/hooks/use-season';
import AdministrationLayout from '@/layouts/administration-layout';
import { FOCUS_RING } from '@/lib/focus';
import {
    MOTIF_LABELS,
    SEASONS,
    SEASON_LABELS,
    TITLE_PAGES,
    TITLE_PICTURES,
    type TitlePageKey,
    type TitlePictureKey,
} from '@/lib/title-pictures';

const KEYS = Object.keys(TITLE_PICTURES) as TitlePictureKey[];
const PAGES = Object.keys(TITLE_PAGES) as TitlePageKey[];
const AREAS = [...new Set(PAGES.map((page) => TITLE_PAGES[page].area))];

const usage = (pages: TitlePageKey[]) =>
    pages.length === 0
        ? 'Zurzeit auf keiner Seite'
        : `Steht auf: ${pages.map(pageName).join(', ')}`;

/**
 * Titelbilder (#655, #932): alle Seiten mit ihrem heutigen Bild, eigene Bilder und die Zeichnungen in vier Jahreszeiten.
 * Austauschen mit `settings.write`. Eigene Bilder der Schulgemeinden gehören nicht dazu. Die Übersicht steht still, bewegt ist
 * nur die Vorschau.
 */
export default function TitlePictures({
    images,
    editable,
    maxImages,
}: {
    images: OwnTitleImage[];
    editable: boolean;
    maxImages: number;
}) {
    const pictureOf = useTitlePictures();
    const [editing, setEditing] = useState<TitlePageKey | null>(null);
    const [removing, setRemoving] = useState<OwnTitleImage | null>(null);
    const pagesWith = (image: OwnTitleImage) =>
        PAGES.filter((page) => pictureOf(page).image === image.url);
    const { season, chooseSeason, paused } = useSeason();
    const [shown, setShown] = useState<TitlePictureKey>('school');
    const preview = useRef<HTMLDivElement>(null);
    const picture = TITLE_PICTURES[shown];

    return (
        <AdministrationLayout>
            <Head title="Administration – Titelbilder" />
            <PageBand title="Titelbilder">
                Bilder im Kopf der Seiten, im Stil «Campus» und im Elternzugang.
                Eigene Bilder der Schulgemeinden ändern Sie auf der Seite der
                Schulgemeinde.
            </PageBand>

            <PageSection
                number={1}
                title="Seiten"
                description={
                    <p>
                        {editable
                            ? '«Bild ändern» wählt eine andere Zeichnung oder ein eigenes Bild.'
                            : 'Austauschen können Konten, die Einstellungen ändern dürfen.'}
                    </p>
                }
                panel={false}
            >
                {AREAS.map((area) => (
                    <section
                        key={area}
                        aria-labelledby={`bereich-${area}`}
                        className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 sm:p-5"
                    >
                        <h3 id={`bereich-${area}`} className="font-semibold">
                            {area}
                        </h3>
                        <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            {PAGES.filter(
                                (page) => TITLE_PAGES[page].area === area,
                            ).map((page) => {
                                const { label, motif } = TITLE_PAGES[page];
                                const now = pictureOf(page);
                                const changed = now.motif !== motif;

                                return (
                                    <li
                                        key={page}
                                        className="flex flex-col gap-2 rounded-lg border border-border p-3"
                                    >
                                        <TitlePicture
                                            shown={now}
                                            still="fest"
                                            className={cn(
                                                PICTURE_FORMAT,
                                                'rounded-md',
                                            )}
                                        />
                                        <div className="flex flex-1 flex-wrap items-start justify-between gap-2">
                                            <div className="min-w-0 text-sm">
                                                <p className="font-medium wrap-anywhere">
                                                    {label}
                                                </p>
                                                <p className="wrap-anywhere text-muted-foreground">
                                                    {now.motif
                                                        ? MOTIF_LABELS[
                                                              now.motif
                                                          ]
                                                        : (images.find(
                                                              (i) =>
                                                                  i.url ===
                                                                  now.image,
                                                          )?.name ??
                                                          'Eigenes Bild')}
                                                </p>
                                            </div>
                                            {changed ? (
                                                <Badge variant="outline">
                                                    Ausgetauscht
                                                </Badge>
                                            ) : null}
                                        </div>
                                        {editable ? (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                className="self-start"
                                                aria-label={`Bild ändern: ${pageName(page)}`}
                                                onClick={() => setEditing(page)}
                                            >
                                                Bild ändern
                                            </Button>
                                        ) : null}
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                ))}
            </PageSection>

            <PageSection
                number={2}
                title="Eigene Bilder"
                description={
                    <p>
                        Auf Wunsch mit Schnee, Blüten oder Blättern der
                        Jahreszeit. Neue kommen über «Bild ändern» dazu.
                    </p>
                }
                panel={false}
            >
                {images.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Noch keine eigenen Bilder.
                    </p>
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2">
                        {images.map((image) => (
                            <li
                                key={image.id}
                                className="flex flex-col gap-2 rounded-lg border border-border bg-card p-3 text-sm"
                            >
                                <TitlePicture
                                    shown={shownImage(image)}
                                    still="fest"
                                    className={cn(PICTURE_FORMAT, 'rounded-md')}
                                />
                                <div className="flex-1">
                                    <p className="font-medium wrap-anywhere">
                                        {image.name}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {usage(pagesWith(image))}
                                    </p>
                                </div>
                                {editable ? (
                                    <Switch
                                        label={
                                            <>
                                                Bewegung der Jahreszeit
                                                <span className="sr-only">
                                                    : {image.name}
                                                </span>
                                            </>
                                        }
                                        checked={image.animated}
                                        onCheckedChange={(animated) =>
                                            router.put(
                                                `/admin/titelbilder/bilder/${image.id}`,
                                                { animated },
                                                { preserveScroll: true },
                                            )
                                        }
                                    />
                                ) : null}
                                {editable ? (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="self-start"
                                        aria-label={`Löschen: ${image.name}`}
                                        onClick={() => setRemoving(image)}
                                    >
                                        Löschen …
                                    </Button>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
            </PageSection>

            <PageSection
                number={3}
                title="Vorschau der Zeichnungen"
                description={
                    <p>
                        Das Symbol unten rechts wechselt die Jahreszeit. Die
                        Wahl gilt auf allen Seiten, bis neu geladen wird.
                    </p>
                }
                panel={false}
            >
                <figure
                    ref={preview}
                    className="flex scroll-mt-20 flex-col gap-2"
                >
                    <div className="relative">
                        <SeasonPicture
                            picture={picture}
                            season={season}
                            still={paused}
                            className="h-40 rounded-xl border border-border sm:h-64"
                        />
                        <SeasonControl className="absolute right-3 bottom-3" />
                    </div>
                    <figcaption aria-live="polite" className="text-sm">
                        <strong>
                            {MOTIF_LABELS[shown]}, {SEASON_LABELS[season]}
                        </strong>
                    </figcaption>
                </figure>
            </PageSection>

            <PageSection
                number={4}
                title="Alle Zeichnungen"
                description={<p>Ein Klick zeigt das Bild in der Vorschau.</p>}
                panel={false}
            >
                {KEYS.map((key) => (
                    <section
                        key={key}
                        aria-labelledby={`titelbild-${key}`}
                        className="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 sm:p-5"
                    >
                        <div>
                            <h3
                                id={`titelbild-${key}`}
                                className="font-semibold"
                            >
                                {MOTIF_LABELS[key]}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {usage(
                                    PAGES.filter(
                                        (page) => pictureOf(page).motif === key,
                                    ),
                                )}
                            </p>
                        </div>
                        <ul className="grid gap-4 sm:grid-cols-2">
                            {SEASONS.map((s) => {
                                const selected = key === shown && s === season;

                                return (
                                    <li key={s}>
                                        <button
                                            type="button"
                                            aria-pressed={selected}
                                            className={cn(
                                                'flex w-full cursor-pointer flex-col gap-1.5 rounded-lg text-left text-sm',
                                                FOCUS_RING,
                                            )}
                                            onClick={() => {
                                                setShown(key);
                                                chooseSeason(s);
                                                preview.current?.scrollIntoView(
                                                    { block: 'nearest' },
                                                );
                                            }}
                                        >
                                            {/* Format der Zeichnung: nichts abgeschnitten */}
                                            <span
                                                className={cn(
                                                    'block w-full overflow-hidden rounded-lg border',
                                                    selected
                                                        ? 'border-primary-mark ring-2 ring-primary-mark'
                                                        : 'border-border',
                                                )}
                                                style={{
                                                    aspectRatio:
                                                        TITLE_PICTURES[
                                                            key
                                                        ].size.join(' / '),
                                                }}
                                            >
                                                <SeasonPicture
                                                    picture={
                                                        TITLE_PICTURES[key]
                                                    }
                                                    season={s}
                                                    still="fest"
                                                    className="h-full"
                                                />
                                            </span>
                                            <span
                                                className={cn(
                                                    selected && 'font-semibold',
                                                )}
                                            >
                                                <span className="sr-only">
                                                    {MOTIF_LABELS[key]},{' '}
                                                </span>
                                                {SEASON_LABELS[s]}
                                                {selected
                                                    ? ' (in der Vorschau)'
                                                    : null}
                                            </span>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                ))}
            </PageSection>

            {editing !== null ? (
                <TitlePictureEditor
                    key={editing}
                    page={editing}
                    images={images}
                    maxImages={maxImages}
                    onClose={() => setEditing(null)}
                />
            ) : null}
            <AlertDialog
                open={removing !== null}
                onOpenChange={(open) => (open ? undefined : setRemoving(null))}
                title={`Bild «${removing?.name ?? ''}» löschen?`}
                description={
                    removing !== null && pagesWith(removing).length > 0
                        ? `Diese Seiten zeigen danach wieder ihre Vorgabe: ${pagesWith(removing).map(pageName).join(', ')}.`
                        : 'Zurzeit zeigt keine Seite dieses Bild.'
                }
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    const image = removing;
                    setRemoving(null);
                    if (image !== null) {
                        router.delete(`/admin/titelbilder/bilder/${image.id}`, {
                            preserveScroll: true,
                        });
                    }
                }}
            />
        </AdministrationLayout>
    );
}
