import { useForm } from '@inertiajs/react';
import { Badge, Button, Card, Field, Input, Switch } from '@eduksx/ui';
import { useId, useState } from 'react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import { ParentDatesList } from '@/components/parent-dates-list';
import { TextLink } from '@/components/text-link';
import { isAccessible } from '@/components/planning-settings';
import type { PlanningRound } from '@/types/planning-round';
import { formatDate } from '@/types/shared';

/** Terminplan: welche Termine auf der öffentlichen Seite für Eltern stehen, mit Freigabe (#724, U106). */
export function ParentDatesCard({
    round,
    editable,
}: {
    round: PlanningRound;
    editable: boolean;
}) {
    const headingId = useId();
    const [open, setOpen] = useState(false);
    const { place, published_on: publishedOn, dates } = round.parent_dates;
    /** geladener Stand, neu bei jedem Öffnen */
    const stored = () => ({
        info_event_place: place ?? '',
        published: publishedOn !== null,
        lock_version: round.lock_version,
    });
    const form = useForm(stored());
    const visible =
        publishedOn !== null &&
        isAccessible(round) &&
        !round.reopened &&
        dates.length > 0;

    return (
        <Card
            role="region"
            aria-labelledby={headingId}
            className="flex flex-col gap-4 p-4 sm:p-5"
        >
            <div className="flex flex-wrap items-center gap-3">
                <h2 id={headingId} className="text-lg font-semibold">
                    Termine für die Eltern
                </h2>
                <Badge variant={visible ? 'success' : 'outline'}>
                    {visible
                        ? 'Öffentlich'
                        : publishedOn !== null
                          ? 'Freigegeben, nicht sichtbar'
                          : 'Nicht öffentlich'}
                </Badge>
                {editable ? (
                    <Button
                        variant="outline"
                        className="ml-auto"
                        onClick={() => {
                            form.setDefaults(stored());
                            form.setData(stored());
                            form.clearErrors();
                            setOpen(true);
                        }}
                    >
                        Bearbeiten und freigeben
                    </Button>
                ) : null}
            </div>
            <p className="text-sm text-muted-foreground">
                {publishedOn !== null
                    ? `Freigegeben am ${formatDate(publishedOn)}. Änderungen am Terminplan erscheinen sofort. Die Seite zeigt die Termine nur, solange die Einschulung eröffnet ist: `
                    : 'Nach der Freigabe stehen diese Termine auf der Seite, die alle Eltern ohne Anmeldung öffnen können: '}
                <TextLink href="/info/eltern">
                    Informationen für Eltern
                </TextLink>
            </p>
            <p className="text-sm text-muted-foreground">
                Im Elternzugang sehen angemeldete Eltern die Termine samt Zeit
                und Ort immer.
            </p>
            {dates.length > 0 ? (
                <ParentDatesList dates={dates} />
            ) : (
                <p className="text-sm">
                    Noch kein Termin für Eltern im Terminplan erfasst.
                </p>
            )}
            <EditSheet
                open={open}
                onClose={() => setOpen(false)}
                title="Termine für die Eltern"
                description="Die Daten selbst ändern Sie im Terminplan."
                changed={form.isDirty}
                loading={form.processing}
                onSave={() =>
                    form.put(
                        `/verwaltung/einschulungen/${round.id}/terminplan/eltern`,
                        {
                            preserveScroll: true,
                            onSuccess: () => setOpen(false),
                        },
                    )
                }
            >
                <SheetError
                    errors={form.errors}
                    fields={['info_event_place']}
                />
                <Field
                    label="Zeit und Ort der Infoveranstaltung"
                    hint="Zum Beispiel «19.00 Uhr, Aula Schulhaus Muster». Öffentlich, darum keine Namen von Personen."
                    error={form.errors.info_event_place}
                >
                    <Input
                        maxLength={200}
                        value={form.data.info_event_place}
                        onChange={(e) =>
                            form.setData('info_event_place', e.target.value)
                        }
                    />
                </Field>
                <Switch
                    label="Auf der öffentlichen Seite für Eltern zeigen"
                    checked={form.data.published}
                    onCheckedChange={(on) => form.setData('published', on)}
                />
            </EditSheet>
        </Card>
    );
}
