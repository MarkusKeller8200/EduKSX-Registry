import { router, usePage } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import { useRef, useState } from 'react';

export type SchoolLogo = {
    /** Rubrik der Einstellungen, in der das Logo steht */
    group: string;
    url: string | null;
    width: number | null;
    height: number | null;
};

/**
 * Logo der Schule (#578): Vorschau, Hochladen bzw. Ersetzen und Entfernen. Steht im Formular der Einstellungen, wird aber
 * sofort und für sich gespeichert (eigene Knöpfe, kein eigenes Formular). Prüfung des Inhalts auf dem Server.
 */
export default function SchoolLogoField({ logo }: { logo: SchoolLogo }) {
    const input = useRef<HTMLInputElement>(null);
    const [file, setFile] = useState<File | null>(null);
    const [busy, setBusy] = useState(false);
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const reset = () => {
        setFile(null);
        if (input.current !== null) {
            input.current.value = '';
        }
    };

    return (
        <div className="flex flex-col gap-3">
            {logo.url === null ? (
                <p className="text-sm text-muted-foreground">
                    Kein Logo hinterlegt; im Kopf steht der Name der Schule.
                </p>
            ) : (
                <figure className="flex flex-col gap-1">
                    {/* auf weissem Grund wie auf dem Papier, auch im dunklen Erscheinungsbild */}
                    <img
                        src={logo.url}
                        alt="Aktuelles Logo der Schule"
                        className="max-h-24 w-auto max-w-full self-start rounded border border-border bg-white p-2"
                    />
                    <figcaption className="text-sm text-muted-foreground">
                        {logo.width} × {logo.height} Pixel
                    </figcaption>
                </figure>
            )}
            <Field
                label="Logo der Schule"
                hint="PNG oder JPEG, höchstens 1 MB und 2000 × 2000 Pixel. Öffentlich sichtbar. Steht im Kopf der gedruckten Terminliste; das Übertrittsformular bleibt unverändert."
                error={errors.logo}
            >
                <Input
                    ref={input}
                    type="file"
                    accept="image/png,image/jpeg"
                    onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                />
            </Field>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    disabled={file === null || busy}
                    onClick={() => {
                        if (file !== null) {
                            router.post(
                                '/admin/einstellungen/logo',
                                { logo: file },
                                { ...options, onSuccess: reset },
                            );
                        }
                    }}
                >
                    {logo.url === null ? 'Logo hochladen' : 'Logo ersetzen'}
                </Button>
                {logo.url === null ? null : (
                    <Button
                        type="button"
                        variant="ghost"
                        disabled={busy}
                        onClick={() =>
                            router.delete('/admin/einstellungen/logo', options)
                        }
                    >
                        Logo entfernen
                    </Button>
                )}
            </div>
        </div>
    );
}
