import { cn } from '@eduksx/ui';
import type { ReactNode } from 'react';
import { phoneHref } from '@/lib/contact-href';

/** Telefonnummer zum Wählen im Aussehen der Seite (#928); lässt sie sich nicht eindeutig wählen, nur als Text. */
export default function PhoneLink({
    phone,
    className,
    icon,
}: {
    phone: string;
    className: string;
    icon?: ReactNode;
}) {
    const href = phoneHref(phone);

    return href === null ? (
        <span
            className={cn(
                icon !== undefined && 'inline-flex min-h-11 items-center gap-2',
                'wrap-anywhere',
            )}
        >
            {icon}
            {phone}
        </span>
    ) : (
        <a href={href} className={className}>
            {icon}
            {phone}
        </a>
    );
}
