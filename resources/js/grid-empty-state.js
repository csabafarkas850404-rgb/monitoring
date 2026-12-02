// resources/js/grid-empty-state.js
//
// Egy kártya-rács (discover.js/matches.js) "nincs mit mutatni" állapota - kiüríti a rácsot, betesz egy
// üres-állapot blokkot (ikon, opcionális cím, szöveg, opcionális fő művelet - ugyanaz a markup, mint a
// resources/views/components/empty-state.blade.php), és bejelenti az aria-live állapot-régiónak (announce)
// is, hogy képernyőolvasóval is érzékelhető legyen a változás.

/**
 * @param {HTMLElement} grid
 * @param {{className: string, message: string, icon?: string, title?: string, action?: HTMLElement}} options
 *        icon: Bootstrap Icons név; title: rövid cím; action: kész gomb/link elem (a hívó köti be az eseményeit)
 * @param {(text: string) => void} [announce]
 */
export function renderEmptyState(grid, { className, message, icon = 'inbox', title, action }, announce) {
    grid.innerHTML = '';

    const empty = document.createElement('div');
    empty.className = `empty-state ${className}`.trim();

    const iconWrap = document.createElement('span');
    iconWrap.className = 'empty-state__icon';
    iconWrap.setAttribute('aria-hidden', 'true');
    iconWrap.innerHTML = `<i class="bi bi-${icon}"></i>`;
    empty.appendChild(iconWrap);

    if (title) {
        const heading = document.createElement('h2');
        heading.className = 'empty-state__title';
        heading.textContent = title;
        empty.appendChild(heading);
    }

    const text = document.createElement('p');
    text.className = 'empty-state__text';
    text.textContent = message;
    empty.appendChild(text);

    if (action) {
        const actions = document.createElement('div');
        actions.className = 'empty-state__actions';
        actions.appendChild(action);
        empty.appendChild(actions);
    }

    grid.appendChild(empty);

    announce?.(title ? `${title}. ${message}` : message);
}
