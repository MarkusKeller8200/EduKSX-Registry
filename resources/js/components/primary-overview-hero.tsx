import { router } from '@inertiajs/react';
import { Badge, NativeSelect } from '@eduksx/ui';
import type { OverviewRound } from '@/components/overview-layout';
import { PictureHero } from '@/components/picture-hero';
import type { TitlePictureKey } from '@/lib/title-pictures';

/** Kopf der Seiten unter «Überblick» der Schulverwaltung Primar in «Campus»: Schulgemeinde und Einschulung, bei mehreren zur Wahl. */
export function PrimaryOverviewHero({
    title,
    picture,
    url,
    municipality,
    rounds,
    round,
}: {
    title: string;
    picture: TitlePictureKey;
    url: string;
    municipality: string | null;
    rounds: OverviewRound[];
    round: OverviewRound;
}) {
    const single = rounds.length < 2;

    return (
        <PictureHero
            eyebrow={municipality ?? undefined}
            title={title}
            picture={picture}
            badges={
                single ? <Badge variant="outline">{round.name}</Badge> : null
            }
            action={
                single ? undefined : (
                    <NativeSelect
                        aria-label="Einschulung"
                        value={round.id}
                        onChange={(e) =>
                            router.get(
                                url,
                                {
                                    // die gewählte Ansicht bleibt
                                    ...Object.fromEntries(
                                        new URLSearchParams(
                                            window.location.search,
                                        ),
                                    ),
                                    einschulung: e.target.value,
                                },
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
                )
            }
        />
    );
}
