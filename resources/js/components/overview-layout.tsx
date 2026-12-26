import { router } from '@inertiajs/react';
import { Field, NativeSelect } from '@eduksx/ui';
import type { ReactNode } from 'react';
import AdminLayout from '@/layouts/admin-layout';
import PrimaryLayout from '@/layouts/primary-layout';
import TransitionLayout from '@/layouts/transition-layout';

/** Gruppe, für die eine Seite unter «Überblick» aufgebaut wurde (#564); die Rechte prüft der Server. */
export type OverviewArea = 'sek' | 'primary' | 'teacher';

export type OverviewRound = { id: string; name: string };

/** Rahmen der gemeinsamen Seiten: je Gruppe ihr gewohntes Menü. */
export function OverviewLayout({
    area,
    children,
}: {
    area: OverviewArea;
    children: ReactNode;
}) {
    if (area === 'teacher') {
        return <TransitionLayout signedIn>{children}</TransitionLayout>;
    }
    const Layout = area === 'primary' ? PrimaryLayout : AdminLayout;

    return <Layout>{children}</Layout>;
}

/** Wahl der Einschulung; nur, wenn es mehr als eine gibt. */
export function RoundSelect({
    url,
    rounds,
    round,
}: {
    url: string;
    rounds: OverviewRound[];
    round: OverviewRound;
}) {
    if (rounds.length < 2) {
        return null;
    }

    return (
        <Field label="Einschulung">
            <NativeSelect
                value={round.id}
                onChange={(e) =>
                    router.get(
                        url,
                        { einschulung: e.target.value },
                        { preserveScroll: true },
                    )
                }
            >
                {rounds.map((r) => (
                    <option key={r.id} value={r.id}>
                        {r.name}
                    </option>
                ))}
            </NativeSelect>
        </Field>
    );
}
