import { ValueBadge } from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import { CircleCheck, Pencil } from '@eduksx/ui/lucide';
import { formatDate } from '@/types/shared';

/** Freigegebene Fassung eines Übertrittsformulars (#933); null = Standard ohne je eine eigene */
export type FormVersion = {
    id: string;
    number: number;
    /** eigener Hintergrund */
    own: boolean;
    /** Ausgabe des Standards von EduKSX, aus der die Fassung stammt */
    edition: number | null;
    /** Felder dieser Ausgabe von der Schule verändert */
    adapted: boolean;
    /** eigene Stellen der Felder */
    moved: boolean;
    withdrawn: boolean;
    released_at: string | null;
};

export type FormSummary = {
    slug: string;
    title: string;
    text: string;
    version: FormVersion | null;
    /** neue Ausgabe des Standards, über die die Schule noch nicht entschieden hat */
    news: boolean;
    fields: number;
    draft: { open: number } | null;
};

export const isStandard = (version: FormVersion | null) =>
    version === null || (!version.own && !version.moved);

export const versionName = (version: FormVersion) =>
    isStandard(version)
        ? 'Standard'
        : `Fassung ${version.number}${version.edition === null ? '' : ` (${version.adapted ? 'aus ' : ''}Standard, Ausgabe ${version.edition})`}`;

export function FormStatus({
    version,
    draft,
}: {
    version: FormVersion | null;
    draft: boolean;
}) {
    const [label, color, Icon]: [string, ValueColor, typeof Pencil] = draft
        ? ['Entwurf offen', 'amber', Pencil]
        : isStandard(version)
          ? ['Standard', 'slate', CircleCheck]
          : version?.edition && !version.adapted
            ? [`Standard, Ausgabe ${version.edition}`, 'slate', CircleCheck]
            : ['Eigene Fassung', 'emerald', CircleCheck];

    return (
        <ValueBadge color={color} className="gap-1.5">
            <Icon className="size-3.5" aria-hidden />
            {label}
        </ValueBadge>
    );
}

export function formNote({ version, fields, draft }: FormSummary): string {
    if (draft !== null) {
        return `${draft.open === 0 ? '' : draft.open === 1 ? '1 Feld zuordnen. ' : `${draft.open} Felder zuordnen. `}Bis zur Freigabe gilt ${isStandard(version) ? 'der Standard' : 'die bisherige Fassung'}.`;
    }

    return `2 Seiten, ${fields} Felder${isStandard(version) || !version?.released_at ? '' : `, gilt seit ${formatDate(version.released_at)}`}`;
}

export const previewUrl = (slug: string, version: string) =>
    `/verwaltung/formulare/${slug}/vorschau/${version}.pdf`;

export const backgroundUrl = (slug: string, version: FormVersion | null) =>
    `/verwaltung/formulare/${slug}/hintergrund/${version?.own ? version.id : 'standard'}.pdf`;

export const blankUrl = (slug: string) => `/verwaltung/vorlagen/v8-${slug}`;
