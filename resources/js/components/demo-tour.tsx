import { Link, router } from '@inertiajs/react';
import { Button, NativeSelect } from '@eduksx/ui';
import { useId } from 'react';
import type { DemoTour } from '@/types/shared';

/**
 * Karte «Geführter Rundgang» (#271, KONZEPT-ADMIN AD27): unten rechts auf jeder Seite der Demo, solange der Rundgang
 * läuft. Zeigt Schritt, Rolle, Zweck, «Probieren Sie» und Beispiele aus der eigenen Spielwiese. «Weiter», «Zurück» und
 * die Schrittwahl wechseln Rolle und Seite auf dem Server (POST); einklappen bleibt beim Seitenwechsel erhalten.
 */
export default function DemoTourCard({ tour }: { tour: DemoTour }) {
    const selectId = useId();
    const headingId = useId();
    const go = (index: number) =>
        router.post(`/demo/rundgang/${index}`, {}, { preserveScroll: false });
    const last = tour.index >= tour.total - 1;

    if (tour.collapsed) {
        return (
            <aside
                aria-label="Geführter Rundgang"
                data-demo-tour="closed"
                data-glossary-ignore
                className="fixed right-4 bottom-[calc(var(--app-footer-height,0px)+var(--action-bar-height,0px)+1rem)] z-50 print:hidden"
            >
                <button
                    type="button"
                    onClick={() => router.post('/demo/rundgang/klappen')}
                    aria-expanded="false"
                    className="rounded-full border-2 border-sky-600 bg-card px-4 py-2 text-sm font-semibold shadow-lg hover:bg-sky-50 focus-visible:ring-2 focus-visible:ring-sky-600 focus-visible:outline-none dark:hover:bg-sky-950"
                >
                    Rundgang {tour.index + 1}/{tour.total}: {tour.step.title}
                </button>
            </aside>
        );
    }

    return (
        <aside
            aria-labelledby={headingId}
            data-demo-tour="open"
            data-glossary-ignore
            className="fixed right-4 bottom-[calc(var(--app-footer-height,0px)+var(--action-bar-height,0px)+1rem)] z-50 flex max-h-[calc(100vh-var(--app-footer-height,0px)-var(--action-bar-height,0px)-2rem)] w-[min(26rem,calc(100vw-2rem))] flex-col overflow-hidden rounded-lg border-2 border-sky-600 bg-card text-sm shadow-xl print:hidden"
        >
            <div className="flex items-start gap-2 border-b border-border bg-sky-100 px-4 py-2 text-sky-950 dark:bg-sky-950 dark:text-sky-50">
                <div className="min-w-0 flex-1">
                    <p className="text-xs font-semibold tracking-wide uppercase">
                        Geführter Rundgang · Schritt {tour.index + 1} von{' '}
                        {tour.total}
                    </p>
                    <h2
                        id={headingId}
                        className="text-base leading-snug font-semibold"
                    >
                        {tour.step.title}
                    </h2>
                    <p className="text-xs">Rolle: {tour.step.role}</p>
                </div>
                <Button
                    size="sm"
                    variant="ghost"
                    aria-expanded="true"
                    onClick={() => router.post('/demo/rundgang/klappen')}
                >
                    Einklappen
                </Button>
            </div>
            <div className="space-y-3 overflow-y-auto px-4 py-3">
                <div
                    className="h-1.5 w-full overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-label="Fortschritt im Rundgang"
                    aria-valuemin={1}
                    aria-valuemax={tour.total}
                    aria-valuenow={tour.index + 1}
                >
                    <div
                        className="h-full bg-sky-600"
                        style={{
                            width: `${((tour.index + 1) / tour.total) * 100}%`,
                        }}
                    />
                </div>
                <p>{tour.step.text}</p>
                {tour.step.try.length > 0 ? (
                    <div>
                        <p className="font-semibold">Probieren Sie</p>
                        <ul className="ml-5 list-disc space-y-0.5">
                            {tour.step.try.map((t) => (
                                <li key={t}>{t}</li>
                            ))}
                        </ul>
                    </div>
                ) : null}
                {!tour.step.inRole ? (
                    <p className="rounded-md bg-muted px-3 py-2 text-xs">
                        Sie arbeiten gerade in einer anderen Rolle. «Seite
                        öffnen» wechselt in die Rolle dieses Schritts.
                    </p>
                ) : null}
                {tour.step.examples.length > 0 ? (
                    <div>
                        <p className="font-semibold">
                            Beispiele (erfunden, schon vorbereitet)
                        </p>
                        <ul className="ml-5 list-disc space-y-0.5">
                            {tour.step.examples.map((e) =>
                                e.href ? (
                                    <li key={e.label}>
                                        {e.href.startsWith(
                                            '/demo/beispieldateien/',
                                        ) ? (
                                            <a
                                                href={e.href}
                                                className="underline underline-offset-2"
                                            >
                                                {e.label}
                                            </a>
                                        ) : (
                                            <Link
                                                href={e.href}
                                                className="underline underline-offset-2"
                                            >
                                                {e.label}
                                            </Link>
                                        )}
                                    </li>
                                ) : (
                                    <li key={e.label}>{e.label}</li>
                                ),
                            )}
                        </ul>
                    </div>
                ) : null}
                <div className="flex items-center gap-2">
                    <label htmlFor={selectId} className="text-xs">
                        Springen zu
                    </label>
                    <NativeSelect
                        id={selectId}
                        value={String(tour.index)}
                        onChange={(e) => go(Number(e.target.value))}
                    >
                        {tour.titles.map((t, i) => (
                            <option key={t} value={i}>
                                {i + 1}. {t}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-2 border-t border-border px-4 py-2">
                <Button
                    size="sm"
                    variant="outline"
                    disabled={tour.index === 0}
                    onClick={() => go(tour.index - 1)}
                >
                    Zurück
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => go(tour.index)}
                >
                    Seite öffnen
                </Button>
                {last ? (
                    <Button
                        size="sm"
                        className="ml-auto"
                        onClick={() => router.post('/demo/rundgang/beenden')}
                    >
                        Rundgang beenden
                    </Button>
                ) : (
                    <>
                        <Button
                            size="sm"
                            variant="ghost"
                            className="ml-auto"
                            onClick={() =>
                                router.post('/demo/rundgang/beenden')
                            }
                        >
                            Beenden
                        </Button>
                        <Button size="sm" onClick={() => go(tour.index + 1)}>
                            Weiter
                        </Button>
                    </>
                )}
            </div>
        </aside>
    );
}
