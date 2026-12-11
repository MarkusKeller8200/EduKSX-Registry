import { Head } from '@inertiajs/react';
import { PageBand, PageSection } from '@/components/page-layout';
import SettingsTabs from '@/components/settings-tabs';
import AdministrationLayout from '@/layouts/administration-layout';

type Item = { label: string; value: string };

function List({
    number,
    title,
    items,
}: {
    number: number;
    title: string;
    items: Item[];
}) {
    return (
        <PageSection number={number} title={title} columns={1}>
            <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                {items.map((item) => (
                    <div key={item.label} className="contents">
                        <dt className="text-muted-foreground">{item.label}</dt>
                        <dd className="break-words">{item.value}</dd>
                    </div>
                ))}
            </dl>
        </PageSection>
    );
}

/**
 * Administration › Entwickler (#63, KONZEPT-ADMIN AD12, Auflage 89): technische Angaben ohne Rohprotokolle, Hostnamen,
 * Pfade oder Zugangsdaten. Recht `developer.read`; in Produktion für niemanden.
 */
export default function DeveloperPage({
    runtime,
    drivers,
    features,
    migrations,
}: {
    runtime: Item[];
    drivers: Item[];
    features: Item[];
    migrations: { ran: number | null; pending: number | null };
}) {
    return (
        <AdministrationLayout>
            <Head title="Administration – Entwickler" />
            <PageBand title="Entwickler">
                Nur technische Angaben, keine Protokolle. Diese Seite gibt es in
                der Produktion nicht.
            </PageBand>
            <SettingsTabs />
            <List number={1} title="Laufzeit" items={runtime} />
            <List number={2} title="Treiber" items={drivers} />
            <List number={3} title="Schalter" items={features} />
            <List
                number={4}
                title="Migrationen"
                items={[
                    {
                        label: 'Ausgeführt',
                        value: String(migrations.ran ?? '–'),
                    },
                    {
                        label: 'Ausstehend',
                        value: String(migrations.pending ?? '–'),
                    },
                ]}
            />
        </AdministrationLayout>
    );
}
