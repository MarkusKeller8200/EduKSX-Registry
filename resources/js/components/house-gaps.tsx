import { Alert } from '@eduksx/ui';
import { Link } from '@inertiajs/react';
import { kinder } from '@/lib/kinder';

/** Lücken der Zuordnung zu einem Schulhaus (#439), nur Anzahlen und Namen von Schulhäusern und Schulleitungen */
export type Gaps = {
    children: number;
    schools: string[];
    heads: string[];
    houses: string[];
};

/** Hinweis für die Verwaltung: was bis zur Beschränkung der Schulleitungen auf ihr Schulhaus noch fehlt (R12) */
export function HouseGaps({
    gaps,
    round,
}: {
    gaps: Gaps;
    /** ID der Einschulung */
    round: string;
}) {
    if (
        gaps.children === 0 &&
        gaps.schools.length === 0 &&
        gaps.heads.length === 0 &&
        gaps.houses.length === 0
    ) {
        return null;
    }

    return (
        <Alert variant="warning" title="Zuordnung zu den Schulhäusern">
            <ul className="flex list-disc flex-col gap-1 pl-5">
                {gaps.children > 0 ? (
                    <li>{`${kinder(gaps.children)} noch ohne Schulhaus`}</li>
                ) : null}
                {gaps.schools.length > 0 ? (
                    <li>
                        {`Primarschulhäuser ohne Regel: ${gaps.schools.join('; ')}. `}
                        <Link
                            href={`/verwaltung/einschulungen/${round}/schulhaus-regeln`}
                            className="underline underline-offset-4"
                        >
                            Zu den Schulhausregeln
                        </Link>
                    </li>
                ) : null}
                {gaps.houses.length > 0 ? (
                    <li>{`Schulhäuser ohne Schulleitung: ${gaps.houses.join(', ')}`}</li>
                ) : null}
                {gaps.heads.length > 0 ? (
                    <li>{`Schulleitungen ohne Schulhaus: ${gaps.heads.join(', ')}`}</li>
                ) : null}
            </ul>
        </Alert>
    );
}
