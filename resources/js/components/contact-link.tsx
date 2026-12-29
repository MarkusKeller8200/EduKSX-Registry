import { cn } from '@eduksx/ui';
import { mailHref, phoneHref } from '@/lib/contact-href';
import { FOCUS_RING } from '@/lib/focus';

/** E-Mail-Adresse öffnet das E-Mail-Programm, Telefonnummer startet einen Anruf (#906). */
export function ContactLink({
    kind,
    value,
}: {
    kind: 'mail' | 'phone';
    value: string;
}) {
    const href = kind === 'mail' ? mailHref(value) : phoneHref(value);
    if (href === null) {
        return <span className="wrap-anywhere">{value}</span>;
    }

    return (
        <a
            href={href}
            className={cn(
                'inline-flex min-h-6 w-fit items-center rounded-sm wrap-anywhere text-link underline decoration-1 underline-offset-4',
                FOCUS_RING,
            )}
        >
            {value}
        </a>
    );
}
