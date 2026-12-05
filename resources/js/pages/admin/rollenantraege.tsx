import { Head, usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import RoleRequestTable from '@/components/role-request-table';
import UserAdminTabs from '@/components/user-admin-tabs';
import AdministrationLayout from '@/layouts/administration-layout';
import type { RoleRequestRow } from '@/types/accounts';
import type { SharedProps } from '@/types/shared';

/**
 * Administration › Rollenanträge (#43, Entscheid S4): offene Anträge auf Administration und sensible Rollen bestätigen
 * oder ablehnen – Schulleitung oder Administration mit Recht `roles.confirm`, nie die antragstellende Person und nie
 * die Zielperson. Die Regeln prüft der Server.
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
            <h1 className="text-2xl font-semibold tracking-tight">
                Rollenanträge
            </h1>
            <UserAdminTabs />

            {errors.request ? (
                <Alert variant="destructive">{errors.request}</Alert>
            ) : null}
            <p>
                Anträge auf Administration und sensible Rollen gelten erst, wenn
                eine zweite berechtigte Person sie innert {requestDays} Tagen
                bestätigt. Bestätigen und Ablehnen verlangen eine frische
                Bestätigung mit dem zweiten Faktor.
            </p>
            <RoleRequestTable
                caption="Offene Anträge (Bestätigung durch eine zweite Person)"
                requests={openRequests}
            />
        </AdministrationLayout>
    );
}
