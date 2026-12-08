import { router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Dialog,
    Field,
    Input,
    Textarea,
} from '@eduksx/ui';
import { type ReactNode, useState } from 'react';
import { ChoiceGroup } from '@/components/choice-group';
import { formatDate, type SharedProps } from '@/types/shared';

export type Option = { value: string; label: string };

/** Ein- oder Umteilungswunsch der Eltern (#115); Grund nur mit «Zuteilung lesen» (sonst null vom Server). */
export type Wish = {
    id: string;
    kind: string;
    kind_label: string;
    content: string;
    received_on: string | null;
    outcome: string;
    outcome_label: string;
    outcome_reason: string | null;
    lock_version: number;
};

/** Höchstlänge von Wunsch und Grund (Auflage 265) */
const MAX_LENGTH = 500;

function ConflictAlert({
    errors,
}: {
    errors: Record<string, string | undefined>;
}) {
    const message = errors.lock_version ?? errors.wish;

    return message ? (
        <Alert variant="destructive" announce>
            {message}
        </Alert>
    ) : null;
}

/** Wunsch erfassen oder ändern: Art, Wunsch (500 Zeichen, Hinweis), eingegangen am. */
export function WishDialog({
    title,
    url,
    method,
    wish,
    kinds,
    hint,
    onClose,
    onMissingTarget,
    children,
}: {
    title: string;
    /** null: noch kein Kind gewählt */
    url: string | null;
    method: 'post' | 'put';
    wish: Wish | null;
    kinds: Option[];
    hint: string;
    onClose: () => void;
    /** Speichern ohne gewähltes Kind (url null): Hinweis am Feld zeigen */
    onMissingTarget?: () => void;
    children?: ReactNode;
}) {
    const form = useForm({
        lock_version: wish?.lock_version ?? 0,
        kind: wish?.kind ?? '',
        content: wish?.content ?? '',
        received_on: wish?.received_on ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title={title}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        loading={form.processing}
                        onClick={() => {
                            if (url === null) {
                                onMissingTarget?.();

                                return;
                            }
                            form.submit(method, url, {
                                preserveScroll: true,
                                onSuccess: onClose,
                            });
                        }}
                    >
                        Speichern
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                <ConflictAlert errors={errors} />
                {children}
                <ChoiceGroup
                    legend="Art"
                    name="wish-kind"
                    value={form.data.kind}
                    options={kinds}
                    error={form.errors.kind}
                    onChange={(v) => form.setData('kind', v)}
                />
                <Field
                    label="Wunsch"
                    hint={`${hint} Höchstens ${MAX_LENGTH} Zeichen.`}
                    error={form.errors.content}
                    required
                >
                    <Textarea
                        maxLength={MAX_LENGTH}
                        rows={3}
                        value={form.data.content}
                        onChange={(e) =>
                            form.setData('content', e.target.value)
                        }
                    />
                </Field>
                <Field label="Eingegangen am" error={form.errors.received_on}>
                    <Input
                        type="date"
                        value={form.data.received_on}
                        onChange={(e) =>
                            form.setData('received_on', e.target.value)
                        }
                    />
                </Field>
            </div>
        </Dialog>
    );
}

/** Ergebnis setzen mit Grund (nur mit «Zuteilung lesen», Auflage 266). */
export function WishOutcomeDialog({
    wish,
    outcomes,
    onClose,
}: {
    wish: Wish;
    outcomes: Option[];
    onClose: () => void;
}) {
    const form = useForm({
        lock_version: wish.lock_version,
        outcome: wish.outcome,
        outcome_reason: wish.outcome_reason ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog
            open
            onOpenChange={(open) => (open ? null : onClose())}
            title="Ergebnis setzen"
            description={`${wish.kind_label}: ${wish.content}`}
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <Button
                        loading={form.processing}
                        onClick={() =>
                            form.put(
                                `/verwaltung/wuensche/${wish.id}/ergebnis`,
                                {
                                    preserveScroll: true,
                                    onSuccess: onClose,
                                },
                            )
                        }
                    >
                        Speichern
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                <ConflictAlert errors={errors} />
                <ChoiceGroup
                    legend="Ergebnis"
                    name="wish-outcome"
                    value={form.data.outcome}
                    options={outcomes}
                    error={form.errors.outcome}
                    onChange={(v) =>
                        form.setData((data) => ({
                            ...data,
                            outcome: v,
                            outcome_reason:
                                v === 'open' ? '' : data.outcome_reason,
                        }))
                    }
                />
                {form.data.outcome !== 'open' ? (
                    <Field
                        label="Grund"
                        hint={`Kurz, ohne Gesundheitsangaben. Höchstens ${MAX_LENGTH} Zeichen.`}
                        error={form.errors.outcome_reason}
                    >
                        <Textarea
                            maxLength={MAX_LENGTH}
                            rows={3}
                            value={form.data.outcome_reason}
                            onChange={(e) =>
                                form.setData('outcome_reason', e.target.value)
                            }
                        />
                    </Field>
                ) : null}
            </div>
        </Dialog>
    );
}

/** Wunsch löschen mit Stand (lock_version), Fehler (veraltet, «nicht eintretend») über onError. */
export function WishDeleteDialog({
    wish,
    childName,
    onClose,
    onError,
}: {
    wish: Wish | null;
    childName: string;
    onClose: () => void;
    onError?: (message: string) => void;
}) {
    return (
        <AlertDialog
            open={wish !== null}
            onOpenChange={(open) => (open ? null : onClose())}
            title="Wunsch löschen?"
            description={`Der Wunsch für ${childName} wird endgültig gelöscht.`}
            confirmLabel="Löschen"
            tone="destructive"
            onConfirm={() => {
                if (wish) {
                    router.delete(
                        `/verwaltung/wuensche/${wish.id}?lock_version=${wish.lock_version}`,
                        {
                            preserveScroll: true,
                            onError: (errors) => {
                                const message =
                                    errors.lock_version ?? errors.wish;
                                if (message) {
                                    onError?.(message);
                                }
                            },
                        },
                    );
                }
                onClose();
            }}
        />
    );
}

/** Abschnitt «Einteilungswünsche» auf der Kinderseite (#115), Aufbau wie der Block Schulpflege. */
export function WishesSection({
    studentId,
    studentName,
    wishes,
    kinds,
    outcomes,
    hint,
    readOnly,
}: {
    studentId: string;
    /** Name des Kindes für Knopfbeschriftungen und den Löschdialog */
    studentName: string;
    wishes: Wish[];
    kinds: Option[];
    outcomes: Option[];
    hint: string;
    readOnly: boolean;
}) {
    const { auth } = usePage<SharedProps>().props;
    const sensitive = auth?.can['placement_decisions.read_sensitive'] === true;
    const [creating, setCreating] = useState(false);
    const [editing, setEditing] = useState<Wish | null>(null);
    const [deciding, setDeciding] = useState<Wish | null>(null);
    const [deleting, setDeleting] = useState<Wish | null>(null);
    const [deleteError, setDeleteError] = useState<string | null>(null);

    return (
        <section
            className="flex flex-col gap-3 rounded-md border border-border p-4"
            aria-labelledby="wishes-heading"
        >
            <h2 id="wishes-heading" className="text-lg font-semibold">
                Einteilungswünsche
            </h2>
            {deleteError ? (
                <Alert variant="destructive" announce>
                    {deleteError}
                </Alert>
            ) : null}
            {wishes.length === 0 ? (
                <p className="text-sm">Keine Wünsche erfasst.</p>
            ) : (
                <ul className="flex flex-col gap-3">
                    {wishes.map((w) => (
                        <li
                            key={w.id}
                            className="flex flex-col gap-1 border-b border-border pb-3 last:border-b-0"
                        >
                            <dl className="grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-[max-content_1fr]">
                                <dt className="font-medium">Art</dt>
                                <dd>{w.kind_label}</dd>
                                <dt className="font-medium">Wunsch</dt>
                                <dd className="whitespace-pre-wrap">
                                    {w.content}
                                </dd>
                                <dt className="font-medium">Eingegangen am</dt>
                                <dd>{formatDate(w.received_on)}</dd>
                                <dt className="font-medium">Ergebnis</dt>
                                <dd>{w.outcome_label}</dd>
                                {sensitive ? (
                                    <>
                                        <dt className="font-medium">Grund</dt>
                                        <dd className="whitespace-pre-wrap">
                                            {w.outcome_reason ?? '–'}
                                        </dd>
                                    </>
                                ) : null}
                            </dl>
                            {!readOnly ? (
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        aria-label={`Wunsch «${w.kind_label}» für ${studentName} ändern`}
                                        onClick={() => setEditing(w)}
                                    >
                                        Ändern
                                    </Button>
                                    {sensitive ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            aria-label={`Ergebnis für Wunsch «${w.kind_label}» von ${studentName} setzen`}
                                            onClick={() => setDeciding(w)}
                                        >
                                            Ergebnis setzen
                                        </Button>
                                    ) : null}
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        aria-label={`Wunsch «${w.kind_label}» für ${studentName} löschen`}
                                        onClick={() => {
                                            setDeleteError(null);
                                            setDeleting(w);
                                        }}
                                    >
                                        Löschen
                                    </Button>
                                </div>
                            ) : null}
                        </li>
                    ))}
                </ul>
            )}
            {!readOnly ? (
                <div>
                    <Button variant="outline" onClick={() => setCreating(true)}>
                        Wunsch erfassen
                    </Button>
                </div>
            ) : null}
            {creating ? (
                <WishDialog
                    title="Wunsch erfassen"
                    url={`/verwaltung/kinder/${studentId}/wuensche`}
                    method="post"
                    wish={null}
                    kinds={kinds}
                    hint={hint}
                    onClose={() => setCreating(false)}
                />
            ) : null}
            {editing ? (
                <WishDialog
                    title="Wunsch ändern"
                    url={`/verwaltung/wuensche/${editing.id}`}
                    method="put"
                    wish={editing}
                    kinds={kinds}
                    hint={hint}
                    onClose={() => setEditing(null)}
                />
            ) : null}
            {deciding ? (
                <WishOutcomeDialog
                    wish={deciding}
                    outcomes={outcomes}
                    onClose={() => setDeciding(null)}
                />
            ) : null}
            <WishDeleteDialog
                wish={deleting}
                childName={studentName}
                onClose={() => setDeleting(null)}
                onError={setDeleteError}
            />
        </section>
    );
}
