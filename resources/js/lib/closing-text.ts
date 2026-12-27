/** Text der Rückfrage «Einschulung abschliessen?»: was noch offen ist und was der Abschluss auslöst (H2, #513). */
export function closingDescription({
    open_students_count: openStudents,
    running_signatures_count: signatures,
}: {
    open_students_count: number;
    running_signatures_count: number;
}): string {
    return [
        openStudents === 0
            ? 'Alle Formulare sind abgeschlossen.'
            : `${openStudents} Kind(er) haben noch kein abgeschlossenes Formular.`,
        signatures === 0
            ? null
            : signatures === 1
              ? 'Eine digitale Unterschrift zu Formular oder Zuteilungsentscheid läuft noch.'
              : `${signatures} digitale Unterschriften zu Formular oder Zuteilungsentscheid laufen noch.`,
        'Der Abschluss zieht alle laufenden Unterschriften zurück, auch zur Rückseite; fertig unterschriebene Dokumente bleiben. Mit dem Abschluss enden alle Zugänge von Klassenlehrpersonen, Schulgemeinden und Eltern. Rückmeldungen der Eltern, ihre Antworten zur Vorinformation, Zeitfenster für Gespräche mit Buchungen und Verzichten, Elterninformationen und provisorische Zuteilungen werden endgültig gelöscht, alle übrigen Angaben sind nur noch lesbar. Die Löschfristen beginnen mit dem Sek-Schuljahr.',
    ]
        .filter(Boolean)
        .join(' ');
}
