import { Head } from '@inertiajs/react';
import { Alert, Badge, Button, Checkbox, ToggleGroup } from '@eduksx/ui';
import { useState } from 'react';
import { InputWindow } from '@/components/input-window';
import { PageBand } from '@/components/page-layout';
import { PdfPreviewLink } from '@/components/pdf-preview-link';
import {
    TransferTables,
    TransferText,
    ViewButton,
    toggled,
} from '@/components/standard-transfer';
import type { TransferSection } from '@/components/standard-transfer';
import { StickyActions } from '@/components/sticky-actions';
import AdministrationLayout from '@/layouts/administration-layout';
import { postFile } from '@/lib/post-pdf';
import { ensureStepUp } from '@/lib/step-up';

type Entry = {
    id: string;
    section: string;
    group: string;
    label: string;
    state: 'standard' | 'customized' | 'locked';
    /** eigener Text oder eigenes Formular: zuerst ansehen */
    review: boolean;
    stamp: string;
    /** Adresse der Vorschau: PDF bei Übertrittsformularen, sonst ein Bild */
    preview: string | null;
    fields: { label: string; value: string }[];
};

const isPicture = (item: Entry) => item.section === 'images';

const isOwn = (item: Entry) => item.state !== 'standard';

/** Administration › Standardwerte › Als Datei ausgeben (#963): eigene Texte erst wählbar, wenn jemand sie angesehen hat. */
export default function StandardExport({
    sections,
    items,
}: {
    sections: TransferSection[];
    items: Entry[];
}) {
    const [all, setAll] = useState(false);
    const [seen, setSeen] = useState<string[]>([]);
    const [chosen, setChosen] = useState<string[]>(() =>
        items
            .filter((item) => isOwn(item) && !item.review)
            .map((item) => item.id),
    );
    const [viewing, setViewing] = useState<string | null>(null);
    /** Formulare, deren leeres Blatt geöffnet wurde */
    const [opened, setOpened] = useState<string[]>([]);
    const [confirmed, setConfirmed] = useState(false);
    const [cleared, setCleared] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [done, setDone] = useState(false);

    const own = items.filter(isOwn);
    const shown = all ? items : own;
    const selected = shown.filter((item) => chosen.includes(item.id));
    const review = selected.some((item) => item.review);
    const pictures = selected.some(isPicture);
    const viewed = items.find((item) => item.id === viewing);
    const choose = (ids: string[], on: boolean) => {
        setDone(false);
        // die Bestätigung gilt für genau diese Auswahl
        setConfirmed(false);
        setCleared(false);
        setChosen((before) => toggled(before, ids, on));
    };
    const create = async () => {
        setError(null);
        setBusy(true);
        const step = await ensureStepUp();
        if (step === 'fresh' || step === 'unknown' || step === 'confirmed') {
            const result = await postFile(
                '/admin/standardwerte/ausgeben',
                {
                    items: selected.map(({ id, stamp }) => ({ id, stamp })),
                    confirmed: review && confirmed,
                    pictures_confirmed: pictures && cleared,
                },
                'application/json',
                'standardwerte.json',
            );
            setDone(result.ok);
            if (!result.ok) {
                setError(
                    result.message ??
                        'Die Datei liess sich nicht erstellen. Bitte versuchen Sie es nochmals.',
                );
            }
        }
        setBusy(false);
    };

    return (
        <AdministrationLayout>
            <Head title="Standardwerte als Datei ausgeben" />
            <PageBand
                title="Als Datei ausgeben"
                back={{ href: '/admin/standardwerte', label: 'Standardwerte' }}
                badges={<Badge variant="outline">{own.length} angepasst</Badge>}
            >
                Wählen Sie, was eine andere Schule übernehmen kann. Zugänge,
                Konten, Kinder und die Einstellungen zu Ihrer Schule sind nie
                enthalten. Eigene Texte und Formulare sehen Sie zuerst an: Darin
                kann ein Name oder eine Adresse stehen.
            </PageBand>
            {error !== null ? (
                <Alert variant="destructive">{error}</Alert>
            ) : null}
            {done ? (
                <Alert variant="success">
                    Die Datei ist erstellt und liegt bei Ihren Downloads.
                </Alert>
            ) : null}
            <ToggleGroup
                label="Einträge"
                value={all ? 'all' : 'own'}
                onChange={(value) => setAll(value === 'all')}
                options={[
                    { value: 'own', label: `Angepasst (${own.length})` },
                    { value: 'all', label: `Alle (${items.length})` },
                ]}
            />
            {shown.length === 0 ? (
                <Alert variant="info">
                    Ihre Schule hat nichts angepasst. Eine neue Installation
                    enthält den Standard von EduKSX schon.
                </Alert>
            ) : null}
            <TransferTables
                sections={sections}
                items={shown}
                chosen={chosen}
                onChoose={choose}
                selectable={(item) => !item.review || seen.includes(item.id)}
                state={(item) =>
                    !isOwn(item) ? (
                        <Badge variant="outline">Standard</Badge>
                    ) : item.review && !seen.includes(item.id) ? (
                        <Badge variant="warning">Zuerst ansehen</Badge>
                    ) : item.review ? (
                        <Badge variant="success">Angesehen</Badge>
                    ) : (
                        item.fields.map((field) => field.value).join(', ')
                    )
                }
                action={(item) =>
                    item.review ? (
                        <ViewButton
                            label={item.label}
                            onClick={() => setViewing(item.id)}
                        />
                    ) : null
                }
            />
            {selected.length > 0 ? (
                <StickyActions className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-4 shadow-md">
                    <div className="flex flex-col gap-2">
                        <span role="status" className="font-medium">
                            {selected.length === 1
                                ? '1 Eintrag gewählt'
                                : `${selected.length} Einträge gewählt`}
                        </span>
                        {review ? (
                            <Checkbox
                                label="Die gewählten Einträge enthalten keine Personendaten."
                                checked={confirmed}
                                onChange={(e) => setConfirmed(e.target.checked)}
                            />
                        ) : null}
                        {pictures ? (
                            <Checkbox
                                label="Auf den gewählten Bildern ist keine Person erkennbar, und unsere Schule darf sie weitergeben."
                                checked={cleared}
                                onChange={(e) => setCleared(e.target.checked)}
                            />
                        ) : null}
                    </div>
                    <Button
                        loading={busy}
                        disabled={
                            (review && !confirmed) || (pictures && !cleared)
                        }
                        onClick={() => void create()}
                    >
                        Datei erstellen
                    </Button>
                </StickyActions>
            ) : null}
            <InputWindow
                open={viewed !== undefined}
                onOpenChange={(open) => (open ? undefined : setViewing(null))}
                title={viewed?.label ?? ''}
                footer={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setViewing(null)}
                        >
                            Schliessen
                        </Button>
                        <Button
                            disabled={
                                viewed?.preview != null &&
                                !isPicture(viewed) &&
                                !opened.includes(viewed.id)
                            }
                            onClick={() => {
                                if (viewed !== undefined) {
                                    setSeen((before) =>
                                        toggled(before, [viewed.id], true),
                                    );
                                    choose([viewed.id], true);
                                }
                                setViewing(null);
                            }}
                        >
                            Geprüft, auswählen
                        </Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4">
                    {viewed !== undefined && isPicture(viewed) ? (
                        <img
                            src={viewed.preview ?? ''}
                            alt=""
                            className="w-full rounded-lg border border-border"
                        />
                    ) : null}
                    <p>
                        Steht hier ein Name, eine Telefonnummer, eine Adresse
                        oder eine Angabe zu einem Kind, oder ist eine Person zu
                        erkennen? Dann wählen Sie den Eintrag nicht aus.
                    </p>
                    {viewed?.fields.map((field) => (
                        <TransferText
                            key={field.label}
                            title={field.label}
                            value={field.value}
                        />
                    ))}
                    {viewed?.preview && !isPicture(viewed) ? (
                        <div className="flex flex-col items-start gap-2">
                            <p>
                                Öffnen Sie zuerst das leere Blatt. Danach können
                                Sie das Formular auswählen.
                            </p>
                            <PdfPreviewLink
                                label="Leeres Blatt"
                                onOpen={() =>
                                    setOpened((before) =>
                                        toggled(before, [viewed.id], true),
                                    )
                                }
                                href={viewed.preview}
                                subject={viewed.label}
                            />
                        </div>
                    ) : null}
                </div>
            </InputWindow>
        </AdministrationLayout>
    );
}
