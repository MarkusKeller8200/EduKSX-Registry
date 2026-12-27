import { flushSync } from 'react-dom';

/** Von der Frist zum Schritt: alle Stellen zeigen, dann den Schritt in Sicht holen und den Fokus darauf setzen. */
export function useShowStep(setOffice: (office: string) => void) {
    return (key: string) => {
        flushSync(() => setOffice(''));
        document.getElementById(`schritt-${key}`)?.focus();
    };
}
