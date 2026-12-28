import type { ParentDate } from '@/types/planning-round';
import { formatDate } from '@/types/shared';

/** Termine für Eltern als Liste, auf der öffentlichen Seite und als Vorschau in der Planung (#724). */
export function ParentDatesList({ dates }: { dates: ParentDate[] }) {
    return (
        <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-[max-content_1fr]">
            {dates.map((date) => (
                <div
                    key={date.key}
                    className="grid gap-x-6 sm:col-span-2 sm:grid-cols-subgrid"
                >
                    <dt className="font-medium">{date.label}</dt>
                    <dd>
                        {formatDate(date.from)}
                        {date.to !== null ? ` bis ${formatDate(date.to)}` : ''}
                        {date.place !== null ? `, ${date.place}` : ''}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
