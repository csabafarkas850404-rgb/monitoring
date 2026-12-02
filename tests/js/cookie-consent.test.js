import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { initCookieConsent } from '../../resources/js/cookie-consent.js';

const shown = vi.fn();
const hidden = vi.fn();

class FakeModal {
    static getInstance() {
        return null;
    }

    show() {
        shown();
    }

    hide() {
        hidden();
    }
}

function render() {
    document.body.innerHTML = `
        <button id="show-cookie-consent-modal" type="button"><i id="icon"></i> Süti</button>
        <div id="cookieModal">
            <form id="cookie-consent" method="POST" action="/cookie-consent/cookie-consent" data-cookie-consent-saved="">
                <input type="checkbox" name="allow_cookies[required]" checked disabled>
                <input type="checkbox" name="allow_cookies[analytics]">
                <div class="d-none" data-cookie-consent-error>hiba</div>
                <button type="button" data-cookie-consent-action="reject-all">Elutasít</button>
                <button type="submit">Mentés</button>
            </form>
        </div>`;
}

describe('cookie consent modal', () => {
    beforeAll(() => {
        initCookieConsent({ Modal: FakeModal });
    });

    beforeEach(() => {
        shown.mockReset();
        hidden.mockReset();
        render();
    });

    it('opens the modal when the icon inside the footer button is clicked', () => {
        document.getElementById('icon').click();

        expect(shown).toHaveBeenCalledTimes(1);
    });

    it('shows an error and stays open when saving fails, and allows a retry', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false });
        const form = document.getElementById('cookie-consent');
        const error = form.querySelector('[data-cookie-consent-error]');

        form.querySelector('[data-cookie-consent-action="reject-all"]').click();
        await vi.waitFor(() => expect(error.classList.contains('d-none')).toBe(false));

        expect(hidden).not.toHaveBeenCalled();
        expect(form.dataset.cookieConsentSaving).toBeUndefined();

        global.fetch = vi.fn().mockResolvedValue({ ok: true });
        form.querySelector('[data-cookie-consent-action="reject-all"]').click();
        await vi.waitFor(() => expect(hidden).toHaveBeenCalledTimes(1));

        expect(error.classList.contains('d-none')).toBe(true);
    });

    it('does not reload when the saved choice did not change', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: true });
        const form = document.getElementById('cookie-consent');

        form.requestSubmit();
        await vi.waitFor(() => expect(hidden).toHaveBeenCalledTimes(1));

        expect(global.fetch).toHaveBeenCalledTimes(1);
    });
});
