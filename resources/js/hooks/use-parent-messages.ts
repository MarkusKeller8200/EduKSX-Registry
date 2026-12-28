import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { ParentMessage, ParentMessages } from '@/types/parent-reports';

/** Überschrift, die den Fokus erhält: nächste Meldung bzw. «Keine offenen Rückmeldungen» */
export const MESSAGE_HEADING = 'meldung-titel';

/** Zeile einer Meldung im Stil «Klassisch»; dort geht der Fokus zur nächsten Zeile statt zur Überschrift */
export const messageRowId = (id: string) => `meldung-${id}`;

/** So lange nach einem Entscheid zählt kein weiterer Klick: Ein Doppelklick entschiede sonst auch die nächste Meldung. */
const PAUSE_MS = 700;

const focusMessage = (id: string | null) =>
    // erst nach dem Rendern der neuen Meldung
    setTimeout(
        () =>
            (
                (id !== null && document.getElementById(messageRowId(id))) ||
                document.getElementById(MESSAGE_HEADING)
            )?.focus(),
        0,
    );

/**
 * Auswahl und Entscheid im Posteingang (#658). Nach dem Entscheid folgt die nächste offene Meldung, nach der letzten die
 * erste übersprungene.
 */
export function useParentMessages(messages: ParentMessage[]): ParentMessages {
    const [selected, setSelected] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const decidedAt = useRef(0);

    const send = (url: string, decided: ParentMessage[]) => {
        if (busy || Date.now() - decidedAt.current < PAUSE_MS) {
            return;
        }
        const last = messages.indexOf(decided[decided.length - 1]);
        const next =
            [...messages.slice(last + 1), ...messages].find(
                (m) => !decided.includes(m),
            )?.id ?? null;
        router.post(
            url,
            {
                items: decided.flatMap((m) => m.items),
                // die Seite hat vorher nachgefragt (askBefore)
                checked: decided.some((m) => m.kind === 'second_guardian'),
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onSuccess: () => {
                    setSelected(next);
                    focusMessage(next);
                },
                onFinish: () => {
                    decidedAt.current = Date.now();
                    setBusy(false);
                },
            },
        );
    };

    return {
        messages,
        current: messages.find((m) => m.id === selected) ?? messages[0] ?? null,
        select: (id) => {
            setSelected(id);
            // einspaltig steht die Meldung unter der Liste
            if (!window.matchMedia('(min-width: 64rem)').matches) {
                focusMessage(null);
            }
        },
        decide: (message, accept) =>
            send(`${message.url}/${accept ? 'uebernehmen' : 'verwerfen'}`, [
                message,
            ]),
        acceptAll: (message) =>
            send(
                `/verwaltung/kinder/${message.student_id}/elternmeldungen/uebernehmen`,
                messages.filter((m) => m.student_id === message.student_id),
            ),
        busy,
    };
}
