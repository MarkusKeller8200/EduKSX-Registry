import { Head, Link } from '@inertiajs/react';
import { Badge, buttonClasses, cn } from '@eduksx/ui';
import { Check, EyeOff } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { PageBand } from '@/components/page-layout';
import RoleTabs from '@/components/role-tabs';
import { ScopeBadge } from '@/components/scope-badge';
import AdministrationLayout from '@/layouts/administration-layout';
import { FOCUS_RING } from '@/lib/focus';
import type { AccessRole } from '@/lib/role-access';

const GROUPS = [
    { id: 'sek', label: 'Sekundarschule' },
    { id: 'primar', label: 'Primarschulgemeinde' },
    { id: 'zugang', label: 'Klassenlehrperson und Eltern' },
];
type RoleDetails = Omit<AccessRole, 'short'> & {
    text: string;
    given: string;
    /** null: ohne Konto, oder im neuen Rollenmodell unter «Zuweisungen» geführt */
    accounts: number | null;
    topics: { label: string; rights: string[] }[];
    hidden: string[];
};

export default function Roles({
    roles,
    selected,
    assignments,
}: {
    roles: RoleDetails[];
    selected: string;
    assignments: boolean;
}) {
    const [id, setId] = useState(selected);
    const role = roles.find((r) => r.id === id) ?? roles[0];
    const accounts = (r: RoleDetails) =>
        r.accounts === null
            ? r.area === 'zugang' && r.id !== 'transition_teacher'
                ? 'ohne Konto'
                : null
            : r.accounts === 1
              ? '1 Konto'
              : `${r.accounts} Konten`;
    return (
        <AdministrationLayout>
            <Head title="Rollen und Berechtigungen" />
            <PageBand
                title="Rollen und Berechtigungen"
                badges={
                    <>
                        <Badge variant="outline">{`${roles.length} Rollen`}</Badge>
                        <Badge variant="outline">Nur ansehen</Badge>
                    </>
                }
            >
                Welche Rollen die Registry kennt und was sie dürfen.{' '}
                {assignments
                    ? 'Vergeben werden sie als Funktionen unter «Zuweisungen».'
                    : 'Vergeben werden Rollen unter «Benutzer».'}{' '}
                Hat ein Konto mehrere Rollen, gelten alle Rechte zusammen.
            </PageBand>
            <RoleTabs />
            <div className="grid items-start gap-6 lg:grid-cols-[19rem_minmax(0,1fr)]">
                <nav
                    aria-label="Rollen"
                    className="flex flex-col gap-4 rounded-lg border border-border bg-card p-3"
                >
                    {GROUPS.filter((g) =>
                        roles.some((r) => r.area === g.id),
                    ).map((g) => (
                        <div key={g.id}>
                            <h2 className="px-2 pb-1 text-xs font-semibold text-muted-foreground">
                                {g.label}
                            </h2>
                            <ul className="flex flex-col gap-0.5">
                                {roles
                                    .filter((r) => r.area === g.id)
                                    .map((r) => (
                                        <li key={r.id}>
                                            <button
                                                type="button"
                                                aria-pressed={r.id === id}
                                                onClick={() => setId(r.id)}
                                                className={cn(
                                                    'flex w-full items-center justify-between gap-2 rounded-md px-2 py-2 text-left text-sm',
                                                    r.id === id
                                                        ? 'bg-primary font-medium text-primary-foreground'
                                                        : 'hover:bg-muted',
                                                    FOCUS_RING,
                                                )}
                                            >
                                                <span>{r.name}</span>
                                                <span
                                                    className={cn(
                                                        'shrink-0 text-xs tabular-nums',
                                                        r.id !== id &&
                                                            'text-muted-foreground',
                                                    )}
                                                >
                                                    {accounts(r)}
                                                </span>
                                            </button>
                                        </li>
                                    ))}
                            </ul>
                        </div>
                    ))}
                </nav>
                <section
                    aria-labelledby="rolle"
                    className="flex min-w-0 flex-col gap-5 rounded-lg border border-border bg-card p-5"
                >
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="flex max-w-2xl flex-col gap-1">
                            <h2 id="rolle" className="text-xl font-semibold">
                                {role.name}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {role.text}
                            </p>
                        </div>
                        <Link
                            href={`/admin/rollen/seiten?rolle=${role.id}`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Seiten dieser Rolle
                        </Link>
                    </div>
                    <dl className="grid gap-x-6 gap-y-3 rounded-md bg-muted/60 p-4 text-sm sm:grid-cols-3">
                        <div>
                            <dt className="text-muted-foreground">
                                Sieht Daten von
                            </dt>
                            <dd className="pt-1">
                                <ScopeBadge scope={role.scope} />
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Vergeben durch
                            </dt>
                            <dd className="pt-1 font-medium">{role.given}</dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Verwendet</dt>
                            <dd className="pt-1 font-medium">
                                {role.accounts === null ? (
                                    (accounts(role) ??
                                    (assignments
                                        ? 'siehe «Zuweisungen»'
                                        : 'siehe «Benutzer»'))
                                ) : (
                                    <Link
                                        href="/admin/benutzer"
                                        className="underline underline-offset-4"
                                    >
                                        {accounts(role)}
                                    </Link>
                                )}
                            </dd>
                        </div>
                    </dl>
                    {role.with ? (
                        <p className="rounded-md border-l-4 border-l-primary-mark bg-muted px-3 py-2 text-sm">{`Zusatzrolle: öffnet Seiten nur zusammen mit einer weiteren Rolle, zum Beispiel «${role.with}».`}</p>
                    ) : null}
                    {role.scope === 'Schulhaus' ? (
                        <p className="rounded-md border-l-4 border-l-primary-mark bg-muted px-3 py-2 text-sm">
                            Sieht Kinder des eigenen Schulhauses und Kinder, die
                            noch keinem Schulhaus zugeteilt sind. Rechte aus
                            einer weiteren Rolle gelten ohne diese
                            Einschränkung.
                        </p>
                    ) : null}
                    {role.topics.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Diese Rolle hat keine Rechte in der Registry.
                        </p>
                    ) : null}
                    <div className="grid gap-x-8 gap-y-5 xl:grid-cols-2">
                        {role.topics.map((g) => (
                            <div key={g.label} className="min-w-0">
                                <h3 className="border-b border-border pb-1.5 font-semibold">
                                    {g.label}
                                </h3>
                                <ul className="flex flex-col gap-1.5 pt-2 text-sm">
                                    {g.rights.map((r) => (
                                        <li key={r} className="flex gap-2">
                                            <Check
                                                className="mt-0.5 size-4 shrink-0 text-primary"
                                                aria-hidden
                                            />
                                            <span>{r}</span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </div>
                    {role.hidden.length > 0 ? (
                        <div className="rounded-md border border-border p-4">
                            <h3 className="flex items-center gap-2 font-semibold">
                                <EyeOff className="size-4" aria-hidden />
                                Sieht diese Rolle nicht
                            </h3>
                            <ul className="list-disc pt-2 pl-6 text-sm">
                                {role.hidden.map((h) => (
                                    <li key={h}>{h}</li>
                                ))}
                            </ul>
                        </div>
                    ) : null}
                </section>
            </div>
        </AdministrationLayout>
    );
}
