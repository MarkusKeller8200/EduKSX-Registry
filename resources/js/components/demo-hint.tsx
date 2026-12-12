import { usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import type { ReactNode } from 'react';
import type { SharedProps } from '@/types/shared';

/**
 * Hinweis in der Demo (#162, Auflagen 473, 805) an Stellen, an denen echte Personendaten besonders nahe liegen: Import
 * der Schülerlisten und Freitexte (u. a. sonderpädagogische Angaben). Ausserhalb der Demo ohne Wirkung.
 */
export default function DemoHint({ children }: { children?: ReactNode }) {
    const { demo } = usePage<SharedProps>().props;
    if (!demo) {
        return null;
    }
    return (
        <Alert variant="warning">
            {children ??
                'Demo: Bitte keine echten Namen eingeben, nur erfundene Angaben. Eingaben werden spätestens um Mitternacht gelöscht.'}
        </Alert>
    );
}
