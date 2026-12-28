import { normalizeSearch } from '@eduksx/ui';
import type { PreviewedMail } from '@/components/mail-preview';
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

/** Datum und Zeit wie in den E-Mails; leer = noch offen */
export const talkLabel = (date: string | null, time: string | null): string =>
    date
        ? `${new Date(`${date}T12:00:00`).toLocaleDateString('de-CH', { weekday: 'long' })}, ${formatDate(date)}${time ? `, ${time} Uhr` : ''}`
        : '';

/** Mitteilungen zum Zweitgespräch für die Vorschau (#837); ohne Kind nur mit Beispielangaben */
export function noticeMails(row: TalkCase | null): PreviewedMail[] {
    const values =
        row?.plan == null
            ? undefined
            : {
                  klasse: row.class,
                  schulhaus: row.school,
                  lehrperson_sek: row.plan.secondary_teacher_name,
                  termin: talkLabel(row.plan.date, row.plan.time),
                  ort: row.plan.place ?? '',
                  geaendert: row.plan.notified_at ? 'ja' : '',
              };
    const mail = (variant: string, label: string): PreviewedMail => ({
        template: 'zweites-gespraech',
        variant,
        label,
        values,
    });

    return [
        mail('class_teacher', 'An die Klassenlehrperson'),
        mail('secondary', 'An die Lehrperson der Sekundarschule'),
        ...(row === null || row.primary_heads.some((h) => h.reachable)
            ? [mail('primary_head', 'An die Schulleitung Primar')]
            : []),
    ];
}

/** Einladung der Eltern zum Zweitgespräch für die Vorschau (#837) */
export const invitationMail = (row: TalkCase): PreviewedMail => ({
    template: 'zweitgespraech-eltern',
    values: row.plan?.date
        ? {
              termin: `${formatDate(row.plan.date)}${row.plan.time ? `, ${row.plan.time} Uhr` : ''}`,
              ort: row.plan.place ?? '',
          }
        : undefined,
});
