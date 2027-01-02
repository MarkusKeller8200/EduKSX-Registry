import { Head, router, useForm } from '@inertiajs/react';
import {
    Alert,
    Badge,
    Button,
    buttonClasses,
    Checkbox,
    Field,
    Input,
    NativeSelect,
    Textarea,
} from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import DemoHint from '@/components/demo-hint';
import { menuSteps, PageStepNav } from '@/components/form-menu';
import {
    SupplementDelete,
    SupplementLocked,
    SupplementOthers,
    useSupplementPhase,
} from '@/components/guest-supplement';
import type { GuestSupplement } from '@/components/guest-supplement';
import { PageSection, SectionNote } from '@/components/page-layout';
import { PictureBand } from '@/components/picture-band';
import TransitionLayout from '@/layouts/transition-layout';
import { SaveButton } from '@/components/save-button';
import { SaveConflict, showSaveConflict } from '@/components/save-conflict';
import { StickyActions } from '@/components/sticky-actions';
import { afterOwnSave } from '@/lib/after-save';
import { stepHash } from '@/lib/form-steps';
import type { FormProgress } from '@/lib/form-steps';
import { useLeaveGuard } from '@/hooks/use-leave-guard';

type Option = { value: string; label: string };

type Measure = {
    measure_type: string;
    detail: string;
    started_in: string;
    provider_name: string;
    recommendation: string;
};

type Values = {
    disadvantage_compensation: boolean;
    disadvantage_compensation_note: string;
    special_attention: boolean;
    special_attention_note: string;
    special_needs_teacher_signed_on: string;
    parents_confirmed_completeness_on: string;
    records_access_status: string;
    records_access_acknowledged_on: string;
};

type Props = {
    student: { id: string; name: string; class: string };
    /** Menü «Zuteilung» (#919): dieselben Schritte wie im Formular */
    progress: FormProgress;
    second_talk: boolean;
    measures: Measure[];
    values: Values;
    completed: boolean;
    /** Stand beim Laden, gemeinsam mit der Vorderseite (#26). */
    lock_version: number;
    types: Option[];
    recommendations: Option[];
    recordsAccess: Option[];
    /** Zugang ohne Konto mit Code der Sekundarschule (#1044) */
    guest?: GuestSupplement;
};

const EMPTY: Measure = {
    measure_type: '',
    detail: '',
    started_in: '',
    provider_name: '',
    recommendation: '',
};

/**
 * Rückseite «Sonderpädagogische Massnahmen» (U14, K4): besonders geschützt, nur mit frischem Code; «Einsicht in
 * Abklärungsakten» ist eine Kenntnisnahme auf Papier, keine Einwilligung, keine Uploads. Seitentitel ohne Namen.
 */
export default function TransitionSpecialNeeds(props: Props) {
    const classic = useStil() === 'klassisch';
    const form = useForm<
        Values & {
            lock_version: number;
            measures: Measure[];
            complete: boolean;
        }
    >({
        // Stand zu diesen Eingaben, folgt nur dem eigenen Speichern (#604)
        lock_version: props.lock_version,
        ...props.values,
        measures: props.measures,
        complete: props.completed,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const leaveGuard = useLeaveGuard(
        form.isDirty,
        'Ihre Eingaben in dieser Beilage sind noch nicht gespeichert.',
    );

    const setMeasure = (index: number, key: keyof Measure, value: string) =>
        form.setData(
            'measures',
            form.data.measures.map((m, i) =>
                i === index ? { ...m, [key]: value } : m,
            ),
        );

    const save = (complete: boolean) => {
        form.transform((data) => ({
            ...data,
            complete,
        }));
        form.put(`/uebertritt/kinder/${props.student.id}/rueckseite`, {
            preserveScroll: true,
            onSuccess: afterOwnSave(form),
            onError: ({ lock_version: conflict }) => {
                if (conflict !== undefined) {
                    showSaveConflict();
                }
            },
        });
    };

    const base = `/uebertritt/kinder/${props.student.id}`;
    const phase = useSupplementPhase(
        props.guest,
        form.isDirty,
        `${base}/rueckseite/code`,
    );
    const expired = phase === 'over';
    // nach dem Ablauf auch kein «ausgefüllt» mehr (2790)
    const completed = props.completed && !expired;
    const menu = menuSteps(props.second_talk, true, {
        ...props.progress,
        sonderpaedagogik: completed,
    });

    return (
        <TransitionLayout
            form={{
                studentId: props.student.id,
                name: props.student.name,
                className: props.student.class,
                steps: menu,
                current: 'sonderpaedagogik',
            }}
        >
            <Head title="Beilage «Fördermassnahmen» – Übertritt" />
            <PictureBand
                page="teacher_measures"
                eyebrow={props.student.name}
                title={
                    classic
                        ? `Sonderpädagogische Massnahmen – ${props.student.name}`
                        : 'Beilage «Fördermassnahmen»'
                }
                back={{
                    href: `/uebertritt/kinder/${props.student.id}${stepHash('sonderpaedagogik')}`,
                    label: 'Zurück zum Formular',
                }}
                badges={
                    completed ? (
                        <Badge variant="success">ausgefüllt</Badge>
                    ) : undefined
                }
            />
            <DemoHint />
            <SaveConflict message={errors.lock_version} />
            <PageStepNav
                steps={menu}
                current="sonderpaedagogik"
                href={(id) => base + stepHash(id)}
                onSelect={(id) => {
                    if (id !== 'sonderpaedagogik') {
                        router.visit(base + stepHash(id));
                    }
                }}
            />
            {expired ? (
                <SupplementLocked url={`${base}/rueckseite/code`} />
            ) : (
                <>
                    {phase === 'ending' ? (
                        <Alert variant="warning">
                            Der Code gilt noch höchstens 2 Minuten. Bitte
                            speichern Sie jetzt.
                        </Alert>
                    ) : null}
                    {completed ? (
                        <Alert variant="success">
                            Die Beilage «Fördermassnahmen» ist ausgefüllt.
                        </Alert>
                    ) : null}

                    <PageSection
                        number={1}
                        title="Massnahmen"
                        description={
                            <SectionNote>
                                Ist-Zustand in der 6. Klasse. Vertraulich: Die
                                Sekundarschule sieht diese Angaben erst nach dem
                                Abschluss und der Unterschrift der Eltern. Keine
                                Diagnosen und keine Berichte eintragen.
                            </SectionNote>
                        }
                        columns={1}
                    >
                        {form.data.measures.length === 0 ? (
                            <p>Keine Massnahmen erfasst.</p>
                        ) : null}
                        {form.data.measures.map((measure, index) => (
                            <fieldset
                                key={index}
                                className="grid gap-4 rounded-md border border-border p-4 sm:grid-cols-2"
                            >
                                <legend className="px-1 font-medium">
                                    Massnahme {index + 1}
                                </legend>
                                <Field
                                    label="Art"
                                    required
                                    error={
                                        errors[`measures.${index}.measure_type`]
                                    }
                                >
                                    <NativeSelect
                                        value={measure.measure_type}
                                        placeholder="Bitte wählen"
                                        onChange={(e) =>
                                            setMeasure(
                                                index,
                                                'measure_type',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        {props.types.map((t) => (
                                            <option
                                                key={t.value}
                                                value={t.value}
                                            >
                                                {t.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                <Field label="Empfehlung">
                                    <NativeSelect
                                        value={measure.recommendation}
                                        placeholder="Keine Angabe"
                                        onChange={(e) =>
                                            setMeasure(
                                                index,
                                                'recommendation',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        {props.recommendations.map((r) => (
                                            <option
                                                key={r.value}
                                                value={r.value}
                                            >
                                                {r.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Field>
                                <Field label="seit (Jahr oder Datum)">
                                    <Input
                                        maxLength={30}
                                        value={measure.started_in}
                                        onChange={(e) =>
                                            setMeasure(
                                                index,
                                                'started_in',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field label="Person bzw. Fächer">
                                    <Input
                                        maxLength={200}
                                        value={measure.provider_name}
                                        onChange={(e) =>
                                            setMeasure(
                                                index,
                                                'provider_name',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <div>
                                    <Button
                                        variant="ghost"
                                        onClick={() =>
                                            form.setData(
                                                'measures',
                                                form.data.measures.filter(
                                                    (_, i) => i !== index,
                                                ),
                                            )
                                        }
                                    >
                                        Massnahme entfernen
                                    </Button>
                                </div>
                            </fieldset>
                        ))}
                        <div>
                            <Button
                                variant="outline"
                                onClick={() =>
                                    form.setData('measures', [
                                        ...form.data.measures,
                                        EMPTY,
                                    ])
                                }
                            >
                                Massnahme hinzufügen
                            </Button>
                        </div>
                    </PageSection>

                    <PageSection
                        number={2}
                        title="Nachteilsausgleich"
                        columns={1}
                    >
                        <Checkbox
                            label="Nachteilsausgleich besteht"
                            checked={form.data.disadvantage_compensation}
                            onChange={(e) =>
                                form.setData(
                                    'disadvantage_compensation',
                                    e.target.checked,
                                )
                            }
                        />
                        <Field
                            label="Angaben"
                            hint="Höchstens 500 Zeichen."
                            error={errors.disadvantage_compensation_note}
                        >
                            <Textarea
                                maxLength={500}
                                value={form.data.disadvantage_compensation_note}
                                onChange={(e) =>
                                    form.setData(
                                        'disadvantage_compensation_note',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </PageSection>

                    <PageSection
                        number={3}
                        title="Besonderes Augenmerk"
                        columns={1}
                    >
                        <Checkbox
                            label="Beim Übertritt sollte auf Folgendes besonderes Augenmerk gelegt werden"
                            checked={form.data.special_attention}
                            onChange={(e) =>
                                form.setData(
                                    'special_attention',
                                    e.target.checked,
                                )
                            }
                        />
                        <Field
                            label="Angaben"
                            hint="Höchstens 500 Zeichen. Die Sekundarschule hat keine Kenntnis von in der Primarschule hinterlegten Angaben."
                            error={errors.special_attention_note}
                        >
                            <Textarea
                                maxLength={500}
                                value={form.data.special_attention_note}
                                onChange={(e) =>
                                    form.setData(
                                        'special_attention_note',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </PageSection>

                    <PageSection
                        number={4}
                        title="Unterschriften und Kenntnisnahme (auf Papier)"
                    >
                        <Field label="Datum Unterschrift Lehrperson(en)">
                            <Input
                                type="date"
                                value={
                                    form.data.special_needs_teacher_signed_on
                                }
                                onChange={(e) =>
                                    form.setData(
                                        'special_needs_teacher_signed_on',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field label="Datum Bestätigung Vollständigkeit durch die Eltern">
                            <Input
                                type="date"
                                value={
                                    form.data.parents_confirmed_completeness_on
                                }
                                onChange={(e) =>
                                    form.setData(
                                        'parents_confirmed_completeness_on',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Kenntnisnahme Einsicht in Abklärungsakten"
                            hint="Eine Information an die Eltern, keine Einwilligung."
                        >
                            <NativeSelect
                                value={form.data.records_access_status}
                                placeholder="Noch offen"
                                onChange={(e) =>
                                    form.setData(
                                        'records_access_status',
                                        e.target.value,
                                    )
                                }
                            >
                                {props.recordsAccess.map((r) => (
                                    <option key={r.value} value={r.value}>
                                        {r.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label="Datum Kenntnisnahme">
                            <Input
                                type="date"
                                value={form.data.records_access_acknowledged_on}
                                onChange={(e) =>
                                    form.setData(
                                        'records_access_acknowledged_on',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </PageSection>

                    {props.guest ? (
                        <SupplementOthers
                            number={5}
                            others={props.guest.others}
                        />
                    ) : null}

                    <StickyActions className="flex flex-wrap gap-2 border-t border-border bg-background py-3">
                        <SaveButton
                            changed={form.isDirty || props.completed}
                            onClick={() => save(false)}
                            loading={form.processing}
                        >
                            Entwurf speichern
                        </SaveButton>
                        <Button variant="outline" onClick={() => save(true)}>
                            Beilage «Fördermassnahmen» ausgefüllt
                        </Button>
                        {props.guest ? (
                            <SupplementDelete
                                url={`${base}/rueckseite`}
                                version={form.data.lock_version}
                                exists={props.guest.exists}
                            />
                        ) : null}
                        {(props.guest
                            ? []
                            : [
                                  { text: 'Vorschau', query: '?vorschau=1' },
                                  { text: 'PDF', query: '' },
                              ]
                        ).map(({ text, query }) => (
                            <a
                                key={text}
                                href={`/uebertritt/kinder/${props.student.id}/rueckseite.pdf${query}`}
                                target="_blank"
                                rel="noreferrer noopener"
                                aria-label={`${text}: Beilage «Fördermassnahmen»`}
                                className={buttonClasses({
                                    variant: 'outline',
                                })}
                            >
                                {text}
                            </a>
                        ))}
                    </StickyActions>
                </>
            )}
            {leaveGuard}
        </TransitionLayout>
    );
}
