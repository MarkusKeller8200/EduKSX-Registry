import { useForm, usePage } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import { PageSection } from '@/components/page-layout';
import type { SharedProps } from '@/types/shared';

/** Auskunft nach § 20 IDG zum Konto (#486): Geschäftsnummer des Gesuchs angeben, danach folgt die Seite zum Ausdrucken. */
export default function AccountDisclosureSection({ base }: { base: string }) {
    const { errors } = usePage<
        SharedProps & { errors: Record<string, string> }
    >().props;
    const form = useForm({ disclosure_reference: '' });

    return (
        <PageSection
            id="auskunft-konto"
            title="Auskunft zum Konto"
            columns={1}
            description="Verlangt die Person Auskunft, zeigt die nächste Seite alle Angaben, die zu ihrem Konto gespeichert sind, zum Ausdrucken. Das geht auch bei einem gesperrten Konto."
        >
            <form
                className="flex max-w-xl flex-col gap-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(`${base}/auskunft`);
                }}
            >
                <Field
                    label="Geschäftsnummer des Gesuchs"
                    error={
                        form.errors.disclosure_reference ??
                        errors.disclosure_reference
                    }
                    hint="Keine Namen. Die Nummer steht im Sicherheitsprotokoll."
                    required
                >
                    <Input
                        value={form.data.disclosure_reference}
                        maxLength={50}
                        onChange={(e) =>
                            form.setData('disclosure_reference', e.target.value)
                        }
                    />
                </Field>
                <div>
                    <Button
                        type="submit"
                        variant="outline"
                        loading={form.processing}
                    >
                        Auskunft anzeigen
                    </Button>
                </div>
            </form>
        </PageSection>
    );
}
