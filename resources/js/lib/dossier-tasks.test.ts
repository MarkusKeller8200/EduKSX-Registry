import { describe, expect, it } from 'vite-plus/test';
import { dossierTasks } from '@/lib/dossier-tasks';
import { initials, sameName } from '@/lib/dossier-text';

type Source = Parameters<typeof dossierTasks>[0];

const source = (changes: Partial<Source> = {}): Source => ({
    review: {
        state: 'reviewed',
        state_label: 'Geprüft',
        reviewed_at: null,
        version: '1',
        decisions_visible: true,
    },
    wishes: [],
    class_assignment: null,
    signatures: {
        form: {
            kind: 'form',
            label: 'Formular',
            status: null,
            status_label: 'Noch nicht versendet',
            failure: null,
            sent_at: null,
            completed_at: null,
            stored: false,
            active: false,
            withdrawable: false,
            onsite_signed_on: null,
            signees: [],
        },
    },
    social_security_number: {
        editable: true,
        deletable: false,
        printable: true,
        version: 1,
        note: null,
        problem: null,
        duplicates: [],
    },
    similar_addresses: [],
    contact_protected: false,
    board: null,
    not_entering: {
        at: null,
        can_mark: false,
        delivery_copy: false,
        ask_others: false,
        preview: null,
        escola_open: 0,
        deepsign_open: 0,
    },
    form_paper_confirmed_on: null,
    paper_confirmed: false,
    decisions: null,
    round_closed: false,
    ...changes,
});

const ALL = {
    review: true,
    contacts: true,
    decideWishes: true,
    board: true,
    signatures: () => true,
    deepsign: true,
};
const NONE = {
    review: false,
    contacts: false,
    decideWishes: false,
    board: false,
    signatures: () => false,
    deepsign: false,
};
const wish = (outcome: string) => ({ outcome }) as never;
const ids = (s: Source, rights = ALL) =>
    dossierTasks(s, rights).map((t) => t.id);

describe('dossierTasks', () => {
    it('nennt nichts, wenn alles erledigt ist', () => {
        expect(ids(source())).toEqual([]);
    });

    it('nennt Prüfung, Wünsche, Adressen und gescheiterte Unterschriften', () => {
        const base = source();
        const open = source({
            review: { ...base.review, state: 'changed' },
            wishes: [wish('open'), wish('open'), wish('considered')],
            similar_addresses: ['Lea Muster'],
            signatures: {
                form: { ...base.signatures.form, failure: 'Abgelehnt' },
            },
        });
        expect(ids(open)).toEqual([
            'address',
            'wishes',
            'signature-form',
            'review',
        ]);
        expect(dossierTasks(open, ALL)[1].text).toBe('2 offene Wünsche prüfen');
        // ohne Rechte keine Aufgabe
        expect(ids(open, NONE)).toEqual([]);
    });

    it('nennt eine gescheiterte Unterschrift nur, solange sie sich lösen lässt', () => {
        const base = source();
        const failed = { ...base.signatures.form, failure: 'Abgelehnt' };
        const open = (changes: Partial<Source> = {}) =>
            source({ signatures: { form: failed }, ...changes });
        expect(ids(open())).toEqual(['signature-form']);
        expect(ids(open({ form_paper_confirmed_on: '2026-12-01' }))).toEqual(
            [],
        );
        expect(
            ids(
                open({
                    signatures: {
                        form: { ...failed, onsite_signed_on: '2026-12-01' },
                    },
                }),
            ),
        ).toEqual([]);
        expect(ids(open({ round_closed: true }))).toEqual([]);
        expect(ids(open(), { ...ALL, deepsign: false })).toEqual([]);
        expect(
            ids(
                open({
                    signatures: { form: { ...failed, withdrawable: true } },
                }),
                {
                    ...ALL,
                    deepsign: false,
                },
            ),
        ).toEqual(['signature-form']);
    });

    it('wartet bei einer offenen Rückfrage auf die Klassenlehrperson', () => {
        const base = source();
        expect(
            ids(source({ review: { ...base.review, state: 'query' } })),
        ).toEqual([]);
    });

    it('nennt bei geschützten Kontaktangaben keine ähnlichen Adressen', () => {
        expect(
            ids(
                source({
                    contact_protected: true,
                    similar_addresses: ['Lea Muster'],
                }),
            ),
        ).toEqual([]);
    });

    it('nennt nach dem Nichteintritt keine Aufgaben mehr', () => {
        const base = source();
        expect(
            ids(
                source({
                    review: { ...base.review, state: 'unreviewed' },
                    not_entering: {
                        ...base.not_entering,
                        at: '2026-12-30T10:00:00Z',
                    },
                }),
            ),
        ).toEqual([]);
    });
});

describe('sameName', () => {
    it('vergleicht ohne Gross- und Kleinschreibung und Leerzeichen am Rand', () => {
        expect(sameName(' von  muster ', 'von Muster')).toBe(true);
        expect(sameName('Muster', 'von Muster')).toBe(false);
        expect(sameName('', '')).toBe(false);
    });

    it('bildet Anfangsbuchstaben auch ohne Vornamen', () => {
        expect(initials('Lea', 'Muster')).toBe('LM');
        expect(initials(null, 'Muster')).toBe('M');
    });
});
