import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    EmptyState,
    MoreMenu,
    buttonClasses,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { ChevronLeft, Plus, School } from '@eduksx/ui/lucide';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ButtonRow } from '@/components/button-row';
import {
    ClassSheet,
    type HeadCandidate,
    HeadsDialog,
    HouseDialog,
} from '@/components/house-class-parts';
import { HouseDetail } from '@/components/house-detail';
import {
    ArchivedHouses,
    type HouseActions,
    HouseCard,
} from '@/components/house-overview';
import { ClassSizesDialog, ColorDialog } from '@/components/house-rule-parts';
import { type Gaps, HouseGaps } from '@/components/house-gaps';
import { HousesClassic } from '@/components/houses-classic';
import { PageTabs } from '@/components/page-tabs';
import { OwnPictureSheet } from '@/components/own-picture-sheet';
import { PictureHero } from '@/components/picture-hero';
import { TextButton } from '@/components/text-button';
import { useBackGuard } from '@/hooks/use-back-guard';
import { useOpened } from '@/hooks/use-opened';
import AdminLayout from '@/layouts/admin-layout';
import { houseMark } from '@/lib/house-colors';
import {
    type House,
    type SekClass,
    classCount,
    houseCount,
} from '@/lib/house-seats';
import { kinder } from '@/lib/kinder';
import type { SharedProps } from '@/types/shared';

type Props = {
    round: { id: string; name: string; lock_version: number };
    houses: House[];
    divisions: string[];
    size_divisions: string[];
    class_sizes: Record<string, number>;
    previous_round: { id: string; name: string } | null;
    class_name_hint: string;
    head_candidates: HeadCandidate[];
    /** Schulhäuser, Schulleitungen und Regeln pflegen: nur die Verwaltung (#439) */
    can_manage: boolean;
    /** Lücken der Zuordnung, nur für die Verwaltung (#439 R7, R12) */
    gaps: Gaps | null;
};

/** Standort aus der Adresse; bei einem einzigen aktiven Schulhaus gleich dieses */
function selectedHouse(url: string, houses: House[]): House | null {
    const wanted = new URL(url, 'https://registry.invalid').searchParams.get(
        'schulhaus',
    );
    const active = houses.filter((h) => !h.archived);

    return (
        houses.find((h) => h.id === wanted) ??
        (active.length === 1 ? active[0] : null)
    );
}

// Zurück im Browser zeigt die Angaben von damals; darum nach dem Zurückgehen einmal neu laden
let wentBack = false;
if (typeof window !== 'undefined') {
    window.addEventListener('popstate', () => {
        wentBack = true;
    });
}

/**
 * Schulhäuser und Sek-Klassen einer Einschulung (#31, K1; neu gestaltet #710): Übersicht mit einer Karte je Standort und
 * Detailansicht mit Klassen und Schulleitung. Schulhäuser gelten dauerhaft (mit Klassen nur archivieren), Klassen je
 * Einschulung. Übergangslösung, bis connect beides liefert (KONZEPT-REGISTRY R6), darum die Kennzeichnung der Herkunft.
 * Nur mit «Einteilen» und «Zuteilung lesen» erreichbar (Auflage 521). «Klassisch»: Abschnitte und Tabellen.
 */
export default function SecondaryClasses({
    round,
    houses,
    divisions,
    size_divisions: sizeDivisions,
    class_sizes: sizes,
    previous_round: previous,
    class_name_hint: hint,
    head_candidates: candidates,
    can_manage: manage,
    gaps,
}: Props) {
    const { url, props } = usePage<
        SharedProps & { errors: Record<string, string> }
    >();
    const { errors, features } = props;
    const classic = useStil() === 'klassisch';
    const path = `/verwaltung/einschulungen/${round.id}/sek-klassen`;
    const hrefOf = (house: House) => `${path}?schulhaus=${house.id}`;
    const active = houses.filter((h) => !h.archived);
    const archived = houses.filter((h) => h.archived);
    const selected = selectedHouse(url, houses);
    const listed = features?.class_assignment === true;
    const classes = houses.flatMap((h) => h.classes).length;
    const assigned = houses.reduce((sum, h) => sum + h.assigned, 0);

    const [houseDialog, setHouseDialog] = useState<House | 'new' | null>(null);
    const [colorOf, setColorOf] = useState<House | null>(null);
    const [headsOf, setHeadsOf] = useState<House | null>(null);
    const [removing, setRemoving] = useState<House | null>(null);
    const [deleting, setDeleting] = useState<SekClass | null>(null);
    const [copying, setCopying] = useState(false);
    const [sizing, setSizing] = useState(false);
    const classSheet = useOpened<{ house: House; sekClass: SekClass | null }>();
    const picture = useOpened<House>();
    const [panel, setPanel] = useState<'open' | 'focus' | 'closed'>('open');

    // Ungespeicherte Auswahl der Schulleitung: vor dem Wechsel fragen
    const dirty = useRef(false);
    const setDirty = useCallback((value: boolean) => {
        dirty.current = value;
    }, []);
    const [leaving, setLeaving] = useState<{ go: () => void } | null>(null);
    const leave = (go: () => void) =>
        dirty.current ? setLeaving({ go }) : go();
    // Verworfen: Bereich neu aufbauen, damit wieder die gespeicherte Schulleitung gewählt ist
    const [discards, setDiscards] = useState(0);

    // Auch Links, Seitenmenü und Neuladen fragen nach.
    useEffect(() => {
        const warn = (event: BeforeUnloadEvent) => {
            if (dirty.current) {
                event.preventDefault();
            }
        };
        window.addEventListener('beforeunload', warn);
        const off = router.on('before', (event) => {
            const { visit } = event.detail;
            if (
                dirty.current &&
                visit.method === 'get' &&
                !visit.prefetch &&
                visit.url.pathname !== window.location.pathname
            ) {
                event.preventDefault();
                setLeaving({ go: () => router.visit(visit.url) });
            }
        });

        return () => {
            window.removeEventListener('beforeunload', warn);
            off();
        };
    }, []);
    useBackGuard(dirty, (go) => setLeaving({ go }));

    // Zurück in der Übersicht: Fokus auf die Karte, aus der man kam
    const cameFrom = useRef<string | null>(null);
    const selectedId = selected?.id ?? null;
    useEffect(() => {
        if (selectedId === null && cameFrom.current !== null) {
            document.getElementById(`schulhaus-${cameFrom.current}`)?.focus();
        }
        cameFrom.current = selectedId;
    }, [selectedId]);

    useEffect(() => {
        if (wentBack) {
            wentBack = false;
            router.reload({ only: ['round', 'houses', 'class_sizes'] });
        }
    }, []);

    /** `replace`: zwischen den Standorten wechseln, damit «Zurück» zur Übersicht führt */
    const open = (
        target: string,
        next: 'open' | 'focus' = 'open',
        replace = false,
    ) =>
        leave(() => {
            setPanel(next);
            router[replace ? 'replace' : 'push']({
                url: target,
                preserveState: true,
                // mit «Schulleitung zuweisen» springt der Bereich selbst in Sicht
                preserveScroll: next === 'focus',
            });
        });
    const actions: HouseActions = {
        manage,
        rename: setHouseDialog,
        color: setColorOf,
        picture: (house) => picture.show(house),
        remove: setRemoving,
        restore: (house) =>
            router.post(
                `/verwaltung/sek-schulhaeuser/${house.id}/reaktivieren`,
                { lock_version: house.lock_version },
                { preserveScroll: true },
            ),
        heads: (house) =>
            classic ? setHeadsOf(house) : open(hrefOf(house), 'focus'),
        addClass: (house) => classSheet.show({ house, sekClass: null }),
        editClass: (house, sekClass) => classSheet.show({ house, sekClass }),
        deleteClass: setDeleting,
    };
    const pageError =
        errors.class ??
        errors.copy ??
        (houseDialog || colorOf || classSheet.open
            ? undefined
            : (errors.lock_version ?? errors.house_id));

    const addHouse = manage ? (
        <Button
            variant={houses.length === 0 ? 'default' : 'outline'}
            onClick={() =>
                // Mit dem zweiten Schulhaus wechselt die Seite zur Übersicht
                leave(() => setHouseDialog('new'))
            }
        >
            <Plus aria-hidden />
            Schulhaus hinzufügen
        </Button>
    ) : null;
    const detail = (house: House) => (
        <HouseDetail
            key={house.id}
            house={house}
            year={round.name}
            candidates={candidates}
            listed={listed}
            panel={panel}
            discards={discards}
            actions={actions}
            onPanel={(next) =>
                next ? setPanel('focus') : leave(() => setPanel('closed'))
            }
            onDirty={setDirty}
        />
    );

    return (
        <AdminLayout>
            <Head title={`Schulhäuser und Sek-Klassen – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Schulhäuser und Sek-Klassen"
                page="houses"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: 'Zur Einschulung',
                }}
            />
            {pageError ? (
                <Alert variant="destructive" announce>
                    {pageError}
                </Alert>
            ) : null}
            <section
                aria-label="Zusammenfassung"
                className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 rounded-xl border border-border bg-card px-4 py-3 text-card-foreground shadow-card sm:px-6"
            >
                <ul className="flex flex-wrap gap-x-6 gap-y-1 font-semibold">
                    <li>{houseCount(active.length)}</li>
                    <li>{classCount(classes)}</li>
                    <li>{`${kinder(assigned)} eingeteilt`}</li>
                </ul>
                <div className="flex items-center gap-2 max-sm:w-full">
                    {classic ? (
                        <ButtonRow>
                            {listed ? (
                                <Link
                                    href={`/verwaltung/einschulungen/${round.id}/klasseneinteilung`}
                                    className={buttonClasses({
                                        variant: 'outline',
                                    })}
                                >
                                    Lernende einteilen
                                </Link>
                            ) : null}
                            {manage && previous ? (
                                <Button
                                    variant="outline"
                                    onClick={() => setCopying(true)}
                                >
                                    Klassen übernehmen …
                                </Button>
                            ) : null}
                            {manage ? (
                                <Button
                                    variant="outline"
                                    onClick={() => setSizing(true)}
                                >
                                    Klassengrössen …
                                </Button>
                            ) : null}
                            {addHouse}
                        </ButtonRow>
                    ) : !manage ? (
                        listed ? (
                            <Link
                                href={`/verwaltung/einschulungen/${round.id}/klasseneinteilung`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                Lernende einteilen
                            </Link>
                        ) : null
                    ) : (
                        <>
                            {addHouse}
                            <MoreMenu
                                label="Weitere Aktionen für Schulhäuser und Klassen"
                                items={[
                                    {
                                        id: 'sizes',
                                        label: 'Geplante Klassengrössen …',
                                        onSelect: () => setSizing(true),
                                    },
                                    ...(previous
                                        ? [
                                              {
                                                  id: 'copy',
                                                  label: `Klassen aus «${previous.name}» übernehmen …`,
                                                  onSelect: () =>
                                                      setCopying(true),
                                              },
                                          ]
                                        : []),
                                    ...(listed
                                        ? [
                                              {
                                                  id: 'assign',
                                                  label: 'Lernende einteilen',
                                                  onSelect: () =>
                                                      leave(() =>
                                                          router.visit(
                                                              `/verwaltung/einschulungen/${round.id}/klasseneinteilung`,
                                                          ),
                                                      ),
                                              },
                                          ]
                                        : []),
                                ]}
                            />
                        </>
                    )}
                </div>
            </section>
            {gaps ? <HouseGaps gaps={gaps} round={round.id} /> : null}
            {manage && classes === 0 && previous && active.length > 0 ? (
                <Alert variant="info">
                    <span className="flex flex-wrap items-center gap-x-4">
                        {`Für ${round.name} ist noch keine Klasse erfasst.`}
                        <TextButton onClick={() => setCopying(true)}>
                            {`Klassen aus «${previous.name}» übernehmen`}
                        </TextButton>
                    </span>
                </Alert>
            ) : null}

            {houses.length === 0 ? (
                <EmptyState
                    icon={<School />}
                    title="Noch kein Schulhaus"
                    description={
                        manage
                            ? 'Erfassen Sie zuerst die Schulhäuser der Sekundarschule, danach je Schulhaus die Klassen.'
                            : 'Die Administration erfasst die Schulhäuser der Sekundarschule.'
                    }
                />
            ) : classic ? (
                <HousesClassic
                    houses={houses}
                    listed={listed}
                    actions={actions}
                />
            ) : selected ? (
                <div className="flex flex-col gap-4">
                    {active.length > 1 ? (
                        <Link
                            href={path}
                            className="inline-flex w-fit items-center gap-1 rounded-sm text-sm font-semibold text-link hover:underline"
                            onClick={(e) => {
                                e.preventDefault();
                                open(path);
                            }}
                        >
                            <ChevronLeft className="size-4" aria-hidden />
                            Alle Schulhäuser
                        </Link>
                    ) : null}
                    {houses.length > 1 ? (
                        <PageTabs
                            label="Schulhäuser"
                            value={selected.id}
                            onChange={(id) => {
                                const house = houses.find((h) => h.id === id);
                                if (house && house.id !== selected.id) {
                                    open(hrefOf(house), 'open', true);
                                }
                            }}
                            tabs={[...active, ...archived].map((house) => ({
                                id: house.id,
                                title: house.archived
                                    ? `${house.name} (archiviert)`
                                    : house.name,
                                icon: (
                                    <School
                                        style={{
                                            color: houseMark(
                                                house.archived
                                                    ? null
                                                    : house.color,
                                            ),
                                        }}
                                    />
                                ),
                                content:
                                    house.id === selected.id
                                        ? detail(house)
                                        : null,
                            }))}
                        />
                    ) : (
                        detail(selected)
                    )}
                </div>
            ) : (
                <>
                    <div className="grid gap-6 lg:grid-cols-2">
                        {active.map((house) => (
                            <HouseCard
                                key={house.id}
                                house={house}
                                variant={houses.indexOf(house)}
                                year={round.name}
                                href={hrefOf(house)}
                                actions={actions}
                            />
                        ))}
                    </div>
                    {archived.length > 0 ? (
                        <ArchivedHouses
                            houses={archived}
                            hrefOf={hrefOf}
                            actions={actions}
                        />
                    ) : null}
                </>
            )}
            {!manage && active.length > 0 ? (
                <Alert variant="info">
                    {houses.some((house) => house.can_edit_classes)
                        ? 'Schulhäuser und Schulleitungen pflegt die Administration. Sie bearbeiten die Klassen Ihres Schulhauses.'
                        : 'Schulhäuser und Schulleitungen pflegt die Administration. Ihnen ist noch kein Schulhaus zugeordnet. Bitte melden Sie sich bei der Administration.'}
                </Alert>
            ) : null}
            <Alert variant="info">
                {`Schulhäuser gelten für alle Einschulungen, Klassen nur für ${round.name}. Beides wird vorläufig von Hand erfasst und kommt später aus EduKSX-Connect.`}
            </Alert>

            {houseDialog !== null ? (
                <HouseDialog
                    house={houseDialog === 'new' ? null : houseDialog}
                    unplacedHeads={
                        houseDialog === 'new' && houses.length > 0
                            ? gaps?.heads
                            : undefined
                    }
                    onClose={() => setHouseDialog(null)}
                />
            ) : null}
            {colorOf !== null ? (
                <ColorDialog house={colorOf} onClose={() => setColorOf(null)} />
            ) : null}
            {headsOf !== null ? (
                <HeadsDialog
                    house={headsOf}
                    candidates={candidates}
                    onClose={() => setHeadsOf(null)}
                />
            ) : null}
            {sizing ? (
                <ClassSizesDialog
                    roundId={round.id}
                    lockVersion={round.lock_version}
                    divisions={sizeDivisions}
                    sizes={sizes}
                    onClose={() => setSizing(false)}
                />
            ) : null}
            {picture.value ? (
                <OwnPictureSheet
                    key={`bild-${picture.key}`}
                    base={`/verwaltung/sek-schulhaeuser/${picture.value.id}`}
                    imageUrl={picture.value.image_url}
                    texts={{
                        title: `Bild: ${picture.value.name}`,
                        description:
                            'Steht in der Übersicht der Schulhäuser. Ohne eigenes Bild erscheint eine Zeichnung in der Standortfarbe.',
                        format: 'am besten im Querformat',
                        reset: 'Zeichnung verwenden',
                        fallback:
                            'Danach erscheint die Zeichnung in der Standortfarbe.',
                    }}
                    previewClass={classic ? 'aspect-[16/7]' : 'aspect-[4/1]'}
                    open={picture.open}
                    onClose={picture.close}
                />
            ) : null}
            {classSheet.value ? (
                <ClassSheet
                    key={classSheet.key}
                    open={classSheet.open}
                    roundId={round.id}
                    house={classSheet.value.house}
                    sekClass={classSheet.value.sekClass}
                    divisions={divisions}
                    sizes={sizes}
                    hint={hint}
                    onClose={classSheet.close}
                />
            ) : null}
            <AlertDialog
                open={leaving !== null}
                onOpenChange={(next) => (next ? null : setLeaving(null))}
                title="Änderungen verwerfen?"
                description="Die Auswahl der Schulleitung ist noch nicht gespeichert."
                confirmLabel="Verwerfen"
                cancelLabel="Weiter bearbeiten"
                tone="destructive"
                onConfirm={() => {
                    dirty.current = false;
                    setDiscards((n) => n + 1);
                    leaving?.go();
                    setLeaving(null);
                }}
            />
            <AlertDialog
                open={removing !== null}
                onOpenChange={(next) => (next ? null : setRemoving(null))}
                title={
                    removing?.in_use
                        ? 'Schulhaus archivieren?'
                        : 'Schulhaus löschen?'
                }
                description={
                    removing?.in_use
                        ? `${removing.name} wird noch verwendet (Klassen, eingeteilte Kinder, Schulhausregeln oder Schullaufbahn) und deshalb archiviert: Es nimmt keine neuen Kinder auf, bestehende Einteilungen bleiben.`
                        : `${removing?.name ?? ''} wird endgültig gelöscht.`
                }
                confirmLabel={removing?.in_use ? 'Archivieren' : 'Löschen'}
                tone={removing?.in_use ? 'default' : 'destructive'}
                onConfirm={() => {
                    if (removing) {
                        router.delete(
                            `/verwaltung/sek-schulhaeuser/${removing.id}?lock_version=${removing.lock_version}`,
                            { preserveScroll: true },
                        );
                    }
                    setRemoving(null);
                }}
            />
            <AlertDialog
                open={deleting !== null}
                onOpenChange={(next) => (next ? null : setDeleting(null))}
                title="Klasse löschen?"
                description={`Die Klasse ${deleting?.name ?? ''} wird gelöscht.`}
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    if (deleting) {
                        router.delete(
                            `/verwaltung/sek-klassen/${deleting.id}?lock_version=${deleting.lock_version}`,
                            { preserveScroll: true },
                        );
                    }
                    setDeleting(null);
                }}
            />
            <AlertDialog
                open={copying}
                onOpenChange={(next) => (next ? null : setCopying(false))}
                title="Klassen übernehmen?"
                description={`Die Klassen aus «${previous?.name ?? ''}» werden in diese Einschulung übernommen, ohne Kinder und ohne Klassenlehrpersonen. Klassen, die es hier schon gibt, und Klassen archivierter Schulhäuser werden übersprungen.`}
                confirmLabel="Übernehmen"
                onConfirm={() => {
                    router.post(
                        `/verwaltung/einschulungen/${round.id}/sek-klassen/uebernehmen`,
                        {},
                        { preserveScroll: true },
                    );
                    setCopying(false);
                }}
            />
        </AdminLayout>
    );
}
