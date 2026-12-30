import { Badge, Button } from '@eduksx/ui';
import { ArrowRight, CalendarX2 } from '@eduksx/ui/lucide';
import { ButtonRow } from '@/components/button-row';
import { TextButton } from '@/components/text-button';
import type { ScheduleCheck } from '@/lib/schedule-items';

/** Termine in den Ferien, an einem Wochenende (#666) oder nach der gesetzlichen Frist (#828), nie sperrend. «Prüfen» öffnet die Detailansicht. */
export function ScheduleChecks({
    checks,
    onReview,
    more = 0,
    onMore,
}: {
    checks: ScheduleCheck[];
    onReview: (check: ScheduleCheck) => void;
    /** offene Hinweise in anderen Monaten */
    more?: number;
    onMore?: () => void;
}) {
    if (checks.length === 0 && more === 0) {
        return null;
    }

    return (
        <section
            aria-label="Terminprüfung"
            className="rounded-lg border border-value-orange-border bg-value-orange-soft text-value-orange-foreground"
        >
            <ul className="divide-y divide-value-orange-border">
                {checks.map((check) => (
                    <li
                        key={check.key}
                        className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3"
                    >
                        <CalendarX2 aria-hidden className="size-6 shrink-0" />
                        <p className="min-w-0 flex-1 basis-60">
                            {`«${check.label}» ${check.message}.`}
                        </p>
                        <TextButton
                            className="shrink-0 whitespace-nowrap"
                            aria-label={`${check.until === null ? 'Termin' : 'Zeitraum'} prüfen: ${check.label}`}
                            onClick={() => onReview(check)}
                        >
                            {check.until === null
                                ? 'Termin prüfen'
                                : 'Zeitraum prüfen'}
                            <ArrowRight aria-hidden className="ml-1 inline" />
                        </TextButton>
                    </li>
                ))}
                {more > 0 && onMore ? (
                    <li className="flex flex-wrap items-center justify-between gap-x-4 px-4 py-2 text-sm">
                        <span>
                            {more === 1
                                ? '1 Hinweis in einem anderen Monat'
                                : `${more} Hinweise in anderen Monaten`}
                        </span>
                        <TextButton onClick={onMore}>Anzeigen</TextButton>
                    </li>
                ) : null}
            </ul>
        </section>
    );
}

/** Eine Überschneidung in der Detailansicht: bestätigen oder die Bestätigung zurücknehmen. */
export function CheckDetail({
    check,
    error,
    loading,
    onConfirm,
}: {
    check: ScheduleCheck;
    error?: string;
    loading: boolean;
    /** fehlt ohne Schreibrecht */
    onConfirm?: (confirmed: boolean) => void;
}) {
    return (
        <section
            aria-labelledby="terminpruefung"
            className="flex flex-col gap-3 rounded-lg border border-border p-4"
        >
            <h3
                id="terminpruefung"
                className="flex flex-wrap items-center gap-2 font-semibold"
            >
                Terminprüfung
                <Badge variant={check.confirmed ? 'success' : 'warning'}>
                    {check.confirmed ? 'Bestätigt' : 'Zu prüfen'}
                </Badge>
            </h3>
            <p className="text-sm">{`«${check.label}» ${check.message}.`}</p>
            <p className="text-sm text-muted-foreground">
                {check.statutory
                    ? 'Der Termin lässt sich speichern, der Hinweis bleibt aber stehen, bis er vor der gesetzlichen Frist liegt.'
                    : check.confirmed
                      ? 'Die Überschneidung ist gewollt. Ändern sich Termin oder Ferien, erscheint der Hinweis wieder.'
                      : onConfirm
                        ? 'Ist die Überschneidung gewollt, können Sie sie bestätigen. Sonst bitte den Termin anpassen. Die Ferien pflegt die Administration unter «Einstellungen › Stufenübertritt».'
                        : 'Bestätigen können Personen, die Einschulungen bearbeiten dürfen.'}
            </p>
            {error ? (
                <p role="alert" className="text-sm text-destructive-foreground">
                    {error}
                </p>
            ) : null}
            {onConfirm && !check.statutory ? (
                <ButtonRow>
                    <Button
                        variant="outline"
                        loading={loading}
                        onClick={() => onConfirm(!check.confirmed)}
                    >
                        {check.confirmed
                            ? 'Bestätigung zurücknehmen'
                            : 'Überschneidung bestätigen'}
                    </Button>
                </ButtonRow>
            ) : null}
        </section>
    );
}
