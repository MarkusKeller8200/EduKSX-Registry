import { Button, cn } from '@eduksx/ui';
import { Pencil, Plus, School, UserRound } from '@eduksx/ui/lucide';
import { useId } from 'react';
import { Link } from '@inertiajs/react';
import { ButtonRow } from '@/components/button-row';
import {
    SeatsBar,
    SourceBadge,
    headName,
} from '@/components/house-class-parts';
import { DesksPicture, HousePicture } from '@/components/house-picture';
import { ActionMenu, menuItem } from '@/components/school-card';
import { TextButton } from '@/components/text-button';
import { FOCUS_RING } from '@/lib/focus';
import { houseMark } from '@/lib/house-colors';
import {
    type House,
    type SekClass,
    classCount,
    houseSeats,
    withoutClass,
} from '@/lib/house-seats';
import { kinder } from '@/lib/kinder';

export type HouseActions = {
    /** Schulhäuser und Schulleitungen pflegen: nur die Verwaltung (#439) */
    manage: boolean;
    rename: (house: House) => void;
    color: (house: House) => void;
    /** eigenes Bild wählen, ersetzen oder entfernen (#720) */
    picture: (house: House) => void;
    /** ohne Klassen löschen, mit Klassen archivieren */
    remove: (house: House) => void;
    restore: (house: House) => void;
    heads: (house: House) => void;
    addClass: (house: House) => void;
    editClass: (house: House, sekClass: SekClass) => void;
    deleteClass: (sekClass: SekClass) => void;
};

export function HouseMenu({
    house,
    actions,
}: {
    house: House;
    actions: HouseActions;
}) {
    if (!actions.manage) {
        return null;
    }

    return (
        <ActionMenu
            label={`Aktionen für ${house.name}`}
            items={
                house.archived
                    ? [
                          menuItem('restore', 'Wieder aktivieren', null, () =>
                              actions.restore(house),
                          ),
                      ]
                    : [
                          menuItem('rename', 'Umbenennen …', null, () =>
                              actions.rename(house),
                          ),
                          menuItem('color', 'Farbe ändern …', null, () =>
                              actions.color(house),
                          ),
                          menuItem('picture', 'Bild …', null, () =>
                              actions.picture(house),
                          ),
                          menuItem(
                              'remove',
                              house.in_use ? 'Archivieren …' : 'Löschen …',
                              null,
                              () => actions.remove(house),
                              !house.in_use,
                          ),
                      ]
            }
        />
    );
}

/** «3 Klassen · 57 Kinder eingeteilt», dazu Kinder noch ohne Klasse */
export function HouseCounts({ house }: { house: House }) {
    const open = withoutClass(house);

    return (
        <p className="text-sm text-muted-foreground">
            {[
                classCount(house.classes.length),
                `${kinder(house.assigned)} eingeteilt`,
                ...(open > 0 ? [`davon ${open} noch ohne Klasse`] : []),
            ].join(' · ')}
        </p>
    );
}

/** Karte eines Schulhauses in der Standortübersicht (#710) */
export function HouseCard({
    house,
    variant,
    year,
    href,
    actions,
}: {
    house: House;
    variant: number;
    /** Name der Einschulung */
    year: string;
    href: string;
    actions: HouseActions;
}) {
    const id = useId();
    const seats = houseSeats(house);

    return (
        <article
            aria-labelledby={id}
            className="flex flex-col rounded-xl border border-border bg-card text-card-foreground shadow-card"
        >
            {house.image_url !== null ? (
                <img
                    src={house.image_url}
                    alt={`Schulhaus ${house.name.replace(/^Schulhaus\s+/, '')}`}
                    className="h-36 w-full rounded-t-xl object-cover"
                />
            ) : (
                <HousePicture
                    color={house.color}
                    variant={variant}
                    className="h-36 w-full rounded-t-xl"
                />
            )}
            <div className="flex flex-1 flex-col px-4 pb-4 sm:px-6 sm:pb-6">
                <div className="flex items-center gap-4 py-4">
                    <School
                        className="size-10 shrink-0"
                        strokeWidth={1.5}
                        style={{ color: houseMark(house.color) }}
                        aria-hidden
                    />
                    <div className="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1">
                        <h2
                            id={id}
                            className="font-title text-xl font-bold wrap-anywhere"
                        >
                            <Link
                                id={`schulhaus-${house.id}`}
                                href={href}
                                className={cn(
                                    'rounded-sm hover:underline',
                                    FOCUS_RING,
                                )}
                            >
                                {house.name}
                            </Link>
                        </h2>
                        <SourceBadge source={house.source} />
                    </div>
                    <HouseMenu house={house} actions={actions} />
                </div>
                <div className="flex min-h-16 items-center gap-4 border-y border-border py-3">
                    <UserRound
                        className="size-6 shrink-0"
                        style={{ color: houseMark(house.color) }}
                        aria-hidden
                    />
                    <div className="min-w-0 flex-1">
                        <p className="text-sm text-muted-foreground">
                            Schulleitung
                        </p>
                        <p
                            className={cn(
                                'font-medium wrap-anywhere',
                                house.heads.length === 0 &&
                                    'text-value-amber-foreground',
                            )}
                        >
                            {house.heads.length === 0
                                ? 'Noch nicht festgelegt'
                                : house.heads.map(headName).join(', ')}
                        </p>
                    </div>
                    {actions.manage ? (
                        <TextButton
                            icon={<Pencil aria-hidden />}
                            aria-label={`Schulleitung ${house.heads.length === 0 ? 'zuweisen' : 'ändern'}, ${house.name}`}
                            onClick={() => actions.heads(house)}
                        >
                            {house.heads.length === 0 ? 'Zuweisen' : 'Ändern'}
                        </TextButton>
                    ) : null}
                </div>
                <div className="flex flex-1 flex-col gap-4 pt-4">
                    <div>
                        <h3 className="font-semibold">{`Sek-Klassen, ${year}`}</h3>
                        {house.classes.length > 0 ? (
                            <HouseCounts house={house} />
                        ) : null}
                    </div>
                    {house.classes.length === 0 ? (
                        <div className="flex flex-1 flex-col items-center justify-center gap-2 text-center text-muted-foreground">
                            <DesksPicture color={house.color} />
                            <p>
                                {house.assigned > 0
                                    ? `Noch keine Klasse erfasst, ${kinder(house.assigned)} eingeteilt`
                                    : 'Noch keine Klasse erfasst'}
                            </p>
                        </div>
                    ) : (
                        <>
                            <ul className="flex flex-col divide-y divide-border">
                                {house.classes.map((c) => (
                                    <li
                                        key={c.id}
                                        className="grid grid-cols-[4rem_5rem_minmax(0,1fr)] items-center gap-3 py-2"
                                    >
                                        <span className="font-semibold wrap-anywhere">
                                            <span className="sr-only">
                                                Klasse{' '}
                                            </span>
                                            {c.name}
                                        </span>
                                        <span className="text-sm tabular-nums">
                                            {c.seats === null
                                                ? kinder(c.assigned)
                                                : `${c.assigned} von ${c.seats}`}
                                        </span>
                                        <SeatsBar
                                            assigned={c.assigned}
                                            seats={c.seats}
                                            color={house.color}
                                        />
                                    </li>
                                ))}
                            </ul>
                            <p className="mt-auto text-sm">
                                {seats === null
                                    ? 'Plätze im Schulhaus: noch nicht bei jeder Klasse bekannt'
                                    : `Plätze im Schulhaus: ${seats}, belegt ${house.assigned}`}
                            </p>
                        </>
                    )}
                    {house.can_edit_classes ? (
                        <ButtonRow className="mx-auto w-full sm:w-fit">
                            <Button
                                variant={
                                    house.classes.length === 0
                                        ? 'default'
                                        : 'outline'
                                }
                                aria-label={`Klasse hinzufügen, ${house.name}`}
                                onClick={() => actions.addClass(house)}
                            >
                                <Plus aria-hidden />
                                Klasse hinzufügen
                            </Button>
                        </ButtonRow>
                    ) : null}
                </div>
            </div>
        </article>
    );
}

/** Archivierte Schulhäuser: nehmen keine neuen Kinder auf, bestehende Einteilungen bleiben. */
export function ArchivedHouses({
    houses,
    hrefOf,
    actions,
}: {
    houses: House[];
    hrefOf: (house: House) => string;
    actions: HouseActions;
}) {
    const id = useId();

    return (
        <section
            aria-labelledby={id}
            className="rounded-xl border border-border bg-card px-4 text-card-foreground shadow-card sm:px-6"
        >
            <h2 id={id} className="border-b border-border py-4 font-semibold">
                Archivierte Schulhäuser
            </h2>
            <ul className="divide-y divide-border">
                {houses.map((house) => (
                    <li
                        key={house.id}
                        className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3"
                    >
                        <div className="min-w-0 flex-1">
                            <Link
                                href={hrefOf(house)}
                                className={cn(
                                    'rounded-sm font-medium wrap-anywhere hover:underline',
                                    FOCUS_RING,
                                )}
                            >
                                {house.name}
                            </Link>
                            <HouseCounts house={house} />
                        </div>
                        {actions.manage ? (
                            <Button
                                variant="outline"
                                aria-label={`Schulhaus ${house.name} wieder aktivieren`}
                                onClick={() => actions.restore(house)}
                            >
                                Wieder aktivieren
                            </Button>
                        ) : null}
                    </li>
                ))}
            </ul>
        </section>
    );
}
