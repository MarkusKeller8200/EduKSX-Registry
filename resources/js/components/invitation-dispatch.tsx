import {
    Alert,
    Button,
    Card,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import {
    CalendarCheck,
    CalendarClock,
    Check,
    Clock,
    Mail,
    Printer,
    RefreshCw,
    Send,
    Users,
} from '@eduksx/ui/lucide';
import { useId } from 'react';
import { ClassicTable } from '@/components/classic-table';
import { FigureCard } from '@/components/figure-card';
import { PageSection, SectionNote } from '@/components/page-layout';
import { ClassLettersButton, childName } from '@/components/parent-contacts';
import { StateBadge } from '@/components/state-badge';
import { kinder } from '@/lib/kinder';
import type { InvitationPreview, ParentStudent } from '@/types/parent-info';
import { formatDate } from '@/types/shared';

const briefe = (count: number): string =>
    count === 1 ? '1 Brief' : `${count} Briefe`;

const PRIVACY_NOTE =
    'Jede Person erhält eine eigene Einladung. Die E-Mail nennt weder das Kind noch die Klasse noch den Code.';

type DispatchProps = {
    className: string;
    students: ParentStudent[];
    preview: InvitationPreview;
    /** freie, freigegebene Zeitfenster (#227); ohne sie keine Wahl online */
    freeSlots: number;
    busy: string | null;
    onInvite: (student: ParentStudent) => void;
    onInviteAll: () => void;
    onPrintAll: () => void;
    onNewCodes: () => void;
};

/** Register «Einladungen» (#226 E3, #682): Versand prüfen, einladen und Briefe drucken. */
export function InvitationDispatch({
    classic,
    onShowContacts,
    ...props
}: DispatchProps & {
    classic: boolean;
    /** zum Register «Elternzugänge» */
    onShowContacts: () => void;
}) {
    const { students, preview } = props;
    const titleId = useId();

    if (classic) {
        return (
            <PageSection
                number={3}
                title="Einladungen zum Gespräch"
                panel={false}
                description={
                    <>
                        <p>
                            Die Einladung geht an jede Person mit bestätigter
                            E-Mail-Adresse: mit dem Termin aus «Gespräche
                            planen» oder der Bitte, online einen Termin zu
                            wählen, und einem neuen Link zum Elternzugang.
                        </p>
                        <SectionNote>{PRIVACY_NOTE}</SectionNote>
                    </>
                }
            >
                <Readiness preview={preview} />
                <ClassicTable
                    title="Einladungen"
                    note={`${kinder(students.length)}, ${preview.mails} E-Mails, ${briefe(preview.letters + preview.code_letters)} nötig`}
                    actions={<Buttons {...props} />}
                    minWidth="min-w-[48rem]"
                    columns={[
                        { label: 'Kind' },
                        { label: 'Termin', width: 'w-36' },
                        { label: 'Stand', width: 'w-56' },
                        { label: 'E-Mails', width: 'w-24', numeric: true },
                        { label: 'Briefe', width: 'w-24', numeric: true },
                        { label: 'Aktion', width: 'w-[11rem]' },
                    ]}
                    empty="Keine Kinder."
                >
                    {students.map((student) => (
                        <Row key={student.id} student={student} {...props} />
                    ))}
                </ClassicTable>
            </PageSection>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            <ul className="grid gap-4 md:grid-cols-3">
                <FigureCard
                    icon={Users}
                    tone="teal"
                    label={students.length === 1 ? 'Kind' : 'Kinder'}
                >
                    {students.length}
                </FigureCard>
                <FigureCard
                    icon={Mail}
                    tone="sky"
                    label={
                        preview.mails === 1
                            ? 'Einladung per E‑Mail'
                            : 'Einladungen per E‑Mail'
                    }
                >
                    {preview.mails}
                </FigureCard>
                <FigureCard
                    icon={Printer}
                    tone="amber"
                    label={
                        preview.letters + preview.code_letters === 1
                            ? 'Brief nötig'
                            : 'Briefe nötig'
                    }
                >
                    {preview.letters + preview.code_letters}
                </FigureCard>
            </ul>
            <Readiness preview={preview} onShowContacts={onShowContacts} />
            <Card
                role="region"
                aria-labelledby={titleId}
                className="flex min-w-0 flex-col gap-4 p-4 sm:p-6"
            >
                <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
                    <h2 id={titleId} className="font-title text-2xl font-bold">
                        Versand prüfen
                    </h2>
                    <Buttons {...props} />
                </div>
                <div className="hidden rounded-lg border border-border md:block">
                    <Table scrollLabel="Einladungen">
                        <TableCaption className="sr-only">
                            {`Einladungen der Klasse ${props.className}`}
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead scope="col">Kind</TableHead>
                                <TableHead scope="col">Termin</TableHead>
                                <TableHead scope="col">Stand</TableHead>
                                <TableHead scope="col" numeric>
                                    E-Mails
                                </TableHead>
                                <TableHead scope="col" numeric>
                                    Briefe
                                </TableHead>
                                <TableHead scope="col">Aktion</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {students.length === 0 ? (
                                <TableEmpty colSpan={6}>
                                    Keine Kinder.
                                </TableEmpty>
                            ) : (
                                students.map((student) => (
                                    <Row
                                        key={student.id}
                                        student={student}
                                        {...props}
                                    />
                                ))
                            )}
                        </TableBody>
                    </Table>
                </div>
                <ul className="divide-y divide-border rounded-lg border border-border md:hidden">
                    {students.length === 0 ? (
                        <li className="px-4 py-3 text-sm text-muted-foreground">
                            Keine Kinder.
                        </li>
                    ) : null}
                    {students.map((student) => (
                        <li
                            key={student.id}
                            className="flex flex-col gap-3 px-4 py-3"
                        >
                            <span className="font-semibold">
                                {childName(student)}
                            </span>
                            <div className="flex flex-wrap items-start gap-2">
                                <Appointment
                                    student={student}
                                    freeSlots={props.freeSlots}
                                />
                                <InvitationState
                                    invitation={student.invitation}
                                />
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span className="text-sm tabular-nums">
                                    E-Mails: {student.invitation.mails}, Briefe:{' '}
                                    {student.invitation.letters +
                                        student.invitation.code_letters}
                                </span>
                                <InviteAction
                                    student={student}
                                    onInvite={props.onInvite}
                                />
                            </div>
                        </li>
                    ))}
                </ul>
                <SectionNote>{PRIVACY_NOTE}</SectionNote>
            </Card>
        </div>
    );
}

/** Was vor dem Versand noch fehlt */
function Readiness({
    preview,
    onShowContacts,
}: {
    preview: InvitationPreview;
    onShowContacts?: () => void;
}) {
    const { mails, letters, code_letters: codeLetters } = preview;
    const action = onShowContacts ? (
        <Button variant="outline" onClick={onShowContacts}>
            Zu den Elternzugängen
        </Button>
    ) : undefined;

    if (mails === 0 && letters > 0 && codeLetters === 0) {
        return (
            <Alert variant="warning" action={action}>
                Zurzeit geht keine Einladung per E-Mail. Alle Briefe sind ohne
                Code.
            </Alert>
        );
    }
    if (letters === 0 && codeLetters === 0) {
        return null;
    }

    return (
        <Alert variant="info" action={letters > 0 ? action : undefined}>
            {[
                letters > 0
                    ? `${briefe(letters)} ohne Code: Dort ist keine E-Mail-Adresse bestätigt.`
                    : null,
                codeLetters > 0
                    ? `${briefe(codeLetters)} mit Code: Ohne diesen Code können sich die Eltern nicht anmelden.`
                    : null,
            ]
                .filter(Boolean)
                .join(' ')}
        </Alert>
    );
}

function Buttons({
    preview,
    busy,
    onInviteAll,
    onPrintAll,
    onNewCodes,
}: DispatchProps) {
    const letters = preview.letters + preview.code_letters;

    return (
        <ButtonRow className="sm:w-fit">
            {preview.codes_printed > 0 ? (
                <Button
                    variant="outline"
                    disabled={busy === 'class'}
                    onClick={onNewCodes}
                >
                    <RefreshCw aria-hidden />
                    Neue Codes …
                </Button>
            ) : null}
            <ClassLettersButton
                letters={letters}
                loading={busy === 'class'}
                primary={preview.mails === 0}
                onClick={onPrintAll}
            />
            <Button
                variant={preview.mails > 0 ? 'default' : 'outline'}
                disabled={preview.mails === 0}
                title={
                    preview.mails === 0
                        ? 'Keine Person mit bestätigter E-Mail-Adresse und offenem Zugang.'
                        : undefined
                }
                onClick={onInviteAll}
            >
                <Send aria-hidden />
                Alle einladen …
            </Button>
        </ButtonRow>
    );
}

type RowProps = Pick<DispatchProps, 'freeSlots' | 'onInvite'> & {
    student: ParentStudent;
};

function Row({ student, freeSlots, onInvite }: RowProps) {
    const { invitation } = student;

    return (
        <TableRow>
            <TableCell className="font-semibold">
                {childName(student)}
            </TableCell>
            <TableCell>
                <Appointment student={student} freeSlots={freeSlots} />
            </TableCell>
            <TableCell>
                <InvitationState invitation={invitation} />
            </TableCell>
            <TableCell numeric>{invitation.mails}</TableCell>
            <TableCell numeric>
                {invitation.letters + invitation.code_letters}
            </TableCell>
            <TableCell>
                <InviteAction student={student} onInvite={onInvite} />
            </TableCell>
        </TableRow>
    );
}

function Appointment({
    student,
    freeSlots,
}: Pick<RowProps, 'student' | 'freeSlots'>) {
    return student.has_appointment ? (
        <StateBadge tone="green" icon={<CalendarCheck />}>
            Geplant
        </StateBadge>
    ) : (
        <StateBadge tone="blue" icon={<CalendarClock />}>
            {freeSlots > 0 ? 'Wahl online' : 'Offen'}
        </StateBadge>
    );
}

function InviteAction({
    student,
    onInvite,
}: Pick<RowProps, 'student' | 'onInvite'>) {
    const { invitation } = student;

    return invitation.mails > 0 ? (
        <Button
            variant="outline"
            className="w-36"
            aria-label={`Eltern von ${childName(student)} einladen`}
            onClick={() => onInvite(student)}
        >
            {invitation.state === 'not_invited' ? 'Einladen' : 'Erneut senden'}
        </Button>
    ) : (
        <span className="text-sm text-muted-foreground">
            {invitation.letters > 0 ? 'nur Brief' : '–'}
        </span>
    );
}

function InvitationState({ invitation }: Pick<ParentStudent, 'invitation'>) {
    return (
        <span className="flex flex-col items-start gap-1">
            {invitation.state === 'not_invited' ? (
                <StateBadge tone="yellow" icon={<Clock />}>
                    Nicht eingeladen
                </StateBadge>
            ) : invitation.state === 'changed' ? (
                <StateBadge tone="orange" icon={<CalendarClock />}>
                    Termin seither geändert
                </StateBadge>
            ) : (
                <StateBadge tone="green" icon={<Check />}>
                    Eingeladen
                </StateBadge>
            )}
            {invitation.invited_on ? (
                <span className="text-xs text-muted-foreground">
                    am {formatDate(invitation.invited_on)}
                </span>
            ) : null}
        </span>
    );
}
