import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Card,
    DropdownMenu,
    SearchField,
    ValueBadge,
    buttonClasses,
    normalizeSearch,
} from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { Download, Eye, FileText, ListTodo, Plus } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    type Letter,
    type LetterGap,
    LetterIcon,
    type LetterRound,
    LetterStatusBadge,
    LetterYearMenu,
    isReady,
    letterFile,
    letterTodo,
} from '@/components/letter-parts';
import { LetterGapsTable, LettersTable } from '@/components/letters-classic';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';
import { BUTTON_COLUMNS } from '@/lib/button-columns';

/** Welche Vorlagen die fehlende Angabe betrifft. */
function affected(gap: LetterGap, letters: Letter[]): string {
    const names = letters
        .filter((l) => l.sources.includes(gap.source))
        .map((l) => l.label);

    return names.length === letters.length && names.length > 1
        ? 'Betrifft alle Vorlagen.'
        : `Betrifft: ${names.join(', ')}.`;
}

/**
 * Übertritt › Korrespondenzvorlagen (#579, #638): Vorlagen der gewählten Einschulung mit Stand, zum Prüfen und
 * Herunterladen; fehlende Angaben gesammelt. Nichts wird gespeichert oder versendet.
 */
export default function Letters({
    rounds,
    round,
    letters,
    gaps,
    board_letter: boardLetter,
    class_letter: classLetter,
    can_edit_template: canEdit,
}: {
    rounds: LetterRound[];
    round: LetterRound | null;
    letters: Letter[];
    gaps: LetterGap[];
    /** Entscheid der Schulpflege (#740): nur der Stand der Vorlage, der Brief entsteht beim Kind */
    board_letter: {
        open: number;
        approved: boolean;
        council_missing: boolean;
    };
    /** Klassenzuteilung (#739): ebenso; null = die Klasseneinteilung läuft nicht über die Registry */
    class_letter: { open: number; approved: boolean } | null;
    /** darf eigene Vorlagen anlegen (#640) */
    can_edit_template: boolean;
}) {
    const classic = useStil() === 'klassisch';
    const [search, setSearch] = useState('');
    const words = normalizeSearch(search).split(' ').filter(Boolean);
    const shown = letters.filter((letter) => {
        const text = normalizeSearch(`${letter.label} ${letter.recipients}`);

        return words.every((word) => text.includes(word));
    });
    const ready = letters.filter((l) => isReady(l.status)).length;

    return (
        <AdminLayout>
            <Head title="Korrespondenzvorlagen" />
            <PictureHero
                eyebrow={round?.name}
                title="Korrespondenzvorlagen"
                page="letters"
                tools={
                    round !== null ? (
                        <LetterYearMenu
                            url="/verwaltung/briefe"
                            rounds={rounds}
                            round={round}
                        />
                    ) : undefined
                }
            />
            {round === null ? (
                <Alert variant="info">Es gibt noch keine Einschulung.</Alert>
            ) : classic ? (
                <>
                    <PageSection
                        number={1}
                        title="Vorlagen"
                        panel={false}
                        description={
                            <p>
                                Briefe selbst versenden. Registry speichert und
                                versendet sie nicht.
                            </p>
                        }
                    >
                        <LettersTable
                            letters={shown}
                            roundId={round.id}
                            note={
                                <span role="status">
                                    {words.length > 0
                                        ? `${shown.length} von ${letters.length} gefunden`
                                        : `${ready} von ${letters.length} bereit`}
                                </span>
                            }
                            empty={`Keine Vorlage passt zu «${search}».`}
                            actions={
                                <div className="flex flex-wrap items-center gap-2">
                                    <div className="w-72">
                                        <SearchField
                                            value={search}
                                            onValueChange={setSearch}
                                            placeholder="Vorlage suchen"
                                            aria-label="Vorlage suchen"
                                        />
                                    </div>
                                    {canEdit ? (
                                        <ButtonRow
                                            stack={false}
                                            className={BUTTON_COLUMNS[1]}
                                        >
                                            <Link
                                                href="/admin/mail/dokumente?neu=1"
                                                className={buttonClasses({
                                                    variant: 'outline',
                                                })}
                                            >
                                                Neue Vorlage
                                            </Link>
                                        </ButtonRow>
                                    ) : null}
                                </div>
                            }
                        />
                    </PageSection>
                    {gaps.length > 0 ? (
                        <PageSection
                            number={2}
                            title="Fehlende Angaben"
                            panel={false}
                            description={
                                <p>
                                    Einmal ergänzen, dann stehen sie in allen
                                    betroffenen Vorlagen.
                                </p>
                            }
                        >
                            <LetterGapsTable
                                title="Was noch fehlt"
                                gaps={gaps}
                                detailLabel="Betrifft"
                                detail={(gap) =>
                                    `${affected(gap, letters).replace('Betrifft: ', '').replace('Betrifft alle', 'Alle')}${gap.url === null ? ` ${gap.hint}` : ''}`
                                }
                                empty=""
                            />
                        </PageSection>
                    ) : null}
                </>
            ) : (
                <>
                    <Alert variant="info">
                        Briefe selbst versenden. Registry speichert und
                        versendet sie nicht.
                    </Alert>
                    <Card className="flex flex-col gap-0 p-0 py-0">
                        <div className="flex flex-wrap items-center gap-3 border-b border-border p-4 sm:px-6">
                            <FileText
                                className="size-7 shrink-0 text-primary-mark"
                                aria-hidden
                            />
                            <h2 className="font-title text-2xl font-bold">
                                Vorlagen
                            </h2>
                            <ValueBadge
                                color={
                                    ready === letters.length
                                        ? 'emerald'
                                        : 'slate'
                                }
                            >
                                {ready} von {letters.length} bereit
                            </ValueBadge>
                            <div className="w-full sm:ml-auto sm:w-72">
                                <SearchField
                                    value={search}
                                    onValueChange={setSearch}
                                    placeholder="Vorlage suchen"
                                    aria-label="Vorlage suchen"
                                />
                            </div>
                            {canEdit ? (
                                <Link
                                    href="/admin/mail/dokumente?neu=1"
                                    className={buttonClasses({
                                        variant: 'outline',
                                    })}
                                >
                                    <Plus className="size-4" aria-hidden />
                                    Neue Vorlage
                                </Link>
                            ) : null}
                        </div>
                        {shown.length === 0 ? (
                            <p className="p-6 text-sm" role="status">
                                Keine Vorlage passt zu «{search}».
                            </p>
                        ) : (
                            <ul className="divide-y divide-border">
                                {shown.map((letter) => (
                                    <LetterRow
                                        key={letter.key}
                                        letter={letter}
                                        roundId={round.id}
                                    />
                                ))}
                            </ul>
                        )}
                    </Card>
                    {gaps.length > 0 ? (
                        <section
                            aria-labelledby="fehlende-angaben"
                            className="flex flex-col gap-4 rounded-xl border border-primary-mark bg-secondary p-4 text-secondary-foreground sm:p-6"
                        >
                            <div className="flex items-start gap-3">
                                <ListTodo
                                    className="mt-0.5 size-7 shrink-0"
                                    aria-hidden
                                />
                                <div>
                                    <h2
                                        id="fehlende-angaben"
                                        className="font-title text-xl font-bold"
                                    >
                                        Fehlende Angaben
                                    </h2>
                                    <p className="text-sm">
                                        Einmal ergänzen, dann stehen sie in
                                        allen betroffenen Vorlagen.
                                    </p>
                                </div>
                            </div>
                            <ul className="divide-y divide-border">
                                {gaps.map((gap) => (
                                    <li
                                        key={gap.source}
                                        className="flex flex-wrap items-center gap-x-6 gap-y-1 py-3 first:pt-0 last:pb-0"
                                    >
                                        <div className="min-w-0 flex-1 basis-72">
                                            <h3 className="font-semibold">
                                                {gap.title}
                                            </h3>
                                            <p className="text-sm wrap-anywhere">
                                                {gap.items.join(', ')}
                                            </p>
                                            <p className="text-sm">
                                                {affected(gap, letters)}
                                                {gap.url === null
                                                    ? ` ${gap.hint}`
                                                    : null}
                                            </p>
                                        </div>
                                        {gap.url !== null ? (
                                            <TextLink
                                                href={gap.url}
                                                className="text-secondary-foreground"
                                            >
                                                {gap.action}
                                                <span className="sr-only">
                                                    : {gap.title}
                                                </span>
                                            </TextLink>
                                        ) : null}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ) : null}
                </>
            )}
            {round !== null ? (
                <>
                    <ChildLetterNote
                        letterKey="entscheid-schulpflege"
                        open={boardLetter.open}
                        approved={boardLetter.approved}
                        canEdit={canEdit}
                    >
                        Der Brief «Entscheid der Schulpflege» entsteht beim
                        Kind, unter «Schulpflege und Rekurse».
                        {boardLetter.council_missing
                            ? ' Er trägt den Vermerk «ENTWURF», bis der zuständige Bezirksrat unter Administration › Einstellungen erfasst ist.'
                            : null}
                    </ChildLetterNote>
                    {classLetter !== null ? (
                        <ChildLetterNote
                            letterKey="klassenzuteilung-eltern"
                            open={classLetter.open}
                            approved={classLetter.approved}
                            canEdit={canEdit}
                        >
                            Der Brief «Klassenzuteilung» entsteht unter
                            «Lernende einteilen», sobald die Einteilung
                            abgeschlossen ist.
                        </ChildLetterNote>
                    ) : null}
                </>
            ) : null}
        </AdminLayout>
    );
}

/** Vorlage mit Angaben zu einem Kind: Der Brief entsteht an anderer Stelle, hier steht nur der Stand der Vorlage. */
function ChildLetterNote({
    letterKey,
    open,
    approved,
    canEdit,
    children,
}: {
    letterKey: string;
    open: number;
    approved: boolean;
    canEdit: boolean;
    children: ReactNode;
}) {
    return (
        <p className="text-sm">
            {children}{' '}
            {open > 0
                ? `Er trägt den Vermerk «ENTWURF», solange die Vorlage offene Punkte hat (${open}). `
                : approved
                  ? null
                  : 'Er trägt den Vermerk «ENTWURF», bis der Wortlaut bestätigt ist (Administration › Einstellungen › Bestätigungen). '}
            {canEdit ? (
                <TextLink href={`/admin/mail/dokumente/${letterKey}`}>
                    Vorlage bearbeiten
                </TextLink>
            ) : null}
        </p>
    );
}

function LetterRow({ letter, roundId }: { letter: Letter; roundId: string }) {
    const rest = letterTodo(letter);
    const draft = isReady(letter.status) ? '' : 'Entwurf als ';

    return (
        <li className="flex flex-wrap items-center gap-x-6 gap-y-3 p-4 sm:px-6">
            <div className="flex min-w-0 flex-1 basis-80 items-center gap-4">
                <LetterIcon letterKey={letter.key} />
                <div className="min-w-0">
                    <h3 className="text-lg font-semibold wrap-anywhere hyphens-auto">
                        {letter.label}
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        {letter.recipients}
                    </p>
                </div>
            </div>
            <div className="flex w-52 flex-col items-start gap-1">
                <LetterStatusBadge status={letter.status} />
                {rest !== null ? (
                    <span className="text-sm text-muted-foreground">
                        {rest}
                    </span>
                ) : null}
            </div>
            <div className="flex items-center gap-2">
                <Link
                    href={`/verwaltung/briefe/${letter.key}?einschulung=${roundId}`}
                    className={buttonClasses({ variant: 'outline' })}
                >
                    <Eye className="size-4" aria-hidden />
                    Prüfen
                    <span className="sr-only">: {letter.label}</span>
                </Link>
                <DropdownMenu
                    label={`Herunterladen: ${letter.label}`}
                    align="end"
                    triggerClassName={buttonClasses({ variant: 'outline' })}
                    trigger={
                        <>
                            <Download className="size-4" aria-hidden />
                            <span className="sr-only">
                                Herunterladen: {letter.label}
                            </span>
                        </>
                    }
                    items={(['docx', 'pdf'] as const).map((format) => ({
                        id: format,
                        label: `${draft}${format === 'docx' ? 'Word (DOCX)' : 'PDF'}`,
                        onSelect: () =>
                            window.location.assign(
                                letterFile(roundId, letter.key, format),
                            ),
                    }))}
                />
            </div>
        </li>
    );
}
