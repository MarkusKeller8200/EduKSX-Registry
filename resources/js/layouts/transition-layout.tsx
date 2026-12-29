import { router, usePage } from '@inertiajs/react';
import {
    Alert,
    AppHeader,
    Button,
    cn,
    useViewWidth,
    viewAlignClass,
} from '@eduksx/ui';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { formMenu, openFormMenu } from '@/components/form-menu';
import type { OpenForm } from '@/components/form-menu';
import { usePageAlign } from '@/hooks/use-page-align';
import HeaderTools, { DeveloperPreview } from '@/components/header-tools';
import RegistryFooter from '@/components/registry-footer';
import TestModeBar from '@/components/test-mode-bar';
import { pageWidthClass } from '@/hooks/use-view-width';
import SidebarShell from '@/layouts/sidebar-shell';
import { teacherNav } from '@/lib/registry-nav';
import type { SharedProps } from '@/types/shared';

const STORAGE_KEY = 'registry-klp';

/**
 * Rahmen der Primar-Klassenlehrperson: nach der Anmeldung die Seitenleiste mit ihren Aufgaben (#673), Person und «Abmelden»
 * unten; davor und bei der Eingabe des Codes nur ein schlanker Kopf ohne Menü. Ansicht und Farbschema sind auch dort
 * umschaltbar (EduKSX-UI DS15 Regel 6, #54); die Wahl liegt nur im Browser und enthält keine Personendaten.
 */
export default function TransitionLayout({
    children,
    signedIn = false,
    form,
}: {
    children: ReactNode;
    /** Code-Eingabe in laufender Sitzung (Rückseite): «Abmelden» im Kopf */
    signedIn?: boolean;
    /** geöffnetes Übertrittsformular: seine Schritte stehen im Menü «Zuteilung» (#919) */
    form?: OpenForm;
}) {
    const page = usePage<SharedProps>();
    // vor dem ersten Zeichnen der Seitenleiste: Sie liest «offen/zu» nur einmal
    useState(() => (form ? openFormMenu(STORAGE_KEY) : undefined));
    const { teacher, parentAccess } = page.props;

    // der Server nennt die Person erst nach dem Code und nicht auf den Seiten der Anmeldung
    if (!teacher) {
        return <EntryLayout signedIn={signedIn}>{children}</EntryLayout>;
    }

    const groups = teacherNav(parentAccess === true);

    return (
        <SidebarShell
            groups={groups}
            open={form ? formMenu(groups, form) : undefined}
            homeHref="/uebertritt/uebersicht"
            storageKey={STORAGE_KEY}
            flashVariant="info"
            guest={{
                name: teacher.name,
                detail: 'Klassenlehrperson',
                organization: teacher.school,
                logoutHref: teacher.account
                    ? '/abmelden'
                    : '/uebertritt/abmelden',
                items: teacher.account
                    ? [
                          ...teacher.classes
                              .filter((klass) => !klass.current)
                              .map((klass) => ({
                                  id: `klasse-${klass.id}`,
                                  label: `Zur Klasse ${klass.name}`,
                                  onSelect: () =>
                                      router.post(
                                          '/uebertritt/klasse/wechseln',
                                          { class_id: klass.id },
                                      ),
                              })),
                          {
                              id: 'angaben',
                              label: 'Meine Angaben',
                              onSelect: () =>
                                  router.visit('/uebertritt/meine-angaben'),
                          },
                      ]
                    : undefined,
            }}
        >
            {children}
        </SidebarShell>
    );
}

/** Einstieg und Code: ohne Menü. */
function EntryLayout({
    children,
    signedIn,
}: {
    children: ReactNode;
    signedIn: boolean;
}) {
    const page = usePage<SharedProps>();
    const { flash } = page.props;
    const [view, setView] = useViewWidth();
    const [align] = usePageAlign();

    return (
        <div className="flex min-h-screen flex-col">
            <TestModeBar />
            <AppHeader
                product="Übertritt"
                currentModule="registry"
                homeUrl="/uebertritt"
                brandActions={<DeveloperPreview />}
            >
                <HeaderTools
                    pages={[{ label: 'Hilfe', href: '/hilfe' }]}
                    view={view}
                    onViewChange={setView}
                />
                {signedIn ? (
                    <Button
                        variant="outline"
                        onClick={() => router.post('/uebertritt/abmelden')}
                    >
                        Abmelden
                    </Button>
                ) : null}
            </AppHeader>
            <main
                id="inhalt"
                className={cn(
                    'flex w-full flex-1 flex-col gap-6 p-4 sm:p-6',
                    viewAlignClass(align, false),
                    pageWidthClass(view, page.component),
                )}
            >
                {flash.status ? (
                    <Alert variant="info" announce>
                        {flash.status}
                    </Alert>
                ) : null}
                {children}
            </main>
            <RegistryFooter />
        </div>
    );
}
