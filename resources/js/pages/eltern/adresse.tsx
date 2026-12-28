import { Head, router, usePage } from '@inertiajs/react';
import { Alert, Button } from '@eduksx/ui';
import { useEffect, useState } from 'react';
import { PageBand, PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import { forgetLinkToken, linkToken } from '@/lib/link-token';
import type { SharedProps } from '@/types/shared';
import { useParentText } from '@/lib/parent-language';

/**
 * E-Mail-Adresse bestätigen (#224 E1a, Double-Opt-in): Das Token aus dem URL-Fragment bleibt nur im Speicher der Seite
 * und verschwindet sofort aus der Adresse. Bestätigt wird erst mit dem Knopf (POST), nicht beim Öffnen – Linkprüfer
 * der Mailprogramme bestätigen nichts. Keine Personendaten auf der Seite.
 */
export default function ParentAddress({ contact }: { contact: string }) {
    const { t, ts } = useParentText();
    const page = usePage<SharedProps & { errors: Record<string, string> }>();
    const { errors, flash } = page.props;
    const [token] = useState(linkToken);
    const [sending, setSending] = useState(false);

    useEffect(forgetLinkToken, []);

    const done = Boolean(flash.status);

    return (
        <ParentLayout>
            <Head title={t('E-Mail-Adresse bestätigen')} />
            <PageBand title={t('E-Mail-Adresse bestätigen')} />
            {errors.token ? (
                <Alert variant="destructive" announce>
                    {ts(errors.token)}
                </Alert>
            ) : null}
            {done ? null : token && !errors.token ? (
                <PageSection
                    number={1}
                    title={t('Adresse bestätigen')}
                    columns={1}
                    description={
                        <p>
                            {t(
                                'Die Schule möchte Ihnen Informationen zum Übertritt per E-Mail senden. Bitte bestätigen Sie, dass diese Adresse Ihnen gehört.',
                            )}
                            {contact !== ''
                                ? t(' Absender: {0}.', contact)
                                : null}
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
                            {t('Adresse bestätigen')}
                        </Button>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {t(
                            'Haben Sie die E-Mail nicht erwartet? Dann schliessen Sie diese Seite einfach.',
                        )}
                    </p>
                </PageSection>
            ) : errors.token ? null : (
                <p>
                    {t(
                        'Bitte öffnen Sie den Link aus der E-Mail der Schule, um Ihre Adresse zu bestätigen.',
                    )}
                </p>
            )}
        </ParentLayout>
    );
}
