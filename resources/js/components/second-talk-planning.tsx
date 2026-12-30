import { Link } from '@inertiajs/react';
import {
    Button,
    Dialog,
    NativeSelect,
    SearchField,
    TableCell,
    TableRow,
    buttonClasses,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { useEffect, useState } from 'react';
import { Clock } from '@eduksx/ui/lucide';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { CONTACTS_HIDDEN_LETTER } from '@/lib/dossier-text';
import { EmptyResult } from '@/components/empty-result';
import { SaveButton } from '@/components/save-button';
import {
    Facts,
    PlanFields,
    TalkCard,
    TalkEntry,
    usePlanForm,
} from '@/components/second-talk-parts';
import {
    TALK_STATE,
    TALK_STATES,
    TalkStateBadge,
} from '@/components/second-talk-state';
import { StateBadge } from '@/components/state-badge';
import { TextLink } from '@/components/text-link';
import type { TalkList } from '@/hooks/use-talk-list';
import {
    appointmentText,
    divisionText,
    noticeText,
    primaryHeadText,
} from '@/lib/second-talk';
import type { TalkActions, TalkCase, TalkTeacher } from '@/types/second-talk';
import { BUTTON_COLUMNS } from '@/lib/button-columns';

type Props = TalkActions & {
    list: TalkList;
    teachers: TalkTeacher[];
    /** Termine aus dem Zeitplan */
    note: string;
};

const NO_CASES =
    'Kein Zweitgespräch nötig. Ein Fall erscheint hier, sobald eine Klassenlehrperson im ZE1 «nicht einverstanden» erfasst.';

function Filters({ list }: { list: TalkList }) {
    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <SearchField
                value={list.search}
                onValueChange={list.setSearch}
                placeholder="Kind suchen"
                aria-label="Kind nach Vor- oder Nachname suchen"
            />
            <NativeSelect
                aria-label="Bearbeitungsstand"
                value={list.filter}
                onChange={(e) => list.setFilter(e.target.value)}
            >
                <option value="all">Jeder Bearbeitungsstand</option>
                <option value="unassigned">Zuweisung offen</option>
                <option value="dated">Termine geplant</option>
                {TALK_STATES.filter(
                    (state) => list.count(state) > 0 || list.filter === state,
                ).map((state) => (
                    <option key={state} value={state}>
                        {TALK_STATE[state].label} ({list.count(state)})
                    </option>
                ))}
            </NativeSelect>
        </div>
    );
}

const empty = (list: TalkList) =>
    list.rows.length === 0 ? (
        NO_CASES
    ) : (
        <EmptyResult
            text="Kein Fall passt zu Suche und Filter."
            onReset={list.reset}
        />
    );

/** Handlungen zum gewählten Fall: Mitteilung an die Lehrpersonen, Einladung der Eltern */
function CaseActions({
    row,
    editable,
    parentMail,
    edited,
    onNotify,
    onInvite,
    onEdit,
}: TalkActions & {
    row: TalkCase;
    /** Stil «Klassisch»: Planung im Fenster, Knöpfe untereinander; Mitteilungen dort nur im eigenen Register */
    onEdit?: () => void;
}) {
    if (row.cancelled || (!row.plan && !onEdit)) {
        return null;
    }
    const invite = row.plan?.date && row.can_invite;
    if (!editable && !invite) {
        return null;
    }

    const unsaved = edited === row.id;
    const buttons = (
        <ButtonRow
            stack={!onEdit}
            className={onEdit ? BUTTON_COLUMNS[1] : 'sm:w-fit'}
        >
            {editable && onEdit ? (
                <Button
                    variant="outline"
                    aria-label={`${row.plan ? 'Ändern' : 'Planen'}: Zweitgespräch für ${row.name}`}
                    onClick={onEdit}
                >
                    {row.plan ? 'Ändern' : 'Planen'}
                </Button>
            ) : null}
            {editable && row.plan && !onEdit ? (
                <Button
                    variant="outline"
                    aria-label={`${row.plan.notified_at ? 'Erneut senden' : 'Mitteilung senden'}: ${row.name}`}
                    disabled={unsaved}
                    onClick={() => onNotify(row)}
                >
                    {row.plan.notified_at
                        ? 'Erneut senden'
                        : 'Mitteilung senden'}
                </Button>
            ) : null}
            {invite && !row.contacts_hidden ? (
                <a
                    href={`/verwaltung/kinder/${row.id}/gespraech/einladung.pdf`}
                    target="_blank"
                    rel="noreferrer noopener"
                    aria-label={`Vorschau und Druck: Einladung als PDF für die Eltern von ${row.name}`}
                    className={buttonClasses({ variant: 'outline' })}
                >
                    Vorschau und Druck (PDF)
                </a>
            ) : null}
            {invite && parentMail && editable ? (
                <Button
                    variant="outline"
                    aria-label={`Einladung mailen an die Eltern von ${row.name}`}
                    disabled={unsaved}
                    onClick={() => onInvite(row)}
                >
                    Einladung mailen
                </Button>
            ) : null}
        </ButtonRow>
    );

    const letterHidden = invite && row.contacts_hidden;

    return unsaved || letterHidden ? (
        <div className="flex flex-col gap-2">
            {buttons}
            {unsaved ? (
                <p className="text-sm">
                    Speichern Sie zuerst die Planung. Vorher lässt sich nichts
                    senden.
                </p>
            ) : null}
            {letterHidden ? (
                <p className="text-sm">{CONTACTS_HIDDEN_LETTER}</p>
            ) : null}
        </div>
    ) : (
        buttons
    );
}

const FORM_HEADING = 'zweitgespraech-planen';

/** Fokus auf die Planung des gewählten Falls (WCAG 2.4.3) */
export const focusPlan = () => document.getElementById(FORM_HEADING)?.focus();

/** Register «Gesprächsplanung»: links die Fälle, rechts die Planung des gewählten */
export function PlanningPanel({ list, teachers, note, ...actions }: Props) {
    const { current } = list;
    // Neuer Stand vom Server baut die Planung neu auf, aber nie über nicht gespeicherte Eingaben hinweg
    const latest = current
        ? `${current.id}-${current.plan?.lock_version ?? 0}`
        : '';
    const [held, setHeld] = useState(latest);
    if (held !== latest && (!current || list.edited !== current.id)) {
        setHeld(latest);
    }

    return (
        <div className="grid items-start gap-4 lg:grid-cols-2">
            <TalkCard
                title="Zweitgespräche"
                id="zweitgespraeche-titel"
                note={note}
            >
                <Filters list={list} />
                {list.shown.length === 0 ? (
                    <div className="text-center">{empty(list)}</div>
                ) : (
                    <ul className="divide-y divide-border">
                        {list.shown.map((row) => (
                            <TalkEntry
                                key={row.id}
                                name={row.name}
                                detail={`${row.class} · ${row.school}`}
                                badge={<TalkStateBadge state={row.state} />}
                                selected={row.id === current?.id}
                                onSelect={() => list.open(row.id)}
                            >
                                <CaseFacts row={row} />
                                <CaseActions row={row} {...actions} />
                            </TalkEntry>
                        ))}
                    </ul>
                )}
            </TalkCard>
            {current ? (
                <PlanCard
                    key={held}
                    row={current}
                    teachers={teachers}
                    editable={actions.editable}
                    list={list}
                />
            ) : null}
        </div>
    );
}

function CaseFacts({ row }: { row: TalkCase }) {
    return (
        <Facts
            rows={[
                {
                    label: 'Klassenlehrperson',
                    value: row.class_teachers.join(', ') || '–',
                },
                { label: 'Abteilung', value: divisionText(row) },
                {
                    label: 'Lehrperson Sek',
                    value: row.plan ? (
                        row.plan.secondary_teacher_name
                    ) : (
                        <StateBadge tone="orange" icon={<Clock />}>
                            Noch offen
                        </StateBadge>
                    ),
                },
                { label: 'Schulleitung Primar', value: primaryHeadText(row) },
                { label: 'Termin und Ort', value: appointmentText(row.plan) },
                { label: 'Mitteilung', value: noticeText(row) },
                {
                    label: 'Formular',
                    value: (
                        <TextLink href={`/verwaltung/kinder/${row.id}`}>
                            {row.draft
                                ? 'In Arbeit, zum Kind'
                                : 'Abgeschlossen, zum Kind'}
                        </TextLink>
                    ),
                },
            ]}
        />
    );
}

function PlanCard({
    row,
    teachers,
    editable,
    list,
}: {
    row: TalkCase;
    teachers: TalkTeacher[];
    editable: boolean;
    list: TalkList;
}) {
    const plan = usePlanForm(row, teachers);
    const { form } = plan;
    const { setEdited, refocus } = list;
    const { id } = row;
    useEffect(() => {
        setEdited(form.isDirty ? id : null);

        return () => setEdited(null);
    }, [form.isDirty, id, setEdited]);
    useEffect(() => {
        if (refocus.current) {
            refocus.current = false;
            focusPlan();
        }
    }, [refocus]);
    const note = `${row.name} · Klasse ${row.class}`;
    if (!editable || row.cancelled) {
        return (
            <TalkCard title="Planung" id={FORM_HEADING} note={note}>
                <p>
                    {row.cancelled
                        ? 'Die Planung entfällt: Die Eltern haben dem ZE1 inzwischen zugestimmt.'
                        : 'Die Einschulung ist abgeschlossen. Die Planung ist nur noch lesbar.'}
                </p>
            </TalkCard>
        );
    }

    return (
        <TalkCard title="Zweitgespräch planen" id={FORM_HEADING} note={note}>
            <form
                className="flex flex-col gap-5"
                onSubmit={(e) => {
                    e.preventDefault();
                    refocus.current = true;
                    // bleibt gewählt, auch wenn der Fall danach nicht mehr der erste offene ist
                    plan.save(
                        () => list.open(id),
                        () => {
                            refocus.current = false;
                        },
                    );
                }}
            >
                <PlanFields plan={plan} />
                <ButtonRow className="ml-auto sm:w-fit">
                    <Button
                        variant="outline"
                        disabled={!form.isDirty || form.processing}
                        onClick={plan.reset}
                    >
                        Abbrechen
                    </Button>
                    <SaveButton
                        type="submit"
                        changed={form.isDirty}
                        loading={form.processing}
                    >
                        Speichern
                    </SaveButton>
                </ButtonRow>
            </form>
        </TalkCard>
    );
}

/** Dieselbe Planung im Stil «Klassisch»: Tabelle und Fenster */
export function PlanningTable({ list, teachers, ...actions }: Props) {
    const { editing, setEditing } = list;
    const row = list.rows.find((r) => r.id === editing) ?? null;

    return (
        <div className="flex flex-col gap-4">
            <Filters list={list} />
            <ClassicTable
                title="Zweitgespräche"
                note={`${list.shown.length} von ${list.rows.length}`}
                empty={empty(list)}
                columns={[
                    { label: 'Kind' },
                    { label: 'Klassenlehrperson' },
                    { label: 'Abteilung' },
                    { label: 'Lehrperson Sek' },
                    { label: 'Termin und Ort' },
                    { label: 'Stand', width: 'w-52' },
                    { label: 'Aktionen', width: ACTIONS_WIDTH[1] },
                ]}
            >
                {list.shown.map((entry) => (
                    <TableRow key={entry.id}>
                        <TableCell>
                            <Link
                                href={`/verwaltung/kinder/${entry.id}`}
                                className="underline underline-offset-4"
                            >
                                {entry.name}
                            </Link>
                            <span className="block text-sm text-muted-foreground">
                                {entry.class}, {entry.school}
                                {entry.draft ? ', Formular in Arbeit' : null}
                            </span>
                        </TableCell>
                        <TableCell>
                            {entry.class_teachers.join(', ') || '–'}
                        </TableCell>
                        <TableCell>{divisionText(entry)}</TableCell>
                        <TableCell>
                            {entry.plan?.secondary_teacher_name ?? 'Noch offen'}
                        </TableCell>
                        <TableCell>{appointmentText(entry.plan)}</TableCell>
                        <TableCell>
                            <TalkStateBadge state={entry.state} />
                        </TableCell>
                        <TableCell>
                            <CaseActions
                                row={entry}
                                {...actions}
                                onEdit={() => setEditing(entry.id)}
                            />
                        </TableCell>
                    </TableRow>
                ))}
            </ClassicTable>
            {row ? (
                <PlanDialog
                    // ohne Stand: Nach einem veralteten Stand bleiben Eingaben und Meldung stehen
                    key={row.id}
                    row={row}
                    teachers={teachers}
                    onClose={() => setEditing(null)}
                />
            ) : null}
        </div>
    );
}

function PlanDialog({
    row,
    teachers,
    onClose,
}: {
    row: TalkCase;
    teachers: TalkTeacher[];
    onClose: () => void;
}) {
    const plan = usePlanForm(row, teachers);

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={`Zweitgespräch planen: ${row.name}`}
            description="Die Mitteilung an die Lehrpersonen und die Schulleitung Primar senden Sie danach im Register «Mitteilungen»."
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={plan.form.isDirty}
                        loading={plan.form.processing}
                        onClick={() => plan.save(onClose)}
                    >
                        Speichern
                    </SaveButton>
                </>
            }
        >
            <PlanFields plan={plan} />
            <p className="mt-4 text-sm">
                Schulleitung Primar: {primaryHeadText(row)}
            </p>
        </Dialog>
    );
}
