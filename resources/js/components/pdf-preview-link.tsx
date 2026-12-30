import { buttonClasses } from '@eduksx/ui';
import { Eye } from '@eduksx/ui/lucide';

/** Vorschau eines Briefs oder Blatts als PDF in einem neuen Fenster (#837); erzeugt keinen Code und legt nichts ab. */
export function PdfPreviewLink({
    href,
    subject,
    label = 'Vorschau',
    onOpen,
}: {
    href: string;
    /** was die Vorschau zeigt, für Vorleseprogramme */
    subject: string;
    /** Text des Knopfs; der Name für Vorleseprogramme beginnt damit */
    label?: string;
    onOpen?: () => void;
}) {
    return (
        <a
            href={href}
            onClick={onOpen}
            target="_blank"
            rel="noreferrer noopener"
            aria-label={`${label}: ${subject} (PDF, neues Fenster)`}
            className={buttonClasses({ variant: 'outline' })}
        >
            <Eye className="size-4" aria-hidden />
            {label}
        </a>
    );
}
