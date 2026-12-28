import type { ParentDate } from '@/types/planning-round';
import { formatDate } from '@/types/shared';
import { useParentText } from '@/lib/parent-language';

/** Termine für Eltern als Liste, auf der öffentlichen Seite und als Vorschau in der Planung (#724). */
export function ParentDatesList({ dates }: { dates: ParentDate[] }) {
    const { t, ts } = useParentText();
    return (
        <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-[max-content_1fr]">
            {dates.map((date) => (
                <div
                    key={date.key}
                    className="grid gap-x-6 sm:col-span-2 sm:grid-cols-subgrid"
                >
                    <dt className="font-medium">{ts(date.label)}</dt>
                    <dd>
                        {formatDate(date.from)}
                        {date.to !== null
                            ? t(' bis {0}', formatDate(date.to))
                            : ''}
                        {date.place !== null ? `, ${date.place}` : ''}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
