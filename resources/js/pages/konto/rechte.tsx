import { Head } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { RightsOverview } from '@eduksx/ui/experimental';
import type { RightsOverviewData } from '@eduksx/ui/experimental';
import { PageBand, PageSection } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';

/** Eigene Rollen und Rechte (#530): Auskunft an die angemeldete Person, ohne Aktion. */
export default function OwnRights({
    data,
    misfit,
}: {
    data: RightsOverviewData;
    /** EduKSX-Ident nennt weitere Rollen, die nicht zu diesem Konto passen */
    misfit: boolean;
}) {
    return (
        <AdminLayout>
            <Head title="Rollen und Rechte" />
            <PageBand title="Rollen und Rechte">
                Hier steht, was Sie mit Ihrer jetzigen Anmeldung in der Registry
                dürfen und woher es kommt. Die Seite zeigt nur Ihre eigenen
                Angaben.
            </PageBand>
            {misfit ? (
                <Alert variant="info">
                    EduKSX-Ident nennt weitere Rollen, die nicht zu diesem Konto
                    passen. Sie geben hier keine Rechte.
                </Alert>
            ) : null}
            <PageSection title="Übersicht" columns={1}>
                <RightsOverview
                    data={data}
                    level={3}
                    labels={{
                        title: 'Rollen dieser Anmeldung',
                        originIdent:
                            'Aus EduKSX-Ident, über Ihre Funktion an der Schule',
                        originLocal: 'In der Registry vergeben',
                        noRoles:
                            'Zurzeit haben Sie in der Registry keine Rolle. Es gelten nur die Grundrechte.',
                    }}
                />
            </PageSection>
            <PageSection title="Etwas stimmt nicht?" columns={1}>
                <p>
                    Rollen vergibt die Schule, nicht die Registry. Fehlt Ihnen
                    ein Recht oder haben Sie eines zu viel, melden Sie sich bei
                    der Person, die an der Sekundarschule die Konten verwaltet.
                </p>
            </PageSection>
        </AdminLayout>
    );
}
