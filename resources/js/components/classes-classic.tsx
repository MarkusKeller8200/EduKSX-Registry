import { Link, router } from '@inertiajs/react';
import { AlertDialog, TableCell, TableRow } from '@eduksx/ui';
import type { ReactNode } from 'react';
import { MailPreview } from '@/components/mail-preview';
import {
    ClassicActions,
    type ClassicAction,
} from '@/components/classic-actions';
import { EmptyResult } from '@/components/empty-result';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { type AccessTab, LinkStatus } from '@/components/class-access-sheet';
import { WorkStateBadge } from '@/components/class-state';
import type { AccessTeacher, ListedClass } from '@/types/class-access';
import { formatDate } from '@/types/shared';

export type ClassRowActions = {
    canInvite: boolean;
    canWrite: boolean;
    canAssign: boolean;
    remindable: boolean;
    onAccess: (
        klass: ListedClass,
        teacher: AccessTeacher,
        tab: AccessTab,
    ) => void;
    onDeadline: (klass: ListedClass) => void;
    onAssign: (klass: ListedClass) => void;
    onRemind: (klass: ListedClass) => void;
};

/** Offene Bogen, und mindestens eine Lehrperson hat einen gültigen Link */
export const canRemind = (klass: ListedClass, actions: ClassRowActions) =>
    actions.remindable &&
    klass.submitted < klass.students &&
    klass.teachers.some((t) => t.link?.state === 'sent');

const remind = (klass: ListedClass) =>
    router.post(
        `/verwaltung/klassen/${klass.id}/erinnerung`,
        {},
        { preserveScroll: true },
    );

/** Rückfrage mit Vorschau, bevor die Lehrpersonen einer Klasse erinnert werden (#837) */
export function RemindDialog({
    klass,
    onClose,
}: {
    klass: ListedClass | null;
    onClose: () => void;
}) {
    return (
        <AlertDialog
            open={klass !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title={`Klasse ${klass?.name ?? ''} erinnern?`}
            description="Alle Lehrpersonen der Klasse mit gültigem Link erhalten eine E-Mail ohne Kindernamen. Wer heute schon erinnert wurde, erhält keine weitere."
            confirmLabel="Erinnern"
            onConfirm={() => {
                if (klass) {
                    remind(klass);
                }
                onClose();
            }}
        >
            <MailPreview
                mails={[
                    {
                        template: 'erinnerung-klp',
                        values: {
                            klasse: klass?.name,
                            schulhaus: klass?.school,
                            frist: klass ? formatDate(klass.due_on) : undefined,
                        },
                    },
                ]}
            />
        </AlertDialog>
    );
}

function actionsFor(
    klass: ListedClass,
    teacher: AccessTeacher | undefined,
    first: boolean,
    actions: ClassRowActions,
): ClassicAction[] {
    const items: ClassicAction[] = [];
    const add = (
        label: string,
        run: () => void,
        more?: Pick<ClassicAction, 'primary' | 'subject'>,
    ) => items.push({ label, blocked: null, run, ...more });
    // gilt für die ganze Klasse, auch wenn der Knopf bei der ersten Lehrperson steht
    const whole = { subject: `alle Lehrpersonen der Klasse ${klass.name}` };

    if (teacher === undefined) {
        if (actions.canAssign) {
            add('Lehrperson …', () => actions.onAssign(klass));
        }
    } else if (actions.canInvite) {
        if (teacher.link === null) {
            add(
                'Link senden …',
                () => actions.onAccess(klass, teacher, 'link'),
                { primary: true },
            );
        } else {
            add('Zugang …', () => actions.onAccess(klass, teacher, 'link'));
        }
        add('Adresse ändern …', () =>
            actions.onAccess(klass, teacher, 'adresse'),
        );
    }
    if (first && actions.canWrite) {
        add('Frist ändern …', () => actions.onDeadline(klass), whole);
    }
    if (first && canRemind(klass, actions)) {
        add('Klasse erinnern', () => actions.onRemind(klass), whole);
    }

    return items;
}

/** Übersicht der Klassen im Stil «Klassisch» (#653): eine Tabelle, je Lehrperson eine Zeile. */
export function ClassesTable({
    classes,
    note,
    actions,
    onReset,
}: {
    classes: ListedClass[];
    note: ReactNode;
    actions: ClassRowActions;
    /** Suche und Filter zurücksetzen */
    onReset: () => void;
}) {
    return (
        <ClassicTable
            title="Klassen der Einschulung"
            note={note}
            empty={
                <EmptyResult
                    text="Zu dieser Suche und diesen Filtern gibt es keine Klasse."
                    onReset={onReset}
                />
            }
            columns={[
                { label: 'Klasse', width: 'w-16' },
                { label: 'Schulhaus', width: 'w-40' },
                { label: 'Abgeschlossen', width: 'w-36' },
                { label: 'Frist', width: 'w-28' },
                { label: 'Klassenlehrperson' },
                { label: 'Aktionen', width: ACTIONS_WIDTH[2] },
            ]}
        >
            {classes.flatMap((klass) => {
                const span = Math.max(1, klass.teachers.length);

                return Array.from({ length: span }, (_, index) => {
                    const teacher = klass.teachers.at(index);

                    return (
                        <TableRow key={`${klass.id}-${index}`}>
                            {index === 0 ? (
                                <>
                                    <TableCell rowSpan={span}>
                                        <Link
                                            href={`/verwaltung/klassen/${klass.id}`}
                                            className="font-medium underline underline-offset-4"
                                        >
                                            <span className="sr-only">
                                                Klasse{' '}
                                            </span>
                                            {klass.name}
                                        </Link>
                                    </TableCell>
                                    <TableCell rowSpan={span}>
                                        {klass.school}
                                        <span className="block text-sm text-muted-foreground">
                                            {klass.municipality}
                                        </span>
                                    </TableCell>
                                    <TableCell rowSpan={span}>
                                        <span className="flex flex-col items-start gap-1">
                                            {klass.submitted} von{' '}
                                            {klass.students}
                                            <WorkStateBadge
                                                state={klass.state}
                                            />
                                            {klass.not_entering > 0 ? (
                                                <span className="text-sm text-muted-foreground">
                                                    {klass.not_entering} nicht
                                                    eintretend
                                                </span>
                                            ) : null}
                                        </span>
                                    </TableCell>
                                    <TableCell rowSpan={span}>
                                        {formatDate(klass.due_on)}
                                        {klass.deadline_extended_until ? (
                                            <span className="block text-sm text-muted-foreground">
                                                verlängert
                                            </span>
                                        ) : null}
                                    </TableCell>
                                </>
                            ) : null}
                            <TableCell>
                                {teacher ? (
                                    <TeacherCell teacher={teacher} />
                                ) : (
                                    'Lehrperson fehlt'
                                )}
                            </TableCell>
                            <TableCell>
                                <ClassicActions
                                    id={`${klass.id}-${index}`}
                                    name={
                                        teacher
                                            ? `${teacher.name}, Klasse ${klass.name}`
                                            : `Klasse ${klass.name}`
                                    }
                                    items={actionsFor(
                                        klass,
                                        teacher,
                                        index === 0,
                                        actions,
                                    )}
                                />
                            </TableCell>
                        </TableRow>
                    );
                });
            })}
        </ClassicTable>
    );
}

export function TeacherCell({ teacher }: { teacher: AccessTeacher }) {
    return (
        <span className="flex flex-col items-start gap-1">
            <span className="font-medium">{teacher.name}</span>
            {teacher.email ? (
                <span className="text-sm text-muted-foreground">
                    {teacher.email}
                </span>
            ) : null}
            <LinkStatus teacher={teacher} />
        </span>
    );
}
