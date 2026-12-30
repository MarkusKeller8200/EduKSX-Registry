import { Head, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Field,
    NativeSelect,
    normalizeSearch,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { useRef, useState } from 'react';
import { useBackGuard } from '@/hooks/use-back-guard';
import { PictureHero } from '@/components/picture-hero';
import {
    WishDeleteDialog,
    WishDialog,
    WishOutcomeDialog,
    wishDetail,
} from '@/components/placement-wishes';
import { RoundPicker } from '@/components/round-picker';
import { WISHES_HEADING, WishCards } from '@/components/wish-cards';
import { WishFormPanel, WishOutcomePanel } from '@/components/wish-panel';
import { WishesClassic } from '@/components/wishes-classic';
import AdminLayout from '@/layouts/admin-layout';
import { formatDate } from '@/types/shared';
import type { SharedProps } from '@/types/shared';
import type {
    Placed,
    WishEntry,
    WishList,
    WishOptions,
    WishView,
} from '@/types/wishes';

type Open =
    | { mode: 'create' }
    | { mode: 'edit' | 'outcome'; wish: WishEntry }
    | null;

const VIEW_FILTERS: Record<WishView, (wish: WishEntry) => boolean> = {
    offen: (w) => w.outcome === 'open',
    alle: () => true,
    widersprueche: (w) => w.relations.some((r) => r.type === 'conflict'),
};

/** Die Karte «Wunsch erfassen» steht nur neben der Liste offen; darunter läge sie auf dem Handy im Weg. */
const wide = () =>
    typeof window !== 'undefined' &&
    window.matchMedia('(min-width: 64rem)').matches;

/**
 * Zuteilungswünsche der Eltern (#704): erfassen, Widersprüche erkennen, Ergebnis setzen, Erfüllung nach der Einteilung. Recht
 * placement_wishes.write; «Nicht mit Kind», Ergebnis und Grund nur mit «Zuteilung lesen» (Auflagen 266, 642).
 */
export default function PlacementWishesPage({
    round,
    rounds,
    wishes,
    assignment,
    unassigned_deleted_on: deletedOn,
    ...options
}: {
    round: { id: string; name: string };
    rounds: { id: string; school_year: string }[];
    wishes: WishEntry[];
    assignment: Record<string, Placed> | null;
    /** Tag, an dem Gesuche ohne zugeordnetes Kind gelöscht werden (#746) */
    unassigned_deleted_on: string;
} & WishOptions) {
    const { auth, errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const classic = useStil() === 'klassisch';
    const [view, setView] = useState<WishView>('offen');
    const [search, setSearch] = useState('');
    const [open, setOpen] = useState<Open>(() =>
        !classic && wide() ? { mode: 'create' } : null,
    );
    // zählt die geöffneten Karten: neue Karte = leeres Formular mit Fokus, beim Laden der Seite ohne
    const [turn, setTurn] = useState(0);
    const [next, setNext] = useState<{ go: () => void } | null>(null);
    const [deleting, setDeleting] = useState<WishEntry | null>(null);
    const [deleteError, setDeleteError] = useState<string | null>(null);
    const dirty = useRef(false);
    useBackGuard(dirty, (go) => setNext({ go }));

    const show = (target: Open) => {
        setOpen(target);
        setTurn((n) => n + 1);
        if (target === null) {
            // nach dem Schliessen der Rückfrage, die den Fokus sonst zurückholt
            window.setTimeout(
                () => document.getElementById(WISHES_HEADING)?.focus(),
                50,
            );
        }
    };
    /** Offene Eingaben gehen nur nach Rückfrage verloren */
    const request = (target: Open) =>
        dirty.current ? setNext({ go: () => show(target) }) : show(target);

    const wanted = normalizeSearch(search);
    const list: WishList = {
        wishes,
        shown: wishes.filter(
            (w) =>
                VIEW_FILTERS[view](w) &&
                normalizeSearch(`${w.student} ${wishDetail(w)}`).includes(
                    wanted,
                ),
        ),
        view,
        setView,
        counts: {
            offen: wishes.filter(VIEW_FILTERS.offen).length,
            alle: wishes.length,
            widersprueche: wishes.filter(VIEW_FILTERS.widersprueche).length,
        },
        search,
        setSearch,
        // solange niemand eingeteilt ist, gibt es keine Erfüllung zu zeigen
        assignment:
            assignment !== null && Object.keys(assignment).length > 0
                ? assignment
                : null,
        sensitive: auth?.can['placement_decisions.read_sensitive'] === true,
        create: () => request({ mode: 'create' }),
        edit: (wish) => request({ mode: 'edit', wish }),
        decide: (wish) => request({ mode: 'outcome', wish }),
        remove: (wish) => {
            setDeleteError(null);
            setDeleting(wish);
        },
    };
    const panel = {
        focus: turn > 0,
        onDirty: (changed: boolean) => {
            dirty.current = changed;
        },
        onClose: () => request(null),
        // nach dem Erfassen gleich der nächste Wunsch
        onSaved: () =>
            show(open?.mode === 'create' ? { mode: 'create' } : null),
    };
    // Der Wunsch in der offenen Karte wurde gelöscht
    if (
        open !== null &&
        open.mode !== 'create' &&
        !wishes.some((w) => w.id === open.wish.id)
    ) {
        setOpen(null);
    }
    const unassigned = wishes.filter((w) => w.unassigned).length;
    const message =
        deleteError ??
        (open === null ? (errors.wish ?? errors.lock_version) : null);

    return (
        <AdminLayout>
            <Head title={`Zuteilungswünsche – ${round.name}`} />
            <PictureHero
                eyebrow={round.name}
                title="Zuteilungswünsche"
                page="wishes"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: 'Vorbereitung und Planung',
                }}
                tools={
                    <RoundPicker
                        rounds={rounds}
                        current={round.id}
                        href={(id) =>
                            `/verwaltung/einschulungen/${id}/zuteilungswuensche`
                        }
                    />
                }
            />
            {message ? (
                <Alert variant="destructive" announce>
                    {message}
                </Alert>
            ) : null}
            {unassigned > 0 ? (
                <Alert
                    variant="warning"
                    title={
                        unassigned === 1
                            ? 'Ein Gesuch nennt ein Kind, das noch nicht zugeordnet ist'
                            : `${unassigned} Gesuche nennen ein Kind, das noch nicht zugeordnet ist`
                    }
                >
                    {unassigned === 1
                        ? `Ohne Zuordnung zählt es bei der Einteilung nicht und wird am ${formatDate(deletedOn)} gelöscht.`
                        : `Ohne Zuordnung zählen sie bei der Einteilung nicht und werden am ${formatDate(deletedOn)} gelöscht.`}
                </Alert>
            ) : null}
            {classic ? (
                <>
                    <WishesClassic list={list} hint={options.content_hint} />
                    <WishDialogs
                        key={turn}
                        open={open}
                        options={options}
                        onClose={() => setOpen(null)}
                    />
                </>
            ) : (
                <div className="grid items-start gap-4 lg:grid-cols-2">
                    <WishCards list={list} creating={open?.mode === 'create'} />
                    {open?.mode === 'outcome' ? (
                        <WishOutcomePanel
                            key={turn}
                            wish={open.wish}
                            outcomes={options.outcomes}
                            {...panel}
                        />
                    ) : open !== null ? (
                        <WishFormPanel
                            key={turn}
                            wish={open.mode === 'edit' ? open.wish : null}
                            options={options}
                            {...panel}
                        />
                    ) : null}
                </div>
            )}
            <WishDeleteDialog
                wish={deleting}
                childName={deleting?.student ?? ''}
                onClose={() => setDeleting(null)}
                onError={setDeleteError}
            />
            <AlertDialog
                open={next !== null}
                onOpenChange={(isOpen) => (isOpen ? null : setNext(null))}
                title="Änderungen verwerfen?"
                description="Die Eingaben sind noch nicht gespeichert."
                confirmLabel="Verwerfen"
                cancelLabel="Weiter bearbeiten"
                tone="destructive"
                onConfirm={() => {
                    setNext(null);
                    next?.go();
                }}
            />
        </AdminLayout>
    );
}

/** Fenster im Stil «Klassisch» */
function WishDialogs({
    open,
    options,
    onClose,
}: {
    open: Open;
    options: WishOptions;
    onClose: () => void;
}) {
    const [studentId, setStudentId] = useState('');
    const [missing, setMissing] = useState(false);
    if (open === null) {
        return null;
    }
    if (open.mode === 'outcome') {
        return (
            <WishOutcomeDialog
                wish={open.wish}
                outcomes={options.outcomes}
                onClose={onClose}
            />
        );
    }
    const wish = open.mode === 'edit' ? open.wish : null;
    const owner = wish?.student_id ?? studentId;

    return (
        <WishDialog
            title={
                wish
                    ? `${wish.from_parents ? 'Kind zuordnen' : 'Wunsch ändern'}: ${wish.student}`
                    : 'Wunsch erfassen'
            }
            url={
                wish
                    ? `/verwaltung/wuensche/${wish.id}`
                    : owner
                      ? `/verwaltung/kinder/${owner}/wuensche`
                      : null
            }
            method={wish ? 'put' : 'post'}
            wish={wish}
            kinds={options.kinds}
            houses={options.houses}
            students={options.students.filter((s) => s.value !== owner)}
            teachers={options.teachers}
            reasons={options.reasons}
            hint={options.content_hint}
            onClose={onClose}
            onMissingTarget={() => setMissing(true)}
        >
            {wish === null ? (
                <Field
                    label="Kind"
                    required
                    error={missing ? 'Zuerst das Kind wählen.' : null}
                >
                    <NativeSelect
                        placeholder="Bitte wählen"
                        value={studentId}
                        onChange={(e) => {
                            setStudentId(e.target.value);
                            setMissing(false);
                        }}
                    >
                        {options.students.map((s) => (
                            <option key={s.value} value={s.value}>
                                {s.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
            ) : null}
        </WishDialog>
    );
}
