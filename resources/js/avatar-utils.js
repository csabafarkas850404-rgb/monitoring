// Megosztott avatar-helperek - korábban szó szerint (szín-lista, index-alapú
// választás, kezdőbetű-számítás) triplikálva élt chat.js/discover.js/
// matches.js-ben, mindhárom user-avatar nélküli felhasználót ugyanazzal a
// nyolc színnel és ugyanazzal a kezdőbetű-logikával jelenítette meg.

export const AVATAR_COLORS = ['#0d6efd', '#6f42c1', '#d63384', '#fd7e14', '#198754', '#20c997', '#0dcaf0', '#6610f2'];

export function avatarColor(userId) {
    return AVATAR_COLORS[userId % AVATAR_COLORS.length];
}

export function initials(name) {
    return (name || '?').trim().charAt(0).toUpperCase() || '?';
}

/**
 * Egy avatar-konténer (üres <div>/<span>) tartalmának feltöltése: kép, ha
 * van avatarUrl, egyébként színes kezdőbetű-placeholder - lásd a fenti
 * docblockot, ez ugyanaz a minta, ami korábban chat.js/discover.js/
 * matches.js-ben külön-külön élt.
 *
 * onerror fallback: ha a kép betöltése elhasal (pl. törölt/hiányzó S3
 * objektum - lásd App\Models\Profile::avatarUrl() docblockja arról, hogy
 * a szerver SZÁNDÉKOSAN nem ellenőrzi ezt fájlonként, teljesítmény-okból),
 * a kezdőbetű-placeholderre esünk vissza, ahelyett hogy egy törött képet
 * (vagy semmit) mutatnánk.
 */
export function paintAvatarContent(el, { avatarUrl, userId, name }, { imgClassName = '' } = {}) {
    el.replaceChildren();
    el.style.background = '';

    const showInitials = () => {
        el.replaceChildren();
        el.style.background = avatarColor(userId);
        el.textContent = initials(name);
    };

    if (!avatarUrl) {
        showInitials();
        return;
    }

    const img = document.createElement('img');
    if (imgClassName) {
        img.className = imgClassName;
    }
    // A Felfedezés egyszerre akár 200, a Matchek/Chat akár 500 kártyát rajzol ki: a képernyőn kívüli
    // avatarok letöltése a görgetésig várhat, a dekódolás pedig ne blokkolja a fő szálat.
    img.loading = 'lazy';
    img.decoding = 'async';
    img.src = avatarUrl;
    img.alt = '';
    img.onerror = showInitials;
    el.appendChild(img);
}
