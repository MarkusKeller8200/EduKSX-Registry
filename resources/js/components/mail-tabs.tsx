import { Link, usePage } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { FOCUS_RING } from '@/lib/focus';
import type { SharedProps } from '@/types/shared';

/**
 * Reiter des Bereichs Administration › «Mail - Kommunikation»: Verbindungen | Versand nach Mailart | Vorlagen |
 * Dokumente | Mail-Protokoll. Ein Reiter erscheint nur mit dem nötigen Recht (wie `SettingsTabs`).
 */
const TABS = [
    {
        href: '/admin/mail/verbindungen',
        label: 'Verbindungen',
        recht: 'settings.write',
    },
    {
        href: '/admin/mail/versand',
        label: 'Versand nach Mailart',
        recht: 'settings.write',
    },
    {
        href: '/admin/mail/vorlagen',
        label: 'Vorlagen',
        recht: 'settings.write',
    },
    {
        href: '/admin/mail/dokumente',
        label: 'Dokumente',
        recht: 'settings.write',
    },
    {
        href: '/admin/mail/protokoll',
        label: 'Mail-Protokoll',
        recht: 'system.read',
    },
];

export default function MailTabs() {
    const page = usePage<SharedProps>();
    const can = page.props.auth?.can;
    const path = page.url.split('?')[0];

    return (
        <nav aria-label="Bereiche von Mail - Kommunikation">
            <ul className="flex flex-wrap gap-1 border-b border-border text-sm">
                {TABS.filter((tab) => can?.[tab.recht] === true).map((tab) => {
                    // Unterseiten (z. B. eine Vorlage) markieren ihren Reiter
                    const current =
                        path === tab.href || path.startsWith(tab.href + '/');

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
