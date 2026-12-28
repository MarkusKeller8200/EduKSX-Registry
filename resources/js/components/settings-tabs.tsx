import { Link, usePage } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { FOCUS_RING } from '@/lib/focus';
import type { SharedProps } from '@/types/shared';

/**
 * Reiter «Einstellungen | Bestätigungen | System | Entwickler | Umgebungsvariablen» der Administration (#63, KONZEPT-ADMIN AD11–AD13). Ein Reiter erscheint
 * nur mit dem nötigen Recht; «Entwickler» hat ein eigenes Recht (`developer.read`), nie `system.read` (AD12).
 */
const TABS = [
    {
        href: '/admin/einstellungen',
        label: 'Einstellungen',
        recht: 'settings.write',
    },
    {
        href: '/admin/einstellungen/bestaetigungen',
        label: 'Bestätigungen',
        recht: 'settings.write',
    },
    { href: '/admin/system', label: 'System', recht: 'system.read' },
    { href: '/admin/entwickler', label: 'Entwickler', recht: 'developer.read' },
    {
        href: '/admin/entwickler/umgebung',
        label: 'Umgebungsvariablen',
        recht: 'developer.read',
    },
];

export default function SettingsTabs() {
    const page = usePage<SharedProps>();
    const can = page.props.auth?.can;
    const path = page.url.split('?')[0];

    return (
        <nav aria-label="Einstellungen, Bestätigungen, System, Entwickler und Umgebungsvariablen">
            <ul className="flex flex-wrap gap-1 border-b border-border text-sm">
                {TABS.filter((tab) => can?.[tab.recht] === true).map((tab) => {
                    const current = path === tab.href;

                    return (
                        <li key={tab.href}>
                            <Link
                                href={tab.href}
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    '-mb-px inline-block border-b-2 px-3 py-2',
                                    current
                                        ? 'border-primary-mark font-medium'
                                        : 'border-transparent hover:border-border',
                                    FOCUS_RING,
                                )}
                            >
                                {tab.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
