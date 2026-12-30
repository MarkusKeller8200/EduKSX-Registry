import { useEffect, useRef } from 'react';
import type { RefObject } from 'react';
import { guardBack } from '@/lib/back-guard';

/**
 * Fragt auch bei der Zurück-Taste des Browsers nach, bevor offene Eingaben verloren gehen (#929). `ask` zeigt die Rückfrage der
 * Seite; `go` geht danach dorthin, wo die Person hinwollte.
 */
export function useBackGuard(
    dirty: boolean | RefObject<boolean>,
    ask: (go: () => void) => void,
): void {
    const latest = useRef({ dirty, ask });
    useEffect(() => {
        latest.current = { dirty, ask };
    });

    // erst mit offenen Eingaben anmelden: So zählt das zuletzt geöffnete Fenster, nicht die Seite darunter
    const active = dirty !== false;
    useEffect(
        () =>
            active
                ? guardBack(
                      () => {
                          const { dirty: now } = latest.current;

                          return typeof now === 'boolean' ? now : now.current;
                      },
                      (go) => latest.current.ask(go),
                  )
                : undefined,
        [active],
    );
}
