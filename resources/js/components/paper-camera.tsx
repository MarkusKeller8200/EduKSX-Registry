import { router, usePage } from '@inertiajs/react';
import { Alert, Button } from '@eduksx/ui';
import { Camera, CameraOff } from '@eduksx/ui/lucide';
import { useEffect, useRef, useState } from 'react';
import { findCode, formatCode } from '@/lib/scan-reader';

const PAGE = '/verwaltung/zuteilung/dokumenteneingang';
/** Lesen je Sekunde etwa fünfmal; das genügt und schont den Akku */
const INTERVAL_MS = 200;
const MAX_SIDE = 1280;
/** so viele Bilder ohne Code, dann zählt dasselbe Blatt wieder als neu */
const FORGET_AFTER = 5;

/** Öffnet die Seite mit freigegebener Kamera. Bewusst neu geladen: Die Freigabe gilt für das ganze Dokument. */
export function CameraButton() {
    if (
        typeof navigator !== 'undefined' &&
        navigator.mediaDevices === undefined
    ) {
        return null;
    }

    return (
        <Button
            variant="outline"
            icon={<Camera className="size-4" />}
            onClick={() => window.location.assign(`${PAGE}?kamera=1`)}
        >
            Mit Kamera lesen
        </Button>
    );
}

/** Ist die Kamera für diese Seite freigegeben? Dazu der Weg, sie wieder zu schliessen. */
export function useCamera(): { open: boolean; close: () => void } {
    // einmal beim Laden: Der Server gibt die Kamera nur mit dem ganzen Dokument frei (Auflage 1944)
    const { camera } = usePage<{ camera: boolean }>().props;
    const [open] = useState(camera);
    // Verlassen lädt die nächste Seite neu, damit die Freigabe nicht für andere Seiten weitergilt
    useEffect(() => {
        if (!open) {
            return;
        }

        const before = router.on('before', (event) => {
            const { url, method } = event.detail.visit;
            if (method === 'get' && url.pathname !== PAGE) {
                window.location.assign(url.href);

                return false;
            }
        });
        // nach einem Formular, z. B. dem Abmelden, steht schon die nächste Seite da
        const after = router.on('navigate', () => {
            if (window.location.pathname !== PAGE) {
                window.location.reload();
            }
        });

        return () => {
            before();
            after();
        };
    }, [open]);

    return {
        open,
        close: () => window.location.assign(`${PAGE}?reiter=papier`),
    };
}

/**
 * Dokumentcode mit der Kamera lesen (#707). Die Bilder werden nur hier im Browser ausgewertet, nie gespeichert oder gesendet
 * (Auflage 1944). Im Hintergrund und beim Verlassen ist die Kamera aus.
 */
export function PaperCamera({
    onCode,
    onClose,
}: {
    /** false: jetzt nicht angenommen, z. B. weil ein Blatt noch zu bestätigen ist */
    onCode: (code: string) => boolean;
    onClose: () => void;
}) {
    const video = useRef<HTMLVideoElement>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [visible, setVisible] = useState(true);
    const handler = useRef(onCode);
    useEffect(() => {
        handler.current = onCode;
    });

    useEffect(() => {
        const update = () => setVisible(document.visibilityState === 'visible');
        document.addEventListener('visibilitychange', update);

        return () => document.removeEventListener('visibilitychange', update);
    }, []);

    useEffect(() => {
        const element = video.current;
        if (!visible || element === null) {
            return;
        }
        let stream: MediaStream | null = null;
        let stopped = false;
        let timer: ReturnType<typeof setInterval> | undefined;
        const canvas = document.createElement('canvas');
        // dasselbe Blatt nicht mehrmals prüfen, solange es vor der Kamera liegt
        let last: string | null = null;
        let missed = 0;

        const read = () => {
            const { videoWidth: width, videoHeight: height } = element;
            const context = canvas.getContext('2d', {
                willReadFrequently: true,
            });
            if (width === 0 || context === null) {
                return;
            }
            const scale = Math.min(1, MAX_SIDE / Math.max(width, height));
            canvas.width = Math.round(width * scale);
            canvas.height = Math.round(height * scale);
            context.drawImage(element, 0, 0, canvas.width, canvas.height);
            const code = findCode(
                context.getImageData(0, 0, canvas.width, canvas.height),
            );
            missed = code === null ? missed + 1 : 0;
            if (missed > FORGET_AFTER) {
                last = null;
            }
            if (
                code !== null &&
                code !== last &&
                handler.current(formatCode(code.split('/')[0]))
            ) {
                last = code;
            }
        };

        navigator.mediaDevices
            .getUserMedia({
                audio: false,
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1920 },
                },
            })
            .then(async (media) => {
                if (stopped) {
                    media.getTracks().forEach((track) => track.stop());

                    return;
                }
                stream = media;
                element.srcObject = media;
                await element.play();
                timer = setInterval(read, INTERVAL_MS);
            })
            .catch((error: unknown) => {
                if (!stopped) {
                    setProblem(
                        error instanceof DOMException &&
                            error.name === 'NotAllowedError'
                            ? 'Der Browser hat die Kamera nicht freigegeben. Bitte in den Einstellungen des Browsers für diese Seite erlauben.'
                            : 'Es liess sich keine Kamera öffnen. Bitte den Code eintippen oder mit einem Scanner lesen.',
                    );
                }
            });

        return () => {
            stopped = true;
            clearInterval(timer);
            stream?.getTracks().forEach((track) => track.stop());
            element.srcObject = null;
            canvas.width = 0;
        };
    }, [visible]);

    return (
        <div className="flex flex-col gap-3">
            {problem !== null ? (
                <Alert variant="warning" announce>
                    {problem}
                </Alert>
            ) : (
                <>
                    <video
                        ref={video}
                        muted
                        playsInline
                        aria-label="Bild der Kamera"
                        className="aspect-4/3 w-full rounded-lg bg-muted object-cover"
                    />
                    <p className="text-sm text-muted-foreground">
                        QR-Code vor die Kamera halten. Das Bild bleibt auf
                        diesem Gerät und wird nicht gespeichert.
                    </p>
                </>
            )}
            <Button
                variant="outline"
                className="w-fit"
                icon={<CameraOff className="size-4" />}
                onClick={onClose}
            >
                Kamera schliessen
            </Button>
        </div>
    );
}
