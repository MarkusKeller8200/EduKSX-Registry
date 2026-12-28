import { Head } from '@inertiajs/react';
import { PageBand, PageSection } from '@/components/page-layout';
import ParentLayout from '@/layouts/parent-layout';
import { useParentText } from '@/lib/parent-language';

/**
 * Nach dem Abmelden bzw. dem Ende der Sitzung (#224, Auflage 736): ohne Personendaten. Die Browser-Historie der
 * Elternseiten ist verschlüsselt und beim Abmelden geleert; «Zurück» zeigt keine Daten mehr.
 */
export default function ParentSignedOut({
    withoutLetter,
}: {
    /** nur nach dem Systemschalter, nie nach dem Zugang (#745) */
    withoutLetter: boolean;
}) {
    const { t } = useParentText();
    return (
        <ParentLayout>
            <Head title={t('Abgemeldet – Zugang Übertritt')} />
            <PageBand title={t('Zugang Übertritt')} />
            <PageSection number={1} title={t('Wieder anmelden')} columns={1}>
                <p>
                    {withoutLetter
                        ? t(
                              'Öffnen Sie den persönlichen Link aus der E-Mail der Schule. Geben Sie dann den Code vom Brief ein oder fordern Sie, wenn mit der Klassenlehrperson so abgemacht, einen Code per E-Mail an.',
                          )
                        : t(
                              'Öffnen Sie den persönlichen Link aus der E-Mail der Schule und geben Sie den Code vom Brief ein. Danach erhalten Sie einen kurzen Code per E-Mail.',
                          )}
                </p>
                <p className="text-sm text-muted-foreground">
                    {t(
                        'Auf einem fremden Gerät schliessen Sie am besten das Browserfenster.',
                    )}
                </p>
            </PageSection>
        </ParentLayout>
    );
}
