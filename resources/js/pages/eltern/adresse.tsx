import { Head, router, usePage } from '@inertiajs/react';
import { Alert, Button } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import type { SharedProps } from '@/types/shared';

/**
 * E-Mail-Adresse bestätigen (#224 E1a, Double-Opt-in): Das Token aus dem URL-Fragment bleibt nur im Speicher der Seite
 * und verschwindet sofort aus der Adresse. Bestätigt wird erst mit dem Knopf (POST), nicht beim Öffnen – Linkprüfer
 * der Mailprogramme bestätigen nichts. Keine Personendaten auf der Seite.
 */
export default function ParentAddress({ contact }: { contact: string }) {
    const page = usePage<SharedProps & { errors: Record<string, string> }>();
    const { errors, flash } = page.props;
    const [token] = useState(() =>
        typeof window !== 'undefined'
            ? new URLSearchParams(window.location.hash.slice(1)).get('t')
            : null,
    );
    const [sending, setSending] = useState(false);

    useEffect(() => {
        if (window.location.hash) {
            window.history.replaceState(null, '', window.location.pathname);
        }
    }, []);

    const done = Boolean(flash.status);

    return (
        <ParentLayout>
            <Head title="E-Mail-Adresse bestätigen" />
            <PageBand title="E-Mail-Adresse bestätigen" />
            {errors.token ? (
                <Alert variant="destructive" announce>
                    {errors.token}
                </Alert>
            ) : null}
            {done ? null : token && !errors.token ? (
                <PageSection
                    number={1}
                    title="Adresse bestätigen"
                    columns={1}
                    description={
                        <p>
                            Die Schule möchte Ihnen Informationen zum Übertritt
                            per E-Mail senden. Bitte bestätigen Sie, dass diese
                            Adresse Ihnen gehört.
                            {contact !== '' ? ` Absender: ${contact}.` : null}
                        </p>
                    }
                >
                    <div>
                        <Button
                            size="lg"
                            loading={sending}
                            onClick={() => {
                                setSending(true);
                                router.post(
                                    '/eltern/adresse',
                                    { token },
                                    { onFinish: () => setSending(false) },
                                );
                            }}
                        >
                            Adresse bestätigen
                        </Button>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        Haben Sie die E-Mail nicht erwartet? Dann schliessen Sie
                        diese Seite einfach.
                    </p>
                </PageSection>
            ) : errors.token ? null : (
                <p>
                    Bitte öffnen Sie den Link aus der E-Mail der Schule, um Ihre
                    Adresse zu bestätigen.
                </p>
            )}
        </ParentLayout>
    );
}
