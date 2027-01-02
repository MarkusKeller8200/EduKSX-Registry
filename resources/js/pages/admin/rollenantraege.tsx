import { Head, usePage } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { PageBand, PageSection, TablePanel } from '@/components/page-layout';
import DeliveryReviewTable from '@/components/delivery-review-table';
import DeletionRequestTable from '@/components/deletion-request-table';
import RoleRequestTable from '@/components/role-request-table';
import UserAdminTabs from '@/components/user-admin-tabs';
import AdministrationLayout from '@/layouts/administration-layout';
import type {
    DeletionRequestRow,
    DeliveryReviewRow,
    RoleRequestRow,
} from '@/types/accounts';
import type { SharedProps } from '@/types/shared';

/**
 * Administration › Rollenanträge (#43, Entscheid S4): offene Anträge auf Administration und sensible Rollen bestätigen
 * oder ablehnen – Schulleitung oder Administration mit Recht `roles.confirm`, nie die antragstellende Person und nie
 * die Zielperson. Anträge auf die Zusatzrolle «Auskunft» (#261) gehen gleich (Entscheid 13.12.2026). Die Regeln prüft
 * der Server (`can_approve`).
 */
export default function RoleRequests({
    openRequests,
    deletionRequests,
    reviewRequests,
    requestDays,
}: {
    openRequests: RoleRequestRow[];
    deletionRequests: DeletionRequestRow[];
    reviewRequests: DeliveryReviewRow[];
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
            {errors.deletion ? (
                <Alert variant="destructive">{errors.deletion}</Alert>
            ) : null}
            <PageSection
                title="Offene Anträge"
                description={`Anträge auf Administration und sensible Rollen gelten erst, wenn eine zweite berechtigte Person sie innert ${requestDays} Tagen bestätigt. Bestätigen und Ablehnen verlangen eine frische Bestätigung mit dem zweiten Faktor.`}
                panel={false}
            >
                <TablePanel>
                    <RoleRequestTable
                        caption="Offene Anträge (Bestätigung durch eine zweite Person)"
                        requests={openRequests}
                    />
                </TablePanel>
            </PageSection>
            {reviewRequests.length > 0 ? (
                <PageSection
                    title="Listen der Primarschulgemeinden"
                    description={`Personen einer Schulverwaltung sehen geschützte Angaben ihrer eigenen Lieferung erst, wenn eine zweite berechtigte Person es innert ${requestDays} Tagen bestätigt. Prüfen Sie über einen zweiten Weg, zum Beispiel am Telefon, dass die Person die Freigabe braucht.`}
                    panel={false}
                >
                    <TablePanel>
                        <DeliveryReviewTable
                            caption="Offene Anträge für geschützte Angaben"
                            reviews={reviewRequests}
                            base="/admin/rollenantraege/freigabe"
                        />
                    </TablePanel>
                </PageSection>
            ) : null}
            {deletionRequests.length > 0 ? (
                <PageSection
                    title="Löschung von Konten"
                    description={`Gesperrte Konten mit erweiterten Rechten werden erst gelöscht, wenn eine zweite berechtigte Person es innert ${requestDays} Tagen bestätigt.`}
                    panel={false}
                >
                    <TablePanel>
                        <DeletionRequestTable requests={deletionRequests} />
                    </TablePanel>
                </PageSection>
            ) : null}
        </AdministrationLayout>
    );
}
