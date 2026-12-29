import { describe, expect, it } from 'vite-plus/test';
import type { TimelineStep } from '@/lib/workflow-timeline';
import type { TaskStatus } from '@/lib/workflow';
import {
    currentStep,
    mostUrgent,
    shortDate,
    timelineState,
} from '@/lib/workflow-timeline';

const date = (key: string, day: string, until: string | null = null) => ({
    key,
    label: key,
    date: day,
    until,
});
const step = (
    key: string,
    day: string,
    state: TimelineStep['state'] = null,
): TimelineStep => ({
    key,
    number: 1,
    label: key,
    office: 'Eltern',
    own: state !== null,
    dates: [date('info_event_on', day)],
    state,
});

describe('shortDate', () => {
    it('nennt Frist, Tag, Zeitraum und mehrere Termine', () => {
        expect(shortDate([])).toBeNull();
        expect(shortDate([date('submission_due_on', '2027-03-30')])).toBe(
            'bis 30.03.2027',
        );
        expect(shortDate([date('info_event_on', '2027-01-21')])).toBe(
            '21.01.2027',
        );
        expect(
            shortDate([date('placement_from_on', '2027-04-26', '2027-05-07')]),
        ).toBe('26.04.2027 bis 07.05.2027');
        expect(
            shortDate([date('b', '2027-03-02'), date('a', '2027-02-05')]),
        ).toBe('ab 05.02.2027');
    });
});

describe('currentStep', () => {
    const past = step('a', '2026-12-01');
    const next = step('b', '2027-02-01');

    it('nimmt die eigene offene Aufgabe vor dem nächsten Termin', () => {
        const open = step('eigen', '2026-12-10', {
            tone: 'action',
            label: '',
            link: null,
        });
        expect(currentStep([past, next, open], '2027-01-01')).toBe('eigen');
    });

    it('überspringt Erledigtes und Vergangenes', () => {
        const done = step('eigen', '2027-05-01', {
            tone: 'done',
            label: '',
            link: null,
        });
        expect(currentStep([past, done, next], '2027-01-01')).toBe('b');
        expect(currentStep([past, done], '2027-01-01')).toBeNull();
    });
});

describe('mostUrgent', () => {
    const task = (
        state: TaskStatus['state'],
        part: Partial<TaskStatus> = {},
    ): TaskStatus => ({
        state,
        state_label: state,
        overdue: false,
        due_soon: false,
        ...part,
    });
    const label = (...tasks: TaskStatus[]) => {
        const first = mostUrgent(tasks);

        return first === null ? null : timelineState(first).label;
    };

    it('stellt die Frist vor den Stand', () => {
        expect(label()).toBeNull();
        expect(label(task('open'), task('running', { overdue: true }))).toBe(
            'Überfällig',
        );
        expect(label(task('done'), task('open', { due_soon: true }))).toBe(
            'Frist nähert sich',
        );
    });

    it('gilt erst als erledigt, wenn alle erledigt sind', () => {
        expect(label(task('done'), task('done'))).toBe('done');
        expect(label(task('done'), task('open'))).toBe('In Bearbeitung');
        expect(label(task('open'), task('open'))).toBe('open');
    });
});
