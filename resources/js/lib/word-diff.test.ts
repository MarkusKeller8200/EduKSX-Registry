import { describe, expect, it } from 'vite-plus/test';
import { wordDiff } from '@/lib/word-diff';

const marked = (a: string, b: string) =>
    wordDiff(a, b).map((parts) =>
        parts.map((p) => (p.changed ? `[${p.text}]` : p.text)).join(''),
    );

describe('wordDiff', () => {
    it('kennzeichnet nur, was der anderen Fassung fehlt', () => {
        expect(marked('bis am 1. März', 'bis am 5. März')).toEqual([
            'bis am [1.] März',
            'bis am [5.] März',
        ]);
        expect(marked('gleich', 'gleich')).toEqual(['gleich', 'gleich']);
        expect(marked('', 'neu dazu')).toEqual(['', '[neu dazu]']);
    });

    it('vergleicht sehr lange Texte als Ganzes', () => {
        const long = 'wort '.repeat(1000);
        expect(wordDiff(long, `${long}x`)[0]).toEqual([
            { text: long, changed: true },
        ]);
    });
});
