import { router } from '@inertiajs/react';
import { Alert, Button, Card, Checkbox, Dialog } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { Copy, Sparkles, Square } from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { assignmentPath } from '@/components/assignment-parts';
import { CheckList } from '@/components/check-list';
import { planChanges, variantName } from '@/lib/assignment-variants';
import type { Plan, PlanChange } from '@/lib/assignment-variants';
import { learners } from '@/lib/learners';
import {
    NO_PLACE,
    fullName,
    lostWishes,
    openProceedings,
    placeName,
    placementChecks,
} from '@/lib/placement-check';
import type { AssignmentIndex } from '@/lib/placement-check';
import type { Learner, Variant } from '@/types/class-assignment';

const CREATE: {
    origin: Variant['origin'];
    title: string;
    text: string;
    icon: LucideIcon;
    action: string;
}[] = [
    {
        origin: 'suggestion',
        title: 'Automatischer Vorschlag',
        text: 'Verteilt alle, die noch keine Klasse haben. Bestehende Einteilungen bleiben.',
        icon: Sparkles,
        action: 'Vorschlag erstellen',
    },
    {
        origin: 'current',
        title: 'Kopie der Einteilung',
        text: 'Beginnt mit der aktuellen Einteilung, um etwas auszuprobieren.',
        icon: Copy,
        action: 'Kopie anlegen',
    },
    {
        origin: 'empty',
        title: 'Leer beginnen',
        text: 'Alle Lernenden sind noch nicht eingeteilt.',
        icon: Square,
        action: 'Leere Variante anlegen',
    },
];

/** Neue Variante anlegen (#757) und erklären, wie der Vorschlag rechnet (#742, Auflage 2059) */
export function CreateVariant({
    roundId,
    house,
    full,
}: {
    roundId: string;
    /** Schulhaus der Variante (#801); null = ganze Schule */
    house: { id: string | null; name: string } | null;
    /** schon fünf Varianten */
    full: boolean;
}) {
    const [creating, setCreating] = useState<string | null>(null);

    return (
        <Card className="flex flex-col gap-4 p-4 sm:p-5">
            <h2 className="font-title text-xl font-bold">
                {house
                    ? `Variante für ${house.name} anlegen`
                    : 'Variante anlegen'}
            </h2>
            {full ? (
                <p id="varianten-voll">
                    Es gibt schon fünf Varianten. Bitte zuerst eine löschen.
                </p>
            ) : null}
            <ul className="grid gap-3 md:grid-cols-3">
                {CREATE.map(({ origin, title, text, icon: Icon, action }) => (
                    <li
                        key={origin}
                        className="flex flex-col gap-3 rounded-lg border border-border p-4"
                    >
                        <h3 className="flex items-center gap-2 font-semibold">
                            <Icon
                                className="size-5 shrink-0 text-link"
                                aria-hidden
                            />
                            {title}
                        </h3>
                        <p className="flex-1 text-sm">{text}</p>
                        <Button
                            variant={
                                origin === 'suggestion' ? 'default' : 'outline'
                            }
                            disabled={full || creating !== null}
                            loading={creating === origin}
                            aria-describedby={
                                full ? 'varianten-voll' : undefined
                            }
                            onClick={() =>
                                router.post(
                                    `${assignmentPath(roundId)}/varianten`,
                                    { origin, house_id: house?.id ?? null },
                                    {
                                        onStart: () => setCreating(origin),
                                        onFinish: () => setCreating(null),
                                    },
                                )
                            }
                        >
                            {action}
                        </Button>
                    </li>
                ))}
            </ul>
            <details>
                <summary className="w-fit cursor-pointer font-medium">
                    So entsteht der automatische Vorschlag
                </summary>
                <div className="mt-2 flex max-w-4xl flex-col gap-2 text-sm">
                    <p>
                        Fest vorgegeben sind die Abteilung der Klasse, die
                        Plätze und bestehende Einteilungen. Danach zählt in
                        dieser Reihenfolge:
                    </p>
                    <ol className="list-decimal pl-5">
                        <li>Wer nicht zusammen sein soll, wird getrennt.</li>
                        <li>
                            Schulhauswunsch, den die Schule als «Berücksichtigt»
                            vermerkt hat.
                        </li>
                        <li>Schulhausregel der Primarschule.</li>
                        <li>
                            Übrige und noch offene Wünsche: Schulhaus, mit einer
                            Person, bei einer Lehrperson.
                        </li>
                        <li>Möglichst gleich grosse Klassen.</li>
                        <li>
                            Bei gleicher Grösse: Klassen mit Mädchen und Knaben
                            gemischt, soweit das Geschlecht erfasst ist.
                        </li>
                    </ol>
                    {house ? (
                        <p>
                            {`Verteilt wird nur in Klassen von ${house.name}, und nur, wer dort eingeteilt ist oder nach Schulhausregel oder berücksichtigtem Schulhauswunsch dorthin gehört. Alle anderen bleiben offen.`}
                        </p>
                    ) : null}
                    <p>
                        Bemerkungen, besondere Angaben und offene Verfahren
                        berücksichtigt der Vorschlag nicht. Passt keine Klasse,
                        bleibt die Person offen. Der Vorschlag ist nicht
                        zwingend die beste Lösung und bleibt ein Entwurf: Die
                        Schule prüft, ändert und entscheidet.
                    </p>
                </div>
            </details>
        </Card>
    );
}

const GROUPS = [
    { key: 'added', title: 'Neu eingeteilt' },
    { key: 'moved', title: 'Umgeteilt' },
    { key: 'removed', title: 'Nicht mehr eingeteilt' },
] as const;

/** Vor der Übernahme: je Person bisher → neu mit Abweichungen; verlangt eine ausdrückliche Bestätigung (Auflage 2058) */
export function AdoptDialog({
    plan,
    students,
    index,
    overbooked,
    onClose,
}: {
    plan: Plan;
    students: Learner[];
    index: AssignmentIndex;
    /** Klassen mit mehr Lernenden als Plätzen */
    overbooked: string[];
    onClose: () => void;
}) {
    const [confirmed, setConfirmed] = useState(false);
    const [saving, setSaving] = useState(false);
    const { variant } = plan;
    const changes = planChanges(plan, students);
    const untouched = students.filter((s) => !s.eligible);
    const dropped = variant?.dropped ?? [];
    const total = GROUPS.reduce((sum, { key }) => sum + changes[key].length, 0);
    const checksOf = ({ learner, to }: PlanChange) => {
        const checks =
            to.house_id === null
                ? openProceedings([learner])
                : placementChecks([learner.id], to, plan.placeOf, index).filter(
                      (c) => c.tone !== 'ok',
                  );
        // Verglichen wird mit der gültigen Einteilung; was schon als «nicht erfüllt» dasteht, nur einmal
        const lost = lostWishes(
            [learner.id],
            (id) => index.students.get(id),
            plan.placeOf,
            index,
        ).filter((l) => !checks.some((c) => c.key === l.key));

        return [...lost, ...checks];
    };
    const flagged = GROUPS.flatMap(({ key }) => changes[key]).filter(
        (c) => checksOf(c).length > 0,
    ).length;

    return (
        <Dialog
            open
            onOpenChange={(open) => (open || saving ? undefined : onClose())}
            size="lg"
            title={`${variant ? variantName(variant) : plan.title} verbindlich übernehmen?`}
            description={
                total === 0
                    ? 'Die Variante entspricht der aktuellen Einteilung. Es ändert sich nichts.'
                    : `Danach gilt genau diese Variante${variant?.house ? `, aber nur für ${variant.house.name}. Andere Schulhäuser ändern sich nicht` : ''}. ${changes.added.length} neu eingeteilt, ${changes.moved.length} umgeteilt, ${changes.removed.length} nicht mehr eingeteilt.`
            }
            footer={
                <ButtonRow className="sm:w-fit">
                    <Button
                        variant="outline"
                        disabled={saving}
                        onClick={onClose}
                    >
                        Abbrechen
                    </Button>
                    <Button
                        disabled={!confirmed || total === 0}
                        loading={saving}
                        onClick={() =>
                            router.post(
                                `/verwaltung/klassenvarianten/${variant?.id}/uebernehmen`,
                                {
                                    lock_version: variant?.lock_version,
                                    confirmed,
                                    eligible: students
                                        .filter((s) => s.eligible)
                                        .map((s) => s.id),
                                    versions: Object.fromEntries(
                                        students.map((s) => [
                                            s.id,
                                            s.lock_version,
                                        ]),
                                    ),
                                },
                                {
                                    onStart: () => setSaving(true),
                                    onFinish: () => setSaving(false),
                                    onError: onClose,
                                },
                            )
                        }
                    >
                        Verbindlich übernehmen
                    </Button>
                </ButtonRow>
            }
        >
            <div className="flex flex-col gap-4">
                {flagged > 0 ? (
                    <Alert variant="warning">
                        {`Bei ${flagged} ${flagged === 1 ? 'Person' : 'Personen'} gibt es einen Konflikt oder Hinweis. Er steht unten beim Namen.`}
                    </Alert>
                ) : null}
                {overbooked.length > 0 ? (
                    <Alert variant="warning">
                        {`Mehr Lernende als Plätze: ${overbooked.join('; ')}.`}
                    </Alert>
                ) : null}
                {dropped.length > 0 ? (
                    <p className="text-sm">
                        {`Nicht mehr einteilbar, weil die Zuteilung nicht mehr massgebend ist: ${dropped.map(fullName).join(', ')}. Die Übernahme lässt sie weg.`}
                    </p>
                ) : null}
                {untouched.length > 0 ? (
                    <p className="text-sm">
                        {`Ohne massgebende Zuteilung, die bisherige Einteilung bleibt unverändert: ${untouched.map(fullName).join(', ')}.`}
                    </p>
                ) : null}
                {GROUPS.filter(({ key }) => changes[key].length > 0).map(
                    ({ key, title }) => (
                        <section key={key} aria-label={title}>
                            <h3 className="font-semibold">
                                {`${title} (${changes[key].length})`}
                            </h3>
                            <ul className="divide-y divide-border">
                                {changes[key].map((change) => (
                                    <li
                                        key={change.learner.id}
                                        className="py-2"
                                    >
                                        <p className="wrap-anywhere">
                                            <span className="font-medium">
                                                {fullName(change.learner)}
                                            </span>
                                            {`: ${placeName(change.from, index)} → ${placeName(change.to, index)}`}
                                        </p>
                                        <CheckList checks={checksOf(change)} />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ),
                )}
                {total > 0 ? (
                    <Checkbox
                        label="Ich habe die Änderungen geprüft und übernehme diese Einteilung."
                        checked={confirmed}
                        onChange={(e) => setConfirmed(e.target.checked)}
                    />
                ) : null}
            </div>
        </Dialog>
    );
}

/** Wechsel in ein anderes Schulhaus: nur die Anzahl (Auflage 2469) */
export function LeftHouse({ variant }: { variant: Variant }) {
    return variant.left === 0 ? null : (
        <Alert variant="warning">
            {`${variantName(variant)}: ${learners(variant.left)} ${variant.left === 1 ? 'gehört' : 'gehören'} inzwischen zu einem anderen Schulhaus und ${variant.left === 1 ? 'ist' : 'sind'} nicht mehr in der Variante.`}
        </Alert>
    );
}

/** Namen hinter einer Zahl des Vergleichs */
export function DeviationList({
    title,
    items,
}: {
    title: string;
    items: { id: string; text: string }[];
}) {
    return items.length === 0 ? null : (
        <div>
            <h4 className="font-medium">{`${title} (${items.length})`}</h4>
            <ul className="list-disc pl-5">
                {items.map(({ id, text }) => (
                    <li key={id} className="wrap-anywhere">
                        {text}
                    </li>
                ))}
            </ul>
        </div>
    );
}

export const learnerAt = (
    learner: Learner,
    plan: Plan,
    index: AssignmentIndex,
): { id: string; text: string } => ({
    id: learner.id,
    text: `${fullName(learner)}: ${placeName(plan.placeOf(learner.id) ?? NO_PLACE, index)}`,
});
