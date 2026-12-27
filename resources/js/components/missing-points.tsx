import { Alert } from '@eduksx/ui';
import { FOCUS_RING } from '@/lib/focus';

/** «Es fehlen noch Angaben» mit Sprung zur Stelle, im Stil «Klassisch» statt der Punkte an den Reitern. */
export function MissingPoints({
    points,
}: {
    points: { text: string; target: string }[];
}) {
    return points.length === 0 ? null : (
        <Alert variant="warning" title="Es fehlen noch Angaben">
            <ul className="flex list-disc flex-col gap-1 pl-5">
                {points.map(({ text, target }) => (
                    <li key={text}>
                        <a
                            href={`#${target}`}
                            className={`rounded-sm font-medium underline underline-offset-4 ${FOCUS_RING}`}
                        >
                            {text}
                        </a>
                    </li>
                ))}
            </ul>
        </Alert>
    );
}
