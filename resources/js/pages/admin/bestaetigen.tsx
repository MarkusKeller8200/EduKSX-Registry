import { Head, useForm } from '@inertiajs/react';
import { Button, Field, Input } from '@eduksx/ui';
import type { FormEvent } from 'react';
import AdministrationLayout from '@/layouts/administration-layout';

/** Frische Bestätigung mit dem zweiten Faktor vor heiklen Aktionen (Auflage 85). */
export default function StepUp() {
    const form = useForm({ code: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/admin/bestaetigen', { onFinish: () => form.reset('code') });
    };

    return (
        <AdministrationLayout>
            <Head title="Mit zweitem Faktor bestätigen" />
            <h1 className="text-2xl font-semibold tracking-tight">
                Mit zweitem Faktor bestätigen
            </h1>
            <p>
                Diese Aktion verlangt eine frische Bestätigung. Geben Sie den
                aktuellen Code aus Ihrer Authenticator-App ein; danach führen
                Sie die Aktion nochmals aus.
            </p>
            <form
                onSubmit={submit}
                className="flex max-w-sm flex-col gap-4"
                noValidate
            >
                <Field label="Code" error={form.errors.code} required>
                    <Input
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        autoFocus
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                    />
                </Field>
                <div>
                    <Button type="submit" loading={form.processing}>
                        Bestätigen
                    </Button>
                </div>
            </form>
        </AdministrationLayout>
    );
}
