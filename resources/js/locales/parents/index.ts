import en from './en.json';
import it from './it.json';
import pt from './pt.json';
import sq from './sq.json';
import sr from './sr.json';
import ta from './ta.json';
import tr from './tr.json';
import uk from './uk.json';
import type { ParentCatalog, ParentLanguage } from '@/lib/parent-language';

/** Übersetzungen des Elternzugangs (#842) */
export const CATALOGS: Record<Exclude<ParentLanguage, 'de'>, ParentCatalog> = {
    en,
    it,
    pt,
    sq,
    sr,
    ta,
    tr,
    uk,
};
