import { Head, router, usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import { PictureBand } from '@/components/picture-band';
import TransitionLayout from '@/layouts/transition-layout';
import { forgetLinkToken, linkToken } from '@/lib/link-token';

/**
 * Einstieg über den persönlichen Link (Konzept §3, Auflage 4): Das Token steht im URL-Fragment (#t=…), wird per POST
 * übergeben und sofort aus der Adresse entfernt. Vor dem Code keine Personendaten.
 */
export default function TransitionStart({
    contact,
    signedIn,
}: {
    contact: string;
    signedIn: boolean;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [hasToken] = useState(() => linkToken() !== null);

    useEffect(() => {
        const token = linkToken();
        forgetLinkToken();
        if (token) {
            router.post('/uebertritt/einladung', { token });
        } else if (signedIn) {
            router.visit('/uebertritt/uebersicht');
        }
    }, [signedIn]);

    return (
        <TransitionLayout>
            <Head title="Übertritt" />
            <PictureBand
                title="Übertritt in die Sekundarstufe"
                page="teacher_start"
            />
            {errors.token ? (
                <Alert variant="destructive" announce>
                    {errors.token}
                </Alert>
            ) : null}
            {hasToken && !errors.token ? (
                <p aria-busy="true">Wird geladen …</p>
            ) : (
                <p>
                    Bitte öffnen Sie den persönlichen Link aus der E-Mail der
                    Sekundarschule. Fragen: {contact}
                </p>
            )}
        </TransitionLayout>
    );
}
