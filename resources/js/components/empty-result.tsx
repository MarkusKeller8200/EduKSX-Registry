import { Button } from '@eduksx/ui';

/** Leere Tabelle nach Suche oder Filter, mit dem Weg zurück zu allen Einträgen */
export function EmptyResult({
    text,
    onReset,
}: {
    text: string;
    onReset: () => void;
}) {
    return (
        <span className="flex flex-col items-center gap-3">
            {text}
            <Button variant="outline" onClick={onReset}>
                Suche und Filter zurücksetzen
            </Button>
        </span>
    );
}
