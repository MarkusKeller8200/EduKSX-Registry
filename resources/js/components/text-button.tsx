import { cn } from '@eduksx/ui';
import type { ComponentProps, ReactNode } from 'react';
import { FOCUS_RING } from '@/lib/focus';

/** Aktion als unterstrichener Text, direkt neben der Angabe, die sie ergänzt («Zuweisen», «Ergänzen»). */
export function TextButton({
    icon,
    children,
    className,
    ...rest
}: ComponentProps<'button'> & { icon?: ReactNode }) {
    return (
        <button
            type="button"
            {...rest}
            className={cn(
                'inline-flex min-h-8 w-fit cursor-pointer items-center gap-2 rounded-sm text-sm font-semibold text-link disabled:cursor-not-allowed disabled:opacity-50 [&_svg]:size-4 [&_svg]:shrink-0',
                FOCUS_RING,
                className,
            )}
        >
            {icon}
            <span className="underline decoration-1 underline-offset-4">
                {children}
            </span>
        </button>
    );
}
