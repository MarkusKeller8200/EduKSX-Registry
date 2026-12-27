import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { putJson } from '@/lib/post-json';
import type {
    Placement,
    PlacementChoice,
    PlacementStudent,
} from '@/types/placement';

const FAILED =
    'Nicht gespeichert. Bitte prüfen Sie die Verbindung und wählen Sie nochmals.';

type Problem = { message?: string; errors?: Record<string, string[]> };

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
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [undoable, setUndoable] = useState<
        { id: string; choice: PlacementChoice }[]
    >([]);
    const [saving, setSaving] = useState(0);
    const [saved, setSaved] = useState<string | null>(null);
    const queue = useRef<Promise<void>>(Promise.resolve());
    const versions = useRef<Record<string, number>>({});
    const edits = useRef<Record<string, number>>({});
    const mounted = useRef(true);

    useEffect(() => {
        mounted.current = true;

        return () => {
            mounted.current = false;
        };
    }, []);

    const rows = students.map((student): PlacementStudent => {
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
        const answer = result?.ok ? result.data : null;
        if (answer) {
            versions.current[id] = answer.lock_version;
        }
        if (!mounted.current) {
            return;
        }
        setSaving((count) => count - 1);
        if (answer) {
            // auch im Verlauf des Browsers den neuen Stand halten, sonst zeigt «Zurück» den alten
            router.replaceProp('students', (old: unknown) =>
                (old as PlacementStudent[]).map((s) =>
                    s.id === id ? { ...s, ...answer } : s,
                ),
            );
            setSaved(
                `${student.name}: ${
                    choice.division === ''
                        ? 'ohne Abteilung'
                        : `Abteilung ${choice.division}`
                } gespeichert.`,
            );
        } else {
            const problem = result?.data;
            setErrors((all) => ({
                ...all,
                [id]:
                    Object.values(problem?.errors ?? {})[0]?.[0] ??
                    (result?.status === 401 ? problem?.message : undefined) ??
                    FAILED,
            }));
            setUndoable((all) => all.filter((entry) => entry.id !== id));
        }
        // eine spätere Änderung desselben Kindes ist noch unterwegs
        if (edits.current[id] === edit) {
            setPending((all) => without(all, id));
        }
    };

    const save = (student: PlacementStudent, choice: PlacementChoice): void => {
        const { id } = student;
        const edit = (edits.current[id] ?? 0) + 1;
        edits.current[id] = edit;
        setPending((all) => ({ ...all, [id]: choice }));
        setErrors((all) => without(all, id));
        setSaving((count) => count + 1);
        queue.current = queue.current.then(() => send(student, choice, edit));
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
        setUndoable((all) => [...all, { id: student.id, choice: before }]);
        save(student, choice);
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
                    setErrors({});
                    setUndoable([]);
                },
            }),
    };
}

export type Placements = ReturnType<typeof usePlacements>;
