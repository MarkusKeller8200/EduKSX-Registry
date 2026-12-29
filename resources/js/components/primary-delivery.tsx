import { Link, router } from '@inertiajs/react';
import { AlertDialog, Button, buttonClasses } from '@eduksx/ui';
import {
    CircleCheck,
    CircleDashed,
    Clock,
    ListChecks,
    Lock,
    PencilLine,
    School,
    TriangleAlert,
    Upload,
    Users,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ButtonRow } from '@/components/button-row';
import { StateBadge, type StateTone } from '@/components/state-badge';
import type {
    DeliveryAction,
    PrimaryDeliveryState,
} from '@/lib/primary-delivery';

const STATES: Record<
    PrimaryDeliveryState,
    { label: string; tone: StateTone; icon: LucideIcon }
> = {
    not_started: {
        label: 'Noch nicht begonnen',
        tone: 'gray',
        icon: CircleDashed,
    },
    in_progress: { label: 'In Bearbeitung', tone: 'blue', icon: PencilLine },
    incomplete: {
        label: 'Unvollständig',
        tone: 'orange',
        icon: TriangleAlert,
    },
    overdue: { label: 'Frist überschritten', tone: 'red', icon: Clock },
    completed: {
        label: 'Datenlieferung abgeschlossen',
        tone: 'green',
        icon: CircleCheck,
    },
    expired: { label: 'Geschlossen nach Ablauf', tone: 'gray', icon: Lock },
};

/** Stand der Datenlieferung als Text, Symbol und Farbe. */
export function DeliveryBadge({ state }: { state: PrimaryDeliveryState }) {
    const { label, tone, icon: Icon } = STATES[state];

    return (
        <StateBadge tone={tone} icon={<Icon />}>
            {label}
        </StateBadge>
    );
}

/** Stand der Lieferung unter dem Titelbild, rechts davon die Knöpfe der Seite («Campus»). */
export function StatusRow({
    status,
    children,
}: {
    status: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-center justify-end gap-4">
            {status ? (
                <div className="min-w-[min(100%,20rem)] flex-1">{status}</div>
            ) : null}
            <ButtonRow className="max-sm:w-full">{children}</ButtonRow>
        </div>
    );
}

/**
 * «Klassenliste erneut importieren» nach dem Abschluss: fragt zuerst nach. Übernommen wird erst nach der Vorschau der Änderungen
 * im Assistenten, wo der Server eine zweite Bestätigung verlangt.
 */
export function ReimportButton({
    href,
    name,
    variant = 'outline',
}: {
    href: string;
    /** Bezug für Bildschirmleser, z. B. die Einschulung */
    name: string;
    variant?: 'outline' | 'ghost';
}) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                variant={variant}
                aria-label={`Klassenliste erneut importieren: ${name}`}
                onClick={() => setOpen(true)}
            >
                <Upload aria-hidden />
                Klassenliste erneut importieren
            </Button>
            <AlertDialog
                open={open}
                onOpenChange={setOpen}
                title="Klassenliste erneut importieren?"
                description="Die Datenlieferung ist abgeschlossen. Noch wird nichts geändert: Vor der Übernahme sehen Sie eine Vorschau der Änderungen und bestätigen sie."
                confirmLabel="Weiter zum Import"
                tone="default"
                onConfirm={() => router.visit(href)}
            >
                <ul className="list-disc space-y-1 pl-5">
                    <li>
                        Erfasste Angaben werden nie überschrieben oder gelöscht.
                        Der Import ergänzt nur, was fehlt.
                    </li>
                    <li>
                        Mit der Übernahme ist die Lieferung wieder offen. Sie
                        müssen sie danach erneut abschliessen.
                    </li>
                </ul>
            </AlertDialog>
        </>
    );
}

const ICONS: Record<DeliveryAction['kind'], LucideIcon> = {
    students: Users,
    classes: School,
    import: Upload,
};

/** Eine Hauptfunktion der Übersicht als Knopf. */
export function DeliveryActionButton({
    action,
    name,
    variant,
}: {
    action: DeliveryAction;
    /** Einschulung, für Bildschirmleser */
    name: string;
    variant: 'default' | 'outline';
}) {
    if (action.asks) {
        return <ReimportButton href={action.href} name={name} />;
    }
    const Icon = action.href.endsWith('#abschliessen')
        ? ListChecks
        : ICONS[action.kind];

    return (
        <Link
            href={action.href}
            className={buttonClasses({ variant })}
            aria-label={`${action.label}: ${name}`}
        >
            <Icon aria-hidden />
            {action.label}
        </Link>
    );
}
