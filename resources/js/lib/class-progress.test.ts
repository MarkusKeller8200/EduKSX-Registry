import { describe, expect, it } from 'vite-plus/test';
import { nextHint } from '@/lib/class-progress';

const item = (key: string, done: number, total: number) => ({
    key,
    label: key,
    done,
    total,
    href: `#${key}`,
});

describe('nextHint', () => {
    it('nennt den ersten offenen Schritt in der Reihenfolge der Arbeit', () => {
        expect(
            nextHint([
                item('conversation', 15, 15),
                item('form', 15, 15),
                item('signature', 0, 15),
                item('submitted', 12, 15),
            ]),
        ).toEqual({
            text: 'Bei 3 von 15 Lernenden fehlt noch der Abschluss.',
            href: '#submitted',
        });
    });

    it('sagt «allen», wenn noch niemand erledigt ist', () => {
        expect(nextHint([item('signature', 0, 15)])?.text).toBe(
            'Bei allen 15 Lernenden steht die Unterschrift noch aus.',
        );
        expect(nextHint([item('signature', 0, 1)])?.text).toBe(
            'Bei einem Kind steht die Unterschrift noch aus.',
        );
    });

    it('schweigt, wenn alles erledigt oder nichts zu tun ist', () => {
        expect(nextHint([item('form', 2, 2)])).toBeNull();
        expect(nextHint([item('signature', 0, 0)])).toBeNull();
    });
});
