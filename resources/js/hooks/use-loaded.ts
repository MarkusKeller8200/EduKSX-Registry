import { useEffect, useState } from 'react';
import { getJson } from '@/lib/post-json';

/** Angaben, die erst beim Öffnen einer Detailansicht geladen werden; `undefined` lädt noch, `null` nicht erreichbar. */
export function useLoaded<T>(url: string): T | null | undefined {
    const [data, setData] = useState<T | null>();
    useEffect(() => {
        let current = true;
        void getJson<T>(url).then((loaded) => {
            if (current) {
                setData(loaded);
            }
        });

        return () => {
            current = false;
        };
    }, [url]);

    return data;
}
