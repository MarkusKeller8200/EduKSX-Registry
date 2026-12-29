import { expect, it } from 'vite-plus/test';
import { topicOf } from '@/hooks/use-topic-hash';

it('kennt nur die Themen der Seite', () => {
    const topics = ['zweck', 'rechte'] as const;

    expect(topicOf('#rechte', topics)).toBe('rechte');
    expect(topicOf('#themen', topics)).toBeNull();
    expect(topicOf('', topics)).toBeNull();
});
