import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Badge,
    Button,
    Dialog,
    Field,
    Input,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useState } from 'react';
import {
    PageBand,
    PageSection,
    SectionNote,
    TablePanel,
} from '@/components/page-layout';
import AdminLayout from '@/layouts/admin-layout';
import { SaveButton } from '@/components/save-button';

type Teacher = {
    id: string;
    name: string;
    email: string;
    phone: string | null;
    availability: string | null;
    lock_version: number;
};

/** Erfassen bzw. ändern (mit `teacher`): Name und dienstliche Adresse (#216), Telefon und Erreichbarkeit (#222). */
function TeacherDialog({
    roundId,
    teacher,
    open,
    allowedDomains,
    onClose,
}: {
    roundId: string;
    teacher: Teacher | null;
    open: boolean;
    allowedDomains: string[];
    onClose: () => void;
}) {
    const form = useForm<{
        name: string;
        email: string;
        phone: string;
        availability: string;
        lock_version?: number;
    }>(
        teacher
            ? {
                  name: teacher.name,
                  email: teacher.email,
                  phone: teacher.phone ?? '',
                  availability: teacher.availability ?? '',
                  lock_version: teacher.lock_version,
              }
            : { name: '', email: '', phone: '', availability: '' },
    );
    const errors = form.errors as Record<string, string | undefined>;
    const submit = () => {
        const options = { onSuccess: onClose, preserveScroll: true };
        if (teacher) {
            form.put(`/verwaltung/ze2-lehrpersonen/${teacher.id}`, options);
        } else {
            form.post(
                `/verwaltung/einschulungen/${roundId}/ze2-lehrpersonen`,
                options,
            );
        }
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => (value ? null : onClose())}
            title={teacher ? 'Lehrperson ändern' : 'Lehrperson erfassen'}
            description="Name und dienstliche E-Mail-Adresse, optional dienstliches Telefon und Erreichbarkeit. Die Lehrperson erhält beim Erfassen keine Mail."
            footer={
                <>
                    <Button variant="outline" onClick={onClose}>
                        Abbrechen
                    </Button>
                    <SaveButton
                        changed={form.isDirty}
                        loading={form.processing}
                        onClick={submit}
                    >
                        Speichern
                    </SaveButton>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                {errors.teacher || errors.lock_version ? (
                    <Alert variant="destructive" announce>
                        {errors.teacher ?? errors.lock_version}
                    </Alert>
                ) : null}
                <Field label="Name" error={form.errors.name} required>
                    <Input
                        maxLength={200}
                        autoComplete="off"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field
                    label="E-Mail-Adresse"
                    hint={
                        allowedDomains.length > 0
                            ? `Nur Adressen der Schule (${allowedDomains.join(', ')}).`
                            : 'Nur Adressen der Schule.'
                    }
                    error={form.errors.email}
                    required
                >
                    <Input
                        type="email"
                        maxLength={254}
                        autoComplete="off"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                </Field>
                <Field
                    label="Telefon (optional)"
                    hint="Dienstliche Nummer, z. B. des Lehrerzimmers. Höchstens 40 Zeichen."
                    error={errors.phone}
                >
                    <Input
                        type="tel"
                        maxLength={40}
                        autoComplete="off"
                        value={form.data.phone}
                        onChange={(e) => form.setData('phone', e.target.value)}
                    />
                </Field>
                <Field
                    label="Erreichbarkeit (optional)"
                    hint="Nur Tage und Zeiten, z. B. «Mo und Do ab 15 Uhr». Keine Gründe für Abwesenheiten, keine privaten Angaben. Höchstens 200 Zeichen."
                    error={errors.availability}
                >
                    <Input
                        maxLength={200}
                        autoComplete="off"
                        value={form.data.availability}
                        onChange={(e) =>
                            form.setData('availability', e.target.value)
                        }
                    />
                </Field>
            </div>
        </Dialog>
    );
}

/**
 * Lehrpersonen der Sekundarschule für Zweitgespräche (#216, U52): meldet die Schulleitung je Einschulung; die
 * ZE2-Planung wählt daraus. Recht second_talk_teachers.write (Server). Abgeschlossene Einschulung: nur lesen.
 */
export default function SecondTalkTeachers({
    round,
    teachers,
    allowed_domains: allowedDomains,
}: {
    round: { id: string; name: string; status: string };
    teachers: Teacher[];
    allowed_domains: string[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const closed = round.status === 'closed';
    const [editing, setEditing] = useState<Teacher | 'new' | null>(null);
    const [removing, setRemoving] = useState<Teacher | null>(null);

    return (
        <AdminLayout>
            <Head title={`Lehrpersonen für Zweitgespräche – ${round.name}`} />
            <PageBand
                title="Lehrpersonen für Zweitgespräche"
                back={{
                    href: `/verwaltung/einschulungen/${round.id}`,
                    label: round.name,
                }}
                badges={
                    <Badge variant="outline">
                        {teachers.length === 1
                            ? '1 gemeldet'
                            : `${teachers.length} gemeldet`}
                    </Badge>
                }
                actions={
                    !closed ? (
                        <Button onClick={() => setEditing('new')}>
                            Lehrperson erfassen
                        </Button>
                    ) : null
                }
            />
            {closed ? (
                <Alert variant="info">
                    Die Einschulung ist abgeschlossen. Die Liste ist nur noch
                    lesbar.
                </Alert>
            ) : null}
            {errors.teacher ? (
                <Alert variant="destructive" announce>
                    {errors.teacher}
                </Alert>
            ) : null}
            <PageSection
                title="Gemeldete Lehrpersonen"
                panel={false}
                description={
                    <>
                        <p>
                            Melden Sie hier die Lehrpersonen der Sekundarschule,
                            die für Gespräche ohne Einigung zur Verfügung
                            stehen. Die Planung der Zweitgespräche wählt aus
                            dieser Liste.
                        </p>
                        <SectionNote>
                            Keine Lehrperson melden, die nach den Sommerferien
                            eine 1. Klasse übernimmt: Wer am Zweitgespräch
                            teilnimmt, unterrichtet das Kind später nicht.
                        </SectionNote>
                    </>
                }
            >
                <TablePanel>
                    <Table scrollLabel="Lehrpersonen für Zweitgespräche">
                        <TableCaption>
                            Lehrpersonen der Sekundarschule für Zweitgespräche
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Name</TableHead>
                                <TableHead>E-Mail-Adresse</TableHead>
                                <TableHead>Telefon</TableHead>
                                <TableHead>Erreichbarkeit</TableHead>
                                <TableHead>Aktion</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {teachers.length === 0 ? (
                                <TableEmpty colSpan={5}>
                                    Noch keine Lehrperson gemeldet.
                                </TableEmpty>
                            ) : (
                                teachers.map((teacher) => (
                                    <TableRow key={teacher.id}>
                                        <TableCell>{teacher.name}</TableCell>
                                        <TableCell>{teacher.email}</TableCell>
                                        <TableCell className="whitespace-nowrap">
                                            {teacher.phone ?? '–'}
                                        </TableCell>
                                        <TableCell>
                                            {teacher.availability ?? '–'}
                                        </TableCell>
                                        <TableCell>
                                            {!closed ? (
                                                <div className="flex flex-wrap gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        aria-label={`${teacher.name} ändern`}
                                                        onClick={() =>
                                                            setEditing(teacher)
                                                        }
                                                    >
                                                        Ändern
                                                    </Button>
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        aria-label={`${teacher.name} entfernen`}
                                                        onClick={() =>
                                                            setRemoving(teacher)
                                                        }
                                                    >
                                                        Entfernen
                                                    </Button>
                                                </div>
                                            ) : null}
                                        </TableCell>
                                    </TableRow>
                                ))
                            )}
                        </TableBody>
                    </Table>
                </TablePanel>
            </PageSection>
            <TeacherDialog
                key={
                    editing === null
                        ? 'none'
                        : editing === 'new'
                          ? 'new'
                          : editing.id
                }
                roundId={round.id}
                teacher={editing !== null && editing !== 'new' ? editing : null}
                open={editing !== null}
                allowedDomains={allowedDomains}
                onClose={() => setEditing(null)}
            />
            <AlertDialog
                open={removing !== null}
                onOpenChange={(open) => (open ? null : setRemoving(null))}
                title="Lehrperson entfernen?"
                description={`${removing?.name ?? ''} steht danach nicht mehr zur Auswahl. Bereits geplante Gespräche bleiben unverändert.`}
                confirmLabel="Entfernen"
                onConfirm={() => {
                    if (removing) {
                        router.delete(
                            `/verwaltung/ze2-lehrpersonen/${removing.id}`,
                            {
                                data: { lock_version: removing.lock_version },
                                preserveScroll: true,
                            },
                        );
                    }
                    setRemoving(null);
                }}
            />
        </AdminLayout>
    );
}
