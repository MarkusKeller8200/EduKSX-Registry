/** Rollen und Zugriff je Seite (#912), gerechnet in App\Access\RoleOverview. */
export type Act = 'read' | 'create' | 'update' | 'delete';
export type Area = 'sek' | 'primar' | 'zugang';

export type AccessRole = {
    id: string;
    area: Area;
    name: string;
    short: string;
    scope: string;
    /** Zusatzrolle: öffnet Seiten nur zusammen mit dieser Rolle */
    with: string | null;
};

export type AccessPage = {
    area: Area;
    group: string;
    label: string;
    sub: boolean;
    off: boolean;
    /** Rolle → was sie dort darf; fehlt sie, öffnet sie die Seite nicht */
    access: Record<string, { actions: Act[]; scope: string }>;
};

export const ACTS: { id: Act; short: string; label: string }[] = [
    { id: 'read', short: 'L', label: 'Lesen' },
    { id: 'create', short: 'E', label: 'Erstellen' },
    { id: 'update', short: 'Ä', label: 'Ändern' },
    { id: 'delete', short: 'X', label: 'Löschen' },
];

/** Leere Zuordnungen kommen aus PHP als `[]`. */
export const accessOf = (page: AccessPage, role: string) =>
    Object.hasOwn(page.access, role) ? page.access[role] : undefined;

export function searchPages(pages: AccessPage[], area: Area, query: string) {
    const term = query.trim().toLowerCase();
    return pages.filter(
        (page) =>
            page.area === area &&
            `${page.group} ${page.label}`.toLowerCase().includes(term),
    );
}
