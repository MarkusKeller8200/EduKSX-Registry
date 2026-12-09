import { usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import type { ReactNode } from 'react';
import type { SharedProps } from '@/types/shared';

/**
 * Hinweis in der Demo (#162, Auflage 453) an Stellen, an denen echte Personendaten besonders nahe liegen: Import der
 * Schülerlisten und Freitexte (u. a. sonderpädagogische Angaben). Ausserhalb der Demo ohne Wirkung.
 */
export default function DemoHint({ children }: { children?: ReactNode }) {
    const { demo } = usePage<SharedProps>().props;
    if (!demo) {
        return null;
    }
    return (
        <Alert variant="warning">
            {children ??
                'Demo: Bitte nur erfundene Angaben eintragen. Andere Besuchende sehen alles, was Sie hier erfassen.'}
        </Alert>
    );
}
