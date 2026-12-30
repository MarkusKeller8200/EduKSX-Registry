import { Link } from '@inertiajs/react';
import { buttonClasses } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { ArrowRight } from '@eduksx/ui/lucide';
import { TextLink } from '@/components/text-link';
import { deadlineText } from '@/lib/workflow';
import type { AllocationTask } from '@/types/allocation';
import { formatDate } from '@/types/shared';

/** Frist mit Abstand («09.04.2027, in 12 Tagen»); abgeschlossen nur das Datum */
export function taskDeadline(task: AllocationTask): string {
    if (task.deadline === null) {
        return 'Keine Frist';
    }

    return task.status === 'done'
        ? formatDate(task.deadline)
        : `${formatDate(task.deadline)}, ${deadlineText(task.deadline)}`;
}

/** Zusatz zur Aufgabe «Übertrittsgespräche führen» (#198): nur die Anzahl */
export const plannedTalksText = (count: number): string =>
    count === 1 ? '1 Gespräch geplant' : `${count} Gespräche geplant`;

/** Einzelheiten einer Aufgabe (#758): Grund, genauer Stand, Hinweis und alle Seiten dazu. */
export function TaskDetails({
    task,
    roundId,
    plannedTalks,
}: {
    task: AllocationTask;
    roundId: string;
    plannedTalks: number | null;
}) {
    const facts = [
        ['Grund', task.reason],
        ['Stand', task.progress],
        [
            'Gespräche',
            task.key === 'parent_conversations' && plannedTalks !== null
                ? plannedTalksText(plannedTalks)
                : null,
        ],
        ['Frist', taskDeadline(task)],
        ['Hinweis', task.note],
    ].filter((fact): fact is [string, string] => fact[1] !== null);

    return (
        <div className="flex flex-col items-start gap-4">
            <dl className="grid grid-cols-[max-content_1fr] gap-x-6 gap-y-1 text-sm">
                {facts.map(([label, text]) => (
                    <div key={label} className="contents">
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="wrap-anywhere">{text}</dd>
                    </div>
                ))}
            </dl>
            <div className="flex flex-wrap items-center gap-x-5 gap-y-2">
                {task.links.length > 0 ? (
                    <TaskLinks task={task} />
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Für diese Aufgabe steht Ihnen zurzeit keine Seite offen.
                    </p>
                )}
                <TextLink
                    href={`/verwaltung/einschulungen/${roundId}/ablauf?schritt=${task.key}`}
                >
                    Schritt {task.number} im Ablauf
                </TextLink>
            </div>
        </div>
    );
}

/** Knöpfe zu den Seiten der Aufgabe; der erste ist der Hauptknopf, wo `primary` gesetzt ist. */
export function TaskLinks({
    task,
    primary = false,
}: {
    task: AllocationTask;
    primary?: boolean;
}) {
    return (
        <ButtonRow className="sm:w-fit">
            {task.links.map((link, index) => (
                <Link
                    key={link.href}
                    href={link.href}
                    className={buttonClasses({
                        variant: primary && index === 0 ? 'default' : 'outline',
                    })}
                >
                    {link.label}
                    <ArrowRight className="size-4" aria-hidden />
                </Link>
            ))}
        </ButtonRow>
    );
}
