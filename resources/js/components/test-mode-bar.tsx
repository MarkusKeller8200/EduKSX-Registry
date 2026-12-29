import { Link, router, usePage } from '@inertiajs/react';
import { Button, cn, useViewWidth, viewAlignClass } from '@eduksx/ui';
import type { ViewWidth } from '@eduksx/ui';
import { useEffect, useId, useRef } from 'react';
import type { RefObject } from 'react';
import { usePageAlign } from '@/hooks/use-page-align';
import RolePicker from '@/components/test-role-picker';
import DemoTourCard from '@/components/demo-tour';
import { useTestBarHidden } from '@/hooks/use-test-bar';
import { pageWidthClass } from '@/hooks/use-view-width';
import type { SharedProps } from '@/types/shared';

type Demo = NonNullable<SharedProps['demo']>;

/**
 * Banner «Demo» (#162, #240, KONZEPT-ADMIN AD25, AD26): auf jeder Seite der Demo-Instanz, auch ohne Einstieg und in der
 * Sicht der Klassenlehrperson. Hinweis nach Auflage 825 (keine echten Namen, Löschung spätestens um Mitternacht), Link
 * zum Demo-Postfach der eigenen Spielwiese, der Bestätigungscode statt Authenticator-App und – wenn eingerichtet – der
 * Knopf «Ich habe Interesse».
 */
function DemoStrip({ demo, align }: { demo: Demo; align: string }) {
    return (
        <>
            {demo.tour ? <DemoTourCard tour={demo.tour} /> : null}
            <section
                aria-label="Demo"
                data-glossary-ignore
                className="border-b-2 border-sky-600 bg-sky-100 px-4 py-2 text-sm text-sky-950 dark:bg-sky-950 dark:text-sky-50"
            >
                <div
                    className={cn(
                        'flex flex-wrap items-center gap-x-4 gap-y-1',
                        align,
                    )}
                >
                    <p>
                        <strong>Demo – keine echten Namen eingeben.</strong>{' '}
                        Eingaben werden spätestens um Mitternacht gelöscht.
                        Mails werden nicht versendet.
                    </p>
                    {demo.entered ? (
                        <>
                            <Link
                                href="/demo/postfach"
                                className="font-semibold underline underline-offset-2"
                            >
                                Demo-Postfach ({demo.mails})
                            </Link>
                            {demo.tour ? null : (
                                <button
                                    type="button"
                                    onClick={() =>
                                        router.post('/demo/rundgang')
                                    }
                                    className="font-semibold underline underline-offset-2"
                                >
                                    Geführter Rundgang
                                </button>
                            )}
                            {demo.code ? (
                                <p>
                                    Bestätigungscode:{' '}
                                    <span className="font-mono font-semibold tracking-wider">
                                        {demo.code}
                                    </span>{' '}
                                    <span className="text-xs">
                                        (gilt 30 Sekunden; Seite neu laden für
                                        einen neuen Code)
                                    </span>
                                </p>
                            ) : null}
                        </>
                    ) : (
                        <Link
                            href="/demo"
                            className="font-semibold underline underline-offset-2"
                        >
                            Demo starten
                        </Link>
                    )}
                    {demo.interest ? (
                        <Link
                            href="/demo/interesse"
                            className="ml-auto rounded-md border border-sky-700 px-2 py-0.5 font-semibold hover:bg-sky-200 dark:border-sky-300 dark:hover:bg-sky-900"
                        >
                            Ich habe Interesse
                        </Link>
                    ) : null}
                </div>
            </section>
        </>
    );
}

/**
 * Banner «Testmodus» (KONZEPT-ADMIN AD23, nur dev): zeigt, als wer gearbeitet wird, wechselt die Testperson, öffnet
 * die Sicht der Klassenlehrperson und führt zurück zum eigenen Konto. Erscheint nur für festgelegte Tester:innen.
 * Im Demo-Modus (#162) zusätzlich das Banner «Demo» und ohne «Zurück zu mir». Steht zuoberst auf der Seite, auch über der
 * Seitenleiste, und lässt sich ausser in der Demo ganz einklappen (#802).
 */
export default function TestModeBar({
    sideNav = false,
    view: ownView,
}: {
    /** Layout mit Seitenleiste: Die Leisten gehen darüber über die ganze Breite */
    sideNav?: boolean;
    /** eigene Breite des Layouts (Elternzugang) statt der gemeinsamen */
    view?: ViewWidth;
} = {}) {
    const page = usePage<SharedProps>();
    const { demo, testMode } = page.props;
    const [viewAlign] = usePageAlign();
    const [sharedView] = useViewWidth();
    const view = ownView ?? sharedView;
    const ref = useRef<HTMLDivElement>(null);
    useBarHeight(ref, Boolean(demo ?? testMode));
    // Ohne Seitenleiste Breite und Ausrichtung wie der Inhalt der Seite (#303)
    const align = sideNav
        ? ''
        : cn(
              viewAlignClass(viewAlign, false),
              pageWidthClass(view, page.component),
          );
    return (
        <div ref={ref}>
            {demo ? <DemoStrip demo={demo} align={align} /> : null}
            <TestModeSection align={align} />
        </div>
    );
}

/**
 * Höhe der Leisten für den Rahmen mit Seitenleiste (#802): `--registry-bar-height` ist die ganze Höhe,
 * `--registry-bar-visible` der Teil, der beim Scrollen noch zu sehen ist. Um ihn ist die Seitenleiste kürzer, sonst
 * läge die Person unten ausserhalb des Fensters.
 */
function useBarHeight(
    ref: RefObject<HTMLDivElement | null>,
    active: boolean,
): void {
    useEffect(() => {
        const bar = ref.current;
        if (bar === null || !active) {
            return;
        }
        const root = document.documentElement.style;
        const measure = (): void => {
            root.setProperty('--registry-bar-height', `${bar.offsetHeight}px`);
            root.setProperty(
                '--registry-bar-visible',
                `${Math.max(0, bar.getBoundingClientRect().bottom)}px`,
            );
        };
        measure();
        const observer = new ResizeObserver(measure);
        observer.observe(bar);
        // Hinweis «Neue Version verfügbar» darüber verschiebt die Leisten
        const notice = document.getElementById('neue-version');
        if (notice) {
            observer.observe(notice);
        }
        window.addEventListener('scroll', measure, { passive: true });

        return () => {
            observer.disconnect();
            window.removeEventListener('scroll', measure);
            root.removeProperty('--registry-bar-height');
            root.removeProperty('--registry-bar-visible');
        };
    }, [ref, active]);
}

/** Nur das Banner «Demo» (#162), z. B. auf den Seiten der Anmeldung; auf dev ohne Wirkung. */
export function DemoBar() {
    const { demo } = usePage<SharedProps>().props;
    // Anmeldeseiten bleiben fest zentriert
    return demo ? (
        <DemoStrip demo={demo} align="mx-auto max-w-page-optimized" />
    ) : null;
}

function TestModeSection({ align }: { align: string }) {
    const { testMode, demo } = usePage<SharedProps>().props;
    const [hidden, setHidden] = useTestBarHidden();
    const toggleId = useId();
    const shown = useRef(false);
    useEffect(() => {
        // Nach dem Einblenden weiter bei «Einklappen». Beim Einklappen kein Fokus auf «Testmodus einblenden»: Der Knopf wäre
        // auf dem Bildschirmfoto, und die Leertaste würde ihn auslösen
        if (shown.current && !hidden) {
            shown.current = false;
            document.getElementById(toggleId)?.focus();
        }
    }, [hidden, toggleId]);

    if (!testMode) {
        return null;
    }
    const isDemo = testMode.demo === true;
    if (hidden && !isDemo) {
        return (
            <ShowBar
                onShow={() => {
                    shown.current = true;
                    setHidden(false);
                }}
            />
        );
    }
    // Geführter Rundgang (AD27): die Karte wechselt Rolle und Sicht selbst, die Wahlfelder wären nur Ablenkung
    const touring = isDemo && Boolean(demo?.tour);
    const current = testMode.persona
        ? `${testMode.persona.name} (${[testMode.persona.role, testMode.persona.scope].filter(Boolean).join(', ')})`
        : `${testMode.tester} (eigenes Konto)`;

    return (
        <section
            aria-label={isDemo ? 'Rolle wechseln' : 'Testmodus'}
            data-glossary-ignore
            className="border-b-2 border-amber-500 bg-amber-100 px-4 py-2 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-50"
        >
            <div
                className={cn(
                    'flex flex-wrap items-center gap-x-4 gap-y-2',
                    align,
                )}
            >
                <p className="font-semibold">
                    {isDemo ? 'Demo:' : 'Testmodus – nur erfundene Daten.'}{' '}
                    <span className="font-normal">
                        Angemeldet als {current}
                        {testMode.transition
                            ? ', Sicht der Klassenlehrperson offen'
                            : ''}
                        {testMode.parent ? ', Sicht der Eltern offen' : ''}.
                    </span>
                </p>
                {touring ? <p>Rolle und Sicht wechselt der Rundgang.</p> : null}
                {!touring ? <RolePicker testMode={testMode} /> : null}
                {!isDemo &&
                (testMode.persona || testMode.transition || testMode.parent) ? (
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => router.post('/testmodus/zurueck')}
                    >
                        Zurück zu mir
                    </Button>
                ) : null}
                {!isDemo ? (
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => router.post('/testmodus/zuruecksetzen')}
                    >
                        {testMode.personas.length === 0
                            ? 'Testpersonen anlegen'
                            : 'Testpersonen zurücksetzen'}
                    </Button>
                ) : null}
                {!isDemo ? (
                    <Button
                        id={toggleId}
                        size="sm"
                        variant="outline"
                        className="ml-auto"
                        title="Ganz ausblenden, z. B. für Bildschirmfotos. Zurück: Maus oben in die Mitte des Fensters oder Menü der Person."
                        onClick={() => setHidden(true)}
                    >
                        Einklappen
                    </Button>
                ) : null}
                {testMode.transition ? (
                    <p className="basis-full text-xs">
                        {isDemo
                            ? 'Code für die Beilage «Fördermassnahmen»: der Bestätigungscode oben im Banner (statt Code per Mail).'
                            : 'Code für die Beilage «Fördermassnahmen»: der aktuelle Code aus Ihrer Authenticator-App (statt Code per Mail).'}
                    </p>
                ) : null}
            </div>
        </section>
    );
}

/**
 * Eingeklappt (#802): nichts zu sehen. Der Knopf liegt durchsichtig oben in der Mitte am Rand und erscheint, wenn die Maus
 * oder die Tastatur ihn erreicht; Antippen genügt auch ohne Maus. Dazu «Testmodus einblenden» im Menü der Person
 * (sidebar-shell.tsx).
 */
function ShowBar({ onShow }: { onShow: () => void }) {
    return (
        <button
            type="button"
            data-glossary-ignore
            onClick={onShow}
            className="fixed top-0 left-1/2 z-(--layer-dropdown) h-2 w-64 -translate-x-1/2 overflow-hidden rounded-b-md border-2 border-t-0 border-amber-500 bg-amber-100 px-4 text-sm font-semibold text-amber-950 opacity-0 hover:h-9 hover:opacity-100 focus-visible:h-9 focus-visible:opacity-100 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none dark:bg-amber-950 dark:text-amber-50 print:hidden"
        >
            Testmodus einblenden
        </button>
    );
}
