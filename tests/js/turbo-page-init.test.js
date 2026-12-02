import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

function setReadyState(value) {
    Object.defineProperty(document, 'readyState', { value, configurable: true });
}

async function loadModule() {
    vi.resetModules();

    return (await import('../../resources/js/turbo-page-init.js')).onPageLoad;
}

describe('onPageLoad', () => {
    let registeredListeners;

    beforeEach(() => {
        document.body.innerHTML = '<div id="page-root"></div>';
        registeredListeners = [];

        const addEventListener = document.addEventListener.bind(document);
        vi.spyOn(document, 'addEventListener').mockImplementation((type, listener, options) => {
            registeredListeners.push([type, listener]);
            addEventListener(type, listener, options);
        });
    });

    afterEach(() => {
        vi.restoreAllMocks();
        registeredListeners.forEach(([type, listener]) => document.removeEventListener(type, listener));
        delete document.readyState;
    });

    it('runs on turbo:load', async () => {
        setReadyState('interactive');
        const onPageLoad = await loadModule();
        const init = vi.fn();

        onPageLoad('page-root', init);
        expect(init).not.toHaveBeenCalled();

        document.dispatchEvent(new Event('turbo:load'));

        expect(init).toHaveBeenCalledTimes(1);
        expect(init).toHaveBeenCalledWith(document.getElementById('page-root'));
    });

    it('runs immediately when the module loads after turbo:load already fired', async () => {
        setReadyState('complete');
        const onPageLoad = await loadModule();
        const init = vi.fn();

        onPageLoad('page-root', init);

        expect(init).toHaveBeenCalledTimes(1);
    });

    it('does not initialise the same page instance twice', async () => {
        setReadyState('complete');
        const onPageLoad = await loadModule();
        const init = vi.fn();

        onPageLoad('page-root', init);
        document.dispatchEvent(new Event('turbo:load'));

        expect(init).toHaveBeenCalledTimes(1);
    });

    it('initialises a fresh page instance on the next visit', async () => {
        setReadyState('interactive');
        const onPageLoad = await loadModule();
        const init = vi.fn();

        onPageLoad('page-root', init);
        document.dispatchEvent(new Event('turbo:load'));

        document.body.innerHTML = '<div id="page-root"></div>';
        document.dispatchEvent(new Event('turbo:load'));

        expect(init).toHaveBeenCalledTimes(2);
    });

    it('re-initialises a page restored from the Turbo cache', async () => {
        setReadyState('interactive');
        const onPageLoad = await loadModule();
        const init = vi.fn();

        onPageLoad('page-root', init);
        document.dispatchEvent(new Event('turbo:load'));
        document.dispatchEvent(new Event('turbo:before-cache'));
        document.dispatchEvent(new Event('turbo:load'));

        expect(init).toHaveBeenCalledTimes(2);
    });

    it('does nothing on pages without the root element', async () => {
        setReadyState('complete');
        document.body.innerHTML = '';
        const onPageLoad = await loadModule();
        const init = vi.fn();

        onPageLoad('page-root', init);
        document.dispatchEvent(new Event('turbo:load'));

        expect(init).not.toHaveBeenCalled();
    });
});
