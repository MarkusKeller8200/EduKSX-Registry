import { router, useForm } from '@inertiajs/react';
import { Alert, AlertDialog, Button, RadioGroup } from '@eduksx/ui';
import { useState } from 'react';
import { PageSection } from '@/components/page-layout';
import type { ReopeningReview } from '@/types/accounts';

/**
 * Nach dem letzten Öffnen von Hand noch einmal öffnen (#484): Eine Person nennt den Grund, eine zweite prüft und bestätigt
 * ihn. Wer was darf, prüft der Server.
 */
export default function AccountReopeningSection({
    base,
    review,
}: {
    base: string;
    review: ReopeningReview;
}) {
    const form = useForm({ grund: '' });
    const [confirm, setConfirm] = useState(false);
    const [busy, setBusy] = useState(false);
    const { request } = review;
    const post = (step: string) =>
        router.post(
            `${base}/${step}`,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );

    return (
        <PageSection
            id="oeffnen"
            title="Öffnen nach Prüfung"
            columns={1}
            description={
                <p>
                    Nur wenn sich die Person nicht anmelden konnte. Eine zweite
                    Person der Administration prüft den Grund und bestätigt.
                    Danach gilt eine Frist von 90 Tagen, und von Hand öffnet das
                    Konto niemand mehr, bis sich die Person angemeldet hat.
                </p>
            }
        >
            {request ? (
                <div className="flex flex-col gap-3">
                    <Alert variant="info">
                        {`Beantragt von ${request.requester_name}: «${request.reason}» Der Antrag gilt bis ${request.expires_at} Uhr. Bitte vor dem Bestätigen prüfen, ob der Grund zutrifft, zum Beispiel bei der Person.`}
                    </Alert>
                    {request.block_reason && !request.is_own ? (
                        <Alert variant="warning">{request.block_reason}</Alert>
                    ) : null}
                    <div className="flex flex-wrap gap-2">
                        {request.block_reason === null ? (
                            <Button
                                loading={busy}
                                onClick={() => setConfirm(true)}
                            >
                                Bestätigen und entsperren
                            </Button>
                        ) : null}
                        <Button
                            variant="outline"
                            loading={busy}
                            onClick={() => post('oeffnen-ablehnen')}
                        >
                            {request.is_own
                                ? 'Antrag zurückziehen'
                                : 'Antrag ablehnen'}
                        </Button>
                    </div>
                </div>
            ) : review.problem ? (
                <Alert variant="info">{review.problem}</Alert>
            ) : review.reasons.length === 0 ? (
                <Alert variant="info">
                    Keiner der zwei Gründe trifft zu: Das Konto war in der Frist
                    mit EduKSX-Ident verknüpft, und das Sicherheitsprotokoll
                    nennt keine Sperre durch die Schule. Von Hand lässt es sich
                    darum nicht öffnen.
                </Alert>
            ) : (
                <form
                    className="flex max-w-xl flex-col gap-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(`${base}/oeffnen-beantragen`, {
                            preserveScroll: true,
                        });
                    }}
                >
                    <RadioGroup
                        legend="Weshalb konnte sich die Person nicht anmelden?"
                        name="grund"
                        required
                        value={form.data.grund}
                        onChange={(value) => form.setData('grund', value)}
                        error={form.errors.grund}
                        options={review.reasons}
                    />
                    <div>
                        <Button
                            type="submit"
                            variant="outline"
                            loading={form.processing}
                        >
                            Öffnen beantragen
                        </Button>
                    </div>
                </form>
            )}
            <AlertDialog
                open={confirm}
                onOpenChange={setConfirm}
                title="Konto nach Prüfung entsperren?"
                description="Sie bestätigen, dass der Grund zutrifft. Die Person muss sich innert 90 Tagen über EduKSX-Ident mit einer Funktion der Schulverwaltung anmelden. Sonst wird das Konto wieder gesperrt, und von Hand öffnet es niemand mehr. Die Person erhält eine Mitteilung mit dem Datum."
                confirmLabel="Entsperren"
                onConfirm={() => {
                    setConfirm(false);
                    post('oeffnen-bestaetigen');
                }}
            />
        </PageSection>
    );
}
