import { router } from '@inertiajs/react';
import { Avatar, Button, MoreMenu, SearchField, cn } from '@eduksx/ui';
import {
    CircleCheck,
    Layers,
    Mail,
    Pencil,
    Plus,
    Trash2,
    TriangleAlert,
    UserRound,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { ButtonRow } from '@/components/button-row';
import {
    WishDetail,
    WishReasonText,
    editLabel,
} from '@/components/placement-wishes';
import {
    OutcomeBadge,
    WishFulfilment,
    WishKindIcon,
    WishRelations,
    WishStateBadge,
} from '@/components/wish-parts';
import { FOCUS_RING } from '@/lib/focus';
import { wishState } from '@/lib/wish-check';
import type { Placed, WishEntry, WishList, WishView } from '@/types/wishes';
import { formatDate } from '@/types/shared';

/** Überschrift der Liste; erhält den Fokus, wenn die Karte daneben schliesst */
export const WISHES_HEADING = 'wuensche-titel';

const VIEWS: { id: WishView; label: string; icon: LucideIcon }[] = [
    { id: 'offen', label: 'Offen', icon: Mail },
    { id: 'alle', label: 'Alle', icon: Layers },
    { id: 'widersprueche', label: 'Widersprüche', icon: TriangleAlert },
];

/** Wünsche der Eltern als Karten (#704), im Stil «Campus» */
export function WishCards({
    list,
    creating,
}: {
    list: WishList;
    /** Karte «Wunsch erfassen» ist offen */
    creating: boolean;
}) {
    const { wishes, shown, assignment } = list;

    return (
        <section
            aria-labelledby={WISHES_HEADING}
            className="flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-6"
        >
            <div className="flex min-h-10 flex-wrap items-center justify-between gap-3">
                <h2
                    id={WISHES_HEADING}
                    tabIndex={-1}
                    className={cn(
                        'scroll-mt-20 rounded-sm font-title text-2xl font-bold',
                        FOCUS_RING,
                    )}
                >
                    Wünsche der Eltern
                </h2>
                {creating ? null : (
                    <Button onClick={list.create}>
                        <Plus className="size-4" aria-hidden />
                        Wunsch erfassen
                    </Button>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-3 border-b border-border pb-4">
                <div
                    role="group"
                    aria-label="Wünsche anzeigen"
                    className="flex flex-wrap gap-1"
                >
                    {VIEWS.filter(
                        ({ id }) =>
                            id !== 'widersprueche' ||
                            list.counts[id] > 0 ||
                            list.view === id,
                    ).map(({ id, label, icon: Icon }) => (
                        <button
                            key={id}
                            type="button"
                            aria-pressed={list.view === id}
                            onClick={() => list.setView(id)}
                            className={cn(
                                'inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 font-semibold',
                                FOCUS_RING,
                                list.view === id
                                    ? 'border-value-emerald-border bg-value-emerald-soft text-value-emerald-foreground'
                                    : 'border-transparent hover:bg-muted',
                            )}
                        >
                            <Icon className="size-5" aria-hidden />
                            {label}
                            <span className="tabular-nums">
                                {list.counts[id]}
                            </span>
                        </button>
                    ))}
                </div>
                <div className="min-w-44 flex-1">
                    <SearchField
                        aria-label="Kind suchen"
                        placeholder="Kind suchen"
                        value={list.search}
                        onValueChange={list.setSearch}
                    />
                </div>
            </div>
            {assignment !== null ? (
                <WishFulfilment
                    wishes={wishes.filter((w) => w.placeable)}
                    placeOf={(id) => assignment[id]}
                    className="rounded-lg border border-border bg-muted/60 p-4"
                />
            ) : null}
            <p role="status" className="sr-only">
                {shown.length === 1
                    ? '1 Wunsch angezeigt'
                    : `${shown.length} Wünsche angezeigt`}
            </p>
            {shown.length === 0 ? (
                <p className="py-6 text-center">{emptyText(list)}</p>
            ) : (
                <ul className="flex flex-col gap-4">
                    {shown.map((wish) => (
                        <li key={wish.id}>
                            <WishCard
                                wish={wish}
                                list={list}
                                assignment={assignment}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

export function emptyText({ wishes, search, view }: WishList): string {
    if (wishes.length === 0) {
        return 'Noch keine Wünsche erfasst.';
    }
    if (search.trim() !== '') {
        return 'Kein Wunsch zu dieser Suche.';
    }

    return view === 'widersprueche'
        ? 'Keine widersprüchlichen Wünsche.'
        : 'Keine offenen Wünsche.';
}

function WishCard({
    wish,
    list,
    assignment,
}: {
    wish: WishEntry;
    list: WishList;
    assignment: Record<string, Placed> | null;
}) {
    const label = `Wunsch «${wish.kind_label}» für ${wish.student}`;
    const placed = assignment?.[wish.student_id];

    return (
        <article
            aria-label={label}
            className="flex flex-col gap-4 rounded-xl border border-border p-4"
        >
            <div className="flex items-center gap-3">
                <Avatar name={wish.student} size="lg" colored />
                <div className="min-w-0 flex-1">
                    <h3 className="text-lg font-semibold wrap-anywhere">
                        {wish.student}
                    </h3>
                    <p className="text-sm">Klasse {wish.class}</p>
                </div>
                <OutcomeBadge
                    outcome={wish.outcome}
                    label={wish.outcome_label}
                />
                <MoreMenu
                    label={`Weitere Aktionen, ${label}`}
                    align="end"
                    items={[
                        {
                            id: 'kind',
                            label: 'Zum Kind',
                            icon: <UserRound />,
                            onSelect: () =>
                                router.visit(
                                    `/verwaltung/kinder/${wish.student_id}`,
                                ),
                        },
                        {
                            id: 'loeschen',
                            label: 'Löschen …',
                            icon: <Trash2 />,
                            destructive: true,
                            onSelect: () => list.remove(wish),
                        },
                    ]}
                />
            </div>
            <div className="flex items-center gap-4 rounded-lg bg-info-soft px-4 py-3 text-foreground">
                <WishKindIcon
                    kind={wish.kind}
                    className="size-7 shrink-0 text-primary-mark"
                />
                <div className="min-w-0">
                    <p className="text-sm">{wish.kind_label}</p>
                    <p className="font-semibold wrap-anywhere whitespace-pre-wrap">
                        <WishDetail wish={wish} />
                    </p>
                </div>
            </div>
            <WishRelations relations={wish.relations} />
            <dl className="divide-y divide-border border-y border-border text-sm *:grid *:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] *:items-center *:gap-3 *:py-2">
                <div>
                    <dt>Eingegangen am</dt>
                    <dd>{formatDate(wish.received_on)}</dd>
                </div>
                <div>
                    <dt>Herkunft</dt>
                    <dd>{wish.source_label}</dd>
                </div>
                {wish.reason_label ? (
                    <div>
                        <dt>Grund der Eltern</dt>
                        <dd>
                            <WishReasonText wish={wish} />
                        </dd>
                    </div>
                ) : null}
                {wish.outcome_reason ? (
                    <div>
                        <dt>Grund des Ergebnisses</dt>
                        <dd className="wrap-anywhere whitespace-pre-wrap">
                            {wish.outcome_reason}
                        </dd>
                    </div>
                ) : null}
                {assignment !== null ? (
                    <div>
                        <dt>Nach der Einteilung</dt>
                        <dd className="flex flex-wrap items-center gap-2">
                            <WishStateBadge
                                state={wishState(wish, (id) => assignment[id])}
                            />
                            {placed?.label ?? 'nicht eingeteilt'}
                        </dd>
                    </div>
                ) : null}
            </dl>
            <ButtonRow className="ml-auto max-sm:w-full">
                {wish.editable ? (
                    <Button
                        variant={list.sensitive ? 'ghost' : 'outline'}
                        aria-label={`${editLabel(wish)}, ${label}`}
                        onClick={() => list.edit(wish)}
                    >
                        <Pencil className="size-4" aria-hidden />
                        {editLabel(wish)}
                    </Button>
                ) : null}
                {list.sensitive ? (
                    <Button
                        variant="outline"
                        aria-label={`Ergebnis setzen, ${label}`}
                        onClick={() => list.decide(wish)}
                    >
                        <CircleCheck className="size-4" aria-hidden />
                        Ergebnis setzen
                    </Button>
                ) : null}
            </ButtonRow>
        </article>
    );
}
