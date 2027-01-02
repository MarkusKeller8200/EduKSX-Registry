import { router } from '@inertiajs/react';
import { Alert, AlertDialog, Button } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import { PageSection, SectionNote } from '@/components/page-layout';
import { requestStepUp } from '@/lib/step-up';
import { supplementPhase } from '@/lib/supplement-clock';
import type { SupplementPhase } from '@/lib/supplement-clock';

/** Beilage «Fördermassnahmen» ohne Konto (#1044, KONZEPT-IDENT UT9) */
export type GuestSupplement = {
    /** so lange gilt der Code noch */
    seconds: number;
    /** eigene Fassung vorhanden */
    exists: boolean;
    /** Fassungen der anderen Lehrpersonen derselben Klasse, nur zum Lesen */
    others: { author: string; lines: { label: string; text: string }[] }[];
};

/**
 * Nach Ablauf des Codes sind die Werte weg: ohne eigene Eingaben zurück zum Code, sonst verdeckt, und die Angaben anderer
 * Lehrpersonen sind auch aus dem Speicher der Seite (2790).
 */
export function useSupplementPhase(
    guest: GuestSupplement | undefined,
    dirty: boolean,
    url: string,
): SupplementPhase {
    const [seen, setSeen] = useState<{
        guest: GuestSupplement;
        phase: SupplementPhase;
    } | null>(null);

    useEffect(() => {
        if (guest === undefined) {
            return;
        }
        const until = Date.now() + guest.seconds * 1000;
        const check = () => {
            const phase = supplementPhase(until, Date.now());
            setSeen((last) =>
                last?.guest === guest && last.phase === phase
                    ? last
                    : { guest, phase },
            );
        };
        const timer = window.setInterval(check, 2000);
        document.addEventListener('visibilitychange', check);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', check);
        };
    }, [guest]);

    const phase =
        guest?.seconds === 0
            ? 'over'
            : seen !== null && seen.guest === guest
              ? seen.phase
              : 'open';
    const over = phase === 'over';
    useEffect(() => {
        if (!over || guest === undefined) {
            return;
        }
        // «Zurück» im Browser zeigt die Werte auch nicht mehr
        router.clearHistory();
        if (dirty) {
            router.replaceProp('guest', { ...guest, seconds: 0, others: [] });
        } else {
            router.visit(url, { replace: true });
        }
        // nur beim Ablauf, nicht bei späteren Eingaben
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [over]);

    return phase;
}

/** Statt der Seite, solange der Code abgelaufen ist und eigene Eingaben warten */
export function SupplementLocked({ url }: { url: string }) {
    const [failed, setFailed] = useState(false);
    const [loading, setLoading] = useState(false);
    const load = () => {
        const fail = () => {
            setFailed(true);

            return false as const;
        };
        router.reload({
            only: ['guest'],
            onStart: () => {
                setFailed(false);
                setLoading(true);
            },
            onFinish: () => setLoading(false),
            onHttpException: fail,
            onNetworkError: fail,
        });
    };

    return (
        <PageSection number={1} title="Code abgelaufen" columns={1}>
            <Alert variant="warning">
                Die Angaben sind ausgeblendet. Ihre nicht gespeicherten Eingaben
                sind noch da, solange diese Seite offen bleibt. Die
                Sekundarschule nennt Ihnen einen neuen Code.
            </Alert>
            {failed ? (
                <Alert variant="destructive">
                    Die Seite liess sich nicht laden. Bitte versuchen Sie es
                    nochmals.
                </Alert>
            ) : null}
            <div className="flex flex-wrap gap-2">
                <Button
                    loading={loading}
                    onClick={() =>
                        void requestStepUp({
                            step_up: 'office',
                            url,
                            reading:
                                'Danach sehen Sie Ihre Eingaben wieder. Gespeichert sind sie noch nicht.',
                        }).then((confirmed) => {
                            if (confirmed) {
                                load();
                            }
                        })
                    }
                >
                    Neuen Code eingeben …
                </Button>
                {failed ? (
                    <Button variant="outline" loading={loading} onClick={load}>
                        Nochmals laden
                    </Button>
                ) : null}
            </div>
        </PageSection>
    );
}

export function SupplementOthers({
    number,
    others,
}: {
    number: number;
    others: GuestSupplement['others'];
}) {
    return others.length === 0 ? null : (
        <PageSection
            number={number}
            title="Von anderen Lehrpersonen der Klasse"
            columns={1}
            description={
                <SectionNote>
                    Nur zum Lesen. Stimmt etwas nicht, sprechen Sie mit der
                    Lehrperson.
                </SectionNote>
            }
        >
            {others.map((version, index) => (
                <section key={index} className="flex flex-col gap-2">
                    <h3 className="font-medium">{version.author}</h3>
                    {version.lines.length === 0 ? (
                        <p>Keine Angaben.</p>
                    ) : (
                        <dl className="grid gap-x-6 gap-y-1 sm:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                            {version.lines.map((line, i) => (
                                <div key={i} className="contents">
                                    <dt className="text-muted-foreground">
                                        {line.label}
                                    </dt>
                                    <dd className="wrap-anywhere whitespace-pre-line">
                                        {line.text}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    )}
                </section>
            ))}
        </PageSection>
    );
}

/** Löscht nur die eigene Fassung; der Text ist immer derselbe, auch wenn sonst nichts erfasst ist */
export function SupplementDelete({
    url,
    version,
    exists,
}: {
    url: string;
    version: number;
    exists: boolean;
}) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                variant="outline"
                disabled={!exists}
                onClick={() => setOpen(true)}
            >
                Meine Angaben löschen …
            </Button>
            <AlertDialog
                open={open}
                onOpenChange={setOpen}
                title="Ihre Angaben löschen?"
                description="Gelöscht wird nur, was Sie selbst in dieser Beilage erfasst haben. Fragen zu weiteren Angaben beantwortet die Sekundarschule."
                confirmLabel="Löschen"
                cancelLabel="Abbrechen"
                tone="destructive"
                onConfirm={() => {
                    setOpen(false);
                    router.delete(url, {
                        data: { lock_version: version },
                        preserveState: 'errors',
                    });
                }}
            />
        </>
    );
}
