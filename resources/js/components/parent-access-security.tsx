import { RuleDetails, RuleNote } from '@/components/rule-notes';

const TITLE = 'Sicherheit und Löschung';

const RULES = [
    'Nach 10 falschen Codes ist ein Zugang gesperrt.',
    'Entsperren kann nur die Verwaltung.',
    'Entsperren, Widerrufen und der Vermerk «kein Elternzugang» verlangen eine erneute Zwei-Faktor-Bestätigung, wenn die letzte mehr als 60 Minuten zurückliegt. Beim Entfernen des Vermerks, beim Aufheben und beim Auslösen von Bestätigung, Link und Brief sind es 10 Minuten.',
    'Beim Abschluss der Einschulung werden alle Elternzugänge automatisch gelöscht.',
];

/** Regeln im Stil «Klassisch»: immer offen, als Liste im Abschnitt. */
export function ParentAccessRules() {
    return (
        <ul className="flex list-disc flex-col gap-2 pl-5 text-sm">
            {RULES.map((rule) => (
                <li key={rule} className="max-w-4xl">
                    {rule}
                </li>
            ))}
        </ul>
    );
}

/** Regeln der Elternzugänge (#224, #590), aufklappbar unter der Liste. */
export function ParentAccessSecurity() {
    return <RuleDetails title={TITLE} rules={RULES} />;
}

/** Die zwei wichtigsten Regeln, solange es noch keine Zugänge gibt. */
export function ParentAccessSecurityNote() {
    return (
        <RuleNote
            title={TITLE}
            rules={[
                'Nach 10 falschen Codes kann nur die Verwaltung den Zugang entsperren.',
                'Beim Abschluss der Einschulung werden alle Elternzugänge gelöscht.',
            ]}
        />
    );
}
