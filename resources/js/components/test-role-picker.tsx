import { router } from '@inertiajs/react';
import { Button, Checkbox, NativeSelect } from '@eduksx/ui';
import { useEffect, useId, useState } from 'react';
import type { ReactNode } from 'react';
import type { SharedProps } from '@/types/shared';

type TestMode = NonNullable<SharedProps['testMode']>;
type Option = { id: string; label: string };

/** Sichten ohne Testperson: Zugang der Klassenlehrperson und der Eltern */
const TEACHER = 'klp';
const PARENTS = 'eltern';
/** Schulhaus bzw. Schulgemeinde der Testperson lassen, wie sie ist (auch ohne oder mit mehreren Schulhäusern) */
const UNCHANGED = 'unveraendert';

/**
 * Rolle im Testmodus und in der Demo wechseln (#804, KONZEPT-ADMIN AD23): Rollen nach Umfang der Einsicht, dazu die Wahl, die
 * zur Rolle gehört (Schulhaus, Schulgemeinde, Klasse, Elternteil). Die Eltern einer Klasse kommen erst nach der Wahl der
 * Klasse vom Server, damit keine Kindernamen in den Angaben jeder Seite stehen (Auflage 2174).
 */
export default function RolePicker({ testMode }: { testMode: TestMode }) {
    const [role, setRole] = useState('');
    const [place, setPlace] = useState('');
    const [guardian, setGuardian] = useState('');
    const [keep, setKeep] = useState(true);
    const [busy, setBusy] = useState(false);
    const guardians = useGuardians(role === PARENTS ? place : '');

    const persona = testMode.personas.find((p) => p.id === role);
    const [placeLabel, places]: [string, Option[]] =
        role === TEACHER || role === PARENTS
            ? ['Klasse', testMode.classes]
            : persona?.needs === 'house'
              ? ['Schulhaus', testMode.houses]
              : persona?.needs === 'municipality'
                ? ['Schulgemeinde', testMode.municipalities]
                : ['', []];
    const ready =
        role !== '' &&
        (places.length === 0 || place !== '') &&
        (role !== PARENTS || guardian !== '');

    const change = (): void => {
        const options = {
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        };
        if (role === TEACHER) {
            router.post(`/testmodus/klp/${place}`, {}, options);
        } else if (role === PARENTS) {
            router.post(`/testmodus/eltern/${guardian}`, {}, options);
        } else {
            router.post(
                `/testmodus/person/${role}`,
                {
                    ...(persona?.needs === 'house' && place !== UNCHANGED
                        ? { schulhaus: place }
                        : {}),
                    ...(persona?.needs === 'municipality' && place !== UNCHANGED
                        ? { gemeinde: place }
                        : {}),
                    // Schnellwechsel: auf dieser Seite bleiben, wenn die Rolle sie öffnen darf
                    ...(keep
                        ? {
                              ziel:
                                  window.location.pathname +
                                  window.location.search,
                          }
                        : {}),
                },
                options,
            );
        }
    };

    if (testMode.personas.length === 0 && testMode.classes.length === 0) {
        return null;
    }
    const personaOption = (p: TestMode['personas'][number]) => (
        <option key={p.id} value={p.id} disabled={!p.active}>
            {p.label}
            {p.active ? '' : ' (gesperrt)'}
        </option>
    );
    const more = testMode.personas.filter((p) => p.more);

    return (
        <form
            className="flex flex-wrap items-center gap-x-4 gap-y-2"
            onSubmit={(e) => {
                e.preventDefault();
                if (ready && !busy) {
                    change();
                }
            }}
        >
            <Choice
                label="Rolle"
                value={role}
                onChange={(next) => {
                    setRole(next);
                    setPlace('');
                    setGuardian('');
                }}
            >
                {testMode.personas.filter((p) => !p.more).map(personaOption)}
                <option value="primar-schulleitung" disabled>
                    Primarschule Schulleitung (kein eigener Zugang)
                </option>
                {testMode.classes.length > 0 ? (
                    <option value={TEACHER}>Primarschule Lehrperson</option>
                ) : null}
                {testMode.parents && testMode.classes.length > 0 ? (
                    <option value={PARENTS}>Eltern</option>
                ) : null}
                {more.length > 0 ? (
                    <optgroup label="Weitere">
                        {more.map(personaOption)}
                    </optgroup>
                ) : null}
            </Choice>
            {places.length > 0 ? (
                <Choice
                    label={placeLabel}
                    value={place}
                    onChange={(next) => {
                        setPlace(next);
                        setGuardian('');
                    }}
                >
                    {places.map((p) => (
                        <option key={p.id} value={p.id}>
                            {p.label}
                        </option>
                    ))}
                    {persona ? (
                        <option value={UNCHANGED}>
                            Zuordnung nicht ändern
                        </option>
                    ) : null}
                </Choice>
            ) : null}
            {guardians.state === 'ready' && guardians.list.length > 0 ? (
                <Choice
                    label="Elternteil"
                    value={guardian}
                    onChange={setGuardian}
                >
                    {guardians.list.map((g) => (
                        <option key={g.id} value={g.id}>
                            {g.label}
                        </option>
                    ))}
                </Choice>
            ) : null}
            {/* Immer da, damit Bildschirmleser jede Meldung vorlesen */}
            <p role="status">
                {role !== PARENTS || place === ''
                    ? ''
                    : guardians.state === 'loading'
                      ? 'Eltern werden geladen …'
                      : guardians.state === 'failed'
                        ? 'Die Eltern liessen sich nicht laden.'
                        : guardians.list.length === 0
                          ? 'In dieser Klasse sind keine Eltern erfasst.'
                          : ''}
            </p>
            {guardians.state === 'failed' ? (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={guardians.reload}
                >
                    Nochmals laden
                </Button>
            ) : null}
            <Button
                type="submit"
                size="sm"
                variant="outline"
                disabled={!ready || busy}
            >
                Wechseln
            </Button>
            {role === TEACHER || role === PARENTS ? null : (
                <Checkbox
                    label="Seite behalten"
                    checked={keep}
                    onChange={(e) => setKeep(e.target.checked)}
                />
            )}
        </form>
    );
}

function Choice({
    label,
    value,
    onChange,
    children,
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    children: ReactNode;
}) {
    const id = useId();

    return (
        <div className="flex max-w-full min-w-0 items-center gap-2">
            <label htmlFor={id}>{label}</label>
            <NativeSelect
                id={id}
                value={value}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">wählen …</option>
                {children}
            </NativeSelect>
        </div>
    );
}

type Guardians = { state: 'loading' | 'ready' | 'failed'; list: Option[] };

/** Eltern der gewählten Klasse; beim Wechsel der Klasse oder Rolle verworfen */
function useGuardians(classId: string): Guardians & { reload: () => void } {
    const [attempt, setAttempt] = useState(0);
    const [loaded, setLoaded] = useState<Guardians & { classId: string }>({
        classId: '',
        state: 'loading',
        list: [],
    });
    useEffect(() => {
        if (classId === '') {
            return;
        }
        const request = new AbortController();
        fetch(`/testmodus/klassen/${classId}/eltern`, {
            // ohne X-Requested-With merkt sich Laravel die Liste als vorherige Seite
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            cache: 'no-store',
            signal: request.signal,
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error(String(response.status));
                }
                const body = (await response.json()) as { guardians: Option[] };
                setLoaded({ classId, state: 'ready', list: body.guardians });
            })
            .catch(() => {
                if (!request.signal.aborted) {
                    setLoaded({ classId, state: 'failed', list: [] });
                }
            });

        return () => {
            request.abort();
            setLoaded({ classId: '', state: 'loading', list: [] });
        };
    }, [classId, attempt]);

    return {
        ...(loaded.classId === classId
            ? loaded
            : { state: 'loading' as const, list: [] }),
        reload: () => setAttempt((n) => n + 1),
    };
}
