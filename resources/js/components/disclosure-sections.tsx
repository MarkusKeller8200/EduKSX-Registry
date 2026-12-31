import { PageSection } from '@/components/page-layout';

export type DisclosureSection = {
    key: string;
    title: string;
    purpose: string;
    legal_basis: string;
    retention: string;
    entries: { label: string; value: string }[][];
};

/** Angaben einer Auskunft nach § 20 IDG mit Zweck, Grundlage und Aufbewahrung (#486, #1025) */
export function DisclosureSections({
    sections,
}: {
    sections: DisclosureSection[];
}) {
    return (
        <>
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
        </>
    );
}
