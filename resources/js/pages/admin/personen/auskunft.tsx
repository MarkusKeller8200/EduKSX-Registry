import { Head, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    Checkbox,
    Field,
    Input,
    PrintHeader,
} from '@eduksx/ui';
import {
    type DisclosureSection,
    DisclosureSections,
} from '@/components/disclosure-sections';
import { PageBand, PageSection } from '@/components/page-layout';
import AdministrationLayout from '@/layouts/administration-layout';

/**
 * Administration › Personen und Auskunft › Auskunft zu Lehrpersonen und Schulleitungen ohne Konto (#1025): Lehrpersonen und Schulleitungen der
 * Primarschule, Lehrpersonen für Zweitgespräche. Zuerst das Gesuch, danach die Angaben zum Ausdrucken wie beim Konto (#486).
 */
export default function ContactDisclosure({
    person,
    reference,
    sections,
    createdAt,
}: {
    person: { id: string; kind: string; name: string; kind_label: string };
    /** null = Geschäftsnummer noch nicht angegeben */
    reference: string | null;
    sections: DisclosureSection[];
    createdAt: string;
}) {
    const title = `Auskunft zu ${person.name}`;
    const form = useForm({
        reference: '',
        confirmed: false,
        free_text: false,
    });

    return (
        <AdministrationLayout>
            <Head title={title} />
            {reference !== null ? (
                <PrintHeader title={`${title} (vertraulich)`} />
            ) : null}
            <div data-print="hide" className="flex flex-col gap-4">
                <PageBand
                    title={title}
                    back={{
                        href: '/admin/personen',
                        label: 'Zurück zu den Personen',
                    }}
                    badges={
                        <Badge variant="outline">{person.kind_label}</Badge>
                    }
                    actions={
                        reference !== null ? (
                            <Button
                                variant="outline"
                                onClick={() => window.print()}
                            >
                                Drucken
                            </Button>
                        ) : null
                    }
                />
                <Alert variant="warning" title="Vor der Übergabe">
                    <ul className="list-disc pl-5">
                        <li>
                            Die Auskunft nur der Person selbst geben, persönlich
                            oder eingeschrieben, nicht per E-Mail.
                        </li>
                        <li>
                            Enthalten sind alle Einträge dieser Art mit gleichem
                            Namen und gleicher E-Mail-Adresse. Andere
                            Schreibweisen, frühere Adressen und andere
                            Datensatzarten stehen einzeln in der Liste.
                        </li>
                    </ul>
                </Alert>
            </div>

            {reference === null ? (
                <PageSection title="Gesuch" columns={1}>
                    <form
                        className="flex max-w-xl flex-col gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(
                                `/admin/personen/${person.kind}/${person.id}/auskunft`,
                            );
                        }}
                    >
                        <Field
                            label="Geschäftsnummer des Gesuchs"
                            error={form.errors.reference}
                            hint="Keine Namen. Die Nummer steht im Sicherheitsprotokoll."
                            required
                        >
                            <Input
                                value={form.data.reference}
                                maxLength={50}
                                onChange={(e) =>
                                    form.setData('reference', e.target.value)
                                }
                            />
                        </Field>
                        <Checkbox
                            label="Das Gesuch liegt schriftlich vor, die Identität der Person ist geprüft."
                            checked={form.data.confirmed}
                            error={form.errors.confirmed}
                            onChange={(e) =>
                                form.setData('confirmed', e.target.checked)
                            }
                        />
                        <Checkbox
                            label="Freitexte im Klartext ausgeben: Ich habe sie geprüft, sie enthalten keine Angaben über Dritte."
                            hint="Ohne dieses Häkchen steht bei Notiz und Erreichbarkeit nur «Freitext vorhanden – vor Übergabe prüfen»."
                            checked={form.data.free_text}
                            onChange={(e) =>
                                form.setData('free_text', e.target.checked)
                            }
                        />
                        <div>
                            <Button type="submit" loading={form.processing}>
                                Auskunft anzeigen
                            </Button>
                        </div>
                    </form>
                </PageSection>
            ) : (
                <>
                    <p className="text-sm">{`Geschäftsnummer ${reference}, Stand ${createdAt} Uhr. Andere Personen nennt die Registry hier nicht. Grundlagen und Fristen zur Aufbewahrung sind Vorschläge; die Schule bestätigt sie noch.`}</p>
                    <DisclosureSections sections={sections} />
                    <PageSection title="Nicht in dieser Auskunft" columns={1}>
                        <p className="text-sm">
                            Diese Angaben gibt die Schule auf Verlangen
                            gesondert:
                        </p>
                        <ul className="list-disc pl-5 text-sm">
                            <li>
                                Sicherheitsprotokoll und Änderungsverlauf, ohne
                                Angaben zu anderen Personen
                            </li>
                            <li>
                                Versandprotokoll der E-Mails (Adresse, Art und
                                Zeitpunkt, ohne Inhalt)
                            </li>
                            <li>
                                Termine, Einladungen, Formulare und Dokumente im
                                Dossier eines Kindes, soweit sie diese Person
                                nennen
                            </li>
                            <li>
                                Einträge derselben Person mit anderem Namen,
                                anderer E-Mail-Adresse oder anderer
                                Datensatzart, auch ein Konto
                            </li>
                            <li>
                                Nennungen in Klassen der Sekundarschule,
                                Zuteilungswünschen und noch nicht übernommenen
                                Importdateien
                            </li>
                            <li>
                                Wann diese Person einen Wunsch der Eltern zum
                                Versand der E-Mails erfasst hat
                            </li>
                        </ul>
                        <p className="text-sm">
                            Nie enthalten sind Links, Codes und Prüfwerte des
                            Zugangs.
                        </p>
                    </PageSection>
                </>
            )}
        </AdministrationLayout>
    );
}
