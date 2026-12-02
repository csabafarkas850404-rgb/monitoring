// resources/js/turbo-page-init.js
//
// Egy oldalspecifikus Vite entry (chat.js, matches.js, discover.js) indítása
// Turbo Drive alatt. A korábbi sima `document.addEventListener('turbo:load')`
// az ELSŐ Turbo-navigációnál elveszhet: az oldal body-jában lévő modul-script
// (@stack('scripts')) csak a lekérése UTÁN fut le, a Turbo viszont nem várja
// meg - a turbo:load addigra már lement, a figyelő későn kötődik, és az oldal
// "betöltés..." állapotban ragad egészen az első teljes újratöltésig. Ezért
// ha a modul már teljesen betöltött dokumentumban fut le, azonnal indít is.
//
// A gyökérelem `data-page-initialised` jelölője védi a dupla indítástól (a
// késői indítás és egy közvetlenül utána érkező turbo:load ne fusson le
// kétszer); a turbo:before-cache törli, mert a Turbo a jelölővel együtt
// mentené el az oldalt a cache-be, és a visszatöltött példány e nélkül
// kimaradna az újrainicializálásból.

/**
 * @param {string} rootId Az oldal gyökérelemének id-ja (pl. 'discover-app').
 * @param {(root: HTMLElement) => unknown} init Az oldal inicializálása.
 */
export function onPageLoad(rootId, init) {
    const run = () => {
        const root = document.getElementById(rootId);
        if (!root || root.dataset.pageInitialised === '1') return;

        root.dataset.pageInitialised = '1';

        return init(root);
    };

    document.addEventListener('turbo:before-cache', () => {
        document.getElementById(rootId)?.removeAttribute('data-page-initialised');
    });
    document.addEventListener('turbo:load', run);

    if (document.readyState === 'complete') {
        run();
    }
}
