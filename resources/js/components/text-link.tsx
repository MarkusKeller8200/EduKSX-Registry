import { Link } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import type { ComponentProps } from 'react';
import { FOCUS_RING } from '@/lib/focus';

/** Link in derselben Gestalt wie `TextButton`, für den Weg zu einer anderen Seite. */
export function TextLink({ className, ...rest }: ComponentProps<typeof Link>) {
    return (
        <Link
            {...rest}
            className={cn(
                'inline-flex min-h-8 w-fit items-center rounded-sm text-sm font-semibold text-link underline decoration-1 underline-offset-4',
                FOCUS_RING,
                className,
            )}
        />
    );
}
