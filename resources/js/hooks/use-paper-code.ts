import { router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import { useCamera } from '@/components/paper-camera';
import { inTurn } from '@/lib/in-turn';
import type { PaperResult } from '@/types/document-intake';

const URL = '/verwaltung/zuteilung/dokumenteneingang/papier';
const RECENT = 5;

/**
 * Einzelne Blätter nacheinander erfassen (#707): Code prüfen, Ergebnis mit dem Papier vergleichen, bestätigen, nächstes
 * Blatt. Der Fokus bleibt im Eingabefeld: Ein Scanner schreibt so immer dorthin, und sein Enter bestätigt nie etwas.
 */
export function usePaperCode(result: PaperResult | null) {
    const { errors } = usePage<{ errors: Record<string, string | undefined> }>()
        .props;
    const input = useRef<HTMLInputElement>(null);
    const camera = useCamera();
    const [code, setCode] = useState('');
    const [busy, setBusy] = useState<'check' | 'confirm' | null>(null);
    const [hidden, setHidden] = useState(false);
    /** in dieser Sitzung der Seite bestätigt, neuste zuerst; nur im Arbeitsspeicher (Auflage 1947) */
    const [recent, setRecent] = useState<
        { key: number; name: string; document: string }[]
    >([]);
    const [count, setCount] = useState(0);

    const post = (
        kind: 'check' | 'confirm',
        url: string,
        data: Record<string, string | boolean>,
        onSuccess?: () => void,
    ) => {
        if (busy !== null) {
            return;
        }
        setBusy(kind);
        void inTurn(
            () =>
                new Promise<void>((resolve) => {
                    router.post(url, data, {
                        only: ['result', 'errors', 'flash'],
                        preserveScroll: true,
                        preserveState: true,
                        onSuccess,
                        onFinish: () => {
                            setBusy(null);
                            setHidden(false);
                            // Der Code bleibt stehen und ist markiert: Die nächste Eingabe ersetzt ihn
                            // (mit offener Kamera ohne Fokus, sonst deckt die Bildschirmtastatur sie zu)
                            if (!camera.open) {
                                input.current?.focus({ preventScroll: true });
                                input.current?.select();
                            }
                            resolve();
                        },
                    });
                }),
        );
    };

    const check = (value: string = code) => {
        setCode(value);
        post('check', URL, { code: value });
    };

    return {
        input,
        camera,
        code,
        setCode,
        busy,
        recent,
        count,
        result: hidden ? null : result,
        error: hidden ? undefined : errors.code,
        problem: errors.form ?? errors.confirm,
        check,
        /** Code aus der Kamera. Ein noch nicht bestätigtes Blatt bleibt stehen, sonst wechselte es unter dem Finger. */
        checkFromCamera: (value: string): boolean => {
            const free =
                busy === null && (hidden || result?.state !== 'recognized');
            if (free) {
                check(value);
            }

            return free;
        },
        confirm: () => {
            if (!result?.check) {
                return;
            }
            post(
                'confirm',
                `${URL}/bestaetigen`,
                {
                    confirm: true,
                    check: result.check,
                    withdraw: result.signature_running,
                },
                () => {
                    setCode('');
                    setCount((n) => n + 1);
                    setRecent((all) =>
                        [
                            {
                                key: Date.now(),
                                name: result.student.name,
                                document: result.document_label,
                            },
                            ...all,
                        ].slice(0, RECENT),
                    );
                },
            );
        },
        reset: () => {
            setCode('');
            setHidden(true);
            if (!camera.open) {
                input.current?.focus();
            }
        },
    };
}

export type PaperCode = ReturnType<typeof usePaperCode>;
