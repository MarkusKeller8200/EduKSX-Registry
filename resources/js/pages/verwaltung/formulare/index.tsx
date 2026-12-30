import { Head, Link } from '@inertiajs/react';
import { Alert, Card, TableCell, TableRow, buttonClasses } from '@eduksx/ui';
import { ButtonRow, useStil } from '@eduksx/ui/experimental';
import { Download, Eye, Pencil } from '@eduksx/ui/lucide';
import { ACTIONS_WIDTH, ClassicTable } from '@/components/classic-table';
import { FormPaper, usePdf } from '@/components/form-paper';
import {
    FormStatus,
    type FormSummary,
    backgroundUrl,
    blankUrl,
    formNote,
    previewUrl,
} from '@/components/form-parts';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import { PictureHero } from '@/components/picture-hero';
import AdminLayout from '@/layouts/admin-layout';
import { BUTTON_COLUMNS } from '@/lib/button-columns';

/**
 * Übertritt › Übertrittsformulare (#933, U146): die Formulare, die Registry je Kind ausfüllt, mit Stand, Vorschau und leerem Blatt.
 */
export default function Forms({
    forms,
    can_edit: canEdit,
    school_year: schoolYear,
}: {
    forms: FormSummary[];
    can_edit: boolean;
    school_year: string | null;
}) {
    const classic = useStil() === 'klassisch';

    return (
        <AdminLayout>
            <Head title="Übertrittsformulare" />
            <PictureHero
                {...(schoolYear === null
                    ? {}
                    : { eyebrow: `Einschulung ${schoolYear}` })}
                title="Übertrittsformulare"
                page="transition_forms"
            />
            <Alert variant="info">
                Registry füllt diese Formulare für jedes Kind aus. Eine neue
                Fassung gilt erst nach der Freigabe. Bereits gedruckte oder
                unterschriebene Formulare behalten ihre Fassung.
                {canEdit
                    ? null
                    : ' Formulare hochladen und ändern kann die Administration.'}
            </Alert>
            {classic ? (
                <ClassicTable
                    title="Formulare"
                    empty="Keine Formulare."
                    columns={[
                        { label: 'Seite 1', width: 'w-28' },
                        { label: 'Formular' },
                        { label: 'Status' },
                        { label: 'Aktionen', width: ACTIONS_WIDTH[3] },
                    ]}
                >
                    {forms.map((form) => (
                        <TableRow key={form.slug}>
                            <TableCell>
                                <Thumbnail form={form} small />
                            </TableCell>
                            <TableCell>
                                <span className="font-medium">
                                    {form.title}
                                </span>
                                <span className="block text-sm text-muted-foreground">
                                    {form.text}
                                </span>
                            </TableCell>
                            <TableCell>
                                <span className="flex flex-col items-start gap-1">
                                    <FormStatus
                                        version={form.version}
                                        draft={form.draft !== null}
                                    />
                                    <span className="text-sm text-muted-foreground">
                                        {formNote(form)}
                                        {form.news ? (
                                            <span className="block font-medium text-foreground">
                                                Neues Standardformular verfügbar
                                            </span>
                                        ) : null}
                                    </span>
                                </span>
                            </TableCell>
                            <TableCell>
                                <ButtonRow
                                    stack={false}
                                    className={BUTTON_COLUMNS[3]}
                                >
                                    <FormActions
                                        form={form}
                                        canEdit={canEdit}
                                    />
                                </ButtonRow>
                            </TableCell>
                        </TableRow>
                    ))}
                </ClassicTable>
            ) : (
                <ul className="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                    {forms.map((form) => (
                        <li key={form.slug}>
                            <Card className="flex h-full flex-col gap-0! overflow-hidden p-0! py-0!">
                                <Thumbnail form={form} />
                                <div className="flex flex-1 flex-col gap-3 p-5">
                                    <div>
                                        <h2 className="font-title text-xl font-bold hyphens-auto">
                                            {form.title}
                                        </h2>
                                        <p className="min-h-10 text-sm text-muted-foreground">
                                            {form.text}
                                        </p>
                                    </div>
                                    <div className="flex flex-col items-start gap-1">
                                        <FormStatus
                                            version={form.version}
                                            draft={form.draft !== null}
                                        />
                                        <span className="text-sm text-muted-foreground">
                                            {formNote(form)}
                                            {form.news ? (
                                                <span className="block font-medium text-foreground">
                                                    Neues Standardformular
                                                    verfügbar
                                                </span>
                                            ) : null}
                                        </span>
                                    </div>
                                    <div className="mt-auto grid grid-cols-2 gap-2 pt-2 *:w-full *:px-2 *:first:col-span-2">
                                        <FormActions
                                            form={form}
                                            canEdit={canEdit}
                                            primary
                                        />
                                    </div>
                                </div>
                            </Card>
                        </li>
                    ))}
                </ul>
            )}
        </AdminLayout>
    );
}

/** Obere Hälfte der ersten Seite, `small` für die Tabelle: ganze Seite */
function Thumbnail({
    form,
    small = false,
}: {
    form: FormSummary;
    small?: boolean;
}) {
    const pdf = usePdf(backgroundUrl(form.slug, form.version));

    return (
        <div
            className={
                small
                    ? 'w-20 border border-border'
                    : 'h-64 overflow-hidden border-b border-border bg-muted px-8 pt-6'
            }
        >
            <FormPaper
                pdf={pdf}
                page={1}
                label={`Erste Seite: ${form.title}`}
            />
        </div>
    );
}

function FormActions({
    form,
    canEdit,
    primary = false,
}: {
    form: FormSummary;
    canEdit: boolean;
    primary?: boolean;
}) {
    const Icon = canEdit ? Pencil : Eye;

    return (
        <>
            <Link
                href={`/verwaltung/formulare/${form.slug}`}
                className={buttonClasses(primary ? {} : { variant: 'outline' })}
            >
                <Icon className="size-4" aria-hidden />
                {canEdit ? 'Bearbeiten' : 'Ansehen'}
                <span className="sr-only">: {form.title}</span>
            </Link>
            <PdfPreviewLink
                href={previewUrl(form.slug, 'aktuell')}
                subject={form.title}
            />
            <a
                href={blankUrl(form.slug)}
                className={buttonClasses({ variant: 'outline' })}
            >
                <Download className="size-4" aria-hidden />
                Leer
                <span className="sr-only">
                    {' '}
                    herunterladen: {form.title} (PDF)
                </span>
            </a>
        </>
    );
}
