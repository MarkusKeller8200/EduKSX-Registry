import { expect, it } from 'vite-plus/test';
import { mailHref, phoneHref } from './contact-href';

it('kodiert die E-Mail-Adresse', () => {
    expect(mailHref('lia.muster@schule.example')).toBe(
        'mailto:lia.muster@schule.example',
    );
    expect(mailHref('a?bcc=b@schule.example')).toBe(
        'mailto:a%3Fbcc%3Db@schule.example',
    );
});

it.each([
    ['044 123 45 67', 'tel:0441234567'],
    ['044/123 45 67', 'tel:0441234567'],
    ['+41 (0)44 123 45 67', 'tel:+41441234567'],
    ['0041 (0)44 123 45 67', 'tel:0041441234567'],
    ['(+41) (0)44 123 45 67', 'tel:+41441234567'],
    ['+41-(0)44 123 45 67', 'tel:+41441234567'],
    ['+41/(0)44 123 45 67', 'tel:+41441234567'],
    ['(044) 123 45 67', 'tel:0441234567'],
    ['044 123 45 67 / 079 123 45 67', null],
    ['–', null],
])('wählt %s', (phone, href) => {
    expect(phoneHref(phone)).toBe(href);
});
