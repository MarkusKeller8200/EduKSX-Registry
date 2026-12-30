import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Checkbox,
    SearchField,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
    ToggleGroup,
    buttonClasses,
} from '@eduksx/ui';
import { useState } from 'react';
import { EmptyResult } from '@/components/empty-result';
import { PageBand, TablePanel } from '@/components/page-layout';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { StickyActions } from '@/components/sticky-actions';
import AdministrationLayout from '@/layouts/administration-layout';
import { FOCUS_RING } from '@/lib/focus';
import type { SharedProps } from '@/types/shared';

type StandardItem = {
    id: string;
    group: string;
    label: string;
    href: string;
    /** locked: der Server gibt den Wert vor */
    state: 'standard' | 'customized' | 'locked';
    /** EduKSX hat den Standard geändert, seit die Schule ihn zuletzt gesehen hat */
    news: boolean;
    /** Prüfwert des gezeigten Stands, nur bei einem neuen Standard */
    stamp: string | null;
    /** Dokument mit dem bisherigen Standard, nicht mit eigenem Text */
    held: boolean;
    /** Brief, der nach einer Änderung eine neue Bestätigung der Schule braucht */
    approval: boolean;
    /** kurzer Wert; null bei Texten */
    standard: string | null;
    own: string | null;
};

type Section = {
    key: string;
    label: string;
    /** was Zurückstellen bewirkt */
    hint: string;
    items: StandardItem[];
};

const STATES = {
    standard: <Badge variant="outline">Standard</Badge>,
    customized: <Badge variant="info">Angepasst</Badge>,
    locked: <Badge variant="secondary">Vom Server vorgegeben</Badge>,
} as const;

/** So viele Namen nennt die Rückfrage, den Rest als Anzahl. */
const NAMES = 6;

const isCustomized = (item: StandardItem) => item.state === 'customized';

type View = 'all' | 'customized' | 'news';

const VIEWS: Record<View, (item: StandardItem) => boolean> = {
    all: () => true,
    customized: isCustomized,
    news: (item) => item.news,
};

function StateBadges({ item }: { item: StandardItem }) {
    return (
        <span className="flex flex-wrap gap-1">
            {item.held ? (
                <Badge variant="info">Bisheriger Standard</Badge>
            ) : (
                STATES[item.state]
            )}
            {item.news ? <Badge variant="warning">Neuer Standard</Badge> : null}
        </span>
    );
}

/** Administration › Standardwerte (#960, #961): was EduKSX mitliefert, was die Schule angepasst hat, was neu ist, und zurück zum Standard. */
export default function Standards({
    sections,
    urgent,
}: {
    sections: Section[];
    /** Fassung der geltenden Eildatei (#969) */
    urgent: string | null;
}) {
    const { errors } = usePage<SharedProps>().props;
    const [tab, setTab] = usePageTab(sections.map((s) => s.key));
    const [view, setView] = useState<View>('all');
    const [query, setQuery] = useState('');
    const [chosen, setChosen] = useState<string[]>([]);
    /** Werte in der Rückfrage */
    const [asking, setAsking] = useState<string[] | null>(null);
    const [resetting, setResetting] = useState(false);

    const all = sections.flatMap((s) => s.items);
    const customized = all.filter(isCustomized).length;
    const news = all.filter(VIEWS.news).length;
    // nach dem Zurückstellen ist nichts davon mehr wählbar
    const selected = all.filter(
        (item) => isCustomized(item) && chosen.includes(item.id),
    );
    const section = sections.find((s) => s.key === tab) ?? sections[0];
    const needle = query.trim().toLocaleLowerCase('de-CH');
    const shown = section.items.filter(
        (item) =>
            VIEWS[view](item) &&
            `${item.group} ${item.label}`
                .toLocaleLowerCase('de-CH')
                .includes(needle),
    );
    const groups = [...new Set(shown.map((item) => item.group))];
    const selectable = shown.filter(isCustomized);
    const picked = selectable.filter((item) => chosen.includes(item.id));
    const values = section.items.some((item) => item.standard !== null);
    const columns = values ? 6 : 4;
    const toggle = (ids: string[], on: boolean) =>
        setChosen((before) =>
            on
                ? [...new Set([...before, ...ids])]
                : before.filter((id) => !ids.includes(id)),
        );

    const asked = all.filter((item) => asking?.includes(item.id));
    const approvals = asked.filter((item) => item.approval);
    const reset = () => {
        const items = asked.map((item) => item.id);
        setAsking(null);
        router.post(
            '/admin/standardwerte/zuruecksetzen',
            { items },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setResetting(true),
                onSuccess: () => setChosen([]),
                onFinish: () => setResetting(false),
            },
        );
    };

    // Schreiben mit dem bisherigen Standard nur aus dem Vergleich behalten
    const keepable = selected.filter((item) => item.news && !item.held);
    const keep = () =>
        router.post(
            '/admin/standardwerte/behalten',
            { items: keepable.map(({ id, stamp }) => ({ id, stamp })) },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => setChosen([]),
            },
        );

    const panel = (
        <div className="flex min-w-0 flex-col gap-4 pt-4">
            <div className="flex flex-wrap items-center justify-between gap-4">
                <ToggleGroup
                    label="Stand"
                    value={view}
                    onChange={setView}
                    options={[
                        {
                            value: 'all',
                            label: `Alle (${section.items.length})`,
                        },
                        {
                            value: 'customized',
                            label: `Angepasst (${section.items.filter(isCustomized).length})`,
                        },
                        {
                            value: 'news',
                            label: `Neuer Standard (${section.items.filter(VIEWS.news).length})`,
                        },
                    ]}
                />
                <div className="w-full sm:w-72">
                    <SearchField
                        aria-label={`${section.label} durchsuchen`}
                        placeholder="Suchen"
                        value={query}
                        onValueChange={setQuery}
                    />
                </div>
            </div>
            <p className="max-w-4xl text-sm text-muted-foreground">
                {section.hint}
            </p>
            <TablePanel>
                <Table scrollLabel={section.label}>
                    <TableCaption className="sr-only">
                        {section.label}: Stand je Wert
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="w-12">
                                <Checkbox
                                    label={
                                        <span className="sr-only">
                                            Alle angepassten wählen
                                        </span>
                                    }
                                    disabled={selectable.length === 0}
                                    checked={
                                        selectable.length > 0 &&
                                        picked.length === selectable.length
                                    }
                                    indeterminate={
                                        picked.length > 0 &&
                                        picked.length < selectable.length
                                    }
                                    onChange={(e) =>
                                        toggle(
                                            selectable.map((item) => item.id),
                                            e.target.checked,
                                        )
                                    }
                                />
                            </TableHead>
                            <TableHead>Wert</TableHead>
                            <TableHead className="w-52">Stand</TableHead>
                            {values ? (
                                <>
                                    <TableHead className="w-40">
                                        Standard
                                    </TableHead>
                                    <TableHead className="w-40">
                                        Ihre Schule
                                    </TableHead>
                                </>
                            ) : null}
                            <TableHead className="w-44">Aktion</TableHead>
                        </TableRow>
                    </TableHeader>
                    {shown.length === 0 ? (
                        <TableBody>
                            <TableEmpty colSpan={columns}>
                                {needle === '' ? (
                                    view === 'news' ? (
                                        'In diesem Bereich gibt es keinen neuen Standard.'
                                    ) : (
                                        'In diesem Bereich ist nichts angepasst.'
                                    )
                                ) : (
                                    <EmptyResult
                                        text="Keine Treffer in diesem Bereich."
                                        onReset={() => {
                                            setQuery('');
                                            setView('all');
                                        }}
                                    />
                                )}
                            </TableEmpty>
                        </TableBody>
                    ) : null}
                    {groups.map((group) => (
                        <TableBody key={group}>
                            <TableRow className="bg-muted/60">
                                <TableHead
                                    scope="rowgroup"
                                    colSpan={columns}
                                    className="font-semibold text-foreground"
                                >
                                    {group}
                                </TableHead>
                            </TableRow>
                            {shown
                                .filter((item) => item.group === group)
                                .map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell>
                                            {isCustomized(item) ? (
                                                <Checkbox
                                                    label={
                                                        <span className="sr-only">
                                                            {item.label} wählen
                                                        </span>
                                                    }
                                                    checked={chosen.includes(
                                                        item.id,
                                                    )}
                                                    onChange={(e) =>
                                                        toggle(
                                                            [item.id],
                                                            e.target.checked,
                                                        )
                                                    }
                                                />
                                            ) : null}
                                        </TableCell>
                                        <TableHead
                                            scope="row"
                                            className="font-normal whitespace-normal"
                                        >
                                            <Link
                                                href={item.href}
                                                className={`font-medium text-foreground underline underline-offset-4 ${FOCUS_RING}`}
                                            >
                                                {item.label}
                                            </Link>
                                        </TableHead>
                                        <TableCell>
                                            <StateBadges item={item} />
                                        </TableCell>
                                        {values ? (
                                            <>
                                                <TableCell className="whitespace-normal">
                                                    {item.standard ?? 'Text'}
                                                </TableCell>
                                                <TableCell className="font-medium whitespace-normal">
                                                    {item.state === 'standard'
                                                        ? null
                                                        : (item.own ??
                                                          'eigener Text')}
                                                </TableCell>
                                            </>
                                        ) : null}
                                        <TableCell>
                                            {isCustomized(item) ? (
                                                <Link
                                                    href={`/admin/standardwerte/vergleich/${item.id}`}
                                                    aria-label={`${item.label} vergleichen`}
                                                    className={buttonClasses({
                                                        variant: 'outline',
                                                        size: 'sm',
                                                    })}
                                                >
                                                    Vergleichen
                                                </Link>
                                            ) : null}
                                        </TableCell>
                                    </TableRow>
                                ))}
                        </TableBody>
                    ))}
                </Table>
            </TablePanel>
        </div>
    );

    return (
        <AdministrationLayout>
            <Head title="Administration – Standardwerte" />
            <PageBand
                title="Standardwerte"
                badges={
                    <>
                        <Badge variant="outline">{all.length} Werte</Badge>
                        <Badge variant={customized > 0 ? 'info' : 'secondary'}>
                            {customized} angepasst
                        </Badge>
                        {news > 0 ? (
                            <Badge variant="warning">
                                {news} mit neuem Standard
                            </Badge>
                        ) : null}
                        {urgent === null ? null : (
                            <Badge variant="info">Eildatei {urgent}</Badge>
                        )}
                    </>
                }
                actions={
                    <span className="grid w-full gap-2 sm:w-auto sm:auto-cols-fr sm:grid-flow-col">
                        <Link
                            href="/admin/standardwerte/ausgeben"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Als Datei ausgeben
                        </Link>
                        <Link
                            href="/admin/standardwerte/einlesen"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Datei einlesen
                        </Link>
                        <Link
                            href="/admin/standardwerte/eildatei"
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            Eildatei einspielen
                        </Link>
                    </span>
                }
            >
                EduKSX liefert diese Vorlagen und Vorgaben mit. Was Ihre Schule
                nicht anpasst, folgt mit jedem Update dem neusten Standard.
                Angepasste Werte bleiben. Hat EduKSX den Standard dazu geändert,
                vergleichen Sie beide und übernehmen, was Sie brauchen.
            </PageBand>
            {Object.keys(errors).length > 0 ? (
                <Alert variant="destructive">{Object.values(errors)[0]}</Alert>
            ) : null}
            <PageTabs
                label="Bereiche"
                value={section.key}
                onChange={setTab}
                tabs={sections.map((s) => {
                    const count = s.items.filter(isCustomized).length;

                    return {
                        id: s.key,
                        title: s.label,
                        count: count > 0 ? count : undefined,
                        attention: s.items.some(VIEWS.news)
                            ? 'neuer Standard'
                            : false,
                        content: s === section ? panel : null,
                    };
                })}
            />
            {selected.length > 0 ? (
                <StickyActions className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-4 shadow-md">
                    <span role="status" className="font-medium">
                        {selected.length === 1
                            ? '1 Wert gewählt'
                            : `${selected.length} Werte gewählt`}
                    </span>
                    <span className="grid w-full gap-2 sm:w-auto sm:auto-cols-fr sm:grid-flow-col">
                        <Button variant="outline" onClick={() => setChosen([])}>
                            Auswahl aufheben
                        </Button>
                        {keepable.length > 0 ? (
                            <Button
                                variant="outline"
                                disabled={resetting}
                                onClick={keep}
                            >
                                Eigene behalten
                            </Button>
                        ) : null}
                        <Button
                            loading={resetting}
                            onClick={() =>
                                setAsking(selected.map((item) => item.id))
                            }
                        >
                            Zurückstellen …
                        </Button>
                    </span>
                </StickyActions>
            ) : null}
            <AlertDialog
                open={asking !== null}
                onOpenChange={(open) => (open ? undefined : setAsking(null))}
                title={
                    asked.length === 1
                        ? `«${asked[0].label}» auf den Standard zurückstellen?`
                        : `${asked.length} Werte auf den Standard zurückstellen?`
                }
                description="Danach gilt wieder der Standard von EduKSX, auch nach künftigen Updates."
                confirmLabel="Zurückstellen"
                tone="destructive"
                onConfirm={reset}
            >
                <div className="flex flex-col gap-3 text-sm">
                    {asked.length > 1 ? (
                        <ul className="list-disc pl-5">
                            {asked.slice(0, NAMES).map((item) => (
                                <li key={item.id}>{item.label}</li>
                            ))}
                            {asked.length > NAMES ? (
                                <li>und {asked.length - NAMES} weitere</li>
                            ) : null}
                        </ul>
                    ) : null}
                    {sections
                        .filter((s) =>
                            s.items.some((item) => asking?.includes(item.id)),
                        )
                        .map((s) => (
                            <p key={s.key}>
                                <strong className="font-semibold">
                                    {s.label}:
                                </strong>{' '}
                                {s.hint}
                            </p>
                        ))}
                    {approvals.length > 0 ? (
                        <Alert variant="warning">
                            {approvals
                                .map((item) => `«${item.label}»`)
                                .join(' und ')}{' '}
                            {approvals.length > 1 ? 'tragen' : 'trägt'} danach
                            den Vermerk «ENTWURF», bis die Schule den Wortlaut
                            unter «Bestätigungen» neu bestätigt.
                        </Alert>
                    ) : null}
                </div>
            </AlertDialog>
        </AdministrationLayout>
    );
}
