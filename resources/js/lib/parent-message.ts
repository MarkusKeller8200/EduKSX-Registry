import type { ParentMessage } from '@/types/parent-reports';

/** Wen die Meldung betrifft, z. B. «Eva Beispiel · Mutter von Lina Beispiel». */
export function subjectOf(
    message: Pick<
        ParentMessage,
        'person' | 'relation' | 'student' | 'class_name'
    >,
): string {
    return message.person === null
        ? `${message.student} · Klasse ${message.class_name}`
        : `${message.person} · ${message.relation} von ${message.student}`;
}

/** Offene Meldungen zum gleichen Kind und der Grund, warum «Alle übernehmen» nicht geht. */
export function siblingsOf(messages: ParentMessage[], message: ParentMessage) {
    const siblings = messages.filter(
        (m) => m.student_id === message.student_id,
    );

    return {
        siblings,
        blocked: siblings.find((m) => m.blocked !== null)?.blocked ?? null,
    };
}

/** Beschriftung des Entscheids; ein Hinweis ändert keine Personalien. */
export function acceptLabel(message: ParentMessage): string {
    return message.kind === 'note' ? 'Erledigt' : 'Übernehmen';
}

/** Folge einer neu gleichen Anschrift, im Hinweis und in der Nachfrage (Auflage 2216). */
export function revealText(message: ParentMessage): string {
    return `Mit den gemeldeten Angaben wohnen Personen bei ${message.student} neu an der gleichen Anschrift. Im Elternzugang sehen sie dann Anschrift, Telefon, Notfallkontakte, Schulhaus und Klasse des Kindes oder Name und E-Mail-Adresse der anderen Person. Bitte prüfen, ob sie wirklich dort wohnen.`;
}

/** Eine zweite Person zu erfassen setzt ihre Erziehungsberechtigung voraus (Auflage 2219). */
export function secondPersonText(message: ParentMessage): string {
    return message.invited
        ? 'Die Person hat ihre Angaben mit Link und Code selbst eingetragen. Das beweist nicht, wer sie ist. Bitte prüfen Sie, ob sie erziehungsberechtigt ist, bevor Sie sie übernehmen.'
        : 'Bitte prüfen Sie, ob die Person erziehungsberechtigt ist, bevor Sie sie übernehmen.';
}

/** Rückfrage vor dem Übernehmen; null = keine nötig. */
export function askBefore(
    message: ParentMessage,
): { title: string; text: string } | null {
    if (message.kind === 'second_guardian') {
        return {
            title: 'Erziehungsberechtigung geprüft?',
            text: secondPersonText(message),
        };
    }

    return message.reveals
        ? {
              title: 'Neu gleiche Anschrift übernehmen?',
              text: revealText(message),
          }
        : null;
}

/** Hinweise zum Fall, vor dem Entscheid zu lesen. */
export function hintsOf(message: ParentMessage): string[] {
    if (message.blocked !== null) {
        return [message.blocked];
    }
    const hints: string[] = message.without_letter
        ? [
              'Die Person meldet sich ohne Brief an. Bitte fragen Sie vor dem Übernehmen persönlich oder über eine bereits bekannte Telefonnummer nach.',
          ]
        : [];
    if (message.kind === 'note') {
        return [
            'Dieser Hinweis ändert keine Personalien. Was nötig ist, tragen Sie selbst nach.',
        ];
    }
    if (message.changes.every((c) => c.current === c.reported)) {
        hints.push('Der gemeldete Wert steht bereits in den Personalien.');
    }
    if (message.kind === 'email') {
        hints.push(
            `${message.person} muss die neue Adresse erneut bestätigen.`,
        );
    }
    if (message.kind === 'second_guardian') {
        hints.push(
            secondPersonText(message),
            'Die Person wird beim Kind neu erfasst. Einen Elternzugang erhält sie damit noch nicht.',
        );
    }
    if (message.kind === 'address') {
        if (
            message.person === null &&
            message.changes.every((c) => c.current === null)
        ) {
            hints.push(
                'Beim Kind fehlt diese Angabe. Bitte klären, ob sie absichtlich fehlt, zum Beispiel weil das Kind nicht bei dieser Person wohnt.',
            );
        }
        if (message.reveals) {
            hints.push(revealText(message));
        }
        hints.push(
            message.related.length > 0
                ? `Zur Adresse von ${message.person ?? message.student} ist auch gemeldet: ${message.related.join(', ')}. Bitte zusammen prüfen.`
                : 'Von der Adresse ist nur diese Angabe gemeldet. Bitte prüfen, ob Strasse, PLZ und Ort danach zusammenpassen.',
        );
    }

    return hints;
}

/**
 * Gemeldeten Wert in gleichen Anfang, geänderten Teil und gleiches Ende zerlegen. Ohne bisherigen Wert oder ohne
 * Gemeinsamkeit ist alles geändert.
 */
export function splitChange(
    current: string | null,
    reported: string,
): [string, string, string] {
    const before = Array.from(current ?? '');
    const after = Array.from(reported);
    const max = Math.min(before.length, after.length);
    let start = 0;
    while (start < max && before[start] === after[start]) {
        start++;
    }
    let end = 0;
    while (
        end < max - start &&
        before[before.length - 1 - end] === after[after.length - 1 - end]
    ) {
        end++;
    }

    return [
        after.slice(0, start).join(''),
        after.slice(start, after.length - end).join(''),
        after.slice(after.length - end).join(''),
    ];
}
