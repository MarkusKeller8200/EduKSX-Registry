import { Link } from '@inertiajs/react';
import { TableCell, TableRow, buttonClasses } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import type { ReactNode } from 'react';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import {
    type Letter,
    type LetterGap,
    LetterStatusBadge,
    isReady,
    letterFile,
    letterTodo,
} from '@/components/letter-parts';
import { BUTTON_COLUMNS } from '@/lib/button-columns';

/** Vorlagen im Stil «Klassisch» (#653) als Tabelle */
export function LettersTable({
    letters,
    roundId,
    note,
    actions,
    empty,
}: {
    letters: Letter[];
    roundId: string;
    note: ReactNode;
    actions: ReactNode;
    empty: string;
}) {
    return (
        <ClassicTable
            title="Vorlagen"
            note={note}
            actions={actions}
            empty={empty}
            columns={[
                { label: 'Vorlage' },
                { label: 'Geht an' },
                { label: 'Status', width: 'w-48' },
                { label: 'Aktionen', width: ACTIONS_WIDTH[3] },
            ]}
        >
            {letters.map((letter) => {
                const todo = letterTodo(letter);

                return (
                    <TableRow key={letter.key}>
                        <TableCell className="font-medium">
                            {letter.label}
                        </TableCell>
                        <TableCell>{letter.recipients || '–'}</TableCell>
                        <TableCell>
                            <span className="flex flex-col items-start gap-1">
                                <LetterStatusBadge status={letter.status} />
                                {todo !== null ? (
                                    <span className="text-sm text-muted-foreground">
                                        {todo}
                                    </span>
                                ) : null}
                            </span>
                        </TableCell>
                        <TableCell>
                            <ButtonRow
                                stack={false}
                                className={BUTTON_COLUMNS[3]}
                            >
                                <Link
                                    href={`/verwaltung/briefe/${letter.key}?einschulung=${roundId}`}
                                    className={buttonClasses({
                                        variant: 'outline',
                                    })}
                                >
                                    Prüfen
                                    <span className="sr-only">
                                        : {letter.label}
                                    </span>
                                </Link>
                                <LetterDownloads
                                    roundId={roundId}
                                    letter={letter}
                                />
                            </ButtonRow>
                        </TableCell>
                    </TableRow>
                );
            })}
        </ClassicTable>
    );
}

/** Word und PDF als zwei Knöpfe; gehört in eine `ButtonRow` */
export function LetterDownloads({
    roundId,
    letter,
}: {
    roundId: string;
    letter: Pick<Letter, 'key' | 'label' | 'status'>;
}) {
    const draft = isReady(letter.status) ? '' : 'Entwurf ';

    return (['docx', 'pdf'] as const).map((format) => (
        <a
            key={format}
            href={letterFile(roundId, letter.key, format)}
            className={buttonClasses({ variant: 'outline' })}
        >
            {draft}
            {format === 'docx' ? 'Word' : 'PDF'}
            <span className="sr-only"> herunterladen: {letter.label}</span>
        </a>
    ));
}

/** Fehlende Angaben als Tabelle, mit dem Weg zur zuständigen Seite */
export function LetterGapsTable({
    title,
    gaps,
    detail,
    detailLabel,
    empty,
    children = [],
}: {
    title: string;
    gaps: LetterGap[];
    detail: (gap: LetterGap) => string;
    detailLabel: string;
    empty: string;
    /** weitere Zeilen nach den fehlenden Angaben */
    children?: ReactNode[];
}) {
    return (
        <ClassicTable
            title={title}
            empty={empty}
            columns={[
                { label: 'Bereich', width: 'w-56' },
                { label: 'Offen' },
                { label: detailLabel },
                { label: 'Aktion', width: 'w-[16rem]' },
            ]}
        >
            {[
                ...gaps.map((gap) => (
                    <GapRow
                        key={gap.source}
                        title={gap.title}
                        open={gap.items.join(', ')}
                        detail={detail(gap)}
                        action={
                            gap.url === null
                                ? null
                                : { href: gap.url, label: gap.action }
                        }
                    />
                )),
                ...children,
            ]}
        </ClassicTable>
    );
}

export function GapRow({
    title,
    open,
    detail,
    action,
}: {
    title: string;
    open: ReactNode;
    detail: string;
    action: { href: string; label: string } | null;
}) {
    return (
        <TableRow>
            <TableCell className="font-medium">{title}</TableCell>
            <TableCell>{open}</TableCell>
            <TableCell>{detail || '–'}</TableCell>
            <TableCell>
                {action === null ? (
                    '–'
                ) : (
                    <Link
                        href={action.href}
                        className={buttonClasses({
                            variant: 'outline',
                            className: 'w-full',
                        })}
                    >
                        {action.label}
                        <span className="sr-only">: {title}</span>
                    </Link>
                )}
            </TableCell>
        </TableRow>
    );
}
