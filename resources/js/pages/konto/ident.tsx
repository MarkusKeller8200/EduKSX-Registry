import { Head, router } from '@inertiajs/react';
import { Alert, AlertDialog, Button } from '@eduksx/ui';
import { useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type State = {
    blocked_at: string | null;
    released_until: string | null;
    released_elsewhere: boolean;
};
type Link = { issuer: string; subject: string; linked_at: string };

/**
 * Eigene Verknüpfung mit EduKSX-Ident (#430): alle gespeicherten Angaben ansehen und lösen. Verknüpft wird nur über die
 * Anmeldeseite. Lösen verlangt eine frische Bestätigung mit dem zweiten Faktor.
 */
export default function IdentAccount({
    enabled,
    links,
    state,
    decision,
    awaitedUntil,
    reopenings,
    identityBlockedUntil,
    rolesFromIdent,
    dormant,
    identOnlySince,
    loginDueOn,
    holdOnlyOn,
    endsSooner,
}: {
    enabled: boolean;
    links: Link[];
    /** Sperre nach dem Lösen durch die Administration (#442) */
    state: State;
    /** Entscheid der Administration zur gelösten Anmeldung (#477) */
    decision: { decision: string; until: string } | null;
    /** Dieses Konto ist für eine falsch verknüpfte Anmeldung freigegeben, bis dann (#477) */
    awaitedUntil: string | null;
    /** Öffnungen von Hand seit der letzten passenden Anmeldung (#484) */
    reopenings: {
        count: number;
        last: boolean;
        reviewed: boolean;
        paused_days: number;
        /** Führt EduKSX-Ident die Schule? Nur dann gilt «letztes Mal» */
        led: boolean;
    } | null;
    /** Bis dann passt die gelöste Anmeldung nur zu diesem Konto (#432) */
    identityBlockedUntil: string | null;
    /** Rollen und zweiter Faktor kommen aus Ident (#432) */
    rolesFromIdent: boolean;
    /** Funktionen in der Registry, die seit dem Verknüpfen ruhen */
    dormant: { label: string; since: string; until: string | null }[];
    /** Bei der ersten Anmeldung über Ident entstanden, ohne eigenes Passwort (#432) */
    identOnlySince: string | null;
    /** Frist zur Anmeldung nach dem Wiederöffnen des Kontos (#432) */
    loginDueOn: string | null;
    /** seither nur Anmeldungen mit einer Funktion für den Halt */
    holdOnlyOn: string | null;
    endsSooner: boolean;
}) {
    const [busy, setBusy] = useState(false);
    const [confirm, setConfirm] = useState(false);

    return (
        <AdminLayout>
            <Head title="Anmeldung mit EduKSX-Ident" />
            <PageBand title="Anmeldung mit EduKSX-Ident">
                {identOnlySince
                    ? `Ihr Konto entstand am ${formatDate(identOnlySince)} bei der ersten Anmeldung über EduKSX-Ident. Es hat kein eigenes Passwort.`
                    : rolesFromIdent
                      ? 'Mit einer Verknüpfung gelten Ihre Rechte aus EduKSX-Ident. Mit E-Mail und Passwort angemeldet haben Sie dann keine Rechte in der Registry.'
                      : 'Mit einer Verknüpfung melden Sie sich auch über EduKSX-Ident an. E-Mail und Passwort bleiben gültig, der Code aus der Authenticator-App bleibt nötig.'}
            </PageBand>
            <PageSection title="Verknüpfung" columns={1}>
                {holdOnlyOn ? (
                    <Alert variant="info">
                        {`Seit dem ${formatDate(holdOnlyOn)} melden Sie sich nur mit einer Funktion für den Halt im Sicherheitsprotokoll an. Offen sind deshalb nur die Seiten zum Halt. Eine Anmeldung mit einer Funktion der Schulverwaltung öffnet das Konto wieder ganz.${loginDueOn ? ` Bis ${formatDate(loginDueOn)} läuft noch die Frist nach dem letzten Öffnen; danach bleiben nur die Seiten zum Halt offen.` : ''} Nach 12 Monaten ohne Anmeldung wird das Konto gesperrt.`}
                    </Alert>
                ) : loginDueOn ? (
                    <Alert variant="info">
                        {`Ihr Konto war gesperrt und ist wieder offen. Melden Sie sich bis ${formatDate(loginDueOn)} mit EduKSX-Ident an. Nur eine Anmeldung mit einer Funktion der Schulverwaltung in der Registry beendet diese Frist; sonst wird das Konto danach wieder gesperrt.${endsSooner ? ' Nach 12 Monaten ohne Anmeldung kann das früher geschehen.' : ''}`}
                    </Alert>
                ) : null}
                {reopenings ? (
                    <p>
                        {reopenings.count > 0
                            ? `Seit Ihrer letzten Anmeldung über EduKSX-Ident mit einer Funktion der Schulverwaltung hat die Administration Ihr Konto ${reopenings.count === 1 ? 'einmal' : `${reopenings.count}-mal`} von Hand mit einer Frist geöffnet.${!reopenings.led && reopenings.last ? ` Das letzte Öffnen von Hand${reopenings.reviewed ? ', nach einer Prüfung durch zwei Personen,' : ''} ist damit gebraucht. Das gilt nur, wenn Ihre Schule wieder EduKSX-Ident zugeordnet ist.` : reopenings.reviewed ? ' Es war das letzte Mal, nach einer Prüfung durch zwei Personen.' : reopenings.last ? ' Es war das letzte Mal, ausser nach einer Prüfung durch zwei Personen.' : ''} `
                            : null}
                        {reopenings.paused_days > 0
                            ? `Ihre Frist ruhte ${reopenings.paused_days === 1 ? 'einen Tag' : `${reopenings.paused_days} Tage`}, weil die Anmeldung mit EduKSX-Ident nicht möglich war. `
                            : null}
                        Diese Angaben löscht die Registry mit Ihrer nächsten
                        Anmeldung über EduKSX-Ident mit einer Funktion der
                        Schulverwaltung, spätestens 12 Monate nach dem Ende der
                        Zuordnung Ihrer Schule zu EduKSX-Ident oder mit dem
                        Konto.
                    </p>
                ) : null}
                {!enabled ? (
                    <Alert variant="info">
                        Die Anmeldung mit EduKSX-Ident ist zurzeit
                        ausgeschaltet.
                    </Alert>
                ) : null}
                {decision?.decision === 'new_account' ? (
                    <Alert variant="info">
                        {`Die Administration hat für Sie ein neues Konto freigegeben. Melden Sie sich bis ${decision.until} Uhr mit EduKSX-Ident an; dann entsteht es. Dieses Konto wird dabei gesperrt, und die Schule prüft, ob sie es löscht. Rechte gehen nicht über.`}
                    </Alert>
                ) : null}
                {decision?.decision === 'other_account' ? (
                    <Alert variant="info">
                        Die Anmeldung bei EduKSX-Ident, die mit Ihrem Konto
                        verknüpft war, gehört nicht dazu. Die Administration
                        berichtigt das. Ihr Konto bleibt bestehen.
                    </Alert>
                ) : null}
                {awaitedUntil && links.length === 0 ? (
                    <Alert variant="info">
                        {`Die Administration hat dieses Konto für die Verknüpfung mit EduKSX-Ident freigegeben, bis ${awaitedUntil} Uhr. Melden Sie sich ab, wählen Sie auf der Anmeldeseite «Mit EduKSX-Ident anmelden» und bestätigen Sie es mit Passwort und Code.`}
                    </Alert>
                ) : null}
                {links.length === 0 &&
                state.blocked_at &&
                !decision &&
                state.released_elsewhere ? (
                    <Alert variant="info">
                        Die Administration klärt, ob die gelöste Anmeldung bei
                        EduKSX-Ident zu einem anderen Konto gehört. Bis dahin
                        lässt sie sich mit diesem Konto nicht verknüpfen.
                    </Alert>
                ) : null}
                {links.length === 0 &&
                state.blocked_at &&
                !decision &&
                !state.released_elsewhere ? (
                    <Alert variant="info">
                        {`Ihre Verknüpfung wurde am ${formatDate(state.blocked_at)} durch die Administration oder wegen einer Änderung an Ihrem Konto gelöst. `}
                        {state.released_until
                            ? `Neu verknüpfen können Sie bis ${state.released_until} Uhr.`
                            : 'Neu verknüpfen können Sie erst, wenn die Administration es freigibt.'}
                        {identityBlockedUntil
                            ? ` Bis längstens ${formatDate(identityBlockedUntil)} lässt sich Ihre bisherige Anmeldung bei EduKSX-Ident nur mit diesem Konto verknüpfen; ein neues Konto entsteht so lange nicht. War sie mit dem falschen Konto verknüpft, melden Sie sich bei der Administration.`
                            : null}
                    </Alert>
                ) : null}
                {identityBlockedUntil ? (
                    <p className="text-sm text-muted-foreground">
                        {`Bis längstens ${formatDate(identityBlockedUntil)} speichert die Registry einen Prüfwert Ihrer gelösten Anmeldung bei EduKSX-Ident, nicht Ihre Kennung.`}
                    </p>
                ) : null}
                {links.length === 0 ? (
                    decision ||
                    state.released_elsewhere ||
                    (state.blocked_at &&
                        !state.released_until) ? null : !enabled ? (
                        <p>Ihr Konto ist nicht verknüpft.</p>
                    ) : (
                        <p>
                            Ihr Konto ist nicht verknüpft. So verknüpfen Sie es:
                            abmelden, auf der Anmeldeseite «Mit EduKSX-Ident
                            anmelden» wählen und dieses Konto einmal mit
                            Passwort und Code bestätigen.
                        </p>
                    )
                ) : (
                    <>
                        {links.map((link) => (
                            <dl
                                key={`${link.issuer}|${link.subject}`}
                                className="grid gap-x-6 gap-y-1 sm:grid-cols-[auto_1fr]"
                            >
                                <dt className="text-muted-foreground">
                                    Verknüpft seit
                                </dt>
                                <dd>{formatDate(link.linked_at)}</dd>
                                <dt className="text-muted-foreground">
                                    Anmeldedienst
                                </dt>
                                <dd className="break-all">{link.issuer}</dd>
                                <dt className="text-muted-foreground">
                                    Ihre Kennung dort
                                </dt>
                                <dd className="break-all">{link.subject}</dd>
                            </dl>
                        ))}
                        <p className="text-sm text-muted-foreground">
                            Weitere Angaben aus EduKSX-Ident speichert die
                            Registry nicht.
                            {identOnlySince
                                ? ' Die Verknüpfung ist Ihre einzige Anmeldung und lässt sich darum hier nicht lösen. Haben Sie den Zugang zu EduKSX-Ident verloren, melden Sie sich bei der Administration der Schule.'
                                : ' Nach dem Lösen melden Sie sich mit E-Mail und Passwort an.'}
                            {rolesFromIdent && !identOnlySince
                                ? ' Bisherige Funktionen in der Registry ruhen weiter; ob sie wieder gelten, entscheidet eine andere Person.'
                                : null}
                        </p>
                        {identOnlySince ? null : (
                            <div>
                                <Button
                                    variant="outline"
                                    loading={busy}
                                    onClick={() => setConfirm(true)}
                                >
                                    Verknüpfung lösen
                                </Button>
                            </div>
                        )}
                    </>
                )}
            </PageSection>
            {dormant.length > 0 ? (
                <PageSection title="Ruhende Funktionen" columns={1}>
                    <p>
                        Diese Funktionen in der Registry gelten zurzeit nicht.
                        Nach zwölf Monaten Ruhen enden sie.
                    </p>
                    <ul className="list-disc pl-6">
                        {dormant.map((row) => (
                            <li key={`${row.label}|${row.since}`}>
                                {`${row.label}, ruht seit ${formatDate(row.since)}${row.until ? `, befristet bis ${formatDate(row.until)}` : ''}`}
                            </li>
                        ))}
                    </ul>
                </PageSection>
            ) : null}
            <AlertDialog
                open={confirm}
                onOpenChange={setConfirm}
                title="Verknüpfung lösen?"
                description={`Sie melden sich danach mit E-Mail und Passwort an. Ihre Sitzungen auf anderen Geräten enden sofort. Haben Sie sich jetzt über EduKSX-Ident angemeldet, endet auch diese Sitzung.${enabled ? ' Neu verknüpfen können Sie jederzeit über die Anmeldeseite.' : ''}`}
                confirmLabel="Lösen"
                onConfirm={() => {
                    setConfirm(false);
                    router.delete('/konto/ident', {
                        preserveScroll: true,
                        onStart: () => setBusy(true),
                        onFinish: () => setBusy(false),
                    });
                }}
            />
        </AdminLayout>
    );
}
