import { Head } from '@inertiajs/react';
import SettingsTabs from '@/components/settings-tabs';
import AdministrationLayout from '@/layouts/administration-layout';

type Item = { label: string; value: string };

function List({
    id,
    title,
    items,
}: {
    id: string;
    title: string;
    items: Item[];
}) {
    return (
        <section aria-labelledby={id} className="flex flex-col gap-3">
            <h2 id={id} className="text-lg font-semibold">
                {title}
            </h2>
            <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                {items.map((item) => (
                    <div key={item.label} className="contents">
                        <dt className="text-muted-foreground">{item.label}</dt>
                        <dd>{item.value}</dd>
                    </div>
                ))}
            </dl>
        </section>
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
            <h1 className="text-2xl font-semibold tracking-tight">
                Entwickler
            </h1>
            <SettingsTabs />
            <p className="text-sm text-muted-foreground">
                Nur technische Angaben, keine Protokolle. Diese Seite gibt es in
                der Produktion nicht.
            </p>
            <List id="laufzeit" title="Laufzeit" items={runtime} />
            <List id="treiber" title="Treiber" items={drivers} />
            <List id="schalter" title="Schalter" items={features} />
            <List
                id="migrationen"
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
