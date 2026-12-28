import { router } from '@inertiajs/react';
import { AlertDialog } from '@eduksx/ui';
import { MailPreview } from '@/components/mail-preview';
import { formatDate } from '@/types/shared';

/** Anhörungstermin vor der Schulpflege (#203, U45); nur mit board_write und «Zuteilung lesen» vom Server. */
export type Hearing = {
    lock_version: number;
    date: string;
    time: string;
    place: string | null;
    school_head_name: string;
    school_head_email: string;
    secondary_teacher_name: string | null;
    secondary_teacher_email: string | null;
    notified_at: string | null;
    changed_since_notice: boolean;
};

export type HearingDefaults = {
    school_head_name: string;
    school_head_email: string;
    secondary_teacher_name: string;
    secondary_teacher_email: string;
};

export type HearingCase = {
    id: string;
    name: string;
    hearing?: Hearing | null;
    hearing_open?: boolean;
    hearing_defaults?: HearingDefaults | null;
    /** Termin nennt eine Schulleitung ausserhalb der Primarschule (#735) */
    hearing_wrong_head?: boolean;
    /** Angaben zum Kind, wie sie in der Einladung stehen */
    class?: string;
    mail_child?: string;
    mail_school?: string;
};

/** Termin als Text: «12.05.2027, 17:00 Uhr, Ort». */
export function hearingLabel(hearing: Hearing | null | undefined): string {
    if (!hearing) {
        return 'Kein Termin';
    }
    const when = `${formatDate(hearing.date)}, ${hearing.time} Uhr`;

    return hearing.place ? `${when}, ${hearing.place}` : when;
}

/** Stand der Einladung als Text (nicht nur Farbe). */
export function hearingNoticeState(
    hearing: Hearing | null | undefined,
): string {
    if (!hearing) {
        return '';
    }
    if (!hearing.notified_at) {
        return 'Noch nicht eingeladen';
    }
    const sent = `Eingeladen am ${formatDate(hearing.notified_at)}`;

    return hearing.changed_since_notice
        ? `${sent}, Termin seither geändert`
        : sent;
}

/** Rückfrage vor dem Senden der Einladung (ohne Link, nicht an die Eltern). */
export function HearingInviteDialog({
    row,
    onClose,
    onError,
}: {
    row: HearingCase | null;
    onClose: () => void;
    /** Meldung des Servers, wenn die Aktion nicht ging */
    onError?: (message: string) => void;
}) {
    const hearing = row?.hearing ?? null;
    const names = [hearing?.school_head_name, hearing?.secondary_teacher_name]
        .filter((n): n is string => Boolean(n))
        .join(' und ');

    return (
        <AlertDialog
            open={row !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title={
                hearing?.notified_at ? 'Erneut einladen?' : 'Einladung senden?'
            }
            description={`Eine E-Mail ohne Link mit dem Termin geht an ${names}. Das Kind erscheint darin nur mit Vornamen und Initiale. Die Eltern erhalten keine E-Mail.`}
            confirmLabel="Senden"
            onConfirm={() => {
                if (row) {
                    router.post(
                        `/verwaltung/kinder/${row.id}/anhoerung/einladung`,
                        {},
                        {
                            preserveScroll: true,
                            onError: (errors) =>
                                onError?.(Object.values(errors)[0] ?? ''),
                        },
                    );
                }
                onClose();
            }}
        >
            {hearing && row?.mail_child ? (
                <dl className="grid grid-cols-1 gap-x-6 gap-y-2 rounded-lg border border-border p-4 text-sm sm:grid-cols-[max-content_1fr] [&_dd]:wrap-anywhere [&_dt]:font-medium">
                    <dt>An</dt>
                    <dd>
                        {[
                            hearing.school_head_email,
                            hearing.secondary_teacher_email,
                        ]
                            .filter(Boolean)
                            .join(', ')}
                    </dd>
                    <dt>Kind</dt>
                    <dd>{`${row.mail_child}, Klasse ${row.class}, ${row.mail_school}`}</dd>
                    <dt>Termin</dt>
                    <dd>{`${formatDate(hearing.date)}, ${hearing.time} Uhr`}</dd>
                    <dt>Ort</dt>
                    <dd>{hearing.place ?? 'wird noch mitgeteilt'}</dd>
                    <dt>Teilnehmende</dt>
                    <dd>{names}</dd>
                </dl>
            ) : null}
            {hearing && row ? (
                <MailPreview
                    mails={[
                        {
                            template: 'gespraechstermin',
                            values: {
                                einleitung: hearing.notified_at
                                    ? 'Die Angaben zum Gesprächstermin haben sich geändert. Aktuelle Angaben:'
                                    : undefined,
                                kind: row.mail_child,
                                klasse: row.class,
                                schulhaus: row.mail_school,
                                termin: `${formatDate(hearing.date)}, ${hearing.time} Uhr`,
                                ort: hearing.place ?? 'wird noch mitgeteilt',
                            },
                        },
                    ]}
                />
            ) : null}
        </AlertDialog>
    );
}

/** Rückfrage vor dem Löschen des Termins. */
export function HearingDeleteDialog({
    row,
    onClose,
    onError,
}: {
    row: HearingCase | null;
    onClose: () => void;
    /** Meldung des Servers, wenn die Aktion nicht ging */
    onError?: (message: string) => void;
}) {
    return (
        <AlertDialog
            open={row !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title="Anhörungstermin löschen?"
            description={
                row?.hearing?.notified_at
                    ? `Der Termin für ${row.name} wird endgültig gelöscht. Die Anwendung benachrichtigt niemanden. Bereits eingeladene Personen bitte selbst informieren.`
                    : `Der Termin für ${row?.name ?? ''} wird endgültig gelöscht.`
            }
            confirmLabel="Löschen"
            tone="destructive"
            onConfirm={() => {
                if (row?.hearing) {
                    router.delete(
                        `/verwaltung/kinder/${row.id}/anhoerung?lock_version=${row.hearing.lock_version}`,
                        {
                            preserveScroll: true,
                            onError: (errors) =>
                                onError?.(Object.values(errors)[0] ?? ''),
                        },
                    );
                }
                onClose();
            }}
        />
    );
}
