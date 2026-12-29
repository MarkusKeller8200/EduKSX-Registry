import { router, useForm } from '@inertiajs/react';
import {
    Alert,
    AlertDialog,
    Button,
    Dialog,
    Field,
    Input,
    NativeSelect,
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableEmpty,
    TableHead,
    TableHeader,
    TableRow,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { UserCog } from '@eduksx/ui/lucide';
import { useState } from 'react';
import { ContactLink } from '@/components/contact-link';
import { IconCard } from '@/components/icon-card';
import { PageSection, TablePanel } from '@/components/page-layout';
import { SaveButton } from '@/components/save-button';
import { hasChanges } from '@/lib/form-changes';

export type SchoolHead = {
    id: string;
    school_id: string;
    given_name: string;
    family_name: string;
    email: string;
    lock_version: number;
};

const EMPTY = {
    school_id: '',
    given_name: '',
    family_name: '',
    email: '',
    lock_version: 0 as number,
};

const values = (head: SchoolHead) => ({
    school_id: head.school_id,
    given_name: head.given_name,
    family_name: head.family_name,
    email: head.email,
    lock_version: head.lock_version,
});

/**
 * Schulleitungen je Schulhaus auf «Schulhäuser und Klassen» der Primar-Verwaltung: Kontakt für Einladungen zu den Gesprächen, ohne
 * Konto. Fehlt sie, sagt die Zeile des Schulhauses das und bietet das Erfassen an.
 */
export default function PrimarySchoolHeads({
    number,
    base,
    schools,
    heads,
    domains,
    editable,
}: {
    number: number;
    base: string;
    schools: { id: string; name: string }[];
    heads: SchoolHead[];
    domains: string[];
    editable: boolean;
}) {
    const [editing, setEditing] = useState<SchoolHead | 'new' | null>(null);
    const [deleting, setDeleting] = useState<SchoolHead | null>(null);
    const form = useForm({ ...EMPTY });
    const classic = useStil() === 'klassisch';
    const errors = form.errors as Record<string, string | undefined>;
    // je Schulhaus mindestens eine Zeile, auch ohne Schulleitung
    const rows: {
        school: { id: string; name: string };
        head: SchoolHead | null;
    }[] = schools.flatMap((school) => {
        const own: (SchoolHead | null)[] = heads.filter(
            (h) => h.school_id === school.id,
        );

        return (own.length === 0 ? [null] : own).map((head) => ({
            school,
            head,
        }));
    });

    const open = (head: SchoolHead | 'new', schoolId = '') => {
        form.clearErrors();
        form.setData(
            head === 'new' ? { ...EMPTY, school_id: schoolId } : values(head),
        );
        setEditing(head);
    };
    const save = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        };
        if (editing === 'new') {
            form.post(`${base}/schulleitungen`, options);
        } else if (editing !== null) {
            form.put(`${base}/schulleitungen/${editing.id}`, options);
        }
    };

    const note =
        'Die Sekundarschule lädt die Schulleitung ein, wenn ein zweites Gespräch nötig wird. Sie erhält dadurch kein Konto. Senden Sie keine Angaben zu Lernenden per E-Mail.';
    const table = (
        <Table scrollLabel="Schulleitungen je Schulhaus">
            <TableCaption className={classic ? undefined : 'sr-only'}>
                Schulleitungen je Schulhaus in dieser Einschulung
            </TableCaption>
            <TableHeader>
                <TableRow>
                    <TableHead>Schulhaus</TableHead>
                    <TableHead>Schulleitung</TableHead>
                    <TableHead>E-Mail</TableHead>
                    {editable ? <TableHead>Aktionen</TableHead> : null}
                </TableRow>
            </TableHeader>
            <TableBody>
                {rows.length === 0 ? (
                    <TableEmpty colSpan={editable ? 4 : 3}>
                        Noch keine Schulhäuser erfasst.
                    </TableEmpty>
                ) : (
                    rows.map(({ school, head }) => (
                        <TableRow key={head?.id ?? school.id}>
                            <TableCell>{school.name}</TableCell>
                            <TableCell>
                                {head !== null
                                    ? `${head.given_name} ${head.family_name}`
                                    : 'noch nicht erfasst'}
                            </TableCell>
                            <TableCell>
                                {head ? (
                                    <ContactLink
                                        kind="mail"
                                        value={head.email}
                                    />
                                ) : (
                                    '–'
                                )}
                            </TableCell>
                            {editable ? (
                                <TableCell>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            variant="outline"
                                            onClick={() =>
                                                open('new', school.id)
                                            }
                                            aria-label={`Schulleitung erfassen: ${school.name}`}
                                        >
                                            Erfassen …
                                        </Button>
                                        {head !== null ? (
                                            <>
                                                <Button
                                                    variant="outline"
                                                    onClick={() => open(head)}
                                                    aria-label={`${head.given_name} ${head.family_name} bearbeiten`}
                                                >
                                                    Bearbeiten …
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    onClick={() =>
                                                        setDeleting(head)
                                                    }
                                                    aria-label={`${head.given_name} ${head.family_name} löschen`}
                                                >
                                                    Löschen …
                                                </Button>
                                            </>
                                        ) : null}
                                    </div>
                                </TableCell>
                            ) : null}
                        </TableRow>
                    ))
                )}
            </TableBody>
        </Table>
    );

    return (
        <>
            {classic ? (
                <PageSection
                    id="schulleitungen"
                    number={number}
                    title="Schulleitungen"
                    panel={false}
                    description={<p>{note}</p>}
                >
                    <TablePanel>{table}</TablePanel>
                </PageSection>
            ) : (
                <div id="schulleitungen" className="scroll-mt-20">
                    <IconCard icon={UserCog} tone="teal" title="Schulleitungen">
                        {table}
                        <Alert variant="info">{note}</Alert>
                    </IconCard>
                </div>
            )}

            <Dialog
                open={editing !== null}
                onOpenChange={(o) => (o ? null : setEditing(null))}
                title={
                    editing === 'new'
                        ? 'Schulleitung erfassen'
                        : 'Schulleitung bearbeiten'
                }
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setEditing(null)}
                        >
                            Abbrechen
                        </Button>
                        <SaveButton
                            changed={
                                editing !== null &&
                                hasChanges(
                                    form.data,
                                    editing === 'new'
                                        ? {
                                              ...EMPTY,
                                              school_id: form.data.school_id,
                                          }
                                        : values(editing),
                                )
                            }
                            loading={form.processing}
                            onClick={save}
                        >
                            Speichern
                        </SaveButton>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {(errors.delivery ?? errors.school) !== undefined ? (
                        <Alert variant="destructive">
                            {errors.delivery ?? errors.school}
                        </Alert>
                    ) : null}
                    <Field label="Schulhaus" error={errors.school_id} required>
                        <NativeSelect
                            value={form.data.school_id}
                            onChange={(e) =>
                                form.setData('school_id', e.target.value)
                            }
                        >
                            {schools.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Vorname" error={errors.given_name} required>
                        <Input
                            maxLength={100}
                            value={form.data.given_name}
                            onChange={(e) =>
                                form.setData('given_name', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Name" error={errors.family_name} required>
                        <Input
                            maxLength={100}
                            value={form.data.family_name}
                            onChange={(e) =>
                                form.setData('family_name', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="E-Mail"
                        hint={
                            domains.length > 0
                                ? `Dienstliche Adresse (${domains.join(', ')}).`
                                : 'Dienstliche Adresse.'
                        }
                        error={errors.email}
                        required
                    >
                        <Input
                            type="email"
                            maxLength={254}
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                        />
                    </Field>
                </div>
            </Dialog>

            <AlertDialog
                open={deleting !== null}
                onOpenChange={(o) => (o ? null : setDeleting(null))}
                title="Schulleitung löschen?"
                description={`${deleting?.given_name ?? ''} ${deleting?.family_name ?? ''} wird gelöscht.`}
                confirmLabel="Löschen"
                tone="destructive"
                onConfirm={() => {
                    if (deleting !== null) {
                        router.delete(`${base}/schulleitungen/${deleting.id}`, {
                            preserveScroll: true,
                            onFinish: () => setDeleting(null),
                        });
                    }
                }}
            />
        </>
    );
}
