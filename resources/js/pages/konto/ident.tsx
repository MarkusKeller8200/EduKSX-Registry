import { Head, router } from '@inertiajs/react';
import { Alert, AlertDialog, Button } from '@eduksx/ui';
import { useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';

type State = { blocked_at: string | null; released_until: string | null };
type Link = { issuer: string; subject: string; linked_at: string };

/**
 * Eigene Verknüpfung mit EduKSX-Ident (#430): alle gespeicherten Angaben ansehen und lösen. Verknüpft wird nur über die
 * Anmeldeseite. Lösen verlangt eine frische Bestätigung mit dem zweiten Faktor.
 */
export default function IdentAccount({
    enabled,
    links,
    state,
}: {
    enabled: boolean;
    links: Link[];
    /** Sperre nach dem Lösen durch die Administration (#442) */
    state: State;
}) {
    const [busy, setBusy] = useState(false);
    const [confirm, setConfirm] = useState(false);

    return (
        <AdminLayout>
            <Head title="Anmeldung mit EduKSX-Ident" />
            <PageBand title="Anmeldung mit EduKSX-Ident">
                Mit einer Verknüpfung melden Sie sich auch über EduKSX-Ident an.
                E-Mail und Passwort bleiben gültig, der Code aus der
                Authenticator-App bleibt nötig.
            </PageBand>
            <PageSection title="Verknüpfung" columns={1}>
                {!enabled ? (
                    <Alert variant="info">
                        Die Anmeldung mit EduKSX-Ident ist zurzeit
                        ausgeschaltet.
                    </Alert>
                ) : null}
                {links.length === 0 && state.blocked_at ? (
                    <Alert variant="info">
                        {`Ihre Verknüpfung wurde am ${formatDate(state.blocked_at)} durch die Administration oder wegen einer Änderung an Ihrem Konto gelöst. `}
                        {state.released_until
                            ? `Neu verknüpfen können Sie bis ${state.released_until} Uhr.`
                            : 'Neu verknüpfen können Sie erst, wenn die Administration es freigibt.'}
                    </Alert>
                ) : null}
                {links.length === 0 ? (
                    state.blocked_at && !state.released_until ? null : (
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
                            Registry nicht. Nach dem Lösen melden Sie sich mit
                            E-Mail und Passwort an.
                        </p>
                        <div>
                            <Button
                                variant="outline"
                                loading={busy}
                                onClick={() => setConfirm(true)}
                            >
                                Verknüpfung lösen
                            </Button>
                        </div>
                    </>
                )}
            </PageSection>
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
