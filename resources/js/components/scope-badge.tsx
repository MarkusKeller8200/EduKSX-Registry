import { cn } from '@eduksx/ui';
import {
    Baby,
    Building2,
    EyeOff,
    Globe,
    School,
    Users,
} from '@eduksx/ui/lucide';

const ICONS = {
    'Ganze Schule': Globe,
    Schulgemeinde: Building2,
    Schulhaus: School,
    Klasse: Users,
    'Eigenes Kind': Baby,
    'Keine Lernenden': EyeOff,
} as const;
/** Einschränkung: Symbol und Text, nie nur Farbe */
export function ScopeBadge({
    scope,
    small,
}: {
    scope: string;
    small?: boolean;
}) {
    const Icon = ICONS[scope as keyof typeof ICONS] ?? Globe;
    const limited = scope !== 'Ganze Schule';
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 whitespace-nowrap',
                small ? 'text-xs' : 'rounded-full border px-2.5 py-0.5 text-sm',
                limited
                    ? 'font-medium text-foreground'
                    : 'text-muted-foreground',
                !small &&
                    (limited
                        ? 'border-primary bg-primary/10'
                        : 'border-border'),
            )}
        >
            <Icon className={small ? 'size-3.5' : 'size-4'} aria-hidden />
            {scope}
        </span>
    );
}
