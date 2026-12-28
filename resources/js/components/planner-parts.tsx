import { usePage } from '@inertiajs/react';
import { Badge, Button, cn } from '@eduksx/ui';
import {
    CircleDashed,
    Gavel,
    GripVertical,
    Heart,
    Lightbulb,
    MoveRight,
    PencilLine,
} from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { CHECK_TONES } from '@/components/check-list';
import { SeatsBar } from '@/components/house-class-parts';
import { HouseLabel } from '@/components/house-label';
import { learners } from '@/lib/learners';
import { worstTone } from '@/lib/placement-check';
import type { Check } from '@/lib/placement-check';
import type { Learner } from '@/types/class-assignment';
import type { SharedProps } from '@/types/shared';

/**
 * Karte einer Person in der visuellen Einteilung (#756). Ankreuzen wählt sie aus (Tastatur, Touch), Ziehen verschiebt sie mit
 * allen ausgewählten. Abweichungen stehen als Text auf der Karte.
 */
export function LearnerCard({
    learner: s,
    issues,
    wishes,
    ruleHouse,
    selected,
    dragged,
    unsaved,
    onSelect,
    onDragStart,
    onDragEnd,
}: {
    learner: Learner;
    /** nur Hinweise und Konflikte */
    issues: Check[];
    /** Anzahl Wünsche, die zählen */
    wishes: number;
    /** Schulhaus nach der Regel, nur für nicht Eingeteilte */
    ruleHouse: string | null;
    selected: boolean;
    dragged: boolean;
    unsaved: boolean;
    onSelect: (on: boolean) => void;
    onDragStart: () => void;
    onDragEnd: () => void;
}) {
    const tone = worstTone(issues);

    return (
        <li
            draggable={s.eligible}
            onDragStart={(e) => {
                e.dataTransfer.effectAllowed = 'move';
                // Firefox verlangt einen Inhalt; ohne Personenangabe, falls ausserhalb losgelassen wird
                e.dataTransfer.setData('text/plain', 'Einteilung');
                onDragStart();
            }}
            onDragEnd={onDragEnd}
            className={cn(dragged && 'opacity-40')}
        >
            <label
                className={cn(
                    'relative flex gap-2 rounded-lg border bg-card px-2 py-1.5 text-sm text-card-foreground has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring',
                    s.eligible
                        ? 'cursor-grab hover:border-foreground active:cursor-grabbing'
                        : 'cursor-not-allowed',
                    selected
                        ? 'border-primary-mark ring-2 ring-primary-mark'
                        : 'border-border',
                )}
            >
                <input
                    type="checkbox"
                    className="sr-only"
                    checked={selected}
                    disabled={!s.eligible}
                    onChange={(e) => onSelect(e.target.checked)}
                />
                <GripVertical
                    className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                    aria-hidden
                />
                <span className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span className="flex items-start gap-2">
                        <span className="mr-auto min-w-0 font-semibold wrap-anywhere">
                            {`${s.family_name} ${s.given_name}`}
                        </span>
                        {s.division ? (
                            <Badge variant="secondary">
                                <span className="sr-only">Abteilung </span>
                                {s.division}
                            </Badge>
                        ) : null}
                    </span>
                    {wishes > 0 || s.proceeding.open !== null || unsaved ? (
                        <span className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-muted-foreground">
                            {wishes > 0 ? (
                                <span className="inline-flex items-center gap-1">
                                    <Heart className="size-3.5" aria-hidden />
                                    {wishes === 1
                                        ? '1 Wunsch'
                                        : `${wishes} Wünsche`}
                                </span>
                            ) : null}
                            {s.proceeding.open !== null &&
                            !issues.some((c) => c.key === 'proceeding') ? (
                                <span className="inline-flex items-center gap-1">
                                    <Gavel className="size-3.5" aria-hidden />
                                    Verfahren offen
                                </span>
                            ) : null}
                            {unsaved ? (
                                <span className="inline-flex items-center gap-1 font-medium text-link">
                                    <PencilLine
                                        className="size-3.5"
                                        aria-hidden
                                    />
                                    verschoben
                                </span>
                            ) : null}
                        </span>
                    ) : null}
                    {ruleHouse ? (
                        <span className="flex items-start gap-1.5 text-muted-foreground *:last:min-w-0">
                            <span className="sr-only">Regel:</span>
                            <Lightbulb
                                className="mt-0.5 size-3.5 shrink-0"
                                aria-hidden
                            />
                            <HouseLabel name={ruleHouse} />
                        </span>
                    ) : null}
                    {s.eligible ? null : (
                        <span>keine massgebende Zuteilung</span>
                    )}
                    {tone
                        ? issues.map((c) => {
                              const { icon: Icon, text } = CHECK_TONES[c.tone];

                              return (
                                  <span
                                      key={c.key}
                                      className="flex items-start gap-1.5"
                                  >
                                      <Icon
                                          className={cn(
                                              'mt-0.5 size-3.5 shrink-0',
                                              text,
                                          )}
                                          aria-hidden
                                      />
                                      <span className="min-w-0 wrap-anywhere">
                                          <span className="font-semibold">
                                              {c.label}:
                                          </span>{' '}
                                          {c.text}
                                      </span>
                                  </span>
                              );
                          })
                        : null}
                </span>
            </label>
        </li>
    );
}

/** Spalte: Klasse, «Klasse offen» eines Schulhauses oder «Nicht eingeteilt». Zeigt beim Ziehen und Auswählen ihr Urteil. */
export function PlannerColumn({
    headingId: id,
    title,
    hint,
    houseId,
    count,
    shown,
    elsewhere = null,
    seats,
    verdict,
    target,
    canDrop,
    over,
    onOver,
    onDrop,
    onMoveHere,
    className,
    children,
}: {
    headingId: string;
    title: string;
    hint: string;
    /** für die Standortfarbe des Balkens */
    houseId: string | null;
    count: number;
    /** davon angezeigt (Filter) */
    shown: number;
    /** Spalte eines anderen Schulhauses: nur Gesamtzahl und eigene Verschiebungen (#439) */
    elsewhere?: number | null;
    /** undefined = Spalte ohne Plätze */
    seats?: number | null;
    /** Urteil für die gezogenen bzw. ausgewählten Lernenden; null = nichts gewählt */
    verdict: Check[] | null;
    /** Name des Ziels für Bildschirmleser */
    target: string;
    canDrop: boolean;
    /** Karte schwebt über der Spalte */
    over: boolean;
    onOver: (over: boolean) => void;
    onDrop: () => void;
    /** ausgewählte Lernende hierher verschieben; fehlt ohne Auswahl */
    onMoveHere?: () => void;
    className?: string;
    children: ReactNode;
}) {
    const { secondaryHouses } = usePage<SharedProps>().props;
    const tone = verdict ? (worstTone(verdict) ?? 'ok') : null;
    const look = tone ? CHECK_TONES[tone] : null;
    const neutral = verdict !== null && verdict.length === 0;
    const Icon = neutral ? CircleDashed : look?.icon;
    const label = neutral ? 'Ohne Prüfung' : look?.label;

    return (
        <section
            aria-labelledby={id}
            onDragOver={(e) => {
                if (canDrop) {
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'move';
                    if (!over) {
                        onOver(true);
                    }
                }
            }}
            onDragLeave={(e) => {
                if (!e.currentTarget.contains(e.relatedTarget as Node | null)) {
                    onOver(false);
                }
            }}
            onDrop={(e) => {
                e.preventDefault();
                if (canDrop) {
                    onDrop();
                }
            }}
            className={cn(
                'flex min-w-0 flex-col gap-2 rounded-xl border-2 bg-muted/40 p-2',
                canDrop && look && !neutral ? look.box : 'border-border',
                over && 'ring-3 ring-ring',
                className,
            )}
        >
            <header className="flex flex-col gap-1.5 px-1 pt-1 text-foreground">
                <div className="flex items-baseline gap-2">
                    <h3
                        id={id}
                        tabIndex={-1}
                        className="font-title text-lg font-bold outline-none focus-visible:underline"
                    >
                        {title}
                    </h3>
                    <span className="mr-auto text-sm">{hint}</span>
                    <span className="font-semibold tabular-nums">
                        {seats === undefined || seats === null
                            ? count
                            : `${count}/${seats}`}
                        <span className="sr-only">
                            {seats ? ' Plätze belegt' : ' Lernende'}
                        </span>
                    </span>
                </div>
                {/* Plätze, beim Ziehen oder Auswählen an gleicher Stelle das Urteil: feste Höhe, damit nichts springt */}
                <div className="flex min-h-9 items-center *:w-full">
                    {onMoveHere ? (
                        <Button
                            variant="outline"
                            size="sm"
                            className="w-full"
                            aria-label={`Auswahl verschieben nach ${target}${label ? `, ${label}` : ''}`}
                            onClick={onMoveHere}
                        >
                            {Icon ? (
                                <Icon
                                    className={cn(
                                        'size-4',
                                        !neutral && look?.text,
                                    )}
                                    aria-hidden
                                />
                            ) : null}
                            {neutral ? 'Hierher' : `${label} · Hierher`}
                            <MoveRight className="size-4" aria-hidden />
                        </Button>
                    ) : verdict && Icon ? (
                        <span className="flex items-center gap-1.5 text-sm font-semibold">
                            <Icon
                                className={cn('size-4', !neutral && look?.text)}
                                aria-hidden
                            />
                            {label}
                        </span>
                    ) : seats === undefined ? null : (
                        <SeatsBar
                            assigned={count}
                            seats={seats}
                            color={
                                secondaryHouses?.find((h) => h.id === houseId)
                                    ?.color ?? 'teal'
                            }
                        />
                    )}
                </div>
            </header>
            <ul className="flex max-h-112 min-h-24 flex-col gap-1.5 overflow-y-auto p-1">
                {children}
            </ul>
            {elsewhere !== null ? (
                <p className="px-1 text-sm text-foreground">
                    Lernende dieses Schulhauses sieht dessen Schulleitung, hier
                    steht nur die Gesamtzahl.
                </p>
            ) : null}
            {shown < count - (elsewhere ?? 0) ? (
                <p className="px-1 text-sm text-foreground">
                    {`${learners(count - (elsewhere ?? 0) - shown)} durch Filter ausgeblendet`}
                </p>
            ) : null}
        </section>
    );
}
