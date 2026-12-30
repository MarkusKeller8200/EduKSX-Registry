import { Link } from '@inertiajs/react';
import { textButtonClasses } from '@eduksx/ui/experimental';
import type { ComponentProps } from 'react';
import { cn } from '@eduksx/ui';

/** Link in derselben Gestalt wie `TextButton`, für den Weg zu einer anderen Seite. */
export function TextLink({ className, ...rest }: ComponentProps<typeof Link>) {
    return (
        <Link {...rest} className={textButtonClasses(cn('w-fit', className))} />
    );
}
