import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { putJson } from '@/lib/post-json';
import type {
    Placement,
    PlacementChoice,
    PlacementStudent,
} from '@/types/placement';

const FAILED =
    'Nicht gespeichert. Bitte warten Sie kurz und wählen Sie nochmals.';

type Problem = { errors?: Record<string, string[]> };

const sameChoice = (a: PlacementChoice, b: PlacementChoice): boolean =>
    a.division === b.division &&
    [...new Set([...Object.keys(a.levels), ...Object.keys(b.levels)])].every(
        (subject) => (a.levels[subject] ?? '') === (b.levels[subject] ?? ''),
    );

const without = <T>(all: Record<string, T>, id: string): Record<string, T> =>
    Object.fromEntries(Object.entries(all).filter(([key]) => key !== id));

/**
 * Provisorische Zuteilung mit automatischem Speichern: Die Auswahl erscheint sofort, gespeichert wird eine Änderung nach
 * der andern. So geht auch bei schneller Eingabe nichts verloren. Schlägt es fehl, steht wieder der gespeicherte Stand
 * da, mit der Meldung beim Kind.
 */
export function usePlacements(students: PlacementStudent[]) {
    const [pending, setPending] = useState<Record<string, PlacementChoice>>({});
    // Antworten des Servers seit dem Laden: gelten sofort, die Props folgen erst nach dem Browser-Verlauf
    const [answers, setAnswers] = useState<Record<string, Placement>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [undoable, setUndoable] = useState<
        { id: string; edit: number; choice: PlacementChoice }[]
    >([]);
    const [saving, setSaving] = useState(0);
    const [saved, setSaved] = useState<string | null>(null);
    const queue = useRef<Promise<void>>(Promise.resolve());
    const versions = useRef<Record<string, number>>({});
    const edits = useRef<Record<string, number>>({});
    const mounted = useRef(true);
    /** Zugang beendet: ohne Rückfrage verlassen */
    const leaving = useRef(false);

    useEffect(() => {
        mounted.current = true;

        return () => {
            mounted.current = false;
        };
    }, []);

    // Schliessen oder Neuladen des Tabs bricht wartende Änderungen ab: nachfragen
    useEffect(() => {
        if (saving === 0) {
            return;
        }
        const warn = (event: BeforeUnloadEvent): void => {
            if (!leaving.current) {
                event.preventDefault();
            }
        };
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [saving]);

    const rows = students.map((loaded): PlacementStudent => {
        const student = { ...loaded, ...answers[loaded.id] };
        const choice = pending[student.id];

        return choice
            ? {
                  ...student,
                  ...choice,
                  state: choice.division === '' ? 'open' : 'provisional',
              }
            : student;
    });

    const send = async (
        student: PlacementStudent,
        choice: PlacementChoice,
        edit: number,
    ): Promise<void> => {
        const { id } = student;
        const result = await putJson<Placement & Problem>(
            `/uebertritt/zuteilung/${id}`,
            {
                division: choice.division === '' ? null : choice.division,
                levels: choice.levels,
                lock_version: versions.current[id] ?? student.lock_version,
            },
        ).catch(() => null);
        // Zugang beendet: Klasse nicht stehen lassen, der Server leert den Verlauf (Auflage 1841)
        if (result?.status === 401 || result?.status === 419) {
            leaving.current = true;
            window.location.replace('/uebertritt');

            return;
        }
        const answer = result?.ok ? result.data : null;
        if (answer) {
            versions.current[id] = answer.lock_version;
        }
        if (!mounted.current) {
            return;
        }
        setSaving((count) => count - 1);
        // sonst ist eine spätere Änderung desselben Kindes noch unterwegs
        const latest = edits.current[id] === edit;
        if (latest) {
            setPending((all) => without(all, id));
        }
        if (answer) {
            setAnswers((all) => ({ ...all, [id]: answer }));
            // auch im Verlauf des Browsers den neuen Stand halten, sonst zeigt «Zurück» den alten
            router.replaceProp('students', (old: unknown) =>
                (old as PlacementStudent[]).map((s) =>
                    s.id === id ? { ...s, ...answer } : s,
                ),
            );
            setErrors((all) => without(all, id));
            setSaved(
                `${student.name}: ${
                    choice.division === ''
                        ? 'ohne Abteilung'
                        : `Abteilung ${choice.division}`
                } gespeichert.`,
            );

            return;
        }
        setSaved(null);
        if (latest) {
            setErrors((all) => ({
                ...all,
                [id]:
                    Object.values(result?.data?.errors ?? {})[0]?.[0] ?? FAILED,
            }));
        }
        // nie gespeicherter Stand: «Rückgängig» der nächsten Änderung führt zum Stand davor
        setUndoable((all) => {
            const failed = all.find((e) => e.id === id && e.edit === edit);
            const next = all.find((e) => e.id === id && e.edit > edit);

            return all
                .filter((e) => e !== failed)
                .map((e) =>
                    failed && e === next ? { ...e, choice: failed.choice } : e,
                );
        });
    };

    const save = (
        student: PlacementStudent,
        choice: PlacementChoice,
    ): number => {
        const { id } = student;
        const edit = (edits.current[id] ?? 0) + 1;
        edits.current[id] = edit;
        setPending((all) => ({ ...all, [id]: choice }));
        setErrors((all) => without(all, id));
        setSaving((count) => count + 1);
        queue.current = queue.current.then(() => send(student, choice, edit));

        return edit;
    };

    const change = (
        student: PlacementStudent,
        part: Partial<PlacementChoice>,
    ): void => {
        const before = { division: student.division, levels: student.levels };
        const choice = { ...before, ...part };
        if (!student.editable || sameChoice(before, choice)) {
            return;
        }
        const edit = save(student, choice);
        setUndoable((all) => [
            ...all,
            { id: student.id, edit, choice: before },
        ]);
    };

    const last = undoable.at(-1);
    const lastStudent = rows.find((row) => row.id === last?.id);

    return {
        rows,
        errors,
        change,
        /** Name des Kindes, dessen letzte Änderung sich zurücknehmen lässt */
        undoName: lastStudent?.name ?? null,
        undo: (): void => {
            if (last && lastStudent) {
                setUndoable((all) => all.slice(0, -1));
                save(lastStudent, last.choice);
            }
        },
        saving: saving > 0,
        /** letzte Bestätigung, null vor der ersten Änderung */
        saved,
        reload: (): void =>
            router.reload({
                only: ['students'],
                onSuccess: () => {
                    versions.current = {};
                    setAnswers({});
                    setErrors({});
                    setUndoable([]);
                },
            }),
    };
}

export type Placements = ReturnType<typeof usePlacements>;
