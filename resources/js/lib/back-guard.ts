type Guard = { blocked: () => boolean; ask: (go: () => void) => void };

const guards: Guard[] = [];

/** Stelle im Verlauf; null in Browsern ohne Navigation API, dort gilt jeder Wechsel als «Zurück» um einen Schritt. */
function currentIndex(): number | null {
    return window.navigation?.currentEntry?.index ?? null;
}

/**
 * Zurück- und Vorwärts-Taste des Browsers bei offenen Eingaben (#929). Der Browser meldet den Wechsel erst, wenn die
 * Adresse schon gewechselt hat (`popstate`), und Inertia zeigt darauf sofort die andere Seite. Darum hält diese Sperre
 * das Ereignis vorher an, kehrt zur bisherigen Adresse zurück und fragt erst dann nach. Beim Wechsel zu einem anderen
 * Dokument fragt der Browser selbst (`beforeunload`).
 *
 * Einmal aufrufen, **bevor** Inertia startet: Am Fenster zählt für `popstate` nur die Reihenfolge der Anmeldung, Chromium
 * beachtet `capture` dort nicht. Später angemeldet käme die Sperre immer zu spät.
 * Grenze: Ohne Navigation API (ältere Browser) lässt sich «Vorwärts» nicht von «Zurück» unterscheiden.
 *
 * @returns Zuhörer entfernen (nur für Tests)
 */
export function installBackGuard(): () => void {
    let home = currentIndex();
    /** Rückfrage, die nach der Rückkehr zur bisherigen Adresse erscheint */
    let returning: (() => void) | null = null;
    let pass = false;

    const moved = (event: { navigationType: string | null }) => {
        // neuer Eintrag im Verlauf: Seitenwechsel oder Sprungziel; `replace` ändert die Stelle nicht
        if (event.navigationType === 'push') {
            home = currentIndex();
        }
    };
    const pop = (event: PopStateEvent) => {
        const index = currentIndex();
        if (returning !== null && (index === null || index === home)) {
            const show = returning;
            returning = null;
            event.stopImmediatePropagation();
            show();

            return;
        }
        const guard = guards.findLast(({ blocked }) => blocked());
        // ohne Zustand: Sprungziel auf dieser Seite, verwirft nichts
        if (pass || event.state === null || guard === undefined) {
            pass = false;
            home = index;

            return;
        }
        event.stopImmediatePropagation();
        const steps = index === null || home === null ? -1 : index - home;
        if (steps === 0) {
            return;
        }
        // erst fragen, wenn die Adresse wieder stimmt: Die Seite könnte sie beim Zeichnen lesen oder ergänzen
        returning = () =>
            guard.ask(() => {
                pass = true;
                window.history.go(steps);
            });
        window.history.go(-steps);
    };

    // Seiten mit Schritten im `#` sähen sonst kurz die Adresse der anderen Seite und schrieben ihren Schritt hinein
    const hash = (event: Event) => {
        if (returning !== null) {
            event.stopImmediatePropagation();
        }
    };

    // Wechsel zu einem anderen Dokument: Bricht die Person dort ab, gilt die Freigabe nicht für den nächsten Wechsel
    const leave = () => {
        pass = false;
    };

    window.addEventListener('beforeunload', leave);
    window.addEventListener('popstate', pop);
    window.addEventListener('hashchange', hash);
    window.navigation?.addEventListener('currententrychange', moved);

    return () => {
        window.removeEventListener('beforeunload', leave);
        window.removeEventListener('popstate', pop);
        window.removeEventListener('hashchange', hash);
        window.navigation?.removeEventListener('currententrychange', moved);
    };
}

/**
 * @param blocked  gibt es offene Eingaben?
 * @param ask  Rückfrage zeigen; `go` setzt den angehaltenen Wechsel fort
 * @returns Sperre aufheben
 */
export function guardBack(
    blocked: Guard['blocked'],
    ask: Guard['ask'],
): () => void {
    const guard = { blocked, ask };
    guards.push(guard);

    return () => {
        guards.splice(guards.indexOf(guard), 1);
    };
}
