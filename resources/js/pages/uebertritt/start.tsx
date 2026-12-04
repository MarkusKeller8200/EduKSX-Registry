import { Head, router, usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import TransitionLayout from '@/layouts/transition-layout';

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
    const [hasToken] = useState(() =>
        typeof window !== 'undefined'
            ? new URLSearchParams(window.location.hash.slice(1)).has('t')
            : false,
    );

    useEffect(() => {
        const token = new URLSearchParams(window.location.hash.slice(1)).get(
            't',
        );
        if (window.location.hash) {
            // Token nie in Adresszeile oder Verlauf stehen lassen
            window.history.replaceState(null, '', window.location.pathname);
        }
        if (token) {
            router.post('/uebertritt/einladung', { token });
        } else if (signedIn) {
            router.visit('/uebertritt/klasse');
        }
    }, [signedIn]);

    return (
        <TransitionLayout>
            <Head title="Übertritt" />
            <h1 className="text-2xl font-semibold tracking-tight">
                Übertritt in die Sekundarstufe
            </h1>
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
