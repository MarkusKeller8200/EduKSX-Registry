import { Link, usePage } from '@inertiajs/react';
import { Alert, Button } from '@eduksx/ui';
import { formatDate, type SharedProps } from '@/types/shared';
import type { PlanningRound } from '@/types/planning-round';

/** Hinweise über den Reitern: abgeschlossen, wieder geöffnet, gesperrt, vorbereitet, Schuljahr begonnen, Fehler. */
export function PlanningNotices({
    round,
    canOpenClose,
    identClosingPendingSince,
    identClosedFirst,
    onConfirmState,
}: {
    round: PlanningRound;
    canOpenClose: boolean;
    /** Tag des Abschlusses, solange ihn EduKSX-Ident nicht bestätigt hat */
    identClosingPendingSince: string | null;
    /** In EduKSX-Ident abgeschlossen, hier noch offen */
    identClosedFirst: boolean;
    onConfirmState: () => void;
}) {
    const { auth, errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const closed = round.status === 'closed';
    const draft = round.status === 'draft';
    const held = round.held_since !== null;
    // Fehler ohne eigenes Feld auf der Seite
    const error = [
        'close',
        'open',
        'reopen',
        'restored',
        'reason',
        'reminder',
        'round',
        'archived',
        'confirm',
        'planning',
        'schedule',
        'name',
        'lock_version',
    ]
        .map((key) => errors[key])
        .find(Boolean);

    return (
        <>
            {closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen
                    {round.closed_at ? ` (${formatDate(round.closed_at)})` : ''}
                    . Alle Angaben sind nur noch lesbar, die Links der
                    Klassenlehrpersonen gelten nicht mehr.
                </Alert>
            ) : null}
            {identClosingPendingSince ? (
                <Alert variant="warning">
                    Der Abschluss vom {formatDate(identClosingPendingSince)} ist
                    in EduKSX-Ident noch nicht bestätigt. In der Registry gibt
                    es über EduKSX-Ident trotzdem keinen Zugang mehr. Die
                    Registry wiederholt die Meldung.
                </Alert>
            ) : null}
            {round.reopened ? (
                <Alert variant="info">
                    Die Einschulung ist für Korrekturen wieder geöffnet. Sie
                    schliesst nach dem {formatDate(round.reopening_ends_on)} von
                    selbst.
                    {round.access_ended
                        ? ''
                        : ' Frühere Zugänge bleiben beendet. Klassenlehrpersonen und Schulgemeinden lassen sich nur einzeln neu einladen, Eltern erhalten keinen Zugang mehr.'}
                </Alert>
            ) : null}
            {held ? (
                <Alert
                    variant="warning"
                    title="Gesperrt nach dem Zurückspielen einer Sicherung"
                    action={
                        canOpenClose ? (
                            <Button onClick={onConfirmState}>
                                Stand bestätigen …
                            </Button>
                        ) : undefined
                    }
                >
                    <p>
                        Am {formatDate(round.held_since)} wurde eine Sicherung
                        zurückgespielt
                        {round.held_backup_at
                            ? ` (Stand: ${round.held_backup_at}).`
                            : '. Ihren Stand kennt der Betrieb.'}{' '}
                        Was seither geändert wurde, fehlt hier. Schulgemeinden,
                        Klassenlehrpersonen und Eltern haben keinen Zugang, und
                        es gehen keine Mails zur Einschulung an sie, bis der
                        Stand bestätigt ist.
                    </p>
                    <p className="mt-2">Bitte vorher prüfen und nachtragen:</p>
                    <ul className="list-disc pl-5">
                        <li>
                            <Link
                                href={`/verwaltung/einschulungen/${round.id}/klassen`}
                                className="underline"
                            >
                                Klassen und Zugänge
                            </Link>
                            : widerrufene Links, geänderte Adressen
                        </li>
                        {auth?.can['parent_access.write'] === true ? (
                            <li>
                                <Link
                                    href={`/verwaltung/einschulungen/${round.id}/elternzugaenge`}
                                    className="underline"
                                >
                                    Elternzugänge
                                </Link>
                                : widerrufene Zugänge, Vermerke «kein
                                Elternzugang»
                            </li>
                        ) : null}
                        <li>
                            bei den Kindern: Vermerke «keine Zustellung», «nicht
                            eintretend»
                        </li>
                        <li>
                            Schulgemeinden: seither gesperrte Konten der
                            Primar-Verwaltung wieder sperren
                        </li>
                        <li>
                            Digitale Unterschriften: Beim Dienst laufende
                            Aufträge laufen weiter; noch nicht versendete bitte
                            nach dem Bestätigen neu senden
                        </li>
                    </ul>
                    <p className="mt-2">
                        Der Betrieb gibt eine Liste der seither beendeten
                        Zugänge. War die Einschulung schon abgeschlossen, bitte
                        erneut abschliessen, statt den Stand zu bestätigen.
                        {canOpenClose
                            ? ''
                            : ' Bestätigen kann eine Person mit dem Recht «Übertritt eröffnen, abschliessen und wieder öffnen».'}
                    </p>
                </Alert>
            ) : null}
            {draft && !round.access_ended ? (
                <Alert variant="info">
                    Die Einschulung ist vorbereitet. Schulgemeinden und
                    Klassenlehrpersonen erhalten erst nach dem Eröffnen Zugang.
                    {canOpenClose
                        ? ''
                        : ' Eröffnen kann sie eine Person mit dem Recht «Übertritt eröffnen, abschliessen und wieder öffnen».'}
                </Alert>
            ) : null}
            {identClosedFirst ? (
                <Alert variant="warning">
                    In EduKSX-Ident ist dieser Übertritt schon abgeschlossen.
                    Zugänge über EduKSX-Ident gelten nicht mehr und leben nicht
                    wieder auf.{' '}
                    {held
                        ? 'Vermutlich war die Einschulung auch hier schon abgeschlossen. Bitte prüfen und erneut abschliessen.'
                        : 'Die Einschulung hier ist weiter offen; andere Zugänge gelten bis zum Abschluss.'}
                </Alert>
            ) : null}
            {!closed && round.access_ended ? (
                <Alert variant="warning">
                    {draft
                        ? `Das Sek-Schuljahr hat am ${formatDate(round.access_ends_on)} begonnen. Die Einschulung lässt sich nicht mehr eröffnen. Bitte das Schuljahr prüfen.`
                        : `Das Sek-Schuljahr hat am ${formatDate(round.access_ends_on)} begonnen. Schulgemeinden, Klassenlehrpersonen und Eltern haben keinen Zugang mehr. Bitte die Einschulung abschliessen.`}
                </Alert>
            ) : null}
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
        </>
    );
}
