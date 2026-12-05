import { Link, usePage } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { FOCUS_RING } from '@/lib/focus';
import type { SharedProps } from '@/types/shared';

/**
 * Reiter «Benutzer | Rollenanträge | Primarschulgemeinden» der Administration (#43, #44) wie im Glossary (`user-admin-tabs.tsx`). Ein Reiter
 * erscheint nur mit dem nötigen Recht; `ready: false` = Seite folgt.
 */
const TABS = [
    {
        href: '/admin/benutzer',
        label: 'Benutzer',
        recht: 'users.manage',
        ready: true,
    },
    {
        href: '/admin/rollenantraege',
        label: 'Rollenanträge',
        recht: 'roles.confirm',
        ready: true,
    },
    {
        href: '/admin/primarschulgemeinden',
        label: 'Primarschulgemeinden',
        recht: 'organizations.write',
        ready: true,
    },
];

export default function UserAdminTabs() {
    const page = usePage<SharedProps>();
    const can = page.props.auth?.can;
    const path = page.url.split('?')[0];

    return (
        <nav aria-label="Benutzer und Primarschulgemeinden">
            <ul className="flex gap-1 border-b border-border text-sm">
                {TABS.filter((tab) => can?.[tab.recht] === true).map((tab) => {
                    const current =
                        path === tab.href || path.startsWith(`${tab.href}/`);

                    return (
                        <li key={tab.href}>
                            {tab.ready ? (
                                <Link
                                    href={tab.href}
                                    aria-current={current ? 'page' : undefined}
                                    className={cn(
                                        '-mb-px inline-block border-b-2 px-3 py-2',
                                        current
                                            ? 'border-primary font-medium'
                                            : 'border-transparent hover:border-border',
                                        FOCUS_RING,
                                    )}
                                >
                                    {tab.label}
                                </Link>
                            ) : (
                                <span className="inline-block px-3 py-2 text-muted-foreground">
                                    {tab.label}{' '}
                                    <span className="text-xs">(folgt)</span>
                                </span>
                            )}
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
