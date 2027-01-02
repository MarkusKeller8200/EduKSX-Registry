import { Head, router, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    EmptyState,
    NativeSelect,
    SearchField,
    cn,
    formatDateTime,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { useState } from 'react';
import { AssignStudentsSheet } from '@/components/assign-students-sheet';
import { AssignTeacherSheet } from '@/components/assign-teacher-sheet';
import { BulkInvitationsPanel } from '@/components/bulk-invitations';
import { ClassAccessSheet, sendBlocked } from '@/components/class-access-sheet';
import { NUMBER_NOTES } from '@/components/dossier-controls';
import { EmptyResult } from '@/components/empty-result';
import { PageSection } from '@/components/page-layout';
import { PictureHero } from '@/components/picture-hero';
import { ReviewClassic } from '@/components/review-classic';
import {
    REVIEW_COLUMNS,
    ReviewMunicipalityRow,
} from '@/components/review-municipality';
import { REVIEW_STATES } from '@/components/review-status';
import { RoundPicker } from '@/components/round-picker';
import { useOpened } from '@/hooks/use-opened';
import { TextLink } from '@/components/text-link';
import AdminLayout from '@/layouts/admin-layout';
import { plural } from '@/lib/class-review';
import { ensureStepUp } from '@/lib/step-up';
import type { AccessRound, AccessTeacher } from '@/types/class-access';
import type {
    BulkInvitations,
    ReviewActions,
    ReviewClass,
    ReviewMunicipality,
    ReviewStatus,
} from '@/types/class-review';
import type { NumberNoteKind } from '@/types/dossier';
import type { SharedProps } from '@/types/shared';

const STATUSES: ReviewStatus[] = ['open', 'error', 'changed', 'checked'];

/**
 * «Klassenlisten prüfen» (#112, #690): je Schulgemeinde Klassen, Lehrpersonen, Prüfstatus und Hinweise. Fehler werden direkt
 * hier korrigiert, danach bestätigt die Schulverwaltung «geprüft» und versendet die Einladungen gesammelt.
 */
export default function ClassReviewList({
    round,
    rounds,
    can_review: canReview,
    with_addresses: withNames,
    municipalities,
    number_notes: numberNotes,
    bulk,
}: {
    round: AccessRound & { closed: boolean };
    rounds: { id: string; school_year: string }[];
    can_review: boolean;
    with_addresses: boolean;
    municipalities: ReviewMunicipality[];
    /** Nachträge und gemeldete Abweichungen zur AHV-Nummer, nur Sekretariat (#1081) */
    number_notes: {
        id: string;
        name: string;
        class: string;
        kind: NumberNoteKind;
        at: string | null;
    }[];
    bulk: BulkInvitations | null;
}) {
    const { auth, errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const classic = useStil() === 'klassisch';
    const can = (right: string) => auth?.can[right] === true;
    const base = `/verwaltung/einschulungen/${round.id}`;
    const [search, setSearch] = useState('');
    const [status, setStatus] = useState('');
    // zu Beginn ist die erste Schulgemeinde offen, die noch zu prüfen ist
    const [opened, setOpened] = useState<string[]>(() =>
        municipalities
            .filter((m) => m.status !== 'checked')
            .slice(0, 1)
            .map((m) => m.id),
    );
    const confirm = useOpened<ReviewMunicipality>();
    const withdraw = useOpened<ReviewMunicipality>();
    const domain = useOpened<{ domain: string; m: ReviewMunicipality }>();
    const address = useOpened<{ klass: ReviewClass; teacher: AccessTeacher }>();
    const teacher = useOpened<ReviewClass>();
    const students = useOpened<{ klass: ReviewClass; m: ReviewMunicipality }>();

    const query = search.trim().toLocaleLowerCase('de');
    const shown = municipalities.filter(
        (m) =>
            (status === '' || m.status === status) &&
            m.name.toLocaleLowerCase('de').includes(query),
    );
    const reset = () => {
        setSearch('');
        setStatus('');
    };
    const writable = !round.closed;
    const actions: ReviewActions = {
        canReview,
        onConfirm: confirm.show,
        onWithdraw: withdraw.show,
        // Adresse ändern nur mit transition_rounds.admin (#85, Auflage 137)
        ...(writable && withNames && can('transition_rounds.admin')
            ? {
                  onAddress: (klass, t) => address.show({ klass, teacher: t }),
              }
            : {}),
        ...(writable && withNames && can('organizations.write')
            ? {
                  onAssign: teacher.show,
                  onDomain: (name, m) => domain.show({ domain: name, m }),
              }
            : {}),
        ...(writable && can('imports.write')
            ? { onStudents: (klass, m) => students.show({ klass, m }) }
            : {}),
    };
    /** Erfüllt nach dem Speichern; eine Absage steht oben auf der Seite und kommt ins Bild */
    const send = (
        method: 'post' | 'delete',
        url: string,
        data: Record<string, string | boolean> = {},
    ) =>
        new Promise<void>((resolve) => {
            router.visit(url, {
                method,
                data,
                preserveScroll: true,
                preserveState: true,
                onError: () => window.scrollTo({ top: 0 }),
                onFinish: () => resolve(),
            });
        });
    const count = plural(
        municipalities.length,
        'Schulgemeinde',
        'Schulgemeinden',
    );
    const failure = errors.review ?? errors.bulk ?? errors.domain;

    const filters = (
        <div
            className={cn(
                classic
                    ? 'grid gap-3 sm:grid-cols-3'
                    : 'flex flex-wrap items-center gap-3',
            )}
        >
            <div className={cn(!classic && 'min-w-56 flex-1 sm:w-72')}>
                <SearchField
                    aria-label="Schulgemeinde suchen"
                    placeholder="Schulgemeinde suchen"
                    value={search}
                    onValueChange={setSearch}
                />
            </div>
            <NativeSelect
                aria-label="Prüfstatus"
                className={classic ? undefined : 'w-auto max-w-full'}
                value={status}
                onChange={(e) => setStatus(e.target.value)}
            >
                <option value="">Jeder Prüfstatus</option>
                {STATUSES.map((s) => (
                    <option key={s} value={s}>
                        {REVIEW_STATES[s].label} (
                        {municipalities.filter((m) => m.status === s).length})
                    </option>
                ))}
            </NativeSelect>
        </div>
    );
    const shownCount = (
        <span role="status">
            {shown.length} von {municipalities.length} angezeigt
        </span>
    );
    const nothing = (
        <EmptyResult
            text="Zu dieser Suche und diesem Prüfstatus gibt es keine Schulgemeinde."
            onReset={reset}
        />
    );

    return (
        <AdminLayout>
            <Head title="Klassenlisten prüfen" />
            <PictureHero
                eyebrow={round.name}
                title="Klassen und Lehrpersonen prüfen"
                page="review"
                badges={
                    <>
                        <Badge variant="outline">{count}</Badge>
                        <Badge variant="outline">
                            {
                                municipalities.filter(
                                    (m) => m.status === 'checked',
                                ).length
                            }{' '}
                            geprüft
                        </Badge>
                    </>
                }
                tools={
                    <RoundPicker
                        rounds={rounds}
                        current={round.id}
                        href={(id) =>
                            `/verwaltung/einschulungen/${id}/pruefliste`
                        }
                    />
                }
            />
            {round.closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Die Prüfung ist nur noch
                    lesbar.
                </Alert>
            ) : !withNames ? (
                <Alert variant="info">
                    Bestätigen und versenden können nur Personen mit dem Recht
                    für Einladungen.
                </Alert>
            ) : null}
            {failure ? (
                <Alert variant="destructive" announce>
                    {failure}
                </Alert>
            ) : null}
            {municipalities.length === 0 ? (
                <EmptyState
                    title="Noch keine Klassen"
                    description="In dieser Einschulung gibt es noch keine Klassen. Importieren Sie zuerst eine Klassenliste."
                />
            ) : classic ? (
                <PageSection
                    number={1}
                    title="Schulgemeinden prüfen"
                    panel={false}
                    description={
                        <p>
                            Prüfen Sie je Schulgemeinde die Klassen und Adressen
                            der Klassenlehrpersonen und bestätigen Sie danach
                            «geprüft». Einladungen gehen gesammelt nur an
                            geprüfte Schulgemeinden. Ändert sich danach etwas
                            (Import, Adresse, neue Klasse), ist die
                            Schulgemeinde erneut zu prüfen.
                        </p>
                    }
                >
                    {filters}
                    <p className="text-sm text-muted-foreground">
                        {shownCount}
                    </p>
                    {shown.length === 0
                        ? nothing
                        : shown.map((m) => (
                              <ReviewClassic
                                  key={m.id}
                                  m={m}
                                  withNames={withNames}
                                  actions={actions}
                              />
                          ))}
                </PageSection>
            ) : (
                <section
                    aria-labelledby="schulgemeinden-titel"
                    className="flex flex-col gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground shadow-card sm:p-6"
                >
                    <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                        <div className="flex flex-wrap items-center gap-3">
                            <h2
                                id="schulgemeinden-titel"
                                className="text-2xl font-semibold"
                            >
                                Schulgemeinden
                            </h2>
                            <Badge variant="outline">{shownCount}</Badge>
                        </div>
                        {filters}
                    </div>
                    {shown.length === 0 ? (
                        <div className="py-8 text-center">{nothing}</div>
                    ) : (
                        <div className="flex flex-col gap-2">
                            <div
                                aria-hidden
                                className={cn(
                                    'hidden px-4 text-sm font-semibold lg:grid',
                                    REVIEW_COLUMNS,
                                )}
                            >
                                <span className="pl-8">Schulgemeinde</span>
                                <span>Klassen</span>
                                <span>Lehrpersonen</span>
                                <span>Prüfstatus</span>
                                <span>Hinweise</span>
                            </div>
                            <ul className="flex flex-col gap-3">
                                {shown.map((m) => (
                                    <ReviewMunicipalityRow
                                        key={m.id}
                                        m={m}
                                        open={opened.includes(m.id)}
                                        onToggle={() =>
                                            setOpened((ids) =>
                                                ids.includes(m.id)
                                                    ? ids.filter(
                                                          (id) => id !== m.id,
                                                      )
                                                    : [...ids, m.id],
                                            )
                                        }
                                        withNames={withNames}
                                        actions={actions}
                                    />
                                ))}
                            </ul>
                        </div>
                    )}
                </section>
            )}
            {numberNotes.length > 0 ? (
                <PageSection
                    number={classic ? 2 : undefined}
                    title="AHV-Nummern prüfen"
                    description={
                        <p>
                            Diese Nummern wurden nachgetragen oder als falsch
                            gemeldet. Prüfen Sie sie auf der Seite des Kindes.
                        </p>
                    }
                >
                    <ul className="flex flex-col divide-y divide-border">
                        {numberNotes.map((note) => (
                            <li
                                key={note.id}
                                className="flex flex-wrap items-baseline gap-x-3 gap-y-1 py-2 text-sm"
                            >
                                <TextLink
                                    href={`/verwaltung/kinder/${note.id}#ahv-heading`}
                                >
                                    {note.name}
                                </TextLink>
                                <span>{note.class}</span>
                                <span>{NUMBER_NOTES[note.kind].short}</span>
                                {note.at !== null ? (
                                    <span className="text-muted-foreground">
                                        {formatDateTime(note.at)}
                                    </span>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                </PageSection>
            ) : null}
            {canReview && round.reopened ? (
                <Alert variant="info">
                    Nach dem Wiederöffnen gibt es keinen Sammelversand. Links
                    gehen einzeln unter «Klassen und Zugänge» hinaus.
                </Alert>
            ) : null}
            {bulk !== null ? (
                <BulkInvitationsPanel
                    base={base}
                    bulk={bulk}
                    blocked={sendBlocked(round)}
                />
            ) : null}

            <AlertDialog
                open={confirm.open}
                onOpenChange={(open) => (open ? undefined : confirm.close())}
                title="Als geprüft bestätigen?"
                description={`Sie bestätigen, dass Klassen und Lehrpersonen von ${confirm.value?.name ?? ''} geprüft sind. Danach können die Einladungen gesammelt versendet werden.`}
                confirmLabel="Als geprüft bestätigen"
                onConfirm={() =>
                    send(
                        'post',
                        `${base}/gemeinden/${confirm.value?.id}/pruefung`,
                        {
                            confirm: true,
                            seen: confirm.value?.seen ?? '',
                        },
                    ).then(confirm.close)
                }
            />
            <AlertDialog
                open={withdraw.open}
                onOpenChange={(open) => (open ? undefined : withdraw.close())}
                title="Bestätigung zurücknehmen?"
                description={`${withdraw.value?.name ?? ''} gilt danach wieder als nicht geprüft. Bereits versendete Einladungen bleiben gültig.`}
                confirmLabel="Zurücknehmen"
                tone="destructive"
                onConfirm={() =>
                    send(
                        'delete',
                        `${base}/gemeinden/${withdraw.value?.id}/pruefung`,
                    ).then(withdraw.close)
                }
            />
            <AlertDialog
                open={domain.open}
                onOpenChange={(open) => (open ? undefined : domain.close())}
                title={`Domain ${domain.value?.domain ?? ''} freigeben?`}
                description={`Nach der Freigabe gelten Adressen mit dieser Domain für alle Klassenlehrpersonen von ${domain.value?.m.name ?? ''}. Bitte nur freigeben, wenn die Domain zur Schule gehört.`}
                confirmLabel="Domain freigeben"
                onConfirm={async () => {
                    // Bestimmt, wohin Einladungen gehen: frischer zweiter Faktor. Nach der Abfrage bleibt dieses Fenster
                    // offen, die Person löst die Freigabe selbst nochmals aus (AD8)
                    const stepUp = await ensureStepUp();
                    if (stepUp === 'confirmed' || stepUp === 'cancelled') {
                        throw new Error('noch nicht freigegeben');
                    }
                    await send(
                        'post',
                        `${base}/gemeinden/${domain.value?.m.id}/domain`,
                        { domain: domain.value?.domain ?? '' },
                    );
                    domain.close();
                }}
            >
                <p className="text-sm">
                    Bisher freigegeben:{' '}
                    {domain.value?.m.allowed_domains.join(', ')}
                </p>
            </AlertDialog>
            {address.value ? (
                <ClassAccessSheet
                    key={`adresse-${address.key}`}
                    round={round}
                    klass={address.value.klass}
                    teacher={address.value.teacher}
                    initialTab="adresse"
                    canChangeEmail
                    open={address.open}
                    onClose={address.close}
                />
            ) : null}
            {teacher.value ? (
                <AssignTeacherSheet
                    key={`lehrperson-${teacher.key}`}
                    round={round}
                    klass={teacher.value}
                    open={teacher.open}
                    onClose={teacher.close}
                />
            ) : null}
            {students.value ? (
                <AssignStudentsSheet
                    key={`kinder-${students.key}`}
                    klass={students.value.klass}
                    municipality={students.value.m.name}
                    activeLink={
                        withNames
                            ? students.value.klass.teachers.some(
                                  (t) => t.link?.state === 'sent',
                              )
                            : null
                    }
                    open={students.open}
                    onClose={students.close}
                />
            ) : null}
        </AdminLayout>
    );
}
