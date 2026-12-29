import { Head } from '@inertiajs/react';
import {
    Badge,
    cn,
    Field,
    NativeSelect,
    SearchField,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
    ToggleGroup,
} from '@eduksx/ui';
import { Check, CornerDownRight, Minus } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { PageBand, TablePanel } from '@/components/page-layout';
import RoleTabs from '@/components/role-tabs';
import { ScopeBadge } from '@/components/scope-badge';
import AdministrationLayout from '@/layouts/administration-layout';
import { accessOf, ACTS, searchPages } from '@/lib/role-access';
import type { AccessPage, AccessRole, Area } from '@/lib/role-access';

const AREAS: { value: Area; label: string }[] = [
    { value: 'sek', label: 'Sekundarschule' },
    { value: 'primar', label: 'Primarschulgemeinde' },
    { value: 'zugang', label: 'Klassenlehrperson und Eltern' },
];
const Chip = ({ on, act }: { on: boolean; act: (typeof ACTS)[number] }) =>
    on ? (
        <span
            title={act.label}
            className={cn(
                'inline-flex size-6 items-center justify-center rounded text-xs font-semibold',
                act.id === 'read'
                    ? 'border border-border bg-muted text-foreground'
                    : act.id === 'delete'
                      ? 'border border-destructive text-destructive'
                      : 'bg-primary text-primary-foreground',
            )}
        >
            <span aria-hidden>{act.short}</span>
            <span className="sr-only">{act.label} </span>
        </span>
    ) : (
        <span className="inline-block size-6" aria-hidden />
    );

/** Tätigkeiten einer Rolle auf einer Seite; die Einschränkung nur, wo sie von jener der Rolle abweicht */
const Access = ({
    access,
    scope,
}: {
    access: AccessPage['access'][string] | undefined;
    scope: string;
}) =>
    access ? (
        <div className="flex flex-col gap-0.5">
            <span className="flex gap-1">
                {ACTS.map((act) => (
                    <Chip
                        key={act.id}
                        act={act}
                        on={access.actions.includes(act.id)}
                    />
                ))}
            </span>
            {access.scope !== scope ? (
                <ScopeBadge small scope={access.scope} />
            ) : null}
        </div>
    ) : (
        <>
            <Minus className="size-4 text-muted-foreground" aria-hidden />
            <span className="sr-only">kein Zugriff</span>
        </>
    );

export default function Pages({
    roles,
    pages: all,
    selected,
    single,
}: {
    roles: AccessRole[];
    pages: AccessPage[];
    selected: string;
    single: boolean;
}) {
    const [view, setView] = useState<'all' | 'one'>(single ? 'one' : 'all');
    const [area, setArea] = useState<Area>('sek');
    const [roleId, setRoleId] = useState(selected);
    const [q, setQ] = useState('');
    const role = roles.find((r) => r.id === roleId) ?? roles[0];
    const shownArea = view === 'one' ? role.area : area;
    // nur Rollen, die hier etwas öffnen
    const cols = roles.filter(
        (r) => r.area === area && all.some((x) => accessOf(x, r.id)),
    );
    const pages = searchPages(all, shownArea, q);
    const groups = [...new Set(pages.map((x) => x.group))];
    const name = (x: AccessPage) => (
        <span className={cn('flex items-center gap-1.5', x.sub && 'pl-3')}>
            {x.sub ? (
                <CornerDownRight
                    className="size-3.5 shrink-0 text-muted-foreground"
                    aria-hidden
                />
            ) : null}
            {x.label}
            {x.off ? <Badge variant="outline">ausgeschaltet</Badge> : null}
        </span>
    );
    const head = (g: string, span: number) => (
        <TableRow className="bg-muted/60">
            <TableHead
                scope="rowgroup"
                colSpan={span}
                className="font-semibold text-foreground"
            >
                {g}
            </TableHead>
        </TableRow>
    );
    return (
        <AdministrationLayout>
            <Head title="Zugriff je Seite" />
            <PageBand
                title="Rollen und Berechtigungen"
                badges={
                    <>
                        <Badge variant="outline">{`${roles.length} Rollen`}</Badge>
                        <Badge variant="outline">Nur ansehen</Badge>
                    </>
                }
            >
                Welche Rolle welche Seite öffnet, was sie dort tun darf und
                wessen Daten sie sieht.
            </PageBand>
            <RoleTabs />
            <div className="flex flex-wrap items-end gap-4">
                <ToggleGroup
                    label="Ansicht"
                    value={view}
                    onChange={setView}
                    options={[
                        { value: 'all', label: 'Alle Rollen' },
                        { value: 'one', label: 'Eine Rolle' },
                    ]}
                />
                {view === 'all' ? (
                    <ToggleGroup
                        label="Bereich"
                        value={area}
                        onChange={setArea}
                        options={AREAS}
                    />
                ) : (
                    <div className="w-72">
                        <Field label="Rolle">
                            <NativeSelect
                                value={roleId}
                                onChange={(e) => setRoleId(e.target.value)}
                            >
                                {roles.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                    </div>
                )}
                <div className="ml-auto w-64">
                    <SearchField
                        aria-label="Seite suchen"
                        placeholder="Seite suchen"
                        value={q}
                        onValueChange={setQ}
                    />
                </div>
            </div>
            {pages.length === 0 ? (
                <p className="rounded-lg border border-border bg-card p-5 text-sm">
                    Keine Seite gefunden. Bitte den Suchbegriff ändern.
                </p>
            ) : view === 'all' ? (
                <>
                    <ul
                        className="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm"
                        aria-label="Legende"
                    >
                        {ACTS.map((a) => (
                            <li key={a.id} className="flex items-center gap-2">
                                <Chip on act={a} />
                                {a.label}
                            </li>
                        ))}
                        <li className="flex items-center gap-2">
                            <Minus
                                className="size-4 text-muted-foreground"
                                aria-hidden
                            />
                            kein Zugriff
                        </li>
                    </ul>
                    <TablePanel>
                        <Table scrollLabel="Zugriff je Seite">
                            <TableCaption className="sr-only">
                                Zugriff je Seite und Rolle
                            </TableCaption>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Seite</TableHead>
                                    {cols.map((r) => (
                                        <TableHead
                                            key={r.id}
                                            className="py-2 align-top"
                                        >
                                            <span className="block text-foreground">
                                                {r.short}
                                            </span>
                                            <span className="font-normal">
                                                <ScopeBadge
                                                    small
                                                    scope={r.scope}
                                                />
                                            </span>
                                            {r.with ? (
                                                <span className="block text-xs font-normal">{`mit «${r.with}»`}</span>
                                            ) : null}
                                        </TableHead>
                                    ))}
                                </TableRow>
                            </TableHeader>
                            {groups.map((g) => (
                                <TableBody key={g}>
                                    {head(g, cols.length + 1)}
                                    {pages
                                        .filter((x) => x.group === g)
                                        .map((x) => (
                                            <TableRow key={x.label}>
                                                <TableHead
                                                    scope="row"
                                                    className="font-normal whitespace-nowrap text-foreground"
                                                >
                                                    {name(x)}
                                                </TableHead>
                                                {cols.map((r) => (
                                                    <TableCell
                                                        key={r.id}
                                                        className="py-1.5"
                                                    >
                                                        <Access
                                                            access={accessOf(
                                                                x,
                                                                r.id,
                                                            )}
                                                            scope={r.scope}
                                                        />
                                                    </TableCell>
                                                ))}
                                            </TableRow>
                                        ))}
                                </TableBody>
                            ))}
                        </Table>
                    </TablePanel>
                </>
            ) : (
                <TablePanel>
                    <Table scrollLabel="Seiten dieser Rolle">
                        <TableCaption className="sr-only">{`Seiten der Rolle ${role.name}`}</TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Seite</TableHead>
                                {ACTS.map((a) => (
                                    <TableHead key={a.id} className="w-28">
                                        <span className="block text-center">
                                            {a.label}
                                        </span>
                                    </TableHead>
                                ))}
                                <TableHead className="w-52">
                                    Einschränkung
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        {groups.map((g) => (
                            <TableBody key={g}>
                                {head(g, 6)}
                                {pages
                                    .filter((x) => x.group === g)
                                    .map((x) => {
                                        const open = accessOf(x, role.id);
                                        return (
                                            <TableRow key={x.label}>
                                                <TableHead
                                                    scope="row"
                                                    className={cn(
                                                        'font-normal',
                                                        open
                                                            ? 'text-foreground'
                                                            : 'text-muted-foreground',
                                                    )}
                                                >
                                                    {name(x)}
                                                </TableHead>
                                                {ACTS.map((a) => (
                                                    <TableCell
                                                        key={a.id}
                                                        className="text-center"
                                                    >
                                                        {open?.actions.includes(
                                                            a.id,
                                                        ) ? (
                                                            <>
                                                                <Check
                                                                    className="mx-auto size-5 text-primary"
                                                                    aria-hidden
                                                                />
                                                                <span className="sr-only">
                                                                    ja
                                                                </span>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <Minus
                                                                    className="mx-auto size-4 text-muted-foreground"
                                                                    aria-hidden
                                                                />
                                                                <span className="sr-only">
                                                                    nein
                                                                </span>
                                                            </>
                                                        )}
                                                    </TableCell>
                                                ))}
                                                <TableCell>
                                                    {open ? (
                                                        <ScopeBadge
                                                            scope={open.scope}
                                                        />
                                                    ) : (
                                                        <span className="text-sm text-muted-foreground">
                                                            kein Zugriff
                                                        </span>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                            </TableBody>
                        ))}
                    </Table>
                </TablePanel>
            )}
            <p className="text-sm text-muted-foreground">
                Gerechnet aus den Rechten der Rollen und der Seiten. Hat ein
                Konto mehrere Rollen, gelten alle zusammen; die Einschränkung
                auf das Schulhaus gilt dann nur für Rechte, die allein aus der
                Rolle Schulleitung stammen. PDF-Dateien und Listen einer Seite
                sind nicht einzeln aufgeführt. «Löschen» meint Einträge auf der
                Seite. Startseite, eigene Rechte und Sitemap öffnen alle
                angemeldeten Personen; die Seiten unter «Sicherheitsprotokoll»
                richten sich nach den Zuweisungen, nicht nach diesen Rollen.
            </p>
        </AdministrationLayout>
    );
}
