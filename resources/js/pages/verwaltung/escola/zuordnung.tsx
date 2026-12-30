import { Head } from '@inertiajs/react';
import {
    Pagination,
    SearchField,
    TableCell,
    TableRow,
    ToggleGroup,
} from '@eduksx/ui';
import { StatusBadge } from '@eduksx/ui/experimental';
import { UserCheck } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ClassicTable } from '@/components/classic-table';
import type { EscolaSetup } from '@/components/escola-login';
import {
    EscolaHero,
    EscolaNotices,
    EscolaProgress,
    EscolaSection,
    dateTime,
} from '@/components/escola-parts';
import { EmptyResult } from '@/components/empty-result';
import { RoundPicker } from '@/components/round-picker';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';

type Student = {
    id: string;
    name: string;
    class_name: string;
    /** nur mit bestätigter Zuordnung */
    escola_student_id: number | null;
    confirmed_at: string | null;
};

type Filter = 'open' | 'linked' | 'all';

const PER_PAGE = 50;

/** Escola › Personenzuordnung (#1002): wer ist bestätigt, wer fehlt; zugeordnet wird einzeln auf der Seite der Person. */
export default function EscolaLinks({
    setup,
    round,
    rounds,
    students,
}: {
    setup: EscolaSetup;
    round: { id: string; name: string } | null;
    rounds: { id: string; school_year: string }[];
    students: Student[];
}) {
    const open = students.filter((s) => s.confirmed_at === null).length;
    const [filter, setFilter] = useState<Filter>(open > 0 ? 'open' : 'all');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const needle = search.trim().toLocaleLowerCase('de-CH');
    const shown = students.filter(
        (s) =>
            (filter === 'all' ||
                (filter === 'open') === (s.confirmed_at === null)) &&
            `${s.name} ${s.class_name}`
                .toLocaleLowerCase('de-CH')
                .includes(needle),
    );
    const pageCount = Math.max(1, Math.ceil(shown.length / PER_PAGE));
    const current = Math.min(page, pageCount);
    const rows = shown.slice((current - 1) * PER_PAGE, current * PER_PAGE);

    return (
        <AdminLayout>
            <Head title="Personenzuordnung – Escola" />
            <EscolaHero
                eyebrow={round?.name ?? 'Escola'}
                title="Personenzuordnung"
                tools={
                    round !== null ? (
                        <RoundPicker
                            rounds={rounds}
                            current={round.id}
                            href={(id) =>
                                `/verwaltung/escola/zuordnung?einschulung=${id}`
                            }
                        />
                    ) : undefined
                }
            />
            <EscolaNotices setup={setup} />
            <EscolaSection
                icon={UserCheck}
                title="Lernende und ihre Person in Escola"
                description="Vor der ersten Übertragung bestätigen Sie je Person, welches Dossier in Escola dazugehört. Das geht nur einzeln."
                panel={false}
            >
                <EscolaProgress
                    label="Bestätigt"
                    done={students.length - open}
                    total={students.length}
                />
                <div className="flex flex-wrap items-center gap-3">
                    <ToggleGroup
                        label="Nach Zuordnung filtern"
                        value={filter}
                        onChange={(value) => {
                            setFilter(value);
                            setPage(1);
                        }}
                        options={[
                            { value: 'open', label: `Offen (${open})` },
                            {
                                value: 'linked',
                                label: `Zugeordnet (${students.length - open})`,
                            },
                            { value: 'all', label: 'Alle' },
                        ]}
                    />
                    <div className="w-full sm:w-72">
                        <SearchField
                            aria-label="Name oder Klasse suchen"
                            placeholder="Name oder Klasse"
                            value={search}
                            onValueChange={(value) => {
                                setSearch(value);
                                setPage(1);
                            }}
                        />
                    </div>
                </div>
                <ClassicTable
                    title="Zuordnungen"
                    note={
                        <span role="status">
                            {shown.length} von {students.length}
                        </span>
                    }
                    empty={
                        students.length === 0 ? (
                            'Noch keine Lernenden in dieser Einschulung.'
                        ) : filter === 'open' && needle === '' ? (
                            'Alle Lernenden sind zugeordnet.'
                        ) : (
                            <EmptyResult
                                text="Keine Treffer."
                                onReset={() => {
                                    setFilter('all');
                                    setSearch('');
                                }}
                            />
                        )
                    }
                    minWidth="min-w-[44rem]"
                    columns={[
                        { label: 'Name' },
                        { label: 'Klasse (Primar)', width: 'w-40' },
                        { label: 'Escola-ID', width: 'w-32' },
                        { label: 'Zuordnung', width: 'w-64' },
                    ]}
                >
                    {rows.map((student) => (
                        <TableRow key={student.id}>
                            <TableCell className="font-medium">
                                <TextLink
                                    href={`/verwaltung/escola/kinder/${student.id}`}
                                >
                                    {student.name}
                                </TextLink>
                            </TableCell>
                            <TableCell>{student.class_name}</TableCell>
                            <TableCell>
                                {student.escola_student_id ?? '–'}
                            </TableCell>
                            <TableCell>
                                {student.confirmed_at === null ? (
                                    <StatusBadge status="due">
                                        Offen
                                    </StatusBadge>
                                ) : (
                                    <span className="flex flex-wrap items-center gap-2">
                                        <StatusBadge status="done">
                                            Bestätigt
                                        </StatusBadge>
                                        {dateTime(student.confirmed_at)}
                                    </span>
                                )}
                            </TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
                <Pagination
                    page={current}
                    pageCount={pageCount}
                    onPageChange={setPage}
                    label="Seiten der Lernenden"
                />
            </EscolaSection>
        </AdminLayout>
    );
}
