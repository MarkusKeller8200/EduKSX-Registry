import { Badge } from '@eduksx/ui';
import { Check, CircleHelp, Images, UserRound, X } from '@eduksx/ui/lucide';
import {
    AddressReleaseRemove,
    AuthoritySelect,
    ImageWithdrawal,
    NoDeliveryToggle,
} from '@/components/dossier-controls';
import { DossierSection } from '@/components/dossier-section';
import type { ImageConsent } from '@/components/image-consent-result';
import { StateBadge } from '@/components/state-badge';
import { CONTACTS_HIDDEN } from '@/lib/dossier-text';
import type { DossierProps, Guardian } from '@/types/dossier';

export const guardianName = (g: Guardian) =>
    `${g.first_name ?? ''} ${g.last_name}`.trim();

const AUTHORITY: Record<Guardian['authority'], string> = {
    parental: 'erziehungsberechtigt',
    information: 'nur informationsberechtigt',
    none: 'nicht erziehungsberechtigt',
};

/** Eine Person im Register «Erziehungsberechtigte»: Kontakt, Berechtigung und Vermerke. */
export function DossierGuardian({
    studentId,
    guardian: g,
    contactsHidden,
    authorities,
    editable,
}: {
    studentId: string;
    guardian: Guardian;
    contactsHidden: boolean;
    authorities: DossierProps['authorities'];
    editable: boolean;
}) {
    const name = guardianName(g);

    return (
        <DossierSection icon={UserRound} tone="sky" title={name}>
            <div className="flex flex-wrap gap-2">
                <Badge variant="outline">{g.relationship}</Badge>
                <Badge
                    variant={g.authority === 'parental' ? 'outline' : 'warning'}
                >
                    {AUTHORITY[g.authority]}
                </Badge>
                {g.no_delivery ? (
                    <Badge variant="warning">keine Zustellung</Badge>
                ) : null}
                {g.address_released ? (
                    <Badge variant="outline">
                        sieht die Adresse des Kindes im Elternzugang
                    </Badge>
                ) : null}
            </div>
            <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[max-content_1fr]">
                <dt className="font-medium">E-Mail</dt>
                <dd className="wrap-anywhere">
                    {contactsHidden ? CONTACTS_HIDDEN : (g.email ?? '–')}
                </dd>
                <dt className="font-medium">Telefon</dt>
                <dd>
                    {contactsHidden ? CONTACTS_HIDDEN : (g.mobile_phone ?? '–')}
                </dd>
            </dl>
            {editable ? (
                <div className="flex flex-col items-start gap-2 border-t border-border pt-4">
                    <AuthoritySelect
                        studentId={studentId}
                        position={g.position}
                        name={name}
                        value={g.authority}
                        options={authorities}
                    />
                    <div className="-ml-2 flex flex-wrap">
                        <NoDeliveryToggle
                            studentId={studentId}
                            position={g.position}
                            name={name}
                            active={g.no_delivery === true}
                        />
                        {g.address_released ? (
                            <AddressReleaseRemove
                                studentId={studentId}
                                position={g.position}
                                name={name}
                            />
                        ) : null}
                    </div>
                </div>
            ) : null}
        </DossierSection>
    );
}

const ANSWER = {
    yes: { tone: 'green', label: 'Ja', Icon: Check },
    no: { tone: 'red', label: 'Nein', Icon: X },
    open: { tone: 'orange', label: 'Nicht beantwortet', Icon: CircleHelp },
} as const;

/** Ein Ergebnis der Einwilligung; ein Nein geht vor, wer was geantwortet hat, steht nirgends (Auflage 2235). */
export function ConsentBadge({ value }: { value: 'yes' | 'no' | 'open' }) {
    const { tone, label, Icon } = ANSWER[value];

    return (
        <StateBadge tone={tone} icon={<Icon />}>
            {label}
        </StateBadge>
    );
}

export function DossierImageConsent({
    studentId,
    consent,
    guardians,
    editable,
}: {
    studentId: string;
    consent: ImageConsent;
    guardians: Guardian[];
    editable: boolean;
}) {
    return (
        <DossierSection
            id="images-heading"
            icon={Images}
            tone="violet"
            title="Einwilligung zur Bildverwendung"
            description={`Geantwortet haben ${consent.answered} von ${consent.persons} Personen. Ein Nein geht vor. Ohne Antwort ist nichts erlaubt, Veröffentlichen nie.`}
        >
            <dl className="divide-y divide-border rounded-lg border border-border">
                {(
                    [
                        [
                            'Aufnahmen, auf denen das Kind erkennbar ist',
                            consent.recording,
                        ],
                        ['Weitergabe in der Klasse', consent.sharing],
                    ] as const
                ).map(([label, value]) => (
                    <div
                        key={label}
                        className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm"
                    >
                        <dt className="font-medium">{label}</dt>
                        <dd>
                            <ConsentBadge value={value} />
                        </dd>
                    </div>
                ))}
            </dl>
            {consent.recorded ? (
                <p className="text-sm">
                    Die Gemeinde hat «{consent.recorded}» gemeldet.
                </p>
            ) : null}
            {editable ? (
                <div className="-ml-2">
                    <ImageWithdrawal
                        studentId={studentId}
                        guardians={guardians.map((g) => ({
                            position: g.position,
                            name: guardianName(g),
                        }))}
                    />
                </div>
            ) : null}
        </DossierSection>
    );
}
