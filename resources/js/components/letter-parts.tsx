import { router } from '@inertiajs/react';
import { DropdownMenu, ValueBadge, buttonClasses, cn } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import type { ValueColor } from '@eduksx/ui';
import {
    CalendarDays,
    CircleCheck,
    FilePen,
    FileText,
    FileUser,
    Pencil,
    TriangleAlert,
} from '@eduksx/ui/lucide';
import type { ComponentType } from 'react';

/** Gemeinsame Teile der Seiten «Korrespondenzvorlagen» und «Vorlage prüfen» (#638, #639). */

export type LetterRound = { id: string; name: string; school_year: string };

export type LetterStatus = 'incomplete' | 'draft' | 'ready' | 'customized';

/** Fehlende Angaben, geordnet nach dem Ort, wo man sie ergänzt. */
export type LetterGap = {
    source: string;
    title: string;
    items: string[];
    /** Text des Links */
    action: string;
    /** Rubrik oder wer die Angabe ergänzt; leer = keine Angabe nötig */
    hint: string;
    /** null ohne das nötige Recht */
    url: string | null;
};

const STATUS: Record<
    LetterStatus,
    {
        label: string;
        color: ValueColor;
        icon: ComponentType<{ className?: string }>;
    }
> = {
    incomplete: { label: 'Unvollständig', color: 'rose', icon: TriangleAlert },
    draft: { label: 'Entwurf', color: 'amber', icon: Pencil },
    ready: { label: 'Bereit', color: 'emerald', icon: CircleCheck },
    customized: { label: 'Angepasst', color: 'sky', icon: CircleCheck },
};

/** Vorlage in der Übersicht */
export type Letter = {
    key: string;
    label: string;
    recipients: string;
    status: LetterStatus;
    /** Anzahl fehlender Angaben */
    missing: number;
    /** Anzahl Textstellen «[OFFEN: …]» */
    open: number;
    /** Orte der fehlenden Angaben (`LetterGap.source`) */
    sources: string[];
};

/** Was bis «Bereit» noch zu tun ist, in Worten unter dem Status. */
export function letterTodo({ missing, open }: Letter): string | null {
    const parts = [
        missing > 0 &&
            (missing === 1 ? '1 Angabe fehlt' : `${missing} Angaben fehlen`),
        open > 0 &&
            (open === 1 ? '1 Textstelle prüfen' : `${open} Textstellen prüfen`),
    ].filter(Boolean);

    return parts.length > 0 ? parts.join(', ') : null;
}

/** «Angepasst» heisst vollständig und mit eigenem Text: ebenso bereit wie «Bereit». */
export const isReady = (status: LetterStatus) =>
    status === 'ready' || status === 'customized';

export function LetterStatusBadge({ status }: { status: LetterStatus }) {
    const { label, color, icon: Icon } = STATUS[status];

    return (
        <ValueBadge color={color} className="gap-1.5">
            <Icon className="size-3.5" aria-hidden />
            {label}
        </ValueBadge>
    );
}

const ICONS: Record<
    string,
    { icon: ComponentType<{ className?: string }>; className: string }
> = {
    'vorinformation-primar': {
        icon: FileText,
        className: 'bg-value-violet-soft text-value-violet-foreground',
    },
    'vorinformation-lehrpersonen': {
        icon: FileUser,
        className: 'bg-value-emerald-soft text-value-emerald-foreground',
    },
    terminplan: {
        icon: CalendarDays,
        className: 'bg-value-sky-soft text-value-sky-foreground',
    },
};

/** Eigene Vorlagen der Schule (#640) */
const OWN = {
    icon: FilePen,
    className: 'bg-value-amber-soft text-value-amber-foreground',
};

/** Symbol je Vorlage; Schmuck neben dem Namen. */
export function LetterIcon({ letterKey }: { letterKey: string }) {
    const { icon: Icon, className } = ICONS[letterKey] ?? OWN;

    return (
        <span
            aria-hidden
            className={cn(
                'inline-flex size-12 shrink-0 items-center justify-center rounded-lg sm:size-14',
                className,
            )}
        >
            <Icon className="size-6 sm:size-7" />
        </span>
    );
}

/** Wahl des Schuljahrs im Seitenkopf, für beide Seiten. */
export function LetterYearMenu({
    url,
    rounds,
    round,
}: {
    url: string;
    rounds: LetterRound[];
    round: LetterRound;
}) {
    const classic = useStil() === 'klassisch';

    return (
        <DropdownMenu
            label="Schuljahr wählen"
            align="end"
            triggerClassName={buttonClasses(
                classic
                    ? { variant: 'outline', className: 'size-full' }
                    : { variant: 'ghost' },
            )}
            trigger={
                <>
                    <CalendarDays className="size-4" aria-hidden />
                    {round.school_year}
                </>
            }
            items={rounds.map((r) => ({
                id: r.id,
                label:
                    r.id === round.id
                        ? `${r.school_year} (gewählt)`
                        : r.school_year,
                onSelect: () => router.get(url, { einschulung: r.id }),
            }))}
        />
    );
}

export const letterFile = (
    roundId: string,
    key: string,
    format: 'docx' | 'pdf',
) => `/verwaltung/einschulungen/${roundId}/briefe/${key}.${format}`;
