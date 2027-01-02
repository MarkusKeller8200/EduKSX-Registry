import { Alert, Checkbox } from '@eduksx/ui';
import { useForm } from '@inertiajs/react';
import { EditSheet, SheetError } from '@/components/edit-sheet';
import type { Guardian } from '@/types/parent-info';
import { formatDate } from '@/types/shared';

/**
 * «Ohne Brief anmelden» (#745) für eine Person: Die Klassenlehrperson vergleicht die ganze Adresse mit der genannten, informiert die
 * Person und bestätigt den Wortlaut. Danach gelten Code und Link nicht mehr.
 */
export function LoginWithoutLetter({
    guardian,
    statement,
    onClose,
}: {
    guardian: Guardian;
    statement: string;
    onClose: () => void;
}) {
    const form = useForm({
        mode: 'mail',
        statement: false,
        knows_reset: guardian.login_reset_on !== null,
    });

    return (
        <EditSheet
            open
            onClose={onClose}
            title="Ohne Brief anmelden"
            description={guardian.name}
            changed={form.data.statement}
            loading={form.processing}
            onSave={() =>
                form.post(`/uebertritt/eltern/${guardian.id}/anmeldung`, {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            {guardian.login_reset_on ? (
                <Alert variant="warning">
                    {`Die Verwaltung hat diese Person am ${formatDate(guardian.login_reset_on)} auf Brief zurückgestellt. Bitte klären Sie das zuerst mit ihr.`}
                </Alert>
            ) : null}
            <div>
                <p className="text-sm text-muted-foreground">
                    Bestätigte E-Mail-Adresse
                </p>
                <p className="font-semibold wrap-anywhere">
                    {guardian.without_letter_email}
                </p>
            </div>
            <div className="flex flex-col gap-2">
                <p className="font-semibold">Das sagen Sie der Person</p>
                <ul className="list-disc pl-5">
                    <li>
                        Sie meldet sich mit dem Link und einem Code an, den sie
                        auf der Seite per E-Mail anfordert.
                    </li>
                    <li>Das ist freiwillig, ein Brief bleibt möglich.</li>
                    <li>
                        Wer ihr Postfach lesen kann, kann sich anmelden und
                        sieht alles, auch die Zuteilung und die Gesuche.
                    </li>
                    <li>
                        Was sie sendet, gilt erst, wenn die Schule es mit ihr
                        persönlich oder am Telefon bestätigt hat. Sofort gelten
                        ein Nein zu Aufnahmen, das Beenden der Freigabe ihrer
                        Kontaktangaben sowie Buchen, Umbuchen und Absagen des
                        Gesprächs. Eine Buchung hebt einen Verzicht auf.
                    </li>
                    <li>
                        Adresse, Telefon, E-Mail und Notfallkontakte ändert sie
                        direkt bei der Schule.
                    </li>
                    <li>
                        Nach 90 Tagen bestätigen Sie die Anmeldung neu. Auf
                        Brief umstellen geht jederzeit und ohne Nachteil.
                    </li>
                </ul>
            </div>
            <Checkbox
                label={statement}
                checked={form.data.statement}
                error={form.errors.statement}
                onChange={(e) => form.setData('statement', e.target.checked)}
            />
            <SheetError errors={form.errors} fields={['statement']} />
            <p className="text-sm text-muted-foreground">
                Danach gelten der bisherige Brief und der Link nicht mehr. Bitte
                senden Sie den Link neu.
            </p>
        </EditSheet>
    );
}
