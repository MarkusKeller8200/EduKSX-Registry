import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Alert, Button, Dialog, Field, Input, NativeSelect } from '@eduksx/ui';
import type { ValueColor } from '@eduksx/ui';
import {
    CircleCheckBig,
    House,
    Mail,
    Phone,
    School,
    ShieldCheck,
    Siren,
    UserPlus,
    UserRound,
    UsersRound,
} from '@eduksx/ui/lucide';
import type { LucideIcon } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { flushSync } from 'react-dom';
import FocusMessage from '@/components/focus-message';
import {
    DetailAreaContent,
    DetailCard,
    DetailStatusLabel,
} from '@/components/parent-detail-area';
import { ParentImageConsent } from '@/components/parent-image-consent';
import type { ImageAnswers } from '@/components/parent-image-consent';
import { PersonInvitationPanel } from '@/components/parent-person-invitation';
import type { PersonInvitation } from '@/components/parent-person-invitation';
import { PORTAL_BUTTON, PortalNote } from '@/components/parent-portal';
import ParentLayout from '@/layouts/parent-layout';
import type { ParentSessionTime } from '@/layouts/parent-layout';
import { FOCUS_RING } from '@/lib/focus';
import type { PortalHeader } from '@/lib/parent-portal';
import { AUTHORITY_NOTE } from '@/lib/guardian-authority';
import type { DetailArea, DetailChoices } from '@/types/parent-details';
import { formatDate } from '@/types/shared';
import { msg, useParentText } from '@/lib/parent-language';

type OtherPerson = {
    recorded: boolean;
    name: string | null;
    email: string | null;
};

type Props = Omit<DetailChoices, 'birthMonth'> & {
    birth_month: string;
    portal: PortalHeader;
    areas: DetailArea[];
    decided: { id: string; label: string; status: 'accepted' | 'rejected' }[];
    /** diese und `sharing`, `office`: null bei der Anmeldung ohne Brief (#745) */
    other_person: OtherPerson | null;
    sharing: boolean | null;
    confirmed_on: string | null;
    can_report_second: boolean;
    /** Einladung der zweiten Person (#846); null ohne Systemschalter oder wenn sie erfasst ist */
    invitation: PersonInvitation | null;
    /** Bildverwendung (#878): eigene Antworten */
    images: ImageAnswers | null;
    office: { name: string; phone: string; email: string } | null;
    session: ParentSessionTime;
    /** Anmeldung ohne Brief: nur ein Teil der Angaben (#745) */
    limited: boolean;
    /** nur informationsberechtigt: lesen, nichts melden (#877) */
    read_only: boolean;
};

const LOOK: Record<DetailArea['key'], { icon: LucideIcon; color: ValueColor }> =
    {
        child: { icon: UserRound, color: 'emerald' },
        contact: { icon: House, color: 'sky' },
        school: { icon: School, color: 'violet' },
        guardians: { icon: UsersRound, color: 'emerald' },
        emergency: { icon: Siren, color: 'rose' },
    };

const DECIDED = {
    accepted: msg('übernommen'),
    rejected: msg(
        'nicht übernommen. Bei Fragen wenden Sie sich bitte an die Schule.',
    ),
};

/**
 * Angaben im Elternzugang (#225, #841, U121): die Felder der Vorlage V8 in Bereichen mit Stand. Was die Person nicht sehen darf, schickt
 * der Server nicht. «Angaben stimmen» speichert nur den Zeitpunkt; Korrekturen und eine zweite Person prüft das Sekretariat.
 */
export default function ParentDetails(props: Props) {
    const { t, ts } = useParentText();
    const {
        portal,
        areas,
        decided,
        other_person: otherPerson,
        confirmed_on: confirmedOn,
        office,
        session,
        limited,
        relationships,
        authorities,
        suggestions,
        read_only: readOnly,
    } = props;
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [open, setOpen] = useState<string[]>(() => [
        areas.find((area) => area.status === 'check')?.key ??
            (readOnly ? 'child' : 'finish'),
    ]);
    const [second, setSecond] = useState(false);
    // Fehler im Korrekturformular stehen dort beim Knopf
    const [editing, setEditing] = useState<string | null>(null);
    const failed = second
        ? null
        : (errors.second ?? (editing === null ? errors.report : null));
    const confirm = useForm({});
    const toggle = (key: string) =>
        setOpen((keys) =>
            keys.includes(key) ? keys.filter((k) => k !== key) : [...keys, key],
        );
    const checkable = areas.filter(
        (area) => !['hidden', 'info'].includes(area.status),
    );
    const done = checkable.filter((area) => area.status !== 'check').length;

    // geprüft: zuklappen und den nächsten offenen Bereich zeigen
    const next = (key: string) => {
        const following = areas
            .slice(areas.findIndex((area) => area.key === key) + 1)
            .find((area) => area.status === 'check');
        setOpen((keys) => [
            ...keys.filter((k) => k !== key),
            following?.key ?? 'finish',
        ]);
    };

    return (
        <ParentLayout
            signedIn
            session={session}
            hero={{
                title: readOnly ? t('Angaben') : t('Angaben prüfen'),
                subtitle: t(
                    'Übertritt von {0} · {1}',
                    portal.given_name,
                    ts(portal.school_year),
                ),
            }}
        >
            <Head title={t('Angaben – Zugang Übertritt')} />
            <p className="text-lg">
                {readOnly
                    ? t(
                          'Sie sind informationsberechtigt. Darum sehen Sie die Angaben, können hier aber nichts ändern oder melden. Bei Fragen wenden Sie sich bitte an die Schule.',
                      )
                    : t(
                          'Bitte prüfen Sie jeden Bereich. Stimmt etwas nicht oder fehlt etwas, ändern Sie es mit dem Stift daneben.',
                      )}
                {limited
                    ? t(
                          ' Weil Sie sich ohne Brief anmelden, sehen Sie hier nur einen Teil der Angaben.',
                      )
                    : null}
            </p>
            <FocusMessage trigger={failed}>
                <Alert variant="destructive" announce>
                    {ts(failed)}
                </Alert>
            </FocusMessage>
            <div className="flex flex-col gap-4">
                {areas.map((area) => (
                    <DetailCard
                        key={area.key}
                        title={ts(area.title)}
                        {...LOOK[area.key]}
                        status={<DetailStatusLabel status={area.status} />}
                        open={open.includes(area.key)}
                        onToggle={() => toggle(area.key)}
                    >
                        <DetailAreaContent
                            area={area}
                            choices={{
                                relationships,
                                authorities,
                                suggestions,
                                birthMonth: props.birth_month,
                            }}
                            own={areas.find(({ key }) => key === 'guardians')}
                            onConfirmed={() => next(area.key)}
                            onEditing={(on) => setEditing(on ? area.key : null)}
                        >
                            {area.key === 'guardians' && otherPerson ? (
                                <OtherGuardian
                                    person={otherPerson}
                                    sharing={props.sharing === true}
                                    onReport={
                                        props.can_report_second
                                            ? () => setSecond(true)
                                            : null
                                    }
                                    invitation={props.invitation}
                                />
                            ) : null}
                        </DetailAreaContent>
                    </DetailCard>
                ))}
                {props.images ? (
                    <ParentImageConsent
                        answers={props.images}
                        open={open.includes('images')}
                        onToggle={() => toggle('images')}
                    />
                ) : null}
                {office ? (
                    <DetailCard
                        title={t('Besondere Angaben')}
                        icon={ShieldCheck}
                        color="slate"
                        open={open.includes('special')}
                        onToggle={() => toggle('special')}
                    >
                        <p>
                            {t(
                                'Angaben zu Gesundheit, Ernährung, Konfession oder besonderer Förderung zeigt der Elternzugang nicht. Bitte besprechen Sie sie direkt mit dem Sekretariat, am besten am Telefon.',
                            )}
                        </p>
                        <OfficeContact office={office} />
                    </DetailCard>
                ) : null}
                {readOnly ? null : (
                    <DetailCard
                        title={t('Prüfung abschliessen')}
                        icon={CircleCheckBig}
                        color="emerald"
                        open={open.includes('finish')}
                        onToggle={() => toggle('finish')}
                    >
                        <p>
                            {t(
                                '{0} von {1} Bereichen sind geprüft. Bitte bestätigen Sie zum Schluss alles.',
                                done,
                                checkable.length,
                            )}
                            {confirmedOn
                                ? t(
                                      ' Zuletzt haben Sie am {0} alles bestätigt.',
                                      formatDate(confirmedOn),
                                  )
                                : null}
                        </p>
                        <p>
                            {limited
                                ? t(
                                      'Mit dem Knopf bestätigen Sie, dass die gezeigten Angaben stimmen.',
                                  )
                                : t(
                                      'Mit dem Knopf bestätigen Sie, dass alle gezeigten Angaben stimmen.',
                                  )}{' '}
                            {t(
                                'Was Sie als Korrektur gemeldet haben, prüft die Schule.',
                            )}
                        </p>
                        <Button
                            size="lg"
                            className={`${PORTAL_BUTTON} self-start`}
                            loading={confirm.processing}
                            onClick={() =>
                                confirm.post('/eltern/angaben/bestaetigen', {
                                    preserveScroll: true,
                                })
                            }
                        >
                            {t('Alle Angaben bestätigen')}
                        </Button>
                        {decided.length > 0 ? (
                            <div className="flex flex-col gap-1">
                                <h3 className="font-semibold">
                                    {t('Ihre geprüften Meldungen')}
                                </h3>
                                <ul className="flex list-disc flex-col gap-1 pl-5">
                                    {decided.map((report) => (
                                        <li key={report.id}>
                                            {ts(report.label)}:{' '}
                                            {t(DECIDED[report.status])}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ) : null}
                    </DetailCard>
                )}
            </div>
            <SecondPersonDialog
                open={second}
                onOpenChange={setSecond}
                relationships={relationships}
                authorities={authorities}
            />
        </ParentLayout>
    );
}

function OfficeContact({ office }: { office: NonNullable<Props['office']> }) {
    const link = `inline-flex min-h-11 w-fit max-w-full items-center gap-2 font-medium text-primary-mark underline underline-offset-4 ${FOCUS_RING}`;

    return (
        <div className="flex flex-col">
            <p className="font-semibold">{office.name}</p>
            {office.phone ? (
                <a
                    href={`tel:${office.phone.replace(/[^\d+]/g, '')}`}
                    className={link}
                >
                    <Phone className="size-5 shrink-0" aria-hidden />
                    {office.phone}
                </a>
            ) : null}
            {office.email ? (
                <a href={`mailto:${office.email}`} className={link}>
                    <Mail className="size-5 shrink-0" aria-hidden />
                    <span className="wrap-anywhere">{office.email}</span>
                </a>
            ) : null}
        </div>
    );
}

/** Andere erziehungsberechtigte Person: höchstens Name und E-Mail-Adresse, und die eigene Freigabe dafür (Auflagen 738, 2216). */
function OtherGuardian({
    person,
    sharing,
    onReport,
    invitation,
}: {
    person: OtherPerson;
    sharing: boolean;
    onReport: (() => void) | null;
    invitation: PersonInvitation | null;
}) {
    const { t } = useParentText();
    const [busy, setBusy] = useState(false);

    return (
        <div className="flex flex-col gap-4 border-t border-border pt-5">
            <h3 className="font-title text-lg font-bold">
                {t('Andere erziehungsberechtigte Person')}
            </h3>
            {person.name ? (
                <dl className="grid gap-x-8 gap-y-4 sm:grid-cols-2">
                    <div className="min-w-0">
                        <dt className="text-sm text-muted-foreground">
                            {t('Vorname und Name')}
                        </dt>
                        <dd className="font-medium wrap-anywhere">
                            {person.name}
                        </dd>
                    </div>
                    <div className="min-w-0">
                        <dt className="text-sm text-muted-foreground">
                            {t('E-Mail')}
                        </dt>
                        <dd className="font-medium wrap-anywhere">
                            {person.email ?? t('Nicht erfasst')}
                        </dd>
                    </div>
                </dl>
            ) : (
                <p>
                    {person.recorded
                        ? t(
                              'Eine andere Person ist erfasst. Ihre Angaben sehen Sie hier nicht.',
                          )
                        : t('Es ist keine andere Person erfasst.')}
                </p>
            )}
            {invitation ? (
                <PersonInvitationPanel invitation={invitation} />
            ) : null}
            {onReport ? (
                <Button
                    size="lg"
                    variant="outline"
                    className={`${PORTAL_BUTTON} self-start`}
                    icon={<UserPlus className="size-5" aria-hidden />}
                    onClick={onReport}
                >
                    {t('Zweite Person melden')}
                </Button>
            ) : null}
            {person.recorded ? (
                <>
                    <PortalNote>
                        <p className="font-semibold">
                            {sharing
                                ? t(
                                      'Sie haben Ihren Namen und Ihre E-Mail-Adresse freigegeben.',
                                  )
                                : t(
                                      'Möchten Sie Ihren Namen und Ihre E-Mail-Adresse freigeben?',
                                  )}
                        </p>
                        <p>
                            {t(
                                'Die andere Person sieht dann beides, aber nicht Ihre Adresse und Telefonnummern. Sind Sie beide an der gleichen Adresse erfasst, kann sie Namen und E-Mail-Adresse auch ohne Freigabe sehen.',
                            )}
                        </p>
                    </PortalNote>
                    <Button
                        size="lg"
                        variant="outline"
                        className={`${PORTAL_BUTTON} self-start`}
                        loading={busy}
                        onClick={() =>
                            router.put(
                                '/eltern/angaben/freigabe',
                                { share: !sharing },
                                {
                                    preserveScroll: true,
                                    onStart: () => setBusy(true),
                                    onFinish: () => setBusy(false),
                                },
                            )
                        }
                    >
                        {sharing
                            ? t('Freigabe aufheben')
                            : t('Name und E-Mail-Adresse freigeben')}
                    </Button>
                </>
            ) : null}
        </div>
    );
}

function SecondPersonDialog({
    open,
    onOpenChange,
    relationships,
    authorities,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    relationships: Props['relationships'];
    authorities: Props['authorities'];
}) {
    const { t, ts } = useParentText();
    const secondForm = useForm({
        last_name: '',
        first_name: '',
        authority: '',
        relationship_type: '',
        email: '',
        mobile_phone: '',
    });
    const secondError = (secondForm.errors as Record<string, string>).second;
    const submitSecond = (event: FormEvent) => {
        event.preventDefault();
        secondForm.post('/eltern/angaben/zweite-person', {
            preserveScroll: true,
            onSuccess: () => {
                // zuerst zu: Hinter dem offenen Fenster kann die Meldung den Fokus nicht erhalten
                flushSync(() => onOpenChange(false));
                secondForm.reset();
            },
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={onOpenChange}
            title={t('Zweite Person melden')}
            description={t(
                'Die Schule prüft die Angaben, bevor sie sie übernimmt.',
            )}
        >
            <form
                onSubmit={submitSecond}
                className="flex flex-col gap-4"
                noValidate
            >
                {secondError ? (
                    <Alert variant="destructive" announce>
                        {ts(secondError)}
                    </Alert>
                ) : null}
                <Field
                    label={t('Name')}
                    error={ts(secondForm.errors.last_name)}
                    required
                >
                    <Input
                        value={secondForm.data.last_name}
                        maxLength={100}
                        onChange={(e) =>
                            secondForm.setData('last_name', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label={t('Vorname')}
                    error={ts(secondForm.errors.first_name)}
                >
                    <Input
                        value={secondForm.data.first_name}
                        maxLength={100}
                        onChange={(e) =>
                            secondForm.setData('first_name', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label={t('Erziehungsberechtigt')}
                    hint={t(AUTHORITY_NOTE)}
                    error={ts(
                        (secondForm.errors as Record<string, string>).authority,
                    )}
                    required
                >
                    <NativeSelect
                        value={secondForm.data.authority}
                        placeholder={t('Bitte wählen')}
                        onChange={(e) =>
                            secondForm.setData('authority', e.target.value)
                        }
                    >
                        {authorities.map((a) => (
                            <option key={a.value} value={a.value}>
                                {ts(a.label)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field
                    label={t('Beziehung zum Kind')}
                    error={ts(secondForm.errors.relationship_type)}
                >
                    <NativeSelect
                        value={secondForm.data.relationship_type}
                        placeholder={t('Bitte wählen')}
                        onChange={(e) =>
                            secondForm.setData(
                                'relationship_type',
                                e.target.value,
                            )
                        }
                    >
                        {relationships.map((r) => (
                            <option key={r.value} value={r.value}>
                                {ts(r.label)}
                            </option>
                        ))}
                    </NativeSelect>
                </Field>
                <Field label={t('E-Mail')} error={ts(secondForm.errors.email)}>
                    <Input
                        type="email"
                        value={secondForm.data.email}
                        maxLength={254}
                        onChange={(e) =>
                            secondForm.setData('email', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label={t('Telefon mobil')}
                    error={ts(secondForm.errors.mobile_phone)}
                >
                    <Input
                        type="tel"
                        value={secondForm.data.mobile_phone}
                        maxLength={40}
                        onChange={(e) =>
                            secondForm.setData('mobile_phone', e.target.value)
                        }
                    />
                </Field>
                <div className="flex flex-wrap justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => onOpenChange(false)}
                    >
                        {t('Abbrechen')}
                    </Button>
                    <Button type="submit" loading={secondForm.processing}>
                        {t('Angaben senden')}
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}
