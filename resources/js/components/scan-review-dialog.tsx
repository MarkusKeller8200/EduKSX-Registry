import { Alert, Button, Dialog, Field, Input } from '@eduksx/ui';
import { ButtonRow } from '@eduksx/ui/experimental';
import { ChevronLeft, ChevronRight } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { INTAKE_STATE, IntakeBadge } from '@/components/intake-badge';
import { isException } from '@/hooks/use-scan-stack';
import type { ScanStack, StackRow } from '@/hooks/use-scan-stack';
import { formatCode } from '@/lib/scan-reader';
import { formatDate } from '@/types/shared';

/**
 * Seitenvorschau mit Korrektur. Von einer Ausnahme aus führt sie durch alle Ausnahmen und schliesst nach der letzten, sonst
 * durch die ganze Liste.
 */
export function ScanReviewDialog({
    stack,
    current,
    onSelect,
}: {
    stack: ScanStack;
    current: StackRow | null;
    onSelect: (key: number | null) => void;
}) {
    const exception = current !== null && isException(current);
    const list = exception ? stack.exceptions : stack.rows;
    const position = current === null ? -1 : list.indexOf(current);

    // die nächste Ausnahme vor dem Ändern bestimmen: Danach gehört diese nicht mehr zur Liste
    const next = () =>
        onSelect(
            (
                list[position + 1] ??
                list.find((row) => row.key !== current?.key) ??
                null
            )?.key ?? null,
        );

    return (
        <Dialog
            open={current !== null}
            onOpenChange={(open) => (open ? null : onSelect(null))}
            title={
                current === null
                    ? ''
                    : `${current.pages.length === 1 ? 'Seite' : 'Seiten'} ${current.pages.join(', ')}`
            }
            description={
                exception ? `Ausnahme ${position + 1} von ${list.length}` : ''
            }
            size="lg"
            className="max-w-5xl"
            footer={
                <ButtonRow className="sm:w-fit">
                    <Button
                        variant="outline"
                        icon={<ChevronLeft className="size-4" />}
                        disabled={position < 1}
                        onClick={() => onSelect(list[position - 1].key)}
                    >
                        Zurück
                    </Button>
                    <Button
                        variant="outline"
                        disabled={position >= list.length - 1}
                        onClick={() => onSelect(list[position + 1].key)}
                    >
                        Weiter
                        <ChevronRight className="size-4" aria-hidden />
                    </Button>
                </ButtonRow>
            }
        >
            {current !== null ? (
                <Review
                    key={current.key}
                    row={current}
                    stack={stack}
                    onDone={next}
                />
            ) : null}
        </Dialog>
    );
}

function Review({
    row,
    stack,
    onDone,
}: {
    row: StackRow;
    stack: ScanStack;
    onDone: () => void;
}) {
    const [number, setNumber] = useState(row.pages[0]);
    const page = stack.page(number);
    const { entry } = row;
    const code = page?.code ?? null;

    return (
        <div className="grid gap-5 md:grid-cols-[3fr_2fr]">
            <div className="flex min-w-0 flex-col gap-3">
                {row.pages.length > 1 ? (
                    <div
                        role="group"
                        aria-label="Seite wählen"
                        className="flex flex-wrap gap-2"
                    >
                        {row.pages.map((n) => (
                            <Button
                                key={n}
                                size="sm"
                                variant={n === number ? 'secondary' : 'outline'}
                                aria-pressed={n === number}
                                onClick={() => setNumber(n)}
                            >
                                Seite {n}
                            </Button>
                        ))}
                    </div>
                ) : null}
                {page?.scan ? (
                    <img
                        src={page.scan.url}
                        alt={`Seite ${number} aus ${page.file}`}
                        className="w-full rounded-md border border-border"
                    />
                ) : (
                    <p className="rounded-md bg-muted p-6 text-center">
                        Keine Vorschau vorhanden.
                    </p>
                )}
            </div>
            <div className="flex min-w-0 flex-col gap-4">
                <div>
                    <IntakeBadge state={row.state} />
                </div>
                {entry?.student ? (
                    <div>
                        <p className="font-semibold">{entry.student.name}</p>
                        <p className="text-sm text-muted-foreground">
                            {[entry.student.class, entry.student.school]
                                .filter(Boolean)
                                .join(', ')}
                        </p>
                        <p className="mt-2">{entry.document_label}</p>
                        <p className="text-sm text-muted-foreground">
                            gedruckt am {formatDate(entry.printed_on)}
                        </p>
                    </div>
                ) : null}
                {row.failed ? (
                    <Alert variant="destructive">{row.reason}</Alert>
                ) : (
                    <p>{row.reason ?? INTAKE_STATE[row.state].meaning}</p>
                )}
                {page !== null ? (
                    <p className="text-sm wrap-anywhere text-muted-foreground">
                        Datei: {page.file}
                        {code !== null ? (
                            <span className="block font-mono">
                                {formatCode(code)}
                            </span>
                        ) : null}
                    </p>
                ) : null}
                {row.editable && page !== null ? (
                    <CodeEntry row={row} stack={stack} onDone={onDone} />
                ) : null}
                {row.duplicatePages ? (
                    <ButtonRow className="sm:w-full sm:grid-flow-row">
                        <Button
                            disabled={stack.busy}
                            onClick={() => {
                                onDone();
                                void stack.keepOnly(row, number);
                            }}
                        >
                            Nur Seite {number} übernehmen
                        </Button>
                        <Button
                            variant="outline"
                            disabled={stack.busy}
                            onClick={() => {
                                onDone();
                                stack.combine(row);
                            }}
                        >
                            Alle Seiten übernehmen
                        </Button>
                    </ButtonRow>
                ) : null}
                {row.failed ? (
                    <Button
                        className="w-fit"
                        loading={stack.checking}
                        disabled={stack.busy}
                        onClick={() => void stack.recheck()}
                    >
                        Erneut prüfen
                    </Button>
                ) : null}
                {isException(row) ? (
                    <Button
                        variant="outline"
                        className="w-fit"
                        disabled={stack.busy}
                        onClick={() => {
                            onDone();
                            stack.drop(row, true);
                        }}
                    >
                        Weglassen
                    </Button>
                ) : row.dropped ? (
                    <Button
                        variant="outline"
                        className="w-fit"
                        disabled={stack.busy}
                        onClick={() => stack.drop(row, false)}
                    >
                        Wieder aufnehmen
                    </Button>
                ) : null}
            </div>
        </div>
    );
}

function CodeEntry({
    row,
    stack,
    onDone,
}: {
    row: StackRow;
    stack: ScanStack;
    onDone: () => void;
}) {
    const [value, setValue] = useState('');
    const [error, setError] = useState<string | undefined>();

    return (
        <form
            className="flex flex-col gap-3"
            onSubmit={async (event: FormEvent) => {
                event.preventDefault();
                setError(undefined);
                const outcome = await stack.setCode(row, value);
                if (outcome) {
                    onDone();
                } else {
                    setError(
                        'Diesen Code gibt es nicht. Bitte die Eingabe prüfen.',
                    );
                }
            }}
        >
            <Field
                label="Dokumentcode"
                hint="Den Code genau von diesem Blatt abschreiben, zum Beispiel 7K4M-Q2PX-R9TB"
                error={error}
            >
                <Input
                    value={value}
                    onChange={(event) => setValue(event.target.value)}
                    maxLength={64}
                    autoComplete="off"
                    autoCapitalize="characters"
                    spellCheck={false}
                    autoFocus
                    className="font-mono"
                />
            </Field>
            <Button
                type="submit"
                className="w-fit"
                loading={stack.checking}
                disabled={value.trim() === ''}
            >
                Code übernehmen
            </Button>
        </form>
    );
}
