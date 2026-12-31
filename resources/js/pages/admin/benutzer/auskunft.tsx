import { Head } from '@inertiajs/react';
import { Alert, Button, PrintHeader } from '@eduksx/ui';
import {
    type DisclosureSection,
    DisclosureSections,
} from '@/components/disclosure-sections';
import { PageBand, PageSection } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';

/**
 * Administration › Benutzer › Auskunft zum Konto (#486): alles, was die Registry zum Konto einer mitarbeitenden Person
 * speichert, zum Ausdrucken. Die Feldliste und was nie darin steht, bestimmt der Server.
 */
export default function AccountDisclosure({
    account,
    reference,
    sections,
    createdAt,
}: {
    account: { id: string; name: string };
    reference: string;
    sections: DisclosureSection[];
    createdAt: string;
}) {
    const title = `Auskunft zum Konto von ${account.name}`;

    return (
        <AdministrationLayout>
            <Head title={title} />
            <PrintHeader title={`${title} (vertraulich)`} />
            <div data-print="hide" className="flex flex-col gap-4">
                <PageBand
                    title={title}
                    back={{
                        href: `/admin/benutzer/${account.id}`,
                        label: 'Zurück zum Konto',
                    }}
                    actions={
                        <Button
                            variant="outline"
                            onClick={() => window.print()}
                        >
                            Drucken
                        </Button>
                    }
                />
                <Alert variant="warning" title="Vor der Übergabe">
                    <ul className="list-disc pl-5">
                        <li>
                            Identität der Person prüfen; die Auskunft nur ihr
                            selbst geben.
                        </li>
                        <li>
                            Bestreitet sie die Verknüpfung mit EduKSX-Ident,
                            zuerst diese klären: Kennung und letzte Anmeldung
                            könnten einer anderen Person gehören.
                        </li>
                        <li>
                            Freie Texte (Notiz, Zuständigkeit, Grundlage,
                            Geschäftsnummern) auf Angaben zu anderen Personen
                            prüfen und diese schwärzen.
                        </li>
                    </ul>
                </Alert>
            </div>
            <p className="text-sm">{`Geschäftsnummer ${reference}, Stand ${createdAt} Uhr. Andere Personen und andere Konten nennt die Registry hier nicht. Grundlagen und Fristen zur Aufbewahrung sind Vorschläge; die Schule bestätigt sie noch.`}</p>

            <DisclosureSections sections={sections} />

            <PageSection title="Nicht in dieser Auskunft" columns={1}>
                <p className="text-sm">
                    Diese Angaben gibt die Schule auf Verlangen gesondert:
                </p>
                <ul className="list-disc pl-5 text-sm">
                    <li>
                        Sicherheitsprotokoll und Änderungsverlauf, ohne Angaben
                        zu anderen Personen
                    </li>
                    <li>
                        IP-Adresse, Browser und letzte Aktivität offener
                        Sitzungen, dazu die Funktionen aus EduKSX-Ident, solange
                        eine Sitzung läuft
                    </li>
                    <li>
                        Versandprotokoll der E-Mails (Adresse, Art und
                        Zeitpunkt, ohne Inhalt) und Einladungen zur Lieferung
                        von Listen
                    </li>
                    <li>
                        Kopien von Sperren aus EduKSX-Ident mit Kennung und
                        Frist
                    </li>
                    <li>
                        Vorschläge für Funktionen aus der bisherigen Rolle (bis
                        1 Jahr nach dem Entscheid)
                    </li>
                    <li>
                        Einträge in Dossiers und Einschulungen, Einstellungen,
                        Anträge und andere Konten, soweit sie dieses Konto als
                        Urheber nennen
                    </li>
                </ul>
                <p className="text-sm">
                    Nie enthalten sind Geheimnisse der Anmeldung und Prüfwerte.
                    Auskunft zu Angaben in EduKSX-Ident selbst gibt die Stelle,
                    die EduKSX-Ident für die Schule betreibt.
                </p>
            </PageSection>
        </AdministrationLayout>
    );
}
