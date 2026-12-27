import { normalizeSearch } from '@eduksx/ui';
import type { TalkCase, TalkPlan } from '@/types/second-talk';
import { formatDate } from '@/types/shared';

export function matchesName(name: string, search: string): boolean {
    const normalized = normalizeSearch(name);

    return normalizeSearch(search)
        .split(' ')
        .filter(Boolean)
        .every((word) => normalized.includes(word));
}

export function divisionText(row: TalkCase): string {
    if (!row.division) {
        return '–';
    }

    return row.parent_division
        ? `Antrag ${row.division}, Wunsch Eltern ${row.parent_division}`
        : `Antrag ${row.division}`;
}

export function noticeText(row: TalkCase): string {
    if (row.cancelled) {
        return 'Entfällt';
    }
    if (!row.plan?.notified_at) {
        return 'Nicht gesendet';
    }
    const sent = `Gesendet am ${formatDate(row.plan.notified_at)}`;

    return row.plan.changed_since_notice ? `${sent}, seither geändert` : sent;
}

/** Schulleitung Primar als Empfängerin der Mitteilung; sagt, warum allenfalls nichts dorthin geht (#703) */
export function primaryHeadText({ primary_heads }: TalkCase): string {
    return (
        primary_heads
            .map(({ name, reachable }) =>
                reachable
                    ? name
                    : `${name} (keine Mitteilung: Adresse nicht aus einer Domain der Schulgemeinde)`,
            )
            .join(', ') || 'Beim Schulhaus nicht erfasst, keine Mitteilung'
    );
}

export function appointmentText(plan: TalkPlan | null): string {
    if (!plan) {
        return 'Noch offen';
    }
    const when = plan.date
        ? `${formatDate(plan.date)}${plan.time ? `, ${plan.time} Uhr` : ''}`
        : 'Noch offen';
    const by = plan.scheduled_by_teacher
        ? ' (von der Klassenlehrperson eingetragen)'
        : '';

    return `${when}${plan.place ? `, ${plan.place}` : ''}${by}`;
}
