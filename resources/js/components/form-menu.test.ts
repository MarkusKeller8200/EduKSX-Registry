import { describe, expect, it, vi } from 'vite-plus/test';
import { formMenu, menuSteps, openFormMenu } from '@/components/form-menu';
import { neighbours } from '@/components/person-switch';
import { matchNav, TEACHER_PLACEMENT, teacherNav } from '@/lib/registry-nav';

const progress = {
    daten: true,
    gespraech: false,
    ze1: false,
    zweitgespraech: false,
    ze2: false,
    sonderpaedagogik: false,
    abschluss: false,
};

describe('Menü «Zuteilung» der Klassenlehrperson', () => {
    it('hängt die geöffnete Person mit ihren Schritten an, ohne das Grundmenü zu ändern', () => {
        const groups = teacherNav(true);
        const menu = formMenu(groups, {
            studentId: 'x1',
            name: 'Zoë Bärtschi',
            className: '6a',
            steps: menuSteps(false, false, progress),
            current: 'gespraech',
        });
        const items = menu.groups.find(
            (g) => g.id === TEACHER_PLACEMENT,
        )?.items;
        expect(items?.map((i) => i.label)).toEqual([
            'Provisorische Zuteilung',
            'Zoë Bärtschi · 6a',
        ]);
        expect(items?.[1].items?.map((i) => i.href)).toEqual([
            '/uebertritt/kinder/x1#schritt=daten',
            '/uebertritt/kinder/x1#schritt=gespraech',
            '/uebertritt/kinder/x1#schritt=a',
            '/uebertritt/kinder/x1#schritt=abschluss',
        ]);
        expect(items?.[1].items?.map((i) => i.id)).toContain(menu.current);
        // die Suche nach Seiten verwendet das Grundmenü: kein Name darin
        expect(
            JSON.stringify(groups.map((g) => g.items?.map((i) => i.label))),
        ).not.toContain('Zoë');
    });

    it('klappt das Menü auf und speichert dabei keine Person', () => {
        const store = new Map([
            [
                'eduksx:nav:t',
                JSON.stringify({
                    offen: {
                        [TEACHER_PLACEMENT]: false,
                        'sub:klp-kind': false,
                    },
                    einzeln: true,
                }),
            ],
        ]);
        vi.stubGlobal('window', {
            localStorage: {
                getItem: (key: string) => store.get(key) ?? null,
                setItem: (key: string, value: string) => store.set(key, value),
            },
        });
        openFormMenu('t');
        vi.unstubAllGlobals();
        expect(JSON.parse(store.get('eduksx:nav:t') ?? '')).toEqual({
            offen: { [TEACHER_PLACEMENT]: true },
            einzeln: true,
        });
    });

    it('ordnet das Formular dem Bereich «Zuteilung» zu', () => {
        expect(
            matchNav(teacherNav(false), '/uebertritt/kinder/x1')?.trail[0],
        ).toMatchObject({ label: 'Zuteilung' });
        expect(teacherNav(false).map((g) => g.label)).not.toContain(
            'Elterninfo',
        );
    });

    it('kennt die Person davor und danach', () => {
        const persons = [{ id: 'a' }, { id: 'b' }, { id: 'c' }];
        expect(neighbours(persons, 'a')).toEqual({
            previous: null,
            next: { id: 'b' },
        });
        expect(neighbours(persons, 'c').next).toBeNull();
        expect(neighbours(persons, 'fremd')).toEqual({
            previous: null,
            next: null,
        });
    });
});
