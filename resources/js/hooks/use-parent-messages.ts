import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { ParentMessage, ParentMessages } from '@/types/parent-reports';

/** Überschrift, die nach einem Entscheid den Fokus erhält: nächste Meldung bzw. «Keine offenen Rückmeldungen» */
export const MESSAGE_HEADING = 'meldung-titel';

/** So lange nach einem Entscheid zählt kein weiterer Klick: Ein Doppelklick entschiede sonst auch die nächste Meldung. */
const PAUSE_MS = 700;

const focusHeading = () =>
    // erst nach dem Rendern der neuen Meldung
    setTimeout(() => document.getElementById(MESSAGE_HEADING)?.focus(), 0);

/**
 * Auswahl und Entscheid im Posteingang (#658). Nach dem Entscheid folgt die nächste offene Meldung, nach der letzten die
 * erste übersprungene.
 */
export function useParentMessages(
    messages: ParentMessage[],
    confirmAll: (message: ParentMessage) => void,
): ParentMessages {
    const [selected, setSelected] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const decidedAt = useRef(0);

    return {
        messages,
        current: messages.find((m) => m.id === selected) ?? messages[0] ?? null,
        select: (id) => {
            setSelected(id);
            // einspaltig steht die Meldung unter der Liste
            if (!window.matchMedia('(min-width: 64rem)').matches) {
                focusHeading();
            }
        },
        decide: (message, accept) => {
            if (busy || Date.now() - decidedAt.current < PAUSE_MS) {
                return;
            }
            const index = messages.findIndex((m) => m.id === message.id);
            const next = messages[index + 1] ?? messages[0];
            router.post(
                `${message.url}/${accept ? 'uebernehmen' : 'verwerfen'}`,
                {},
                {
                    preserveScroll: true,
                    onStart: () => setBusy(true),
                    onSuccess: () => {
                        setSelected(next.id);
                        focusHeading();
                    },
                    onFinish: () => {
                        decidedAt.current = Date.now();
                        setBusy(false);
                    },
                },
            );
        },
        acceptAll: confirmAll,
        busy,
    };
}
