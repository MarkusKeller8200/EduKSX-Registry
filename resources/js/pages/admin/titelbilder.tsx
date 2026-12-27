import { Head } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { useRef, useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import { SeasonControl } from '@/components/season-control';
import { SeasonPicture } from '@/components/season-picture';
import { useSeason } from '@/hooks/use-season';
import AdministrationLayout from '@/layouts/administration-layout';
import { FOCUS_RING } from '@/lib/focus';
import {
    SEASONS,
    SEASON_LABELS,
    TITLE_PICTURES,
    type TitlePictureKey,
} from '@/lib/title-pictures';

const KEYS = Object.keys(TITLE_PICTURES) as TitlePictureKey[];

/**
 * Titelbilder (#655): alle gezeichneten Bilder der Seitenköpfe im Stil «Campus», je Motiv in vier Jahreszeiten. Eigene
 * Bilder der Schulgemeinden gehören nicht dazu. Die Übersicht steht still, bewegt ist nur die Vorschau.
 */
export default function TitlePictures() {
    const { season, chooseSeason, paused } = useSeason();
    const [shown, setShown] = useState<TitlePictureKey>('school');
    const preview = useRef<HTMLDivElement>(null);
    const picture = TITLE_PICTURES[shown];

    return (
        <AdministrationLayout>
            <Head title="Administration – Titelbilder" />
            <PageBand title="Titelbilder">
                Gezeichnete Bilder der Titelkacheln im Stil «Campus». Eigene
                Bilder der Schulgemeinden erscheinen hier nicht.
            </PageBand>

            <PageSection
                number={1}
                title="Vorschau"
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
                            {picture.title}, {SEASON_LABELS[season]}
                        </strong>
                    </figcaption>
                </figure>
            </PageSection>

            <PageSection
                number={2}
                title="Alle Titelbilder"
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
                                {TITLE_PICTURES[key].title}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                Steht auf:{' '}
                                {TITLE_PICTURES[key].usedOn.join(', ')}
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
                                                    {TITLE_PICTURES[key].title}
                                                    ,{' '}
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
        </AdministrationLayout>
    );
}
