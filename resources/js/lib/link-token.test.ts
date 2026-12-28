import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { forgetLinkToken, linkToken, takeLinkToken } from '@/lib/link-token';

const visit = (hash: string) => {
    const replaceState = vi.fn();
    vi.stubGlobal('window', {
        location: { hash, pathname: '/eltern/adresse', search: '' },
        history: { replaceState },
    });
    takeLinkToken();

    return replaceState;
};

describe('Token aus dem persönlichen Link', () => {
    afterEach(() => {
        forgetLinkToken();
        vi.unstubAllGlobals();
    });

    it('verschwindet sofort aus der Adresse und bleibt für die Seite lesbar', () => {
        const replaceState = visit('#t=registry_pec_abc');
        expect(replaceState).toHaveBeenCalledWith(null, '', '/eltern/adresse');
        expect(linkToken()).toBe('registry_pec_abc');
        forgetLinkToken();
        expect(linkToken()).toBeNull();
    });

    it('lässt andere Sprungmarken stehen', () => {
        expect(visit('#weitergabe')).not.toHaveBeenCalled();
        expect(visit('#t=anderes')).not.toHaveBeenCalled();
        expect(linkToken()).toBeNull();
    });
});
