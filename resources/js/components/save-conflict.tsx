import { Alert, Button } from '@eduksx/ui';

const ID = 'speichern-konflikt';

/** Nach einem abgewiesenen Speichern zur Meldung rollen: gespeichert wird in der Leiste unten, sie steht oben (#604). */
export const showSaveConflict = (): void => {
    requestAnimationFrame(() =>
        document.getElementById(ID)?.scrollIntoView({ block: 'center' }),
    );
};

/** Meldung, wenn jemand anderes inzwischen gespeichert hat (#26) */
export function SaveConflict({ message }: { message: string | undefined }) {
    if (message === undefined) {
        return null;
    }

    return (
        <div id={ID}>
            <Alert
                variant="destructive"
                title="Inzwischen anderswo gespeichert"
            >
                <p>{message}</p>
                <Button
                    type="button"
                    variant="outline"
                    className="mt-2"
                    onClick={() => window.location.reload()}
                >
                    Seite neu laden
                </Button>
            </Alert>
        </div>
    );
}
