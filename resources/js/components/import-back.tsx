import { router } from '@inertiajs/react';
import { AlertDialog, Button } from '@eduksx/ui';
import { ArrowLeft } from '@eduksx/ui/lucide';
import { useState } from 'react';

/**
 * «Zurück» zum Schritt «Datei wählen». Der Import beginnt dort neu, weil nicht zugeordnete Spalten sofort verworfen werden
 * und die Datei nie gespeichert wird (Auflagen 22, 51).
 */
export function ImportBack({ discardUrl }: { discardUrl: string }) {
    const [asking, setAsking] = useState(false);

    return (
        <>
            <Button variant="outline" onClick={() => setAsking(true)}>
                <ArrowLeft aria-hidden />
                Zurück
            </Button>
            <AlertDialog
                open={asking}
                onOpenChange={setAsking}
                title="Zurück zu «Datei wählen»?"
                description="Die Liste ist nicht gespeichert und muss neu gewählt werden. Korrekturen und Entscheide gehen verloren; eine schon abgeschlossene Spaltenzuordnung bleibt gemerkt. Es wurde noch nichts importiert."
                confirmLabel="Neu beginnen"
                cancelLabel="Hier bleiben"
                onConfirm={() => router.post(discardUrl, { restart: true })}
            />
        </>
    );
}
