import { Head, usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import RoleRequestTable from '@/components/role-request-table';
import UserAdminTabs from '@/components/user-admin-tabs';
import AdministrationLayout from '@/layouts/administration-layout';
import type { RoleRequestRow } from '@/types/accounts';
import type { SharedProps } from '@/types/shared';

/**
 * Administration › Rollenanträge (#43, Entscheid S4): offene Anträge auf Administration und sensible Rollen bestätigen
 * oder ablehnen – Schulleitung oder Administration mit Recht `roles.confirm`, nie die antragstellende Person und nie
 * die Zielperson. Anträge auf die Zusatzrolle «Auskunft» (#261, Auflage 926) bestätigt nur die Schulleitung Sek
 * (`can_approve`); ablehnen dürfen alle mit `roles.confirm`. Die Regeln prüft der Server.
 */
export default function RoleRequests({
    openRequests,
    requestDays,
}: {
    openRequests: RoleRequestRow[];
    requestDays: number;
}) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;

    return (
        <AdministrationLayout>
            <Head title="Administration – Rollenanträge" />
            <PageBand title="Rollenanträge" />
            <UserAdminTabs />

            {errors.request ? (
                <Alert variant="destructive">{errors.request}</Alert>
            ) : null}
            <PageSection
                title="Offene Anträge"
                description={`Anträge auf Administration und sensible Rollen gelten erst, wenn eine zweite berechtigte Person sie innert ${requestDays} Tagen bestätigt. Die Zusatzrolle «Auskunft» bestätigt nur die Schulleitung Sek. Bestätigen und Ablehnen verlangen eine frische Bestätigung mit dem zweiten Faktor.`}
                panel={false}
            >
                <TablePanel>
                    <RoleRequestTable
                        caption="Offene Anträge (Bestätigung durch eine zweite Person)"
                        requests={openRequests}
                    />
                </TablePanel>
            </PageSection>
        </AdministrationLayout>
    );
}
