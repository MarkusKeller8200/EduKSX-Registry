import { Link, usePage } from '@inertiajs/react';
import { cn } from '@eduksx/ui';
import { FOCUS_RING } from '@/lib/focus';

const TABS = [
    { href: '/admin/rollen', label: 'Rollen und Rechte' },
    { href: '/admin/rollen/seiten', label: 'Zugriff je Seite' },
];
export default function RoleTabs() {
    const path = usePage().url.split('?')[0];
    return (
        <nav aria-label="Rollen und Berechtigungen">
            <ul className="flex gap-1 border-b border-border text-sm">
                {TABS.map((t) => (
                    <li key={t.href}>
                        <Link
                            href={t.href}
                            aria-current={path === t.href ? 'page' : undefined}
                            className={cn(
                                '-mb-px inline-block border-b-2 px-3 py-2',
                                path === t.href
                                    ? 'border-primary-mark font-medium'
                                    : 'border-transparent hover:border-border',
                                FOCUS_RING,
                            )}
                        >
                            {t.label}
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
