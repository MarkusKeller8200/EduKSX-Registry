import { router, useForm } from '@inertiajs/react';
import { Alert, AlertDialog, Button } from '@eduksx/ui';
import { useState } from 'react';
import { type Option, WishChoiceFields } from '@/components/placement-wishes';
import { formatDate } from '@/types/shared';

/** Zuteilungswunsch, den die Klassenlehrperson im Gespräch erfasst hat (#204, Z9) */
export type ParentWish = {
    id: string;
    kind_label: string;
    detail: string;
    lock_version: number;
};

export type ParentWishes = {
    items: ParentWish[];
    kinds: Option[];
    houses: Option[];
    /** Kinder der eigenen Klasse (ohne dieses Kind), Auflage 641 */
    students: Option[];
    hint: string;
    /** Gesuch der Eltern direkt an die Sekundarschule (#746): nur dass es eines gibt, nie der Inhalt */
    direct: { received_on: string | null } | null;
};

/**
 * Abschnitt «Zuteilungswünsche der Eltern» im Schritt «Gespräch» (#204, Entscheid D5): erfassen und löschen, eigene
 * Anfragen neben dem Formular (der Entwurf bleibt erhalten). Nur die selbst erfassten Wünsche und der
 * Hinweis auf ein direktes Gesuch; kein Freitext.
 */
export function ParentWishesSection({
    studentId,
    wishes,
    readOnly,
}: {
    studentId: string;
    wishes: ParentWishes;
    readOnly: boolean;
}) {
    const form = useForm({
        kind: '',
        secondary_school_house_id: '',
        target_student_id: '',
        teacher_name: '',
    });
    const errors = form.errors as Record<string, string | undefined>;
    const [deleting, setDeleting] = useState<ParentWish | null>(null);
    const [deleteError, setDeleteError] = useState<string | null>(null);

    return (
        <section
            className="flex flex-col gap-3 rounded-md border border-border p-4"
            aria-labelledby="parent-wishes-heading"
        >
            <h3 id="parent-wishes-heading" className="text-lg font-semibold">
                Zuteilungswünsche der Eltern
            </h3>
            <p className="text-sm">{wishes.hint}</p>
            {wishes.direct !== null ? (
                <Alert variant="info">
                    Gesuch eingegangen
                    {wishes.direct.received_on
                        ? ` am ${formatDate(wishes.direct.received_on)}`
                        : ''}
                    . Es ging direkt an die Sekundarschule, den Inhalt sieht nur
                    sie. Bitte im Gespräch nicht von sich aus erwähnen: Die
                    andere erziehungsberechtigte Person weiss vielleicht nichts
                    davon.
                </Alert>
            ) : null}
            {deleteError || errors.wish ? (
                <Alert variant="destructive" announce>
                    {deleteError ?? errors.wish}
                </Alert>
            ) : null}
            {wishes.items.length === 0 ? (
                <p className="text-sm">Keine Wünsche erfasst.</p>
            ) : (
                <ul className="flex flex-col gap-2">
                    {wishes.items.map((w) => (
                        <li
                            key={w.id}
                            className="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-2 text-sm last:border-b-0"
                        >
                            <span>
                                <span className="font-medium">
                                    {w.kind_label}:
                                </span>{' '}
                                {w.detail}
                            </span>
                            {!readOnly ? (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    aria-label={`Wunsch «${w.kind_label}: ${w.detail}» löschen`}
                                    onClick={() => {
                                        setDeleteError(null);
                                        setDeleting(w);
                                    }}
                                >
                                    Löschen
                                </Button>
                            ) : null}
                        </li>
                    ))}
                </ul>
            )}
            {!readOnly ? (
                <div className="flex flex-col gap-3">
                    <WishChoiceFields
                        data={form.data}
                        setData={(key, value) => form.setData(key, value)}
                        errors={errors}
                        kinds={wishes.kinds}
                        houses={wishes.houses}
                        students={wishes.students}
                        idPrefix="parent-wish"
                    />
                    <div>
                        <Button
                            variant="outline"
                            loading={form.processing}
                            onClick={() =>
                                form.post(
                                    `/uebertritt/kinder/${studentId}/wuensche`,
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                        onSuccess: () => form.reset(),
                                    },
                                )
                            }
                        >
                            Wunsch hinzufügen
                        </Button>
                    </div>
                </div>
            ) : null}
            <AlertDialog
                open={deleting !== null}
                onOpenChange={(open) => (open ? null : setDeleting(null))}
                title="Wunsch löschen?"
                description="Der Wunsch wird endgültig gelöscht."
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    if (deleting) {
                        router.delete(
                            `/uebertritt/kinder/${studentId}/wuensche/${deleting.id}?lock_version=${deleting.lock_version}`,
                            {
                                preserveScroll: true,
                                preserveState: true,
                                onError: (e) => {
                                    const message = e.wish ?? e.lock_version;
                                    if (message) {
                                        setDeleteError(message);
                                    }
                                },
                            },
                        );
                    }
                    setDeleting(null);
                }}
            />
        </section>
    );
}
