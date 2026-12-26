import { Head } from '@inertiajs/react';
import { Alert } from '@eduksx/ui';
import { PageBand } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';

/** Ziel im neuen Tab nach der Bestätigung bei EduKSX-Ident (#584); die Seite mit den Eingaben ist im ersten Tab offen. */
export default function StepUpDone({ confirmed }: { confirmed: boolean }) {
    return (
        <AdminLayout>
            <Head title={confirmed ? 'Bestätigt' : 'Nicht bestätigt'} />
            <PageBand title={confirmed ? 'Bestätigt' : 'Nicht bestätigt'} />
            {confirmed ? (
                <Alert variant="success">
                    Schliessen Sie diesen Tab, wählen Sie im vorherigen Tab «Ich
                    habe bestätigt» und führen Sie die Aktion dort nochmals aus.
                </Alert>
            ) : (
                <Alert variant="warning">
                    Die Bestätigung hat nicht geklappt. Schliessen Sie diesen
                    Tab und versuchen Sie es im vorherigen Tab nochmals.
                </Alert>
            )}
        </AdminLayout>
    );
}
