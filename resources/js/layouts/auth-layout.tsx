import { usePage } from '@inertiajs/react';
import { Alert, BrandWordmark } from '@eduksx/ui';
import type { ReactNode } from 'react';
import type { SharedProps } from '@/types/shared';

/** Schlanker Rahmen für Anmeldung und zweiten Faktor. */
export default function AuthLayout({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    const { flash } = usePage<SharedProps>().props;

    return (
        <main className="mx-auto flex max-w-md flex-col gap-6 p-6">
            <p>
                <BrandWordmark brand="education" suffix="Registry" />
            </p>
            <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
            {flash.status ? (
                <Alert variant="info" announce>
                    {flash.status}
                </Alert>
            ) : null}
            {children}
        </main>
    );
}
