import { cn } from '@eduksx/ui';
import { CalendarClock } from '@eduksx/ui/lucide';
import { Fragment } from 'react';
import { TextLink } from '@/components/text-link';
import { plural } from '@/lib/class-review';
import type { ReferralOverview } from '@/types/board-case';
import { formatDate } from '@/types/shared';

/**
 * Gesetzliche Frist für Einigung oder Überweisung (#828, #829): Stand der Einschulung und Kinder, bei denen etwas zu klären ist. Nur
 * Hinweise, nichts sperrt.
 */
export function ReferralPanel({
    roundId,
    referrals: r,
    classic,
}: {
    roundId: string;
    referrals: ReferralOverview;
    classic: boolean;
}) {
    const urgent = r.open + r.undecided > 0 && (r.passed || r.soon);

    return (
        <section
            aria-labelledby="frist-ueberweisung"
            className={cn(
                'flex flex-col gap-3 border p-4 sm:p-5',
                classic ? 'rounded-lg' : 'rounded-xl shadow-card',
                urgent
                    ? 'border-value-orange-border bg-value-orange-soft text-value-orange-foreground'
                    : 'border-border bg-card text-card-foreground',
            )}
        >
            <h2
                id="frist-ueberweisung"
                className="flex items-center gap-3 text-lg font-semibold"
            >
                <CalendarClock className="size-6 shrink-0" aria-hidden />
                {`Einigung oder Überweisung bis ${formatDate(r.deadline)}`}
            </h2>
            <p>
                Ohne Einigung überweist die Schulleitung die Akten bis dann der
                Schulpflege (§ 34 Abs. 2 und § 39 Abs. 3 VSV). Der Entscheid der
                Schulpflege kann später fallen.
            </p>
            <ul className="flex flex-col gap-1">
                <li>
                    {r.open === 0
                        ? 'Keine Überweisung offen'
                        : `${plural(r.open, 'Überweisung', 'Überweisungen')} ${r.passed ? 'überfällig' : 'offen'}`}
                </li>
                {r.undecided > 0 ? (
                    <li>
                        {`${plural(r.undecided, 'Kind', 'Kinder')} ohne abgeschlossenen Entscheid${r.talked > 0 ? `, davon ${r.talked} mit geführtem Zweitgespräch` : ''}. `}
                        <TextLink
                            href={`/verwaltung/einschulungen/${roundId}/klassen`}
                        >
                            Klassen anzeigen
                        </TextLink>
                    </li>
                ) : null}
                {r.late > 0 ? (
                    <li>
                        {`${plural(r.late, 'Fall', 'Fälle')} erst nach der Frist erledigt`}
                        {r.agreed_late.length > 0 ? ', geeinigt: ' : ''}
                        {r.agreed_late.map((child, i) => (
                            <Fragment key={child.id}>
                                {i > 0 ? ', ' : ''}
                                <TextLink
                                    href={`/verwaltung/kinder/${child.id}`}
                                >
                                    {child.name}
                                </TextLink>
                            </Fragment>
                        ))}
                    </li>
                ) : null}
            </ul>
            {r.clarify.length > 0 ? (
                <div className="flex flex-col gap-2 border-t border-current/20 pt-3">
                    <h3 className="font-semibold">Zu klären</h3>
                    <ul className="flex flex-col gap-2">
                        {r.clarify.map((item) => (
                            <li key={item.id}>
                                <TextLink
                                    href={`/verwaltung/kinder/${item.id}`}
                                >
                                    {item.name}
                                </TextLink>
                                {` · Klasse ${item.class}: ${item.reasons.join('; ')}`}
                            </li>
                        ))}
                    </ul>
                    <p className="text-sm">
                        Fehlende oder widersprüchliche Angaben gelten nicht als
                        Zustimmung. Die Überweisung bleibt möglich.
                    </p>
                </div>
            ) : null}
        </section>
    );
}
