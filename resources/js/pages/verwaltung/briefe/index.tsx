import { Head, Link } from '@inertiajs/react';
import {
    Alert,
    Card,
    DropdownMenu,
    SearchField,
    ValueBadge,
    buttonClasses,
    normalizeSearch,
    todayIso,
} from '@eduksx/ui';
import { Download, Eye, FileText, ListTodo, Plus } from '@eduksx/ui/lucide';
import { useState } from 'react';
import {
    type LetterGap,
    LetterIcon,
    type LetterRound,
    type LetterStatus,
    LetterStatusBadge,
    LetterYearMenu,
    isReady,
    letterFile,
} from '@/components/letter-parts';
import { PictureHero } from '@/components/picture-hero';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';
import { lettersImage } from '@/lib/season-image';

type Letter = {
    key: string;
    label: string;
    recipients: string;
    status: LetterStatus;
    /** Anzahl fehlender Angaben */
    missing: number;
    /** Anzahl Textstellen «[OFFEN: …]» */
    open: number;
    /** Orte der fehlenden Angaben (`LetterGap.source`) */
    sources: string[];
};

/** Was bis «Bereit» noch zu tun ist, in Worten unter dem Status. */
function todo({ missing, open }: Letter): string | null {
    const parts = [
        missing > 0 &&
            (missing === 1 ? '1 Angabe fehlt' : `${missing} Angaben fehlen`),
        open > 0 &&
            (open === 1 ? '1 Textstelle prüfen' : `${open} Textstellen prüfen`),
    ].filter(Boolean);

    return parts.length > 0 ? parts.join(', ') : null;
}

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
    can_edit_template: canEdit,
}: {
    rounds: LetterRound[];
    round: LetterRound | null;
    letters: Letter[];
    gaps: LetterGap[];
    /** darf eigene Vorlagen anlegen (#640) */
    can_edit_template: boolean;
}) {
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
                size="low"
                eyebrow={round?.name}
                title="Korrespondenzvorlagen"
                image={lettersImage(todayIso())}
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
        </AdminLayout>
    );
}

function LetterRow({ letter, roundId }: { letter: Letter; roundId: string }) {
    const rest = todo(letter);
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
