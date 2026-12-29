import { plural } from '@/lib/class-review';
import { formatDate } from '@/types/shared';

/** Rückfrage «Einschulung abschliessen?» (H2, #513, #869): was noch offen ist und was der Abschluss auslöst, als kurze Listen. */
export function closingLists({
    open_students_count: openStudents,
    running_signatures_count: signatures,
    class_announcement_until: announcement,
}: {
    open_students_count: number | null;
    running_signatures_count: number;
    class_announcement_until: string | null;
}): { title: string; items: string[] }[] {
    const open = [
        openStudents !== null && openStudents > 0
            ? `${plural(openStudents, 'Kind', 'Kinder')} ohne abgeschlossenes Formular`
            : null,
        signatures > 0
            ? `${plural(signatures, 'laufende digitale Unterschrift', 'laufende digitale Unterschriften')}, auch zur Beilage «Fördermassnahmen»: Der Abschluss zieht sie zurück`
            : null,
    ].filter((item): item is string => item !== null);

    return [
        { title: 'Noch offen', items: open },
        {
            title: 'Endet sofort',
            items: [
                'Zugänge der Klassenlehrpersonen, Schulgemeinden und Eltern',
                ...(announcement === null
                    ? []
                    : [
                          `Klassenzuteilung im Elternzugang, sonst sichtbar bis ${formatDate(announcement)}`,
                      ]),
                'Bearbeiten: Alle übrigen Angaben sind nur noch lesbar',
            ],
        },
        {
            title: 'Wird endgültig gelöscht',
            items: [
                'Rückmeldungen der Eltern und Antworten zur Vorinformation',
                'Zeitfenster für Gespräche mit Buchungen und Verzichten',
                'Elterninformationen und provisorische Zuteilungen',
            ],
        },
    ].filter((list) => list.items.length > 0);
}
