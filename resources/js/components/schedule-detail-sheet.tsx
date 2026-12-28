import { router } from '@inertiajs/react';
import { Badge, Button } from '@eduksx/ui';
import { Pencil } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { CategoryBadge } from '@/components/category-badge';
import { InputWindow } from '@/components/input-window';
import { CheckDetail } from '@/components/schedule-checks';
import { TextLink } from '@/components/text-link';
import { daysBetween, weekday } from '@/lib/schedule-items';
import type {
    ScheduleCheck,
    ScheduleItem,
    ScheduleStep,
} from '@/lib/schedule-items';
import { formatDate } from '@/types/shared';

/**
 * Ein Termin im Detail (#665): Datum, interner Hinweis, Schritt im Ablauf und Terminprüfung (#666). Gemeinsam für
 * «Überblick › Terminplan» und «Vorbereitung und Planung».
 */
export function ScheduleDetailSheet({
    item,
    step,
    check,
    open,
    onClose,
    editing,
}: {
    item: ScheduleItem;
    step?: ScheduleStep;
    check?: ScheduleCheck;
    open: boolean;
    onClose: () => void;
    /** nur mit Schreibrecht und bei offener Einschulung */
    editing?: { roundId: string; lockVersion: number; onEdit: () => void };
}) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string>();
    const confirm = (confirmed: boolean) => {
        if (editing === undefined || check === undefined) {
            return;
        }
        router.patch(
            `/verwaltung/einschulungen/${editing.roundId}/terminplan/pruefung`,
            {
                key: check.key,
                fingerprint: check.fingerprint,
                confirmed,
                lock_version: editing.lockVersion,
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setLoading(true);
                    setError(undefined);
                },
                onFinish: () => setLoading(false),
                onError: (errors) => setError(Object.values(errors)[0]),
            },
        );
    };

    return (
        <InputWindow
            open={open}
            onOpenChange={(next) => (next ? undefined : onClose())}
            title={item.label}
            size="lg"
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Schliessen
                    </Button>
                    {editing && item.category !== 'ferien' ? (
                        <Button
                            icon={<Pencil aria-hidden className="size-4" />}
                            onClick={editing.onEdit}
                        >
                            Termin bearbeiten
                        </Button>
                    ) : null}
                </>
            }
        >
            <div className="flex flex-col gap-5">
                <div>
                    <CategoryBadge category={item.category} />
                </div>
                <dl className="flex flex-col gap-4">
                    <Entry label={item.until === null ? 'Datum' : 'Zeitraum'}>
                        {item.until === null
                            ? `${weekday(item.date)}, ${formatDate(item.date)}`
                            : `${weekday(item.date)}, ${formatDate(item.date)} bis ${weekday(item.until)}, ${formatDate(item.until)} (${daysBetween(item.date, item.until)} Tage)`}
                    </Entry>
                    {item.note ? (
                        <Entry label="Interner Hinweis">{item.note}</Entry>
                    ) : null}
                    {step ? (
                        <Entry label="Schritt im Ablauf">
                            <span className="flex flex-wrap items-center gap-2">
                                {step.label}
                                {step.state_label ? (
                                    <Badge variant="outline">
                                        {step.state_label}
                                    </Badge>
                                ) : null}
                            </span>
                            {step.link ? (
                                <TextLink href={step.link.href}>
                                    {step.link.label} öffnen
                                </TextLink>
                            ) : null}
                        </Entry>
                    ) : null}
                </dl>
                {check ? (
                    <CheckDetail
                        check={check}
                        error={error}
                        loading={loading}
                        onConfirm={editing ? confirm : undefined}
                    />
                ) : null}
            </div>
        </InputWindow>
    );
}

function Entry({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex flex-col gap-0.5">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="flex flex-col wrap-anywhere">{children}</dd>
        </div>
    );
}
