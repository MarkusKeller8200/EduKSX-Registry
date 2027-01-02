import { Head, router, usePage } from '@inertiajs/react';
import { Alert, AlertDialog, Badge } from '@eduksx/ui';
import { useStil } from '@eduksx/ui/experimental';
import { Lock } from '@eduksx/ui/lucide';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import { MailPreview, letterVariants } from '@/components/mail-preview';
import { LoginWithoutLetter } from '@/components/login-without-letter';
import { InvitationDispatch } from '@/components/invitation-dispatch';
import {
    InvitationText,
    useInvitationText,
} from '@/components/invitation-text';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { ParentContacts, personen } from '@/components/parent-contacts';
import { PendingSubmissions } from '@/components/pending-submissions';
import type { PendingSubmission } from '@/components/pending-submissions';
import { PictureHero } from '@/components/picture-hero';
import TransitionLayout from '@/layouts/transition-layout';
import { kindern } from '@/lib/kinder';
import type { ContactAction } from '@/lib/parent-contacts';
import { postPdf } from '@/lib/post-pdf';
import type {
    Guardian,
    InvitationPreview,
    ParentInfo,
    ParentStudent,
} from '@/types/parent-info';

const TABS = ['zugaenge', 'text', 'einladungen'] as const;

/** Rückfrage vor einer Aktion, die Mails auslöst oder einen Zugang bzw. Brief ungültig macht */
type Question =
    | { kind: 'confirm_all' | 'invite_all' | 'new_codes' | 'letters' }
    | { kind: 'invite'; student: ParentStudent }
    | {
          kind:
              | 'confirm'
              | 'letter'
              | 'send'
              | 'new_code'
              | 'revoke'
              | 'restore'
              | 'with_letter'
              | 'no_access';
          guardian: Guardian;
      };

/**
 * «Elterninfo» der eigenen Klasse (#224 E1, #226 E3, #291 L5, #682) in drei Registern: Elternzugänge (wer ist erreichbar),
 * Einladungstext mit Vorschau und Einladungen (Versand prüfen, einladen, Briefe). Im Stil «Klassisch» stehen dieselben Teile
 * als nummerierte Abschnitte untereinander.
 */
export default function TransitionParents({
    class: klass,
    free_slots: freeSlots,
    info,
    confirmable,
    preview,
    without_letter_statement: statement,
    pending,
    pending_statement: pendingStatement,
    students,
}: {
    class: { name: string; school: string };
    free_slots: number;
    info: ParentInfo;
    confirmable: number;
    preview: InvitationPreview;
    /** Wortlaut für «Ohne Brief anmelden» (#745), null = nicht eingeschaltet */
    without_letter_statement: string | null;
    pending: PendingSubmission[];
    pending_statement: string;
    students: ParentStudent[];
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const classic = useStil() === 'klassisch';
    const [tab, setTab] = usePageTab(TABS);
    const draft = useInvitationText(info);
    const [question, setQuestion] = useState<Question | null>(null);
    const [withoutLetter, setWithoutLetter] = useState<Guardian | null>(null);
    const [letterError, setLetterError] = useState<string | null>(null);
    const [busy, setBusy] = useState<string | null>(null);

    const post = (
        path: string,
        busyId: string | null = null,
        data: Record<string, string> = {},
    ) =>
        router.post(`/uebertritt/eltern/${path}`, data, {
            preserveScroll: true,
            onStart: () => {
                setLetterError(null);
                setBusy(busyId);
            },
            onFinish: () => setBusy(null),
        });

    /** Brief einer Person oder, ohne Person, der ganzen Klasse */
    const print = async (guardian: Guardian | null, newCode: boolean) => {
        setLetterError(null);
        setBusy(guardian?.id ?? 'class');
        const result = await postPdf(
            guardian
                ? `/uebertritt/eltern/${guardian.id}/brief`
                : '/uebertritt/eltern/briefe',
            { new_code: newCode },
            guardian
                ? 'uebertritt-elternbrief.pdf'
                : 'uebertritt-elternbriefe-klasse.pdf',
        );
        setBusy(null);
        if (!result.ok) {
            setLetterError(
                result.message ??
                    'Der Druck ist fehlgeschlagen. Bitte laden Sie die Seite neu.',
            );
        }
        // Stand (Code gedruckt) neu laden
        router.reload({ only: ['students', 'preview'] });
    };

    const onAction = (kind: ContactAction, guardian: Guardian) => {
        if (kind === 'without_letter') {
            setWithoutLetter(guardian);
        } else {
            setQuestion({ kind, guardian });
        }
    };

    const answer = (asked: Question) => {
        switch (asked.kind) {
            case 'confirm_all':
                return post('bestaetigungen');
            case 'invite_all':
                return post('einladen');
            case 'letters':
                return void print(null, false);
            case 'invite':
                return post(`kinder/${asked.student.id}/einladen`);
            case 'confirm':
                return post(
                    `${asked.guardian.id}/bestaetigung`,
                    asked.guardian.id,
                );
            case 'letter':
                return void print(asked.guardian, false);
            case 'new_codes':
                return void print(null, true);
            case 'send':
                return post(`${asked.guardian.id}/zugang`, asked.guardian.id);
            case 'new_code':
                return void print(asked.guardian, true);
            case 'revoke':
                return post(`${asked.guardian.id}/widerruf`);
            case 'restore':
                return post(`${asked.guardian.id}/widerruf-aufheben`);
            case 'with_letter':
                return post(`${asked.guardian.id}/anmeldung`, null, {
                    mode: 'letter',
                });
            case 'no_access':
                return post(`${asked.guardian.id}/kein-zugang`);
        }
    };

    const contacts = (
        <ParentContacts
            classic={classic}
            className={klass.name}
            students={students}
            confirmable={confirmable}
            letters={preview.letters + preview.code_letters}
            busy={busy}
            onAction={onAction}
            onConfirmAll={() => setQuestion({ kind: 'confirm_all' })}
            onPrintAll={() => setQuestion({ kind: 'letters' })}
        />
    );
    const text = <InvitationText info={info} draft={draft} classic={classic} />;
    const dispatch = (
        <InvitationDispatch
            classic={classic}
            className={klass.name}
            students={students}
            preview={preview}
            freeSlots={freeSlots}
            busy={busy}
            onInvite={(student) => setQuestion({ kind: 'invite', student })}
            onInviteAll={() => setQuestion({ kind: 'invite_all' })}
            onPrintAll={() => setQuestion({ kind: 'letters' })}
            onNewCodes={() => setQuestion({ kind: 'new_codes' })}
            onShowContacts={() => setTab('zugaenge')}
        />
    );
    const error = errors.parent_access ?? letterError;

    return (
        <TransitionLayout>
            <Head title="Elterninfo – Übertritt" />
            <PictureHero
                eyebrow={klass.school}
                title="Elterninfo"
                page="teacher_parents"
                badges={
                    <>
                        <Badge variant="outline">Klasse {klass.name}</Badge>
                        <Badge variant="outline" className="gap-1.5">
                            <Lock className="size-3.5" aria-hidden />
                            Nur meine Klasse
                        </Badge>
                    </>
                }
            />
            {error ? (
                <Alert variant="destructive" announce>
                    {error}
                </Alert>
            ) : null}
            <PendingSubmissions
                entries={pending}
                statement={pendingStatement}
                base="/uebertritt/eltern/eingaben"
            />
            {classic ? (
                <>
                    {contacts}
                    {text}
                    {dispatch}
                </>
            ) : (
                <PageTabs
                    label="Elterninfo"
                    value={tab}
                    onChange={setTab}
                    tabs={[
                        {
                            id: 'zugaenge',
                            title: 'Elternzugänge',
                            content: contacts,
                        },
                        {
                            id: 'text',
                            title: 'Einladungstext',
                            attention: draft.changed && 'nicht gespeichert',
                            content: text,
                        },
                        {
                            id: 'einladungen',
                            title: 'Einladungen',
                            content: dispatch,
                        },
                    ]}
                />
            )}
            {withoutLetter && statement ? (
                <LoginWithoutLetter
                    guardian={withoutLetter}
                    statement={statement}
                    onClose={() => setWithoutLetter(null)}
                />
            ) : null}
            <AlertDialog
                open={question !== null}
                onOpenChange={(open) => (open ? null : setQuestion(null))}
                {...(question
                    ? questionText(question, {
                          confirmable,
                          preview,
                          students,
                          freeSlots,
                          unsaved: draft.changed,
                      })
                    : { title: '', description: '', confirmLabel: '' })}
                onConfirm={() => {
                    if (question) {
                        answer(question);
                    }
                    setQuestion(null);
                }}
            >
                {question ? (
                    <QuestionPreview
                        question={question}
                        info={info}
                        students={students}
                    />
                ) : null}
            </AlertDialog>
        </TransitionLayout>
    );
}

type QuestionText = Pick<
    ComponentProps<typeof AlertDialog>,
    'title' | 'description' | 'confirmLabel' | 'tone'
>;

const mails = (count: number): string =>
    count === 1 ? '1 E-Mail geht' : `${count} E-Mails gehen`;

/** Vorschau zur Rückfrage: E-Mail oder Brief, wie er danach entsteht (#837) */
function QuestionPreview({
    question,
    info,
    students,
}: {
    question: Question;
    info: ParentInfo;
    students: ParentStudent[];
}) {
    const kinds = (guardians: Guardian[]): [boolean, boolean] => [
        guardians.length === 0 || guardians.some((g) => !g.without_letter),
        guardians.some((g) => g.without_letter),
    ];

    switch (question.kind) {
        case 'confirm_all':
        case 'confirm':
            return <MailPreview mails={[{ template: 'eltern-bestaetigen' }]} />;
        case 'invite_all':
        case 'invite':
            return (
                <MailPreview
                    mails={letterVariants(
                        'eltern-einladung',
                        ...kinds(
                            question.kind === 'invite'
                                ? question.student.guardians
                                : students.flatMap((s) => s.guardians),
                        ),
                    ).map((mail) => ({
                        ...mail,
                        subject: info.subject,
                        values: {
                            einladungstext: info.intro || info.preview.intro,
                            hinweis_aenderung: '',
                            ...(info.provisional_released
                                ? {}
                                : { hinweis_provisorisch: '' }),
                        },
                    }))}
                />
            );
        case 'send':
            return (
                <MailPreview
                    mails={letterVariants(
                        'eltern-zugang',
                        ...kinds([question.guardian]),
                    )}
                />
            );
        case 'letter':
        case 'new_code':
            return (
                <PdfPreviewLink
                    href={`/uebertritt/eltern/${question.guardian.id}/brief/vorschau.pdf`}
                    subject={`Brief an ${question.guardian.name}`}
                />
            );
        case 'letters':
        case 'new_codes':
            return (
                <PdfPreviewLink
                    href={`/uebertritt/eltern/briefe/vorschau.pdf${question.kind === 'new_codes' ? '?neu=1' : ''}`}
                    subject="Briefe der Klasse"
                />
            );
        default:
            return null;
    }
}

function questionText(
    question: Question,
    {
        confirmable,
        preview,
        students,
        freeSlots,
        unsaved,
    }: {
        confirmable: number;
        preview: InvitationPreview;
        students: ParentStudent[];
        freeSlots: number;
        unsaved: boolean;
    },
): QuestionText {
    switch (question.kind) {
        case 'confirm_all':
            return {
                title: 'Bestätigung bei der ganzen Klasse anfordern?',
                description: `${mails(confirmable)} an ${personen(confirmable)}, je Person einzeln. Die Eltern bestätigen damit nur ihre E-Mail-Adresse. Wer schon angefragt ist, erhält keine zweite E-Mail.`,
                confirmLabel: 'Anfragen senden',
                tone: 'default',
            };
        case 'invite_all':
            return {
                title: 'Ganze Klasse einladen?',
                description: [
                    `${mails(preview.mails)} an die Eltern von ${kindern(preview.children)}.`,
                    preview.letters > 0
                        ? `${preview.letters === 1 ? '1 Person braucht' : `${preview.letters} Personen brauchen`} einen Brief, weil keine E-Mail-Adresse bestätigt ist.`
                        : '',
                    preview.code_letters > 0
                        ? `${preview.code_letters === 1 ? '1 Brief' : `${preview.code_letters} Briefe`} mit Code ${preview.code_letters === 1 ? 'ist' : 'sind'} noch nicht gedruckt.`
                        : '',
                    'Jede E-Mail enthält einen neuen Link; ein früherer Link gilt nicht mehr.',
                    freeSlots === 0 && students.some((s) => !s.has_appointment)
                        ? 'Es sind keine freien Zeitfenster freigegeben. Eltern ohne Termin erfahren, dass die Klassenlehrperson ihnen den Termin mitteilt.'
                        : '',
                    unsaved
                        ? 'Ihr geänderter Einladungstext ist nicht gespeichert und wird nicht verwendet.'
                        : '',
                ]
                    .filter(Boolean)
                    .join(' '),
                confirmLabel: 'Einladungen senden',
                tone: 'default',
            };
        case 'invite':
            return {
                title: 'Eltern einladen?',
                description: `${mails(question.student.invitation.mails)} an die Eltern von ${question.student.given_name} ${question.student.family_name}. Jede E-Mail enthält einen neuen Link; ein früherer Link gilt nicht mehr.${unsaved ? ' Ihr geänderter Einladungstext ist nicht gespeichert und wird nicht verwendet.' : ''}`,
                confirmLabel: 'Einladung senden',
                tone: 'default',
            };
        case 'confirm':
            return {
                title: 'Bestätigung anfordern?',
                description: `${question.guardian.name} erhält eine E-Mail und bestätigt damit nur die E-Mail-Adresse.`,
                confirmLabel: 'Anfrage senden',
                tone: 'default',
            };
        case 'letter':
            return {
                title: 'Brief drucken?',
                description: `Das PDF für ${question.guardian.name} enthält den Code, wenn die E-Mail-Adresse bestätigt ist. Der Code erscheint nur dieses eine Mal.`,
                confirmLabel: 'PDF erstellen',
                tone: 'default',
            };
        case 'letters':
            return {
                title: 'Briefe der Klasse drucken?',
                description: `Das PDF enthält ${preview.letters + preview.code_letters === 1 ? '1 Brief' : `${preview.letters + preview.code_letters} Briefe`}. Codes erscheinen nur dieses eine Mal.`,
                confirmLabel: 'PDF erstellen',
                tone: 'default',
            };
        case 'new_codes':
            return {
                title: 'Alle Briefe mit neuem Code drucken?',
                description: `Für alle Personen mit bestätigter Adresse, die sich mit Brief anmelden, entsteht ein neuer Code. ${preview.codes_printed === 1 ? 'Der bisherige Brief gilt' : `Die ${preview.codes_printed} bisherigen Briefe gelten`} danach nicht mehr.`,
                confirmLabel: 'Neue Codes drucken',
                tone: 'default',
            };
        case 'send':
            return {
                title: question.guardian.link_active
                    ? 'Neuen Link senden?'
                    : 'Link senden?',
                description: question.guardian.link_active
                    ? `${question.guardian.name} erhält eine E-Mail mit einem neuen Link. Der bisherige Link gilt danach nicht mehr.`
                    : `${question.guardian.name} erhält eine E-Mail mit einem persönlichen Link.`,
                confirmLabel: question.guardian.link_active
                    ? 'Neuen Link senden'
                    : 'Link senden',
                tone: 'default',
            };
        case 'new_code':
            return {
                title: 'Neuen Code erstellen?',
                description: `Für ${question.guardian.name} entsteht ein neuer Brief mit neuem Code. Der bisherige Brief gilt danach nicht mehr.`,
                confirmLabel: 'Neuen Code erstellen',
                tone: 'default',
            };
        case 'revoke':
            return {
                title: 'Zugang widerrufen?',
                description: `Link und Code von ${question.guardian.name} gelten danach nicht mehr. Eine laufende Anmeldung endet sofort.`,
                confirmLabel: 'Widerrufen',
                tone: 'destructive',
            };
        case 'restore':
            return {
                title: 'Widerruf aufheben?',
                description: `${question.guardian.name} kann danach wieder einen Elternzugang erhalten. Zugang gibt es erst mit bestätigter E-Mail-Adresse, neuem Link und neuem Code. Ist die E-Mail-Adresse noch bestätigt, gehen ab sofort wieder E-Mails an diese Person, zum Beispiel Einladung und Terminbestätigung. Soll sie dauerhaft keinen Zugang haben, vermerken Sie stattdessen «Kein Elternzugang».`,
                confirmLabel: 'Widerruf aufheben',
                tone: 'default',
            };
        case 'with_letter':
            return {
                title: 'Auf Brief umstellen?',
                description: `${question.guardian.name} meldet sich danach wieder mit dem Code vom Brief an. Der Link gilt nicht mehr, eine laufende Anmeldung endet sofort. Bitte drucken Sie danach den Codebrief und senden Sie den Link neu.`,
                confirmLabel: 'Auf Brief umstellen',
                tone: 'default',
            };
        case 'no_access':
            return {
                title: 'Kein Elternzugang vermerken?',
                description: `${question.guardian.name} erhält keinen Online-Zugang. Bestätigung, Link und Code gelten nicht mehr. Ein Grund wird nicht erfasst.`,
                confirmLabel: 'Vermerken',
                tone: 'destructive',
            };
    }
}
