import { Head } from '@inertiajs/react';
import { Alert, BrandWordmark } from '@eduksx/ui';

type Props = {
    version: string;
};

export default function Start({ version }: Props) {
    return (
        <>
            <Head title="Start" />
            <main className="mx-auto flex max-w-page-optimized flex-col gap-6 p-6">
                <h1>
                    <BrandWordmark brand="education" suffix="Registry" />
                </h1>
                <p>
                    Klasseneinteilung, Schullaufbahn und Statistik der
                    Lernenden. Die Stammdaten (Personen, Klassen, Schulhäuser)
                    kommen aus EduKSX-Connect.
                </p>
                <Alert variant="info">
                    Grundgerüst – noch ohne Fachfunktionen. Version {version}.
                </Alert>
            </main>
        </>
    );
}
