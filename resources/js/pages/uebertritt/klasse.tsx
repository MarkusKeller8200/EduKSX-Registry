import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Alert,
    Button,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import TransitionLayout from '@/layouts/transition-layout';
import { formatDate } from '@/types/shared';

type Student = {
    id: string;
    family_name: string;
    given_name: string;
    born_on: string;
    status: string;
    status_label: string;
    /** null bei «nicht eintretend» (#67) */
    due_on: string | null;
    locked: boolean;
};

/** L3 Klassenliste: Kinder der eigenen Klasse mit Stand, Frist, Fortschritt (Stories D1, D4). */
export default function TransitionClass({
    class: klass,
    students,
}: {
    class: {
        name: string;
        school: string;
        due_on: string;
        second_due_on: string | null;
        extended: boolean;
        locked: boolean;
        contact: string;
        submitted: boolean;
    };
    students: Student[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    // «nicht eintretend» (#67) zählt weder als offen noch als abgeschlossen
    const entering = students.filter((s) => s.status !== 'not_entering');
    const done = entering.filter(
        (s) => s.status !== 'open' && s.status !== 'draft',
    ).length;

    return (
        <TransitionLayout signedIn>
            <Head title={`Klasse ${klass.name} – Übertritt`} />
            <h1 className="text-2xl font-semibold tracking-tight">
                Klasse {klass.name}, {klass.school}
            </h1>
            <p>
                Frist: {formatDate(klass.due_on)}
                {klass.extended ? ' (verlängert)' : ''}
                {klass.second_due_on && !klass.extended
                    ? `, bei Uneinigkeit (ZE2) ${formatDate(klass.second_due_on)}`
                    : ''}{' '}
                · {done} von {entering.length} abgeschlossen
            </p>
            {students.some((s) => s.locked) ? (
                <Alert variant="warning" title="Frist abgelaufen">
                    Offene Formulare sind nur noch lesbar. Für Änderungen oder
                    eine Fristverlängerung wenden Sie sich bitte an:{' '}
                    {klass.contact}.
                </Alert>
            ) : null}
            {errors.class ? (
                <Alert variant="destructive" announce>
                    {errors.class}
                </Alert>
            ) : null}
            <Table scrollLabel="Kinder der Klasse">
                <TableCaption>Kinder der Klasse</TableCaption>
                <TableHeader>
                    <TableRow>
                        <TableHead>Name</TableHead>
                        <TableHead>Vorname</TableHead>
                        <TableHead>Geburtsdatum</TableHead>
                        <TableHead>Stand</TableHead>
                        <TableHead>
                            <span className="sr-only">Aktion</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {students.length === 0 ? (
                        <TableEmpty colSpan={5}>
                            Für Ihre Klasse sind keine Kinder erfasst. Bitte
                            melden Sie sich bei der Verwaltung.
                        </TableEmpty>
                    ) : (
                        students.map((s) => (
                            <TableRow key={s.id}>
                                <TableCell>{s.family_name}</TableCell>
                                <TableCell>{s.given_name}</TableCell>
                                <TableCell>{formatDate(s.born_on)}</TableCell>
                                <TableCell>
                                    {s.status_label}
                                    {s.locked ? ' – Frist abgelaufen' : ''}
                                </TableCell>
                                <TableCell>
                                    {s.status === 'not_entering' ? null : (
                                        <Link
                                            href={`/uebertritt/kinder/${s.id}`}
                                            className="underline underline-offset-4"
                                        >
                                            Öffnen
                                        </Link>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))
                    )}
                </TableBody>
            </Table>
            {!klass.submitted ? (
                <div>
                    <Button
                        variant="outline"
                        onClick={() =>
                            router.post('/uebertritt/klasse/abschliessen')
                        }
                    >
                        Erfassung der Klasse abschliessen
                    </Button>
                </div>
            ) : (
                <Alert variant="success">
                    Die Erfassung der Klasse ist abgeschlossen.
                </Alert>
            )}
        </TransitionLayout>
    );
}
