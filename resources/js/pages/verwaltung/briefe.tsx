import { Head, Link } from '@inertiajs/react';
import { Alert, Badge, buttonClasses } from '@eduksx/ui';
import { RoundSelect } from '@/components/overview-layout';
import { PageBand, PageSection } from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';

type Letter = {
    key: string;
    label: string;
    recipients: string;
    /** leere Angaben, die in der Vorlage vorkommen */
    missing: string[];
    /** offene Punkte der Vorlage («[OFFEN: …]») */
    open: string[];
    /** eine Angabe zu den verantwortlichen Personen fehlt */
    contacts_missing: boolean;
};

/**
 * Übertritt › Briefe (#579): Vorinformationen und Terminplan der gewählten Einschulung als Word (selbst versenden) oder
 * PDF. Nichts wird gespeichert oder versendet.
 */
export default function Letters({
    rounds,
    round,
    letters,
    can_edit_template: canEdit,
}: {
    rounds: { id: string; name: string }[];
    round: { id: string; name: string } | null;
    letters: Letter[];
    can_edit_template: boolean;
}) {
    return (
        <AdminLayout>
            <Head title="Briefe" />
            <PageBand
                title="Briefe"
                badges={
                    round !== null ? (
                        <Badge variant="outline">{round.name}</Badge>
                    ) : undefined
                }
            >
                Zum Herunterladen und selbst Versenden. Registry speichert und
                verschickt diese Briefe nicht.
            </PageBand>
            {round === null ? (
                <Alert variant="info">Es gibt noch keine Einschulung.</Alert>
            ) : (
                <>
                    <RoundSelect
                        url="/verwaltung/briefe"
                        rounds={rounds}
                        round={round}
                    />
                    {letters.map((letter, index) => (
                        <LetterSection
                            key={letter.key}
                            number={index + 1}
                            letter={letter}
                            roundId={round.id}
                            canEdit={canEdit}
                        />
                    ))}
                </>
            )}
        </AdminLayout>
    );
}

function LetterSection({
    number,
    letter,
    roundId,
    canEdit,
}: {
    number: number;
    letter: Letter;
    roundId: string;
    canEdit: boolean;
}) {
    const draft = letter.missing.length > 0 || letter.open.length > 0;
    const base = `/verwaltung/einschulungen/${roundId}/briefe/${letter.key}`;

    return (
        <PageSection
            number={number}
            title={letter.label}
            description={`Geht an: ${letter.recipients}`}
        >
            <div className="flex flex-col gap-3">
                {draft ? (
                    <Alert variant="warning" title="Noch ein Entwurf">
                        {letter.missing.length > 0 ? (
                            <p>Es fehlt: {letter.missing.join('; ')}.</p>
                        ) : null}
                        {letter.contacts_missing ? (
                            <p>
                                <Link
                                    href={`/verwaltung/einschulungen/${roundId}#planung`}
                                    className="underline underline-offset-4"
                                >
                                    Verantwortliche Personen auf der Einschulung
                                    erfassen
                                </Link>{' '}
                                (Planung bestätigen).
                            </p>
                        ) : null}
                        {letter.open.length > 0 ? (
                            <p>
                                Offene Punkte in der Vorlage:{' '}
                                {letter.open.join('; ')}.
                            </p>
                        ) : null}
                    </Alert>
                ) : null}
                <div className="flex flex-wrap items-center gap-3">
                    {(['docx', 'pdf'] as const).map((format) => (
                        <a
                            key={format}
                            href={`${base}.${format}`}
                            className={buttonClasses({ variant: 'outline' })}
                        >
                            {draft ? 'Entwurf als ' : ''}
                            {format === 'docx' ? 'Word' : 'PDF'}
                            {draft ? '' : ' herunterladen'}
                            <span className="sr-only">: {letter.label}</span>
                        </a>
                    ))}
                    {canEdit ? (
                        <Link
                            href={`/admin/mail/dokumente/${letter.key}`}
                            className="text-sm underline underline-offset-4"
                        >
                            Vorlage bearbeiten
                            <span className="sr-only">: {letter.label}</span>
                        </Link>
                    ) : null}
                </div>
            </div>
        </PageSection>
    );
}
