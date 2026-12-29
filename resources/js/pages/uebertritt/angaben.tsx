import { Head, router } from '@inertiajs/react';
import { Button, PrintHeader } from '@eduksx/ui';
import { PageSection } from '@/components/page-layout';
import { PictureBand } from '@/components/picture-band';
import TransitionLayout from '@/layouts/transition-layout';

/**
 * «Meine Angaben» (#510, Auflage 1542): was die Registry zum eigenen Konto einer abgebenden Klassenlehrperson speichert. Die
 * Feldliste bestimmt der Server.
 */
export default function OwnAccount({
    sections,
    contact,
    has_class,
}: {
    sections: {
        key: string;
        title: string;
        purpose: string;
        legal_basis: string;
        retention: string;
        entries: { label: string; value: string }[][];
    }[];
    contact: string;
    /** Zugang zu einer Klasse vorhanden: Weg zurück zur Übersicht */
    has_class: boolean;
}) {
    return (
        <TransitionLayout>
            <Head title="Meine Angaben – Übertritt" />
            <PrintHeader title="Meine Angaben (vertraulich)" />
            <div data-print="hide">
                <PictureBand
                    page="teacher_details"
                    actionsInPicture
                    title="Meine Angaben"
                    back={
                        has_class
                            ? {
                                  href: '/uebertritt/uebersicht',
                                  label: 'Zur Übersicht',
                              }
                            : undefined
                    }
                    actions={
                        <>
                            <Button
                                variant="outline"
                                onClick={() => window.print()}
                            >
                                Drucken
                            </Button>
                            {has_class ? null : (
                                <Button
                                    variant="outline"
                                    onClick={() => router.post('/abmelden')}
                                >
                                    Abmelden
                                </Button>
                            )}
                        </>
                    }
                />
            </div>
            <p className="text-sm">
                Das speichert die Registry zu Ihrem Konto. Name und
                E-Mail-Adresse stammen aus EduKSX-Ident und werden dort
                berichtigt.
            </p>
            {sections.map((section) => (
                <PageSection
                    key={section.key}
                    title={section.title}
                    columns={1}
                >
                    {section.entries.map((entry, index) => (
                        <dl
                            key={index}
                            className="grid gap-x-6 gap-y-1 border-t border-border pt-3 text-sm first:border-t-0 first:pt-0 sm:grid-cols-[minmax(14rem,2fr)_3fr]"
                        >
                            {entry.map((row) => (
                                <div key={row.label} className="contents">
                                    <dt className="text-muted-foreground">
                                        {row.label}
                                    </dt>
                                    <dd className="mb-1 break-words whitespace-pre-line">
                                        {row.value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    ))}
                    <div className="flex flex-col gap-1 border-t border-border pt-3 text-sm">
                        <p>
                            <strong>Zweck:</strong> {section.purpose}
                        </p>
                        <p>
                            <strong>Grundlage:</strong> {section.legal_basis}
                        </p>
                        <p>
                            <strong>Aufbewahrung:</strong> {section.retention}
                        </p>
                    </div>
                </PageSection>
            ))}
            <PageSection title="Weitere Auskunft und Löschung" columns={1}>
                <p className="text-sm">
                    Ihre Schulgemeinde hat Sie zudem als Klassenlehrperson
                    gemeldet, mit Name, Kontakt und allfälliger Notiz. Dieser
                    Eintrag hat eine eigene Frist; auch dazu gibt die Schule
                    Auskunft.
                </p>
                <p className="text-sm">
                    Einträge im Sicherheitsprotokoll, im Änderungsverlauf und im
                    Versandprotokoll, die Sie betreffen, gibt die Schule auf
                    Verlangen. Dort verlangen Sie auch die Löschung. Zuständig:{' '}
                    {contact}
                </p>
            </PageSection>
        </TransitionLayout>
    );
}
