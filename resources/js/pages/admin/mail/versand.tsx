import { Head } from '@inertiajs/react';
import MailRoutes from '@/components/mail-routes';
import type { MailRoute, MailRouteOption } from '@/components/mail-routes';
import MailTabs from '@/components/mail-tabs';
import { PageBand, PageSection } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';
import { StepUpAlert } from '@/components/mail-step-up';
import type { MailProps } from '@/components/mail-step-up';

/**
 * Administration › Mail - Kommunikation › Versand nach Mailart (#131, seit #315 eigener Reiter): je Mailart eine
 * aktive, geprüfte Verbindung oder die Standard-Verbindung. Speichern mit frisch bestätigtem zweitem Faktor.
 */
export default function MailRoutesPage({
    mail,
}: {
    mail: MailProps & {
        routes: MailRoute[];
        route_options: MailRouteOption[];
        routes_url: string;
    };
}) {
    return (
        <AdministrationLayout>
            <Head title="Administration – Versand nach Mailart" />
            <PageBand title="Mail - Kommunikation">
                Welche Verbindung welche Mailart verschickt.
            </PageBand>
            <MailTabs />
            <PageSection
                id="versand-nach-mailart"
                number={1}
                title="Versand nach Mailart"
                panel={false}
            >
                {mail.locked || mail.step_up_fresh ? null : (
                    <StepUpAlert url={mail.step_up_url} />
                )}
                <MailRoutes
                    key={JSON.stringify([mail.routes, mail.route_options])}
                    routes={mail.routes}
                    options={mail.route_options}
                    url={mail.routes_url}
                    disabled={mail.locked || !mail.step_up_fresh}
                />
            </PageSection>
        </AdministrationLayout>
    );
}
