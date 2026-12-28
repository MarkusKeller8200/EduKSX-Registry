import {
    Avatar,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
    cn,
} from '@eduksx/ui';
import {
    Check,
    ChevronRight,
    History,
    Inbox,
    Info,
    Mail,
    MapPin,
    MessageSquareText,
    Phone,
    UserPlus,
    UserRound,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import type { ReactNode } from 'react';
import { ButtonRow } from '@/components/button-row';
import {
    DECIDED_COLUMNS,
    DecidedRow,
    ReportedValue,
} from '@/components/parent-message-parts';
import { ParentMessagesPicture } from '@/components/parent-messages-picture';
import { SplitPane } from '@/components/split-pane';
import { TextButton } from '@/components/text-button';
import { MESSAGE_HEADING } from '@/hooks/use-parent-messages';
import { FOCUS_RING } from '@/lib/focus';
import {
    acceptLabel,
    hintsOf,
    siblingsOf,
    subjectOf,
} from '@/lib/parent-message';
import type {
    DecidedMessage,
    ParentMessage,
    ParentMessages,
} from '@/types/parent-reports';
import { formatDate } from '@/types/shared';

const ICONS: Record<ParentMessage['kind'], LucideIcon> = {
    person: UserRound,
    address: MapPin,
    phone: Phone,
    email: Mail,
    note: MessageSquareText,
    second_guardian: UserPlus,
};

const CARD =
    'rounded-xl border border-border bg-card text-card-foreground shadow-card';

/** Offene Rückmeldungen als Posteingang: links die Liste, rechts die gewählte Meldung mit dem Entscheid (#658). */
export function ParentMessagesInbox(props: ParentMessages) {
    const { messages, current, select } = props;
    if (current === null) {
        return <EmptyInbox />;
    }

    return (
        <SplitPane
            name="elternmeldungen"
            defaultSize={60}
            start={
                <section
                    aria-labelledby="posteingang-titel"
                    className={cn(
                        CARD,
                        'flex min-w-0 flex-col gap-4 p-3 sm:p-4',
                    )}
                >
                    <CardTitle icon={Inbox} id="posteingang-titel">
                        Posteingang
                    </CardTitle>
                    <ul className="flex scrollbar-quiet flex-col divide-y divide-border lg:max-h-[34rem] lg:overflow-y-auto">
                        {messages.map((message) => (
                            <li key={message.id}>
                                <InboxEntry
                                    message={message}
                                    selected={message.id === current.id}
                                    onSelect={() => select(message.id)}
                                />
                            </li>
                        ))}
                    </ul>
                </section>
            }
            end={<MessageReview {...props} message={current} />}
        />
    );
}

function CardTitle({
    icon: Icon,
    id,
    focusable = false,
    children,
    detail,
}: {
    icon: LucideIcon;
    id: string;
    /** erhält nach einem Entscheid den Fokus */
    focusable?: boolean;
    children: ReactNode;
    detail?: ReactNode;
}) {
    return (
        <div className="flex items-center gap-4">
            <span className="inline-flex size-12 shrink-0 items-center justify-center rounded-lg bg-secondary text-primary-mark">
                <Icon className="size-6" aria-hidden />
            </span>
            <div className="min-w-0">
                <h2
                    id={id}
                    tabIndex={focusable ? -1 : undefined}
                    className={cn(
                        'scroll-mt-20 rounded-sm font-title text-2xl font-bold wrap-anywhere hyphens-auto',
                        FOCUS_RING,
                    )}
                >
                    {children}
                </h2>
                {detail ? <p className="wrap-anywhere">{detail}</p> : null}
            </div>
        </div>
    );
}

function InboxEntry({
    message,
    selected,
    onSelect,
}: {
    message: ParentMessage;
    selected: boolean;
    onSelect: () => void;
}) {
    return (
        <button
            type="button"
            aria-current={selected ? 'true' : undefined}
            onClick={onSelect}
            className={cn(
                'flex w-full cursor-pointer items-center gap-3 border-l-4 px-3 py-3 text-left',
                FOCUS_RING,
                // nach innen, sonst schneidet die scrollende Liste den Fokusrahmen ab
                'focus-visible:-outline-offset-2',
                selected
                    ? 'border-l-primary-mark bg-secondary text-secondary-foreground'
                    : 'border-l-transparent hover:bg-muted',
            )}
        >
            <Avatar name={message.student} size="lg" colored />
            <span className="min-w-0 flex-1">
                <span className="block font-semibold wrap-anywhere">
                    {message.student}
                </span>
                <span className="block text-sm">
                    {message.class_name} · {message.label}
                </span>
                <span
                    className={cn(
                        'block text-sm',
                        !selected && 'text-muted-foreground',
                    )}
                >
                    Eingang {formatDate(message.reported_on)}
                </span>
            </span>
            <ChevronRight className="size-5 shrink-0" aria-hidden />
        </button>
    );
}

function MessageReview({
    message,
    messages,
    decide,
    acceptAll,
    busy,
}: ParentMessages & { message: ParentMessage }) {
    const { siblings, blocked: allBlocked } = siblingsOf(messages, message);

    return (
        <section
            aria-labelledby={MESSAGE_HEADING}
            className={cn(CARD, 'flex min-w-0 flex-col gap-5 p-4 sm:p-6')}
        >
            <CardTitle
                icon={ICONS[message.kind]}
                id={MESSAGE_HEADING}
                focusable
                detail={subjectOf(message)}
            >
                {message.kind === 'note'
                    ? message.label
                    : `${message.label} prüfen`}
            </CardTitle>
            <Changes message={message} />
            {hintsOf(message).map((hint) => (
                <p
                    key={hint}
                    className="flex items-start gap-3 rounded-lg bg-warning-soft px-4 py-3 text-foreground"
                >
                    <Info
                        className="mt-0.5 size-5 shrink-0 text-warning"
                        aria-hidden
                    />
                    {hint}
                </p>
            ))}
            <p>
                {message.kind === 'note'
                    ? 'Mit dem Entscheid wird der Hinweis gelöscht.'
                    : 'Erst mit «Übernehmen» ändern sich die Personalien. Mit dem Entscheid wird der gemeldete Wert gelöscht.'}
            </p>
            {allBlocked !== null && message.blocked === null ? (
                <p className="text-sm text-muted-foreground">
                    «Alle übernehmen» geht nicht: {allBlocked}
                </p>
            ) : null}
            <div className="flex flex-wrap items-center justify-between gap-4">
                {siblings.length > 1 ? (
                    <TextButton
                        disabled={busy || allBlocked !== null}
                        onClick={() => acceptAll(message)}
                    >
                        {`Alle ${siblings.length} Meldungen zu ${message.student} übernehmen`}
                    </TextButton>
                ) : null}
                <ButtonRow className="ml-auto max-sm:w-full">
                    <Button
                        variant="outline"
                        disabled={busy}
                        onClick={() => decide(message, false)}
                    >
                        Ablehnen
                    </Button>
                    <Button
                        disabled={busy || message.blocked !== null}
                        onClick={() => decide(message, true)}
                    >
                        <Check className="size-4" aria-hidden />
                        {acceptLabel(message)}
                    </Button>
                </ButtonRow>
            </div>
        </section>
    );
}

const ROW = 'grid overflow-hidden rounded-lg border sm:grid-cols-[10rem_1fr]';
const NEW = 'border-value-emerald-border bg-value-emerald-soft';

/** Eine Angabe: bisher und neu untereinander. Mehrere (zweite Person): je Angabe eine Zeile. */
function Changes({ message }: { message: ParentMessage }) {
    const [first] = message.changes;

    return (
        <dl className="flex flex-col gap-3">
            {message.kind === 'note' ? (
                <div className={cn(ROW, NEW)}>
                    <dt className="px-4 py-3 font-semibold text-value-emerald-foreground">
                        Hinweis
                    </dt>
                    <dd className="px-4 py-3 wrap-anywhere">
                        {first.reported ?? '–'}
                    </dd>
                </div>
            ) : message.changes.length === 1 &&
              message.kind !== 'second_guardian' ? (
                <>
                    <div className={cn(ROW, 'border-border')}>
                        <dt className="bg-muted px-4 py-3 font-semibold text-muted-foreground">
                            Bisher
                        </dt>
                        <dd className="px-4 py-3 wrap-anywhere">
                            {first.current ?? '–'}
                        </dd>
                    </div>
                    <div className={cn(ROW, NEW)}>
                        <dt className="px-4 py-3 font-semibold text-value-emerald-foreground">
                            Neu gemeldet
                        </dt>
                        <dd className="px-4 py-3 wrap-anywhere">
                            <ReportedValue change={first} />
                        </dd>
                    </div>
                </>
            ) : (
                message.changes.map((change) => (
                    <div key={change.field} className={cn(ROW, NEW)}>
                        <dt className="px-4 py-3 font-semibold text-value-emerald-foreground">
                            {change.label}
                        </dt>
                        <dd className="px-4 py-3 wrap-anywhere">
                            <ReportedValue change={change} />
                            {change.current !== null ? (
                                <span className="block text-sm">
                                    Bisher: {change.current}
                                </span>
                            ) : null}
                        </dd>
                    </div>
                ))
            )}
        </dl>
    );
}

function EmptyInbox() {
    return (
        <section
            aria-labelledby={MESSAGE_HEADING}
            className={cn(
                CARD,
                'flex flex-col items-center gap-4 px-5 py-8 text-center',
            )}
        >
            <ParentMessagesPicture className="w-72 max-w-full text-primary-mark" />
            <h2
                id={MESSAGE_HEADING}
                tabIndex={-1}
                className={cn(
                    'rounded-sm font-title text-3xl font-bold',
                    FOCUS_RING,
                )}
            >
                Keine offenen Rückmeldungen
            </h2>
            <p className="max-w-xl text-balance">
                Hier erscheinen Korrekturen der Personalien und Angaben zu einer
                zweiten erziehungsberechtigten Person.
            </p>
        </section>
    );
}

/** Reiter «Entschieden»: Entscheid, Zeitpunkt und Bearbeitungsstatus, neueste zuerst. */
export function DecidedMessages({
    title,
    messages,
}: {
    title: string;
    messages: DecidedMessage[];
}) {
    return (
        <section
            aria-labelledby="entschieden-titel"
            className={cn(CARD, 'flex min-w-0 flex-col gap-5 p-4 sm:p-6')}
        >
            <CardTitle icon={History} id="entschieden-titel">
                Entschiedene Rückmeldungen
            </CardTitle>
            {messages.length === 0 ? (
                <p>Noch keine Rückmeldung entschieden.</p>
            ) : (
                <div className="rounded-lg border border-border">
                    <Table
                        scrollLabel="Entschiedene Rückmeldungen"
                        className="min-w-[56rem]"
                    >
                        <TableCaption className="sr-only">
                            {`Entschiedene Rückmeldungen – ${title}`}
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                {DECIDED_COLUMNS.map(({ label, width }) => (
                                    <TableHead
                                        key={label}
                                        scope="col"
                                        className={width}
                                    >
                                        {label}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {messages.map((message) => (
                                <DecidedRow
                                    key={message.id}
                                    message={message}
                                />
                            ))}
                        </TableBody>
                    </Table>
                </div>
            )}
        </section>
    );
}
