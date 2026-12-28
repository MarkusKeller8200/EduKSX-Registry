import { afterEach, describe, expect, it, vi } from 'vite-plus/test';
import { forgetLinkToken, linkToken, takeLinkToken } from '@/lib/link-token';

const location = {
    hash: '',
    pathname: '/eltern/adresse',
    search: '',
    reload: vi.fn(),
};
let changeHash = () => {};

const visit = (hash: string) => {
    const replaceState = vi.fn();
    location.hash = hash;
    vi.stubGlobal('window', {
        location,
        history: { replaceState },
        addEventListener: (_: string, listener: () => void) => {
            changeHash = listener;
        },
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

    it('lädt neu, wenn der Link im gleichen Tab geöffnet wird', () => {
        visit('');
        location.hash = '#weitergabe';
        changeHash();
        expect(location.reload).not.toHaveBeenCalled();
        location.hash = '#t=registry_pin_neu';
        changeHash();
        expect(location.reload).toHaveBeenCalledOnce();
    });

    it('lässt andere Sprungmarken stehen', () => {
        expect(visit('#weitergabe')).not.toHaveBeenCalled();
        expect(visit('#t=anderes')).not.toHaveBeenCalled();
        expect(linkToken()).toBeNull();
    });
});
