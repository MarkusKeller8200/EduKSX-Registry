import type { ReactNode } from 'react';
import AdminLayout from '@/layouts/admin-layout';
import PrimaryLayout from '@/layouts/primary-layout';

export type ImportLayout = 'admin' | 'primary';

/** Rahmen der Import-Seiten: Verwaltung Sek (AdminLayout) oder Schulverwaltung Primarschule (#111). */
export default function ImportFrame({
    layout,
    children,
}: {
    layout: ImportLayout;
    children: ReactNode;
}) {
    return layout === 'primary' ? (
        <PrimaryLayout>{children}</PrimaryLayout>
    ) : (
        <AdminLayout>{children}</AdminLayout>
    );
}
