import { cn } from '@eduksx/ui';
import { setUiLanguage } from '@eduksx/ui/experimental';
import { Languages } from '@eduksx/ui/lucide';
import { useEffect, useId, useState } from 'react';
import { FOCUS_RING } from '@/lib/focus';
import {
    chooseParentLanguage,
    loadParentLanguages,
    restoreParentLanguage,
    useParentLanguages,
    useParentText,
} from '@/lib/parent-language';
import type { ParentLanguage } from '@/lib/parent-language';

/** Sprache der Seite für Vorleseprogramme, Silbentrennung und die Bausteine; beim Verlassen des Elternzugangs wieder Deutsch. */
export function useParentPageLanguage(): void {
    const { locale, ui } = useParentText();

    useEffect(() => {
        document.documentElement.lang = locale;
        setUiLanguage(ui);

        return () => {
            document.documentElement.lang = 'de-CH';
            setUiLanguage(null);
        };
    }, [locale, ui]);

    const offered = useParentLanguages().length > 0;
    useEffect(() => {
        if (offered) {
            // auch beim Wechsel von einer anderen Seite in den Elternzugang
            void restoreParentLanguage();
            loadParentLanguages();
        }
    }, [offered]);
}

/**
 * Sprachwahl des Elternzugangs (#842, U123): auf jeder Seite oben, auch vor der Anmeldung. Ein einfaches Auswahlfeld, das auf dem Handy
 * die gewohnte Liste des Geräts öffnet. Ohne freigegebene Sprache erscheint nichts.
 */
export function ParentLanguageSelect({
    widthClassName,
    inline = false,
    className,
}: {
    /** Breite und Ausrichtung wie der Inhalt der Seite */
    widthClassName?: string;
    /** ohne eigenes Band, neben dem Pfad */
    inline?: boolean;
    className?: string;
}) {
    const id = useId();
    const languages = useParentLanguages();
    const { language, t } = useParentText();
    const [failed, setFailed] = useState(false);

    if (languages.length === 0) {
        return null;
    }

    return (
        <div
            className={cn(
                !inline && 'border-b border-border bg-background',
                className,
            )}
        >
            <div
                className={cn(
                    'flex w-full flex-wrap items-center justify-end gap-x-3 gap-y-1',
                    !inline && 'px-4 py-1.5 sm:px-6',
                    widthClassName,
                )}
            >
                <label
                    htmlFor={id}
                    className="inline-flex items-center gap-2 font-medium"
                >
                    <Languages className="size-5 shrink-0" aria-hidden />
                    {t('Sprache')}
                    {language === 'de' ? (
                        <span lang="en" className="text-muted-foreground">
                            / Language
                        </span>
                    ) : null}
                </label>
                <select
                    id={id}
                    value={language}
                    onChange={(event) =>
                        void chooseParentLanguage(
                            event.target.value as ParentLanguage,
                        ).then((done) => setFailed(!done))
                    }
                    className={cn(
                        'min-h-11 cursor-pointer rounded-md border border-input bg-background px-3 font-semibold',
                        FOCUS_RING,
                    )}
                >
                    {languages.map(({ code, label, locale }) => (
                        <option key={code} value={code} lang={locale}>
                            {label}
                        </option>
                    ))}
                </select>
                {failed ? (
                    <p role="alert" className="w-full text-destructive">
                        {t(
                            'Die Sprache lässt sich gerade nicht laden. Bitte versuchen Sie es nochmals.',
                        )}
                    </p>
                ) : null}
            </div>
        </div>
    );
}

/** Verbindlich ist die deutsche Fassung (#842); nur in den anderen Sprachen. */
export function GermanIsBinding() {
    const { language, t } = useParentText();

    return language === 'de' ? null : (
        <p className="text-sm text-muted-foreground">
            {t(
                'Diese Übersetzung ist eine Hilfe. Verbindlich ist die deutsche Fassung. E-Mails und Briefe der Schule sind auf Deutsch. Bitte schreiben Sie der Schule wenn möglich auf Deutsch.',
            )}
        </p>
    );
}
