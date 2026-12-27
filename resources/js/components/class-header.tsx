import { Link } from '@inertiajs/react';
import { Badge, cn } from '@eduksx/ui';
import { PictureHero } from '@/components/picture-hero';
import { TextLink } from '@/components/text-link';
import { FOCUS_RING } from '@/lib/focus';
import type { CockpitClass } from '@/types/cockpit';

const VIEWS = [
    { id: 'overview', href: '/uebertritt/uebersicht', label: 'Übersicht' },
    {
        id: 'signatures',
        href: '/uebertritt/unterschriften',
        label: 'Unterschriften',
    },
] as const;

/** Kopf des Klassen-Cockpits (#673) mit dem Wechsel zwischen «Übersicht» und «Unterschriften». */
export function ClassHeader({
    class: klass,
    view,
}: {
    class: CockpitClass;
    view: (typeof VIEWS)[number]['id'];
}) {
    return (
        <>
            <PictureHero
                eyebrow={klass.school}
                title={`Meine Klasse ${klass.name}`}
                picture="talk"
                badges={<Badge variant="outline">{klass.round}</Badge>}
            />
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <nav aria-label="Meine Klasse">
                    <ul className="grid grid-cols-2 gap-2">
                        {VIEWS.map(({ id, href, label }) => (
                            <li key={id}>
                                <Link
                                    href={href}
                                    aria-current={
                                        id === view ? 'page' : undefined
                                    }
                                    className={cn(
                                        'flex min-h-11 items-center justify-center rounded-lg border px-5 font-semibold',
                                        id === view
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-card text-card-foreground hover:border-primary-mark',
                                        FOCUS_RING,
                                    )}
                                >
                                    {label}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>
                <TextLink href="/uebertritt/ablauf">Gesamter Ablauf</TextLink>
            </div>
        </>
    );
}
