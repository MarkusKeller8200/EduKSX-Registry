import { Avatar, Button, IconButton, MoreMenu, cn } from '@eduksx/ui';
import type { MenuItem } from '@eduksx/ui';
import {
    ChevronDown,
    Pencil,
    Plus,
    School as SchoolIcon,
    TriangleAlert,
    UserRound,
} from '@eduksx/ui/lucide';
import { useId, useState } from 'react';
import type { Klass, School } from '@/components/municipality-classes';
import { fullName, type Teacher } from '@/components/municipality-people';
import { TextButton } from '@/components/text-button';
import { FOCUS_RING } from '@/lib/focus';

/** Eintrag im Kontextmenü; ist er gesperrt, steht der Grund im Eintrag (Regel: inaktiv mit Grund). */
export function menuItem(
    id: string,
    label: string,
    blocked: string | null,
    onSelect: () => void,
    destructive = false,
): MenuItem & { label: string } {
    return {
        id,
        label:
            blocked === null
                ? label
                : `${label.replace(' …', '')} nicht möglich: ${blocked}`,
        disabled: blocked !== null,
        destructive,
        onSelect,
    };
}

/**
 * Kontextmenü mit Sperrgründen. Gesperrte Einträge erreicht die Tastatur im Menü nicht, darum nennt auch der Knopf die
 * Gründe; ist alles gesperrt, stehen sie als Text statt des Menüs da.
 */
export function ActionMenu({
    label,
    items,
}: {
    label: string;
    items: (MenuItem & { label: string })[];
}) {
    const blocked = items.filter((i) => i.disabled).map((i) => i.label);

    return blocked.length === items.length ? (
        <span className="max-w-56 text-sm text-muted-foreground">
            {blocked.join(' ')}
        </span>
    ) : (
        <MoreMenu label={[label, ...blocked].join('. ')} items={items} />
    );
}

export type SchoolCardActions = {
    editSchool: (school: School) => void;
    deleteSchool: (school: School) => void;
    addClass: (school: School) => void;
    editClass: (klass: Klass) => void;
    deleteClass: (klass: Klass) => void;
    /** Lehrperson bearbeiten */
    editTeacher: (teacher: Teacher) => void;
    /** Lehrperson für eine Klasse wählen oder neu erfassen */
    assignTeacher: (klass: Klass) => void;
};

/**
 * Schulhaus mit seinen 6. Klassen und deren Klassenlehrpersonen. Was fehlt, steht dort, wo es sich ergänzen lässt.
 * `teachers` ist null ohne das Recht, Einladungen zu versenden (Auflage 1596): dann stehen nur die Klassen da.
 */
export function SchoolCard({
    school,
    classes,
    teachers,
    archived,
    collapsible,
    defaultOpen,
    actions,
}: {
    school: School;
    /** null ohne Einschulung: Klassen gehören zu einer Einschulung */
    classes: Klass[] | null;
    teachers: Teacher[] | null;
    archived: boolean;
    collapsible: boolean;
    defaultOpen: boolean;
    actions: SchoolCardActions;
}) {
    const [expanded, setExpanded] = useState(defaultOpen);
    const id = useId();
    const open = !collapsible || expanded;
    const address = [school.postal_street, school.postal_locality]
        .filter(Boolean)
        .join(', ');
    const addressMissing =
        school.postal_street === '' || school.postal_locality === '';
    const teachersOf = (klass: Klass) =>
        teachers?.filter((t) => t.class_ids.includes(klass.id)) ?? [];
    const without =
        teachers === null
            ? 0
            : (classes?.filter((c) => teachersOf(c).length === 0).length ?? 0);

    return (
        <article
            aria-labelledby={`${id}-name`}
            className="rounded-xl border border-border bg-card text-card-foreground shadow-card"
        >
            <div className="flex items-center gap-4 p-4 sm:px-6">
                <SchoolIcon
                    className="size-9 shrink-0 text-primary-mark"
                    strokeWidth={1.25}
                    aria-hidden
                />
                <div className="min-w-0 flex-1 border-l border-border pl-4">
                    <h3
                        id={`${id}-name`}
                        className="text-lg font-semibold wrap-anywhere"
                    >
                        {collapsible ? (
                            <button
                                type="button"
                                aria-expanded={open}
                                aria-controls={`${id}-classes`}
                                className={cn(
                                    'inline-flex cursor-pointer items-center gap-2 rounded-sm text-left',
                                    FOCUS_RING,
                                )}
                                onClick={() => setExpanded(!expanded)}
                            >
                                {school.name}
                                <ChevronDown
                                    aria-hidden
                                    className={cn(
                                        'size-5 shrink-0 transition-transform',
                                        open && 'rotate-180',
                                    )}
                                />
                            </button>
                        ) : (
                            school.name
                        )}
                    </h3>
                    <div className="flex flex-wrap items-center gap-x-3 text-sm text-muted-foreground">
                        {address === '' ? null : <span>{address}</span>}
                        {addressMissing ? (
                            <span className="inline-flex flex-wrap items-center gap-x-2">
                                {address === ''
                                    ? 'Anschrift fehlt'
                                    : 'Anschrift unvollständig'}
                                <TextButton
                                    disabled={archived}
                                    aria-label={`Anschrift ergänzen, ${school.name}`}
                                    onClick={() => actions.editSchool(school)}
                                >
                                    Ergänzen
                                </TextButton>
                            </span>
                        ) : null}
                    </div>
                    {collapsible && classes !== null ? (
                        <p className="mt-1 flex flex-wrap items-center gap-x-3 text-sm">
                            {classes.length === 1
                                ? '1 Klasse'
                                : `${classes.length} Klassen`}
                            {without > 0 ? (
                                <span className="inline-flex items-center gap-1.5 font-medium text-value-amber-foreground">
                                    <TriangleAlert
                                        className="size-4"
                                        aria-hidden
                                    />
                                    {without} ohne Lehrperson
                                </span>
                            ) : null}
                        </p>
                    ) : null}
                </div>
                {archived ? null : (
                    <ActionMenu
                        label={`Aktionen für ${school.name}`}
                        items={[
                            menuItem(
                                'edit',
                                'Schulhaus bearbeiten …',
                                null,
                                () => actions.editSchool(school),
                            ),
                            menuItem(
                                'delete',
                                'Schulhaus löschen …',
                                school.delete_blocked,
                                () => actions.deleteSchool(school),
                                true,
                            ),
                        ]}
                    />
                )}
            </div>
            <div
                id={`${id}-classes`}
                hidden={!open}
                className="border-t border-border px-4 sm:px-6"
            >
                {classes === null ? (
                    <p className="py-4 text-sm text-muted-foreground">
                        Klassen gehören zu einer Einschulung. Sie lassen sich
                        erfassen, sobald eine angelegt ist.
                    </p>
                ) : (
                    <>
                        <ul>
                            {classes.map((klass) => (
                                <ClassRow
                                    key={klass.id}
                                    klass={klass}
                                    teachers={
                                        teachers === null
                                            ? null
                                            : teachersOf(klass)
                                    }
                                    archived={archived}
                                    actions={actions}
                                />
                            ))}
                        </ul>
                        <Button
                            variant="ghost"
                            className="my-2 -ml-3 text-link"
                            disabled={archived}
                            aria-label={`Klasse hinzufügen, ${school.name}`}
                            onClick={() => actions.addClass(school)}
                        >
                            <Plus aria-hidden />
                            Klasse hinzufügen
                        </Button>
                    </>
                )}
            </div>
        </article>
    );
}

function ClassRow({
    klass,
    teachers,
    archived,
    actions,
}: {
    klass: Klass;
    teachers: Teacher[] | null;
    archived: boolean;
    actions: SchoolCardActions;
}) {
    return (
        <li className="flex items-start gap-3 border-b border-border py-3 sm:gap-6">
            <span className="mt-0.5 inline-flex min-h-9 min-w-14 shrink-0 items-center justify-center rounded-md bg-secondary px-3 text-base font-semibold wrap-anywhere text-secondary-foreground max-sm:max-w-24">
                <span className="sr-only">Klasse </span>
                {klass.name}
            </span>
            <div className="flex min-w-0 flex-1 flex-col gap-3">
                {teachers === null ? null : teachers.length === 0 ? (
                    <div className="flex min-h-10 flex-wrap items-center gap-x-3 gap-y-1">
                        <span className="inline-flex size-9 items-center justify-center text-value-amber-foreground">
                            <UserRound className="size-6" aria-hidden />
                        </span>
                        <span className="flex-1 font-medium">
                            Lehrperson fehlt
                        </span>
                        <TextButton
                            disabled={archived}
                            aria-label={`Lehrperson zuweisen, Klasse ${klass.name}`}
                            onClick={() => actions.assignTeacher(klass)}
                        >
                            Zuweisen
                        </TextButton>
                    </div>
                ) : (
                    teachers.map((teacher) => (
                        <div
                            key={teacher.id}
                            className="flex min-h-10 items-center gap-3"
                        >
                            <span aria-hidden className="max-sm:hidden">
                                <Avatar name={fullName(teacher)} />
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="font-medium wrap-anywhere">
                                    {fullName(teacher)}
                                </p>
                                <p className="text-sm wrap-anywhere text-muted-foreground">
                                    {teacher.email}
                                </p>
                            </div>
                            <IconButton
                                label={`${fullName(teacher)} bearbeiten`}
                                icon={<Pencil />}
                                size="icon-sm"
                                disabled={archived}
                                onClick={() => actions.editTeacher(teacher)}
                            />
                        </div>
                    ))
                )}
            </div>
            {archived ? null : (
                <span className="flex min-h-10 items-center">
                    <ActionMenu
                        label={`Aktionen für Klasse ${klass.name}`}
                        items={[
                            menuItem(
                                'edit',
                                'Klasse bearbeiten …',
                                klass.edit_blocked,
                                () => actions.editClass(klass),
                            ),
                            ...(teachers === null
                                ? []
                                : [
                                      menuItem(
                                          'assign',
                                          teachers.length === 0
                                              ? 'Lehrperson zuweisen …'
                                              : 'Weitere Lehrperson zuweisen …',
                                          null,
                                          () => actions.assignTeacher(klass),
                                      ),
                                  ]),
                            menuItem(
                                'delete',
                                'Klasse löschen …',
                                klass.delete_blocked,
                                () => actions.deleteClass(klass),
                                true,
                            ),
                        ]}
                    />
                </span>
            )}
        </li>
    );
}
